<?php

declare(strict_types=1);

namespace SarrSelectReg\Crosses;

use SarrSelectReg\Audit\ModeratorReason;
use SarrSelectReg\Core\Controller;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\PageMeta;
use SarrSelectReg\Core\RecordCode;
use SarrSelectReg\Core\Request;
use SarrSelectReg\Core\Response;
use SarrSelectReg\Core\ShowMore;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Corrections\AppliesCorrections;
use SarrSelectReg\Corrections\CorrectionSuggestion;
use SarrSelectReg\Corrections\CorrectionTarget;
use SarrSelectReg\Fields\FieldValueService;
use SarrSelectReg\Fields\RecordType;
use SarrSelectReg\Plants\Plant;

/**
 * Seed Cross pages.
 *
 *   /crosses/{code}/seed-crosses/new   add a seed cross under a Directional Cross (signed-in growers)
 *   /seed-crosses/{code}               one seed cross, e.g. /seed-crosses/SC-000004
 *   /seed-crosses/{code}/edit          change it (its creator, Moderators, Admins);
 *                                      with ?suggestion=<id>, make a suggested correction (AppliesCorrections)
 *
 * The rules live in SeedCrossService.
 */
final class SeedCrossController extends Controller
{
    use AppliesCorrections;

    private const TYPE = RecordType::SeedCross;

    /** How many Growouts and plants the page of a Seed Cross lists at first, and adds with each "Show more" (D129). */
    private const GROWOUTS_SHOWN = 20;
    private const PLANTS_SHOWN = 50;

    /** @param array<string, string> $params */
    public function show(Request $request, array $params): Response
    {
        $seedCross = $this->seedCrossFrom($params);
        if ($params['code'] !== $seedCross->code()) {
            return $this->redirect($seedCross->path());
        }

        $canEdit = $this->app->seedCrossService()->canEdit($this->currentUser(), $seedCross);
        $fieldValues = $this->app->fieldValueService();
        $directionalCross = $this->app->directionalCrossRepository()->find($seedCross->directionalCrossId);

        // The long sections show their first rows, and more when asked in the address (?photos=2).
        $batches = static fn (string $section): int => ShowMore::batchesFrom($request->query($section));
        $growouts = $this->app->growoutRepository();
        $plants = $this->app->plantRepository();
        $moreGrowouts = new ShowMore('growouts', self::GROWOUTS_SHOWN, $batches('growouts'), $growouts->countForSeedCross($seedCross->id));
        $morePlants = new ShowMore('plants', self::PLANTS_SHOWN, $batches('plants'), $plants->countForSeedCross($seedCross->id));
        $plantRows = $plants->forSeedCross($seedCross->id, $morePlants->limit());
        // A cross has no photos of its own: these are of its Growouts and their plants (D47).
        $photos = $this->app->photoSectionReader()->topOfSeedCross($this->currentUser(), $seedCross->id, $batches('photos'));
        $growoutRows = $growouts->forSeedCross($seedCross->id, $moreGrowouts->limit());

        return $this->render('crosses/seed-show', [
            'seedCross'        => $seedCross,
            'directionalCross' => $directionalCross,
            'customRows'       => $fieldValues->displayRows(self::TYPE, $fieldValues->load(self::TYPE, $seedCross->id), $canEdit),
            // Its parents, shown as on the Directional Cross's page (D173).
            'parents'          => $this->app->crossParentReader()->of($this->currentUser(), $directionalCross),
            'growouts'         => $growoutRows,
            'moreGrowouts'     => $moreGrowouts,
            // The photo that stands for each listed Growout, read for the whole table at once (D173).
            'growoutThumbs'    => $this->app->photoReader()->topOfGrowouts(array_map(static fn (Growout $growout): int => $growout->id, $growoutRows)),
            // The plant records that come from this seed cross through its Growouts (D47).
            'plants'           => $plantRows,
            // Each listed plant's main photo, read for the whole table at once (D182).
            'plantThumbs'      => $this->app->photoReader()->mainOfPlants(array_map(static fn (Plant $plant): int => $plant->id, $plantRows)),
            'morePlants'       => $morePlants,
            'photos'           => $photos['items'],
            'morePhotos'       => $photos['more'],
            // What every "Show more" link on the page starts from: its address, with the other sections as they are.
            'moreLink'         => [
                'path'  => $seedCross->path(),
                'query' => ShowMore::query($moreGrowouts, $morePlants, $photos['more']),
            ],
            'canAdd'           => $this->currentUser() !== null,
            'canEdit'          => $canEdit,
            // The "Suggest a correction" link and the open suggestions this viewer may see (D162).
            'correctionLink'   => $this->app->correctionReader()->linkFor($this->currentUser(), CorrectionTarget::SeedCross, $seedCross->id),
        ], $seedCross->code() . ' ' . $directionalCross->title(), 200, PageMeta::open(
            "{$seedCross->code()}, a Seed Cross of {$directionalCross->title()} ({$directionalCross->code()}):"
            . ' the Growouts raised from its seed and the plants picked out of them.'
        ));
    }

    /** @param array<string, string> $params */
    public function newForm(Request $request, array $params): Response
    {
        $this->requireUser($request);

        return $this->formPage($this->directionalCrossFrom($params), null, [
            'made_by' => SeedCrossService::MADE_BY_MEMBER, 'made_by_name' => '',
            'cross_date' => [], 'harvest_date' => [], 'seed_count' => '',
        ], [], []);
    }

    /** @param array<string, string> $params */
    public function create(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $directionalCross = $this->directionalCrossFrom($params);
        $input = self::seedCrossInput($request);
        $customRaw = self::customInput($request);

        try {
            $seedCross = $this->app->seedCrossService()->create($user, $directionalCross, $input, $customRaw);
        } catch (ValidationException $error) {
            return $this->formPage($directionalCross, null, $input, $customRaw, $error->errors());
        }

        $this->flash()->success("Added {$seedCross->code()} under {$directionalCross->code()}.");

        return $this->redirect($seedCross->path());
    }

    /** @param array<string, string> $params */
    public function editForm(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $seedCross = $this->seedCrossFrom($params);
        if (!$this->app->seedCrossService()->canEdit($user, $seedCross)) {
            throw HttpException::forbidden('Only the person who added this seed cross, Moderators and Admins can edit it.')
                ->withBackLink($seedCross->path(), $seedCross->code());
        }

        $correction = $this->correctionFor($request, CorrectionTarget::SeedCross, $seedCross->id);

        $fieldValues = $this->app->fieldValueService();
        $current = $fieldValues->load(self::TYPE, $seedCross->id);

        return $this->formPage(
            $this->app->directionalCrossRepository()->find($seedCross->directionalCrossId),
            $seedCross,
            self::withSuggestedReason(SeedCrossService::toFormInput($seedCross), $correction),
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
        $seedCross = $this->seedCrossFrom($params);
        $input = self::seedCrossInput($request);
        $customRaw = self::customInput($request);

        $correction = $this->correctionFor($request, CorrectionTarget::SeedCross, $seedCross->id);

        try {
            $changed = $this->app->seedCrossService()->update($user, $seedCross->id, $input, $customRaw, $this->correctionToApply($correction));
        } catch (ValidationException $error) {
            return $this->formPage(
                $this->app->directionalCrossRepository()->find($seedCross->directionalCrossId),
                $seedCross,
                $input,
                $customRaw,
                $error->errors(),
                $this->app->fieldValueService()->load(self::TYPE, $seedCross->id),
                $correction
            );
        }

        return $this->afterSave($seedCross->code(), $seedCross->path(), $changed, $correction);
    }

    // ---- Helpers ------------------------------------------------------------

    /**
     * The add/edit form.
     *
     * @param array<string, mixed>  $old     built-in values in form shape
     * @param array<string, mixed>  $custom  custom values in form shape
     * @param array<string, string> $errors
     * @param array<string, mixed>  $current the record's saved custom values (keeps retired choices on offer)
     * @param CorrectionSuggestion|null $correction the suggested correction being made (partials/correction-banner)
     */
    private function formPage(
        DirectionalCross $directionalCross,
        ?SeedCross $seedCross,
        array $old,
        array $custom,
        array $errors = [],
        array $current = [],
        ?CorrectionSuggestion $correction = null
    ): Response {
        $fieldValues = $this->app->fieldValueService();
        $fields = $fieldValues->formFields(self::TYPE);

        // The name shown for "made by member": whoever added (or is adding) the record.
        $memberName = $seedCross?->createdByName ?? (string) $this->currentUser()?->displayName;

        return $this->render('crosses/seed-form', [
            'directionalCross' => $directionalCross,
            'seedCross'        => $seedCross,
            'memberName'       => $memberName,
            'old'              => $old,
            'fields'           => $fields,
            'options'          => $fieldValues->formOptions($fields, $current),
            'custom'           => $custom,
            'errors'           => $errors,
            // A Moderator or Admin editing someone else's seed cross gives a reason (D61).
            'needsReason'      => ModeratorReason::isNeeded($this->currentUser(), $seedCross?->createdBy),
            'correction'       => $correction,
        ], $seedCross === null ? 'Add a Seed Cross' : 'Edit ' . $seedCross->code(), $errors === [] ? 200 : 422);
    }

    /** @return array<string, mixed> the built-in fields as submitted (dates as arrays) */
    private static function seedCrossInput(Request $request): array
    {
        return [
            'made_by'      => $request->post('made_by'),
            'made_by_name' => $request->post('made_by_name'),
            'cross_date'   => self::arrayValue($request->postValue('cross_date')),
            'harvest_date' => self::arrayValue($request->postValue('harvest_date')),
            'seed_count'   => $request->post('seed_count'),
            'reason'       => $request->post('reason'),
        ];
    }

    /** @return array<string, mixed> */
    private static function customInput(Request $request): array
    {
        return self::arrayValue($request->postValue('custom'));
    }

    /** @return array<string, mixed> */
    private static function arrayValue(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    /** @param array<string, string> $params */
    private function seedCrossFrom(array $params): SeedCross
    {
        $id = RecordCode::parse(SeedCross::CODE_PREFIX, $params['code'] ?? '');
        $seedCross = $id === null ? null : $this->app->seedCrossRepository()->find($id);

        return $seedCross ?? throw HttpException::notFound('There is no seed cross with that ID.');
    }

    /** @param array<string, string> $params */
    private function directionalCrossFrom(array $params): DirectionalCross
    {
        $id = RecordCode::parse(DirectionalCross::CODE_PREFIX, $params['code'] ?? '');
        $cross = $id === null ? null : $this->app->directionalCrossRepository()->find($id);

        return $cross ?? throw HttpException::notFound('There is no cross with that ID.');
    }
}
