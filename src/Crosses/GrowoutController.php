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
 * Growout pages.
 *
 *   /seed-crosses/{code}/growouts/new   add a growout under a Seed Cross (signed-in growers)
 *   /growouts/{code}                    one growout, e.g. /growouts/GO-000004
 *   /growouts/{code}/edit               change it (its creator, Moderators, Admins);
 *                                       with ?suggestion=<id>, make a suggested correction (AppliesCorrections)
 *   /growouts/{code}/losses             record seedlings lost (POST only, same people)
 *   /growouts/{code}/losses/{loss_id}/strike strike out a wrong loss entry (POST only, Moderators and Admins)
 *
 * The rules live in GrowoutService.
 */
final class GrowoutController extends Controller
{
    use AppliesCorrections;

    private const TYPE = RecordType::Growout;

    /** How many picked-out plants the page lists at first, and adds with each "Show more" (D128). */
    private const PLANTS_SHOWN = 50;

    /** How many loss entries the page lists at first, the latest first, and adds with each "Show more" (D149 choice 12). */
    private const LOSSES_SHOWN = 10;

    /** @param array<string, string> $params */
    public function show(Request $request, array $params): Response
    {
        $growout = $this->growoutFrom($params);
        if ($params['code'] !== $growout->code()) {
            return $this->redirect($growout->path());
        }

        $canEdit = $this->app->growoutService()->canEdit($this->currentUser(), $growout);
        $fieldValues = $this->app->fieldValueService();
        $seedCross = $this->app->seedCrossRepository()->find($growout->seedCrossId);
        $photos = $this->app->photoReader();
        $photoSections = $this->app->photoSectionReader();
        $user = $this->currentUser();

        // The long sections show their first rows, and more when asked in the address (?photos=2).
        $batches = static fn (string $section): int => ShowMore::batchesFrom($request->query($section));
        $plants = $this->app->plantRepository();
        $morePlants = new ShowMore('plants', self::PLANTS_SHOWN, $batches('plants'), $plants->countForGrowout($growout->id));
        $plantRows = $plants->forGrowout($growout->id, $morePlants->limit());
        $growouts = $this->app->growoutRepository();
        $moreLosses = new ShowMore('losses', self::LOSSES_SHOWN, $batches('losses'), $growouts->countLosses($growout->id));
        $reports = $this->app->reportReader()->latestForGrowout($user, $growout->id, $batches('reports'));
        $own = $photoSections->topOfGrowout($user, $growout->id, $batches('photos'));
        $ofPlants = $photoSections->topOfGrowoutPlants($user, $growout->id, $batches('plant_photos'));

        $directionalCross = $this->app->directionalCrossRepository()->find($seedCross->directionalCrossId);

        return $this->render('crosses/growout-show', [
            'growout'          => $growout,
            'seedCross'        => $seedCross,
            'directionalCross' => $directionalCross,
            // Its parents, shown as on the Directional Cross's page (D173).
            'parents'          => $this->app->crossParentReader()->of($user, $directionalCross),
            'losses'           => $growouts->firstLosses($growout->id, $moreLosses->limit()),
            'moreLosses'       => $moreLosses,
            'customRows'       => $fieldValues->displayRows(self::TYPE, $fieldValues->load(self::TYPE, $growout->id), $canEdit),
            'canEdit'          => $canEdit,
            // The "Suggest a correction" link and the open suggestions this viewer may see (D162).
            'correctionLink'   => $this->app->correctionReader()->linkFor($user, CorrectionTarget::Growout, $growout->id),
            // A Moderator or Admin recording a loss on someone else's Growout gives a reason (D61).
            'needsReason'      => ModeratorReason::isNeeded($this->currentUser(), $growout->createdBy),
            'canStrike'        => $this->currentUser()?->canModerate() ?? false,
            'plants'           => $plantRows,
            // Each listed plant's main photo, read for the whole table at once (D182).
            'plantThumbs'      => $photos->mainOfPlants(array_map(static fn (Plant $plant): int => $plant->id, $plantRows)),
            'morePlants'       => $morePlants,
            // Its notes and grow reports, as far as this viewer may read them (D44).
            'reports'          => $photos->withReportPhotos($user, $reports['items']),
            'moreReports'      => $reports['more'],
            // The photos of the batch itself; those of a note or grow report are shown with it.
            'photos'           => $own['items'],
            'morePhotos'       => $own['more'],
            // The photos of the plants picked out of it (D47).
            'plantPhotos'      => $ofPlants['items'],
            'morePlantPhotos'  => $ofPlants['more'],
            // What every "Show more" link on the page starts from: its address, with the other sections as they are.
            'moreLink'         => [
                'path'  => $growout->path(),
                'query' => ShowMore::query($morePlants, $moreLosses, $reports['more'], $own['more'], $ofPlants['more']),
            ],
            'photoAddPath'     => $photos->canAddTo($this->currentUser(), $growout) ? $growout->path() . '/photos/new' : null,
            'reportAddPath'    => $this->app->reportReader()->canWriteOnGrowout($this->currentUser(), $growout)
                ? $growout->path() . '/reports/new'
                : null,
            // Picking out has its own page and rules (Plants\PlantFormController, PlantService).
            'canPickOut'       => $this->app->plantService()->canPickOut($this->currentUser(), $growout)
                && $this->app->plantService()->hasRoom($growout),
        ], $growout->code() . ' ' . $seedCross->code(), 200, PageMeta::open(
            "{$growout->code()}, a Growout of seed from {$seedCross->code()} ({$directionalCross->title()}):"
            . ' how the seed did, and the plants picked out of it.'
        ));
    }

    /** @param array<string, string> $params */
    public function newForm(Request $request, array $params): Response
    {
        $this->requireUser($request);

        return $this->formPage($this->seedCrossFrom($params), null, [
            'grower' => GrowoutService::GROWER_MEMBER, 'grower_name' => '',
            'sown_date' => [], 'seeds_sown' => '', 'germinated' => '',
        ], [], []);
    }

    /** @param array<string, string> $params */
    public function create(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $seedCross = $this->seedCrossFrom($params);
        $input = self::growoutInput($request);
        $customRaw = self::customInput($request);

        try {
            $growout = $this->app->growoutService()->create($user, $seedCross, $input, $customRaw);
        } catch (ValidationException $error) {
            return $this->formPage($seedCross, null, $input, $customRaw, $error->errors());
        }

        $this->flash()->success("Added {$growout->code()} under {$seedCross->code()}.");

        return $this->redirect($growout->path());
    }

    /** @param array<string, string> $params */
    public function editForm(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $growout = $this->growoutFrom($params);
        if (!$this->app->growoutService()->canEdit($user, $growout)) {
            throw HttpException::forbidden('Only the person who added this growout, Moderators and Admins can edit it.')
                ->withBackLink($growout->path(), $growout->code());
        }

        $correction = $this->correctionFor($request, CorrectionTarget::Growout, $growout->id);

        $fieldValues = $this->app->fieldValueService();
        $current = $fieldValues->load(self::TYPE, $growout->id);

        return $this->formPage(
            $this->app->seedCrossRepository()->find($growout->seedCrossId),
            $growout,
            self::withSuggestedReason(GrowoutService::toFormInput($growout), $correction),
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
        $growout = $this->growoutFrom($params);
        $input = self::growoutInput($request);
        $customRaw = self::customInput($request);

        $correction = $this->correctionFor($request, CorrectionTarget::Growout, $growout->id);

        try {
            $changed = $this->app->growoutService()->update($user, $growout->id, $input, $customRaw, $this->correctionToApply($correction));
        } catch (ValidationException $error) {
            return $this->formPage(
                $this->app->seedCrossRepository()->find($growout->seedCrossId),
                $growout,
                $input,
                $customRaw,
                $error->errors(),
                $this->app->fieldValueService()->load(self::TYPE, $growout->id),
                $correction
            );
        }

        return $this->afterSave($growout->code(), $growout->path(), $changed, $correction);
    }

    /** @param array<string, string> $params */
    public function addLoss(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $growout = $this->growoutFrom($params);
        $input = [
            'loss_date' => self::arrayValue($request->postValue('loss_date')),
            'lost'      => $request->post('lost'),
            'note'      => $request->post('note'),
            'reason'    => $request->post('reason'),
        ];

        try {
            $this->app->growoutLossService()->addLoss($user, $growout->id, $input);
            $this->flash()->success('Recorded the loss.');
        } catch (ValidationException $error) {
            $this->flash()->error(implode(' ', $error->errors()));
        }

        return $this->redirect($growout->path());
    }

    /** @param array<string, string> $params code, and loss_id: the loss entry's database id */
    public function strikeLoss(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $growout = $this->growoutFrom($params);
        $lossId = ctype_digit($params['loss_id'] ?? '') ? (int) $params['loss_id'] : 0;

        try {
            $this->app->growoutLossService()->strikeLoss($user, $growout->id, $lossId, (string) $request->post('reason'));
            $this->flash()->success('Struck out the loss entry. It no longer counts towards the total lost.');
        } catch (ValidationException $error) {
            $this->flash()->error(implode(' ', $error->errors()));
        }

        return $this->redirect($growout->path());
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
        SeedCross $seedCross,
        ?Growout $growout,
        array $old,
        array $custom,
        array $errors = [],
        array $current = [],
        ?CorrectionSuggestion $correction = null
    ): Response {
        $fieldValues = $this->app->fieldValueService();
        $fields = $fieldValues->formFields(self::TYPE);

        // The name shown for "grower member": whoever added (or is adding) the record.
        $memberName = $growout?->createdByName ?? (string) $this->currentUser()?->displayName;

        return $this->render('crosses/growout-form', [
            'directionalCross' => $this->app->directionalCrossRepository()->find($seedCross->directionalCrossId),
            'seedCross'        => $seedCross,
            'growout'          => $growout,
            'memberName'       => $memberName,
            'old'              => $old,
            'fields'           => $fields,
            'options'          => $fieldValues->formOptions($fields, $current),
            'custom'           => $custom,
            'errors'           => $errors,
            // A Moderator or Admin editing someone else's growout gives a reason (D61).
            'needsReason'      => ModeratorReason::isNeeded($this->currentUser(), $growout?->createdBy),
            'correction'       => $correction,
        ], $growout === null ? 'Add a Growout' : 'Edit ' . $growout->code(), $errors === [] ? 200 : 422);
    }

    /** @return array<string, mixed> the built-in fields as submitted (the date as an array) */
    private static function growoutInput(Request $request): array
    {
        return [
            'grower'      => $request->post('grower'),
            'grower_name' => $request->post('grower_name'),
            'sown_date'   => self::arrayValue($request->postValue('sown_date')),
            'seeds_sown'  => $request->post('seeds_sown'),
            'germinated'  => $request->post('germinated'),
            'reason'      => $request->post('reason'),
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
    private function growoutFrom(array $params): Growout
    {
        $id = RecordCode::parse(Growout::CODE_PREFIX, $params['code'] ?? '');
        $growout = $id === null ? null : $this->app->growoutRepository()->find($id);

        return $growout ?? throw HttpException::notFound('There is no growout with that ID.');
    }

    /** @param array<string, string> $params */
    private function seedCrossFrom(array $params): SeedCross
    {
        $id = RecordCode::parse(SeedCross::CODE_PREFIX, $params['code'] ?? '');
        $seedCross = $id === null ? null : $this->app->seedCrossRepository()->find($id);

        return $seedCross ?? throw HttpException::notFound('There is no seed cross with that ID.');
    }
}
