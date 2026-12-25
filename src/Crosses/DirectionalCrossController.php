<?php

declare(strict_types=1);

namespace SarrSelectReg\Crosses;

use SarrSelectReg\Audit\ModeratorReason;
use SarrSelectReg\Core\Controller;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\PageMeta;
use SarrSelectReg\Core\Pagination;
use SarrSelectReg\Core\RecordCode;
use SarrSelectReg\Core\RecordIdSearch;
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
use SarrSelectReg\Plants\RecordedGeneration;

/**
 * Directional Cross pages.
 *
 *   /crosses                        every cross (anyone can look); ?q= searches (see CrossSearch)
 *   /crosses/new                    record a cross (signed-in growers)
 *   /crosses/{code}                 one cross, e.g. /crosses/DC-000004
 *   /crosses/{code}/edit            change it (its creator, Moderators, Admins);
 *                                   with ?suggestion=<id>, make a suggested correction (AppliesCorrections)
 *   /crosses/{code}/reciprocal      link the B × A cross (POST only, Moderators, Admins)
 *   /crosses/{code}/reciprocal/remove  unlink it (POST only, Moderators, Admins)
 *   /crosses/{code}/parents         link a parent to its plant record (POST only, as for edit)
 *
 * The rules live in DirectionalCrossService, and for parent links in
 * Plants\ParentLinkService.
 */
final class DirectionalCrossController extends Controller
{
    use AppliesCorrections;

    private const TYPE = RecordType::DirectionalCross;

    /** How many Seed Crosses and plants the page of a cross lists at first, and adds with each "Show more" (D129). */
    private const SEED_CROSSES_SHOWN = 20;
    private const PLANTS_SHOWN = 50;

    /** @param array<string, string> $params */
    public function index(Request $request, array $params): Response
    {
        $search = $this->app->crossSearch();
        $query = trim($request->query('q'));
        $code = CrossSearch::codeIn($query);
        $missingCode = null;

        if ($code !== null) {
            // A record ID goes straight to the record, if it exists.
            $path = $search->recordPath($code);
            if ($path !== null) {
                return $this->redirect($path);
            }
            $missingCode = $code;
        }

        // The crosses that match, a page at a time; after digits or an ID that does not exist, those
        // whose ID contains the number, with the Seed Crosses and Growouts that match linked above (D171).
        // The order chosen by clicking the column headings (D178); newest first without one.
        $sort = CrossListOrder::from($request->query('sort'));
        $found = $search->crossesNamed($query, Pagination::pageFrom($request->query('page')), sort: $sort);

        return $this->render('crosses/directional-index', [
            'rows'        => $found['rows'],
            // The most voted photo that descends from each listed cross, for the first column.
            'thumbs'      => $this->app->photoReader()->topOfDirectionalCrosses(
                array_map(static fn (array $row): int => $row['cross']->id, $found['rows'])
            ),
            // Each parent's plant record's main photo, beside its name (D176).
            'parentThumbs' => $this->app->photoReader()->mainOfParents(array_combine(
                array_map(static fn (array $row): int => $row['cross']->id, $found['rows']),
                array_map(static fn (array $row): array => $row['cross']->parentPlantIds(), $found['rows'])
            )),
            'idMatches'   => $search->idMatchesOf($query),
            // Digits can name a plant too: the page offers the same search on /plants.
            'plantsToo'   => RecordIdSearch::from($query)?->covers(Plant::CODE_PREFIX) ?? false,
            'pagination'  => $found['pagination'],
            'query'       => $query,
            'sort'        => $sort,
            'missingCode' => $missingCode,
            'canAdd'      => $this->currentUser() !== null,
        ], 'Crosses', 200, PageMeta::open(
            'The Directional Crosses of Sarracenia on record, each with its Seed Crosses, its Growouts'
            . ' and the plants picked out of them. Search by parent name or record ID.'
        ));
    }

    /** @param array<string, string> $params */
    public function show(Request $request, array $params): Response
    {
        $cross = $this->crossFrom($params);
        if ($params['code'] !== $cross->code()) {
            // Typed as dc-4 or DC-0004: show the one standard address.
            return $this->redirect($cross->path());
        }

        $user = $this->currentUser();
        $canEdit = $this->app->directionalCrossService()->canEdit($user, $cross);
        $fieldValues = $this->app->fieldValueService();
        $values = $fieldValues->load(self::TYPE, $cross->id);

        // The long sections show their first rows, and more when asked in the address (?photos=2).
        $batches = static fn (string $section): int => ShowMore::batchesFrom($request->query($section));
        $seedCrosses = $this->app->seedCrossRepository();
        $plants = $this->app->plantRepository();
        $moreSeedCrosses = new ShowMore('seed_crosses', self::SEED_CROSSES_SHOWN, $batches('seed_crosses'), $seedCrosses->countForDirectionalCross($cross->id));
        $morePlants = new ShowMore('plants', self::PLANTS_SHOWN, $batches('plants'), $plants->countForDirectionalCross($cross->id));
        // A cross has no photos of its own: these are of its Growouts and their plants (D47).
        $photos = $this->app->photoSectionReader()->topOfDirectionalCross($user, $cross->id, $batches('photos'));
        $seedCrossRows = $seedCrosses->forDirectionalCross($cross->id, $moreSeedCrosses->limit());
        $plantRows = $plants->forDirectionalCross($cross->id, $morePlants->limit());

        return $this->render('crosses/directional-show', [
            'cross'       => $cross,
            // The "Suggest a correction" link and the open suggestions this viewer may see (D162).
            'correctionLink' => $this->app->correctionReader()->linkFor($user, CorrectionTarget::DirectionalCross, $cross->id),
            'reciprocal'  => $cross->reciprocalId === null ? null : $this->app->directionalCrossRepository()->find($cross->reciprocalId),
            'customRows'  => $fieldValues->displayRows(self::TYPE, $values, $canEdit),
            'seedCrosses' => $seedCrossRows,
            'moreSeedCrosses' => $moreSeedCrosses,
            // The photo that stands for each listed Seed Cross, read for the whole table at once (D173).
            'seedCrossThumbs' => $this->app->photoReader()->topOfSeedCrosses(array_map(static fn (SeedCross $seedCross): int => $seedCross->id, $seedCrossRows)),
            // The plant records that come from this cross through its Growouts (D47).
            'plants'      => $plantRows,
            // Each listed plant's main photo, read for the whole table at once (D182).
            'plantThumbs' => $this->app->photoReader()->mainOfPlants(array_map(static fn (Plant $plant): int => $plant->id, $plantRows)),
            'morePlants'  => $morePlants,
            'photos'      => $photos['items'],
            'morePhotos'  => $photos['more'],
            // What every "Show more" link on the page starts from: its address, with the other sections as they are.
            'moreLink'    => [
                'path'  => $cross->path(),
                'query' => ShowMore::query($moreSeedCrosses, $morePlants, $photos['more']),
            ],
            'canAdd'      => $user !== null,
            'canEdit'     => $canEdit,
            'canModerate' => $user !== null && $user->canModerate(),
            // A Moderator or Admin linking a parent of someone else's cross gives a reason (D61).
            'needsReason' => ModeratorReason::isNeeded($user, $cross->createdBy),
            // The parents with their plant records and thumbnails (a removed record is shown as removed, D35; D173).
            'parents'     => $this->app->crossParentReader()->of($user, $cross),
        ], $cross->code() . ' ' . $cross->title(), 200, PageMeta::open(
            "{$cross->code()}, the Directional Cross {$cross->title()}:"
            . ' its Seed Crosses, its Growouts and the plants picked out of them.'
        ));
    }

    /** @param array<string, string> $params */
    public function newForm(Request $request, array $params): Response
    {
        $this->requireUser($request);

        return $this->formPage(null, ['pod_parent' => '', 'pollen_parent' => '', 'is_self' => false] + RecordedGeneration::toFormInput(null), [], []);
    }

    /** @param array<string, string> $params */
    public function create(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $input = self::parentInput($request);
        $customRaw = self::customInput($request);

        try {
            $cross = $this->app->directionalCrossService()->create($user, $input, $customRaw);
        } catch (ValidationException $error) {
            return $this->formPage(null, $input, $customRaw, $error->errors());
        } catch (DuplicateCrossException $duplicate) {
            return $this->formPage(null, $input, $customRaw, [], [], $duplicate->existing);
        }

        $this->flash()->success("Recorded {$cross->code()}: {$cross->title()}.");

        return $this->redirect($cross->path());
    }

    /** @param array<string, string> $params */
    public function editForm(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $cross = $this->crossFrom($params);
        if (!$this->app->directionalCrossService()->canEdit($user, $cross)) {
            throw HttpException::forbidden('Only the person who added this cross, Moderators and Admins can edit it.')
                ->withBackLink($cross->path(), $cross->code());
        }
        $correction = $this->correctionFor($request, CorrectionTarget::DirectionalCross, $cross->id);

        $fieldValues = $this->app->fieldValueService();
        $current = $fieldValues->load(self::TYPE, $cross->id);

        return $this->formPage(
            $cross,
            // A self has no pollen parent: unticking the box brings back an empty one (D98).
            self::withSuggestedReason([
                'pod_parent'    => $cross->podParent,
                'pollen_parent' => $cross->isSelf ? '' : $cross->pollenParent,
                'is_self'       => $cross->isSelf,
            ] + RecordedGeneration::toFormInput($cross->generation), $correction),
            FieldValueService::toFormInput($fieldValues->formFields(self::TYPE), $current),
            [],
            $current,
            correction: $correction
        );
    }

    /** @param array<string, string> $params */
    public function update(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $cross = $this->crossFrom($params);
        $input = self::parentInput($request);
        $customRaw = self::customInput($request);
        $current = $this->app->fieldValueService()->load(self::TYPE, $cross->id);
        $correction = $this->correctionFor($request, CorrectionTarget::DirectionalCross, $cross->id);

        try {
            $changed = $this->app->directionalCrossService()->update($user, $cross->id, $input, $customRaw, $this->correctionToApply($correction));
        } catch (ValidationException $error) {
            return $this->formPage($cross, $input, $customRaw, $error->errors(), $current, correction: $correction);
        } catch (DuplicateCrossException $duplicate) {
            return $this->formPage($cross, $input, $customRaw, [], $current, $duplicate->existing, $correction);
        }

        $response = $this->afterSave($cross->code(), $cross->path(), $changed, $correction);
        $saved = $this->crossFrom($params);
        $checkGeneration = RecordedGeneration::noteAfterParentChange($cross->generation, $saved->generation, $cross->title(), $saved->title());
        if ($checkGeneration !== null) {
            $this->flash()->warning($checkGeneration);
        }

        return $response;
    }

    /** @param array<string, string> $params */
    public function linkReciprocal(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $cross = $this->crossFrom($params);

        try {
            $this->app->reciprocalLinkService()->linkReciprocal($user, $cross->id, $request->post('reciprocal_code'), $request->post('reason'));
            $this->flash()->success('Linked the reciprocal cross.');
        } catch (ValidationException $error) {
            $this->flash()->error(implode(' ', $error->errors()));
        }

        return $this->redirect($cross->path());
    }

    /** @param array<string, string> $params */
    public function unlinkReciprocal(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $cross = $this->crossFrom($params);
        try {
            $removed = $this->app->reciprocalLinkService()->unlinkReciprocal($user, $cross->id, $request->post('reason'));
            $this->flash()->success($removed ? 'Removed the reciprocal link.' : 'There was no reciprocal link to remove.');
        } catch (ValidationException $error) {
            $this->flash()->error(implode(' ', $error->errors()));
        }

        return $this->redirect($cross->path());
    }

    /**
     * Link one parent to its plant record, or remove the link (an empty box).
     *
     * @param array<string, string> $params
     */
    public function linkParent(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $cross = $this->crossFrom($params);

        try {
            $parent = $this->app->parentLinkService()->setCrossParent($user, $cross->id, $request->post('side'), $request->post('plant_code'), $request->post('reason'));
            $this->flash()->success($parent === null ? 'Saved: that parent has no plant record linked.' : "Linked the parent to {$parent->code()}.");
        } catch (ValidationException $error) {
            $this->flash()->error(implode(' ', $error->errors()));
        }

        return $this->redirect($cross->path());
    }

    // ---- Helpers ------------------------------------------------------------

    /**
     * The add/edit form.
     *
     * @param array<string, mixed>                              $old       built-in values to show: pod_parent, pollen_parent, is_self, generation, backcross_to
     * @param array<string, mixed>                              $custom    custom values in form shape
     * @param array<string, string>                             $errors
     * @param array<string, mixed>                              $current   the record's saved custom values (keeps retired choices on offer)
     * @param DirectionalCross|null                             $duplicate the cross that is already recorded, if that was the problem
     * @param CorrectionSuggestion|null                         $correction the suggested correction being made (partials/correction-banner)
     */
    private function formPage(
        ?DirectionalCross $cross,
        array $old,
        array $custom,
        array $errors,
        array $current = [],
        ?DirectionalCross $duplicate = null,
        ?CorrectionSuggestion $correction = null
    ): Response {
        $fieldValues = $this->app->fieldValueService();
        $fields = $fieldValues->formFields(self::TYPE);
        $hasProblem = $errors !== [] || $duplicate !== null;

        return $this->render('crosses/directional-form', [
            'cross'     => $cross,
            'old'       => $old,
            'fields'    => $fields,
            'options'   => $fieldValues->formOptions($fields, $current),
            'custom'    => $custom,
            'errors'    => $errors,
            'duplicate' => $duplicate,
            // A Moderator or Admin editing someone else's cross gives a reason (D61).
            'needsReason' => ModeratorReason::isNeeded($this->currentUser(), $cross?->createdBy),
            'correction'  => $correction,
            // What the linked parents and the reciprocal say about its generation (D230).
            'generationHints' => $cross === null ? [] : $this->app->generationHints()->forCross($cross),
        ], $cross === null ? 'Record a Directional Cross' : 'Edit ' . $cross->code(), $hasProblem ? 422 : 200);
    }

    /** @return array{pod_parent: string, pollen_parent: string, is_self: bool, generation: string, backcross_to: string, reason: string} */
    private static function parentInput(Request $request): array
    {
        $isSelf = $request->post('is_self') === '1';

        return [
            'pod_parent'    => $request->post('pod_parent'),
            // The pollen box is hidden while "Self-pollinated" is ticked; whatever it still holds is dropped (D98).
            'pollen_parent' => $isSelf ? '' : $request->post('pollen_parent'),
            'is_self'       => $isSelf,
            'generation'    => $request->post('generation'),
            'backcross_to'  => $request->post('backcross_to'),
            'reason'        => $request->post('reason'),
        ];
    }

    /** @return array<string, mixed> the submitted custom[...] values, unchecked */
    private static function customInput(Request $request): array
    {
        $raw = $request->postValue('custom');

        return is_array($raw) ? $raw : [];
    }

    /** @param array<string, string> $params */
    private function crossFrom(array $params): DirectionalCross
    {
        $id = RecordCode::parse(DirectionalCross::CODE_PREFIX, $params['code'] ?? '');
        $cross = $id === null ? null : $this->app->directionalCrossRepository()->find($id);

        return $cross ?? throw HttpException::notFound('There is no cross with that ID.');
    }
}
