<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

use SarrSelectReg\Audit\ModeratorReason;
use SarrSelectReg\Core\Controller;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\RecordCode;
use SarrSelectReg\Core\Request;
use SarrSelectReg\Core\Response;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Corrections\AppliesCorrections;
use SarrSelectReg\Corrections\CorrectionSuggestion;
use SarrSelectReg\Corrections\CorrectionTarget;
use SarrSelectReg\Crosses\Growout;
use SarrSelectReg\Fields\FieldValueService;
use SarrSelectReg\Fields\RecordType;

/**
 * The plant form: entering a plant, picking one out of a Growout, and
 * changing a plant's record. One form serves all three (templates/plants/form.php).
 *
 *   /plants/new                    enter a plant directly, with no Growout (signed-in members)
 *   /growouts/{code}/plants/new    pick a plant out of a Growout (the person who added the Growout)
 *   /plants/{code}/edit            change it (whoever added it, Moderators, Admins);
 *                                  with ?suggestion=<id>, make a suggested correction (AppliesCorrections)
 *
 * The rules live in PlantService, PlantMakeupService and PlantTraitService.
 * The plant's own pages are in PlantController, its one-button actions in
 * PlantActionController.
 */
final class PlantFormController extends Controller
{
    use AppliesCorrections;

    private const TYPE = RecordType::Plant;

    /** @param array<string, string> $params */
    public function newForm(Request $request, array $params): Response
    {
        $this->requireUser($request);

        return $this->formPage(null, null, self::emptyInput(), [], []);
    }

    /** @param array<string, string> $params */
    public function create(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $input = self::plantInput($request);
        $customRaw = self::customInput($request);

        try {
            $plant = $this->app->plantService()->createDirect($user, $input, $customRaw);
        } catch (ValidationException $error) {
            return $this->formPage(null, null, $input, $customRaw, $error->errors());
        }

        $this->flash()->success("Added {$plant->code()}." . (!empty($input['grows_it']) ? ' It is in your collection.' : ''));
        $this->noteMarksLeftOut($input);
        $this->warnAboutSameName($plant);

        return $this->redirect($plant->path());
    }

    /** @param array<string, string> $params code: the Growout's ID */
    public function pickForm(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $growout = $this->growoutFrom($params);
        $service = $this->app->plantService();
        if (!$service->canPickOut($user, $growout)) {
            throw HttpException::forbidden('Only the person who added this growout can pick plants out of it.');
        }
        if (!$service->hasRoom($growout)) {
            $this->flash()->warning("All {$growout->germinated} seedlings that germinated in {$growout->code()} already have plant records.");

            return $this->redirect($growout->path());
        }

        return $this->formPage(null, $growout, self::emptyInput(), [], []);
    }

    /** @param array<string, string> $params code: the Growout's ID */
    public function pick(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $growout = $this->growoutFrom($params);
        $input = self::plantInput($request);
        $customRaw = self::customInput($request);

        try {
            $plant = $this->app->plantService()->pickOut($user, $growout->id, $input, $customRaw);
        } catch (ValidationException $error) {
            return $this->formPage(null, $growout, $input, $customRaw, $error->errors());
        }

        $this->flash()->success("Added {$plant->code()}, picked out of {$growout->code()}. It is in your collection.");
        $this->noteMarksLeftOut($input);
        $this->warnAboutSameName($plant);

        return $this->redirect($plant->path());
    }

    /** @param array<string, string> $params */
    public function editForm(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $plant = $this->plantFrom($params);
        $this->app->plantService()->guardEditable($user, $plant);
        $correction = $this->correctionFor($request, CorrectionTarget::Plant, $plant->id);

        $fieldValues = $this->app->fieldValueService();
        $current = $fieldValues->load(self::TYPE, $plant->id);

        return $this->formPage(
            $plant,
            $this->growoutOf($plant),
            self::withSuggestedReason(PlantInput::toFormInput($plant) + [
                'makeup' => PlantMakeupService::toFormInput($this->app->plantMakeupService()->of($plant->id)),
                'traits' => PlantTraitService::toFormInput($this->app->plantTraitService()->of($plant->id)),
            ], $correction),
            FieldValueService::toFormInput($fieldValues->formFields(self::TYPE), $current),
            [],
            $current,
            $correction
        );
    }

    /** @param array<string, string> $params */
    public function update(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $plant = $this->plantFrom($params);
        $input = self::plantInput($request);
        $customRaw = self::customInput($request);
        $correction = $this->correctionFor($request, CorrectionTarget::Plant, $plant->id);

        try {
            $changed = $this->app->plantService()->update($user, $plant->id, $input, $customRaw, $this->correctionToApply($correction));
        } catch (ValidationException $error) {
            return $this->formPage(
                $plant,
                $this->growoutOf($plant),
                $input,
                $customRaw,
                $error->errors(),
                $this->app->fieldValueService()->load(self::TYPE, $plant->id),
                $correction
            );
        }

        $response = $this->afterSave($plant->code(), $plant->path(), $changed, $correction);
        $this->noteMarksLeftOut($input);
        $saved = $this->plantFrom($params);
        if (PlantName::key($saved->name) !== PlantName::key($plant->name)) {
            // Only when this edit gave it the name; not again on every later edit.
            $this->warnAboutSameName($saved);
        }

        return $response;
    }

    // ---- Helpers --------------------------------------------------------

    /**
     * After a save: say so when quotation marks typed in a name or a parent
     * were taken out (D166), so the saved name does not look like a slip.
     *
     * @param array<string, mixed> $input the form as submitted
     */
    private function noteMarksLeftOut(array $input): void
    {
        if (PlantInput::hasMarks($input)) {
            $this->flash()->info("The quotation marks you typed were left out; the site adds them from the plant's stage.");
        }
    }

    /**
     * After a save: say so when other plants have the same name (D20). The
     * save has already happened; this only helps spot a second record of one plant.
     */
    private function warnAboutSameName(Plant $plant): void
    {
        $others = $this->app->plantService()->sameNamed($plant);
        if ($others === []) {
            return;
        }

        $codes = implode(', ', array_map(static fn (Plant $other): string => $other->code(), $others));
        $this->flash()->warning(
            "Another plant is also named “{$plant->name}”: $codes. That is allowed. "
            . 'If it is the same plant, ask a Moderator to merge the two records.'
        );
    }

    /**
     * The form for a direct entry, a pick-out or an edit.
     *
     * @param Plant|null            $plant   the plant being edited, or null when adding
     * @param Growout|null          $growout the Growout it is (being) picked from, or null for a direct entry
     * @param array<string, mixed>  $old     built-in values in form shape, the makeup and the traits among them
     * @param array<string, mixed>  $custom  custom values in form shape
     * @param array<string, string> $errors
     * @param array<string, mixed>  $current the record's saved custom values (keeps retired choices on offer)
     * @param CorrectionSuggestion|null $correction the suggested correction being made (partials/correction-banner)
     */
    private function formPage(?Plant $plant, ?Growout $growout, array $old, array $custom, array $errors, array $current = [], ?CorrectionSuggestion $correction = null): Response
    {
        $fieldValues = $this->app->fieldValueService();
        $fields = $fieldValues->formFields(self::TYPE);

        $seedCross = $growout === null ? null : $this->app->seedCrossRepository()->find($growout->seedCrossId);
        $title = match (true) {
            $plant !== null   => 'Edit ' . $plant->code(),
            $growout !== null => 'Pick out a plant',
            default           => 'Add a plant',
        };

        return $this->render('plants/form', [
            'plant'            => $plant,
            'growout'          => $growout,
            'seedCross'        => $seedCross,
            'directionalCross' => $seedCross === null ? null : $this->app->directionalCrossRepository()->find($seedCross->directionalCrossId),
            'old'              => $old,
            'fields'           => $fields,
            'options'          => $fieldValues->formOptions($fields, $current),
            'custom'           => $custom,
            // What other plants have as species and variety, suggested in the Identity group.
            'namePartsInUse'   => $this->app->plantRepository()->namePartsInUse(),
            // The species the Makeup group offers; none when picking out, which does not ask for a makeup.
            'species'          => $plant === null && $growout !== null ? [] : $this->speciesOffered($plant),
            // The same for the traits of the Traits group.
            'traits'           => $plant === null && $growout !== null ? [] : $this->traitsOffered($plant),
            'errors'           => $errors,
            'heading'          => $title,
            // A Moderator or Admin editing someone else's plant gives a reason (D61).
            'needsReason'      => ModeratorReason::isNeeded($this->currentUser(), $plant?->createdBy),
            'correction'       => $correction,
        ], $title, $errors === [] ? 200 : 422);
    }

    /** @return array<string, mixed> an empty form */
    private static function emptyInput(): array
    {
        // "I grow this plant" starts ticked on a direct entry (D37).
        return array_fill_keys(array_keys(PlantName::PARTS), '') + ['name' => '', 'picked_date' => [], 'no_cross' => false, 'pod_parent' => '', 'pollen_parent' => '', 'grows_it' => true, 'makeup' => [], 'traits' => []];
    }

    /** @return array<string, mixed> the built-in fields as submitted (the date as an array) */
    private static function plantInput(Request $request): array
    {
        $date = $request->postValue('picked_date');
        $makeup = $request->postValue('makeup');
        $traits = $request->postValue('traits');

        // The four parts of the name, each a text box named after its column.
        $parts = [];
        foreach (array_keys(PlantName::PARTS) as $part) {
            $parts[$part] = $request->post($part);
        }

        return $parts + [
            'name'          => $request->post('name'),
            'picked_date'   => is_array($date) ? $date : [],
            'no_cross'      => $request->checked('no_cross'),
            'pod_parent'    => $request->post('pod_parent'),
            'pollen_parent' => $request->post('pollen_parent'),
            'grows_it'      => $request->checked('grows_it'),
            'makeup'        => is_array($makeup) ? $makeup : [],
            'traits'        => is_array($traits) ? $traits : [],
            'reason'        => $request->post('reason'),
        ];
    }

    /** @return array<string, mixed> */
    private static function customInput(Request $request): array
    {
        $custom = $request->postValue('custom');

        return is_array($custom) ? $custom : [];
    }

    /**
     * The species a plant's form offers: those in use, and a retired one the plant already has.
     *
     * @return list<Species>
     */
    private function speciesOffered(?Plant $plant): array
    {
        $makeups = $this->app->plantMakeupService();

        return $makeups->speciesOffered($plant === null ? new PlantMakeup(null, []) : $makeups->of($plant->id));
    }

    /**
     * The traits a plant's form offers: those in use, and a retired one the plant already has.
     *
     * @return list<PlantTrait>
     */
    private function traitsOffered(?Plant $plant): array
    {
        $traits = $this->app->plantTraitService();

        return ($plant === null ? $traits->none() : $traits->of($plant->id))->traits;
    }

    private function growoutOf(Plant $plant): ?Growout
    {
        return $plant->growoutId === null ? null : $this->app->growoutRepository()->find($plant->growoutId);
    }

    /** @param array<string, string> $params */
    private function growoutFrom(array $params): Growout
    {
        $id = RecordCode::parse(Growout::CODE_PREFIX, $params['code'] ?? '');
        $growout = $id === null ? null : $this->app->growoutRepository()->find($id);

        return $growout ?? throw HttpException::notFound('There is no growout with that ID.');
    }
}
