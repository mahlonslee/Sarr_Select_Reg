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
use SarrSelectReg\Crosses\DirectionalCross;
use SarrSelectReg\Crosses\Growout;
use SarrSelectReg\Cultivars\CultivarLabelService;
use SarrSelectReg\Fields\FieldValueService;
use SarrSelectReg\Fields\RecordType;

/**
 * The plant form: entering a plant, picking one out of a Growout, and
 * changing a plant's record. One form serves all three (templates/plants/form.php).
 *
 *   /plants/new                    enter a plant directly, with no Growout (signed-in members);
 *                                  with ?parent_of=DC-…&side=pod, the record of that cross's parent,
 *                                  linked to the cross on saving (D173)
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
        $user = $this->requireUser($request);
        $parentOf = $this->parentOfFrom($request->query('parent_of'), $request->query('side'));
        if ($parentOf === null) {
            return $this->formPage(null, null, self::emptyInput(), [], []);
        }

        ['cross' => $cross, 'side' => $side] = $parentOf;
        if (!ParentLinkService::mayCreateRecordFor($user, $cross, $side)) {
            $this->flash()->warning("The {$side} parent of {$cross->code()} already has a plant record, or is not one plant.");

            return $this->redirect($cross->path());
        }

        // The parent's name as typed on the cross; the member can change it before saving.
        // "I grow this plant" starts unticked here: someone recording a cross's parent
        // often does not hold it, and ticks the box when they do.
        $input = [
            'name'     => $side === 'pod' ? $cross->podParent : $cross->pollenParent,
            'grows_it' => false,
        ] + self::emptyInput();

        return $this->formPage(null, null, $input, [], [], [], null, $parentOf);
    }

    /** @param array<string, string> $params */
    public function create(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $input = self::plantInput($request);
        $customRaw = self::customInput($request);
        $parentOf = $this->parentOfFrom($request->post('parent_of'), $request->post('side'));

        try {
            $plant = $parentOf === null
                ? $this->app->plantService()->createDirect($user, $input, $customRaw)
                : $this->app->parentLinkService()->createParentRecord($user, $parentOf['cross']->id, $parentOf['side'], $input, $customRaw);
        } catch (ValidationException $error) {
            return $this->formPage(null, null, $input, $customRaw, $error->errors(), [], null, $parentOf);
        }

        $linked = $parentOf === null ? '' : " It is linked to {$parentOf['cross']->code()} as its {$parentOf['side']} parent.";
        $this->flash()->success("Added {$plant->code()}.{$linked}" . (!empty($input['grows_it']) ? ' It is in your collection.' : ''));
        $this->noteMarksLeftOut($input);
        $this->warnAboutSameName($plant);
        $this->warnAboutClashes($plant);
        $this->warnAboutClass($this->app->plantMakeupService()->of($plant->id));

        return $this->redirect($plant->path());
    }

    /** @param array<string, string> $params code: the Growout's ID */
    public function pickForm(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $growout = $this->growoutFrom($params);
        $service = $this->app->plantService();
        if (!$service->canPickOut($user, $growout)) {
            throw HttpException::forbidden('Only the person who added this growout can pick plants out of it.')
                ->withBackLink($growout->path(), $growout->code());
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
        $this->warnAboutClashes($plant);
        $this->flash()->info('This form did not ask for its makeup and traits. Press "Add makeup and traits" below when you know them.');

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
                'other_names'   => PlantOtherNameService::toFormInput($this->app->plantOtherNameService()->of($plant->id)),
                // Starts ticked: a plant renamed here is still found by the name on people's labels (D227).
                'keep_old_name' => true,
                CultivarLabelService::FIELD => CultivarLabelService::toFormInput($plant),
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
        $makeupBefore = $this->app->plantMakeupService()->of($plant->id);
        $clashesBefore = $this->app->plantOtherNameService()->clashesOf($plant);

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
        $this->warnAboutClashes($saved, $clashesBefore);
        $checkGeneration = RecordedGeneration::noteAfterParentChange($plant->generation, $saved->generation, $plant->parentsTitle(), $saved->parentsTitle());
        if ($checkGeneration !== null) {
            $this->flash()->warning($checkGeneration);
        }
        $makeup = $this->app->plantMakeupService()->of($plant->id);
        if ($makeup->classContradiction() !== $makeupBefore->classContradiction()) {
            // Only when this edit brought it; the Edit form says it every time.
            $this->warnAboutClass($makeup);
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
     * After a save: say so when a name of this plant is another plant's, and
     * one of the two has it as an other name (D227). Allowed, like two plants
     * with the same name.
     *
     * @param list<PlantNameClash> $before the clashes it had before this save, which are not said again
     */
    private function warnAboutClashes(Plant $plant, array $before = []): void
    {
        $words = static fn (PlantNameClash $clash): string => "{$clash->plant->code()} {$clash->says()}";
        $new = array_diff(
            array_map($words, $this->app->plantOtherNameService()->clashesOf($plant)),
            array_map($words, $before)
        );
        if ($new !== []) {
            $this->flash()->warning(
                'Another plant goes by a name of this one: ' . implode('; ', $new) . '. That is allowed. '
                . 'If it is the same plant, ask a Moderator to merge the two records.'
            );
        }
    }

    /**
     * After a save: say so when the class and the species shares contradict
     * each other (D205). Both are saved as chosen; the class is never changed
     * to fit.
     */
    private function warnAboutClass(PlantMakeup $makeup): void
    {
        $contradiction = $makeup->classContradiction();
        if ($contradiction !== null) {
            $this->flash()->warning($contradiction . ' Both are saved as you chose. If one is a slip, press Edit and change it.');
        }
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
     * @param array{cross: DirectionalCross, side: string}|null $parentOf the cross parent a new plant is the record of (D173)
     */
    private function formPage(
        ?Plant $plant,
        ?Growout $growout,
        array $old,
        array $custom,
        array $errors,
        array $current = [],
        ?CorrectionSuggestion $correction = null,
        ?array $parentOf = null
    ): Response {
        $fieldValues = $this->app->fieldValueService();
        $fields = $fieldValues->formFields(self::TYPE);

        $seedCross = $growout === null ? null : $this->app->seedCrossRepository()->find($growout->seedCrossId);
        $title = match (true) {
            $plant !== null    => 'Edit ' . $plant->code(),
            $growout !== null  => 'Pick out a plant',
            $parentOf !== null => 'Add the ' . $parentOf['side'] . ' parent of ' . $parentOf['cross']->code(),
            default            => 'Add a plant',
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
            // What the linked parents say about its generation (D230).
            'generationHints'  => $plant === null ? [] : $this->app->generationHints()->forPlant($plant),
            // What other plants have as species and variety, suggested in the Identity group.
            'namePartsInUse'   => $this->app->plantRepository()->namePartsInUse(),
            // The names "Labelled as cultivar" suggests (D248), or null when the form does not have the box.
            'cultivarNames'    => CultivarLabelService::isOffered($plant, $growout !== null) ? $this->app->cultivarReader()->names() : null,
            // The species the Makeup group offers; none when picking out, which does not ask for a makeup.
            'species'          => $plant === null && $growout !== null ? [] : $this->speciesOffered($plant),
            // The varieties offered beside them, each under its species (D193).
            'varieties'        => $plant === null && $growout !== null ? [] : $this->varietiesOffered($plant),
            // Said beside the class while the record on file contradicts itself (D205).
            'classWarning'     => $plant === null ? null : $this->app->plantMakeupService()->of($plant->id)->classContradiction(),
            // The same for the traits of the Traits group.
            'traits'           => $plant === null && $growout !== null ? [] : $this->traitsOffered($plant),
            // The traits recorded on the plant, which the form never hides whatever its species (D193).
            'recordedTraits'   => $plant === null ? [] : array_keys($this->app->plantTraitService()->of($plant->id)->states),
            'errors'           => $errors,
            'heading'          => $title,
            // A Moderator or Admin editing someone else's plant gives a reason (D61).
            'needsReason'      => ModeratorReason::isNeeded($this->currentUser(), $plant?->createdBy),
            'correction'       => $correction,
            'parentOf'         => $parentOf,
        ], $title, $errors === [] ? 200 : 422);
    }

    /** @return array<string, mixed> an empty form */
    private static function emptyInput(): array
    {
        // "I grow this plant" starts ticked on a direct entry (D37), but not on the
        // record of a cross's parent (newForm()).
        return array_fill_keys(array_keys(PlantName::PARTS), '') + ['name' => '', 'picked_date' => [], 'no_cross' => false, 'pod_parent' => '', 'pollen_parent' => '', 'generation' => '', 'backcross_to' => '', 'grows_it' => true, 'makeup' => [], 'traits' => [], CultivarLabelService::FIELD => ''];
    }

    /** @return array<string, mixed> the built-in fields as submitted (the date as an array) */
    private static function plantInput(Request $request): array
    {
        $date = $request->postValue('picked_date');
        $makeup = $request->postValue('makeup');
        $traits = $request->postValue('traits');
        $otherNames = $request->postValue('other_names');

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
            'generation'    => $request->post('generation'),
            'backcross_to'  => $request->post('backcross_to'),
            'grows_it'      => $request->checked('grows_it'),
            'makeup'        => is_array($makeup) ? $makeup : [],
            'traits'        => is_array($traits) ? $traits : [],
            // Read when a plant is edited only. A form without the group leaves the names as they are.
            'other_names'   => is_array($otherNames) ? $otherNames : null,
            'keep_old_name' => $request->checked('keep_old_name'),
            // The cultivar it was received as (D248). A form without the box leaves it as it is.
            CultivarLabelService::FIELD => $request->postValue(CultivarLabelService::FIELD),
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
     * The varieties a plant's form offers: those in use, and a retired one the plant already has.
     *
     * @return list<Variety>
     */
    private function varietiesOffered(?Plant $plant): array
    {
        $makeups = $this->app->plantMakeupService();

        return $makeups->varietiesOffered($plant === null ? new PlantMakeup(null, []) : $makeups->of($plant->id));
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

    /**
     * The cross parent a new plant is to be the record of ("Create this
     * parent's record", D173): from ?parent_of=DC-…&side=pod on the form's
     * address, and from the same two hidden fields when it is sent. Null for
     * an ordinary direct entry. Who may use it is checked by the caller and
     * again by ParentLinkService::createParentRecord().
     *
     * @return array{cross: DirectionalCross, side: string}|null
     * @throws HttpException 404 for a cross that does not exist, 400 for a side that is not a parent
     */
    private function parentOfFrom(string $code, string $side): ?array
    {
        if ($code === '' && $side === '') {
            return null;
        }
        $id = RecordCode::parse(DirectionalCross::CODE_PREFIX, $code);
        $cross = $id === null ? null : $this->app->directionalCrossRepository()->find($id);
        if ($cross === null) {
            throw HttpException::notFound('There is no cross with that ID.');
        }
        if (!in_array($side, ['pod', 'pollen'], true)) {
            throw HttpException::badRequest('Choose the pod parent or the pollen parent.');
        }

        return ['cross' => $cross, 'side' => $side];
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
