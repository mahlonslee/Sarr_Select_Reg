<?php

declare(strict_types=1);

namespace SarrSelectReg\Collections;

use SarrSelectReg\Audit\ModeratorReason;
use SarrSelectReg\Core\Controller;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\Pagination;
use SarrSelectReg\Core\Request;
use SarrSelectReg\Core\Response;
use SarrSelectReg\Core\ShowMore;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Fields\FieldValueService;
use SarrSelectReg\Fields\RecordType;
use SarrSelectReg\GrowerSheets\ImportAccess;

/**
 * Grower copy pages: who grows which plant.
 *
 *   /my/collection                          the signed-in member's copies, a page at a time
 *   /plants/{code}/copies/new               "I grow this plant" (POST only, signed-in members)
 *   /copies/{id}                            one copy (everyone; the holder's name only when they allow it)
 *   /copies/{id}/edit                       change it (its holder, Moderators, Admins)
 *   /copies/{id}/end                        record that it is no longer held (POST only, same people)
 *   /copies/{id}/reopen                     set it back to growing (POST only, same people)
 *   /copies/{id}/clones                     list a clone in it (POST only, same people)
 *   /copies/{id}/clones/{clone_id}/edit     change a clone's label (POST only, same people)
 *   /copies/{id}/clones/{clone_id}/end      record that a clone is gone (POST only, same people)
 *   /copies/{id}/clones/{clone_id}/reopen   set a clone back to growing (POST only, same people)
 *
 * Its later receipts have pages of their own: LaterReceiptController.
 *
 * A Moderator or Admin changing someone else's copy sends a "reason" with
 * every one of these forms (D61).
 *
 * The rules live in GrowerCopyService and GrowerCopyCloneService; what the
 * pages ask (who may change a copy, who reads a source) in GrowerCopyReader.
 */
final class CollectionController extends Controller
{
    private const TYPE = RecordType::GrowerCopy;

    /** @param array<string, string> $params */
    public function mine(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);

        $found = $this->app->growerCopyReader()->collectionOf($user, Pagination::pageFrom($request->query('page')));
        $copies = $found['rows'];

        return $this->render('collections/mine', [
            'copies'     => $copies,
            'canImport'  => ImportAccess::allows($user),
            'pagination' => $found['pagination'],
            // Each plant's main photo, for the first column.
            'thumbs' => $this->app->photoReader()->mainOfPlants(
                array_values(array_unique(array_map(static fn (GrowerCopy $copy): int => $copy->plantId, $copies)))
            ),
        ], 'My collection');
    }

    /**
     * "I grow this plant": adds the copy with one click, then opens its edit
     * page so the details can be filled in.
     *
     * @param array<string, string> $params code: the plant's ID
     */
    public function add(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $plant = $this->plantFrom($params);

        try {
            $copy = $this->app->growerCopyService()->add($user, $plant->id);
        } catch (ValidationException $error) {
            $this->flash()->warning(implode(' ', $error->errors()));
            $existing = $this->app->growerCopyRepository()->findFor($plant->id, $user->id);

            return $this->redirect($existing?->path() ?? $plant->path());
        }

        $this->flash()->success("Added {$plant->code()} to your collection. Add the details below if you like; all of them are optional.");

        return $this->redirect($copy->path() . '/edit');
    }

    /** @param array<string, string> $params */
    public function show(Request $request, array $params): Response
    {
        $copy = $this->copyFrom($params);
        if ($copy->plantRemoved) {
            // Hidden with its plant record (D27): that address explains, or forwards after a merge.
            return $this->redirect($copy->plantPath());
        }

        $user = $this->currentUser();
        $canManage = $this->app->growerCopyReader()->canManage($user, $copy);
        $fieldValues = $this->app->fieldValueService();
        $reports = $this->app->reportReader();
        $photos = $this->app->photoReader();

        // The two long sections show their first rows, and more when asked in the address (?photos=2), D149 choice 14.
        $latest = $reports->latestForCopy($user, $copy->id, ShowMore::batchesFrom($request->query('reports')));
        $own = $this->app->photoSectionReader()->topOfCopy($user, $copy->id, ShowMore::batchesFrom($request->query('photos')));

        return $this->render('collections/show', [
            // Its newest notes and grow reports, as far as this viewer may read them (D44), each with its photos.
            'reports'       => $photos->withReportPhotos($user, $latest['items']),
            'moreReports'   => $latest['more'],
            // The first photos of the copy itself; those of a note or grow report are shown with it.
            'photos'        => $own['items'],
            'morePhotos'    => $own['more'],
            // What both "Show more" links start from: the page's address, with the other section as it is.
            'moreLink'      => ['path' => $copy->path(), 'query' => ShowMore::query($latest['more'], $own['more'])],
            'photoAddPath'  => $photos->canAddTo($user, $copy) ? $copy->path() . '/photos/new' : null,
            'reportAddPath' => $reports->canWriteOnCopy($user, $copy) ? $copy->path() . '/reports/new' : null,
            'copy'       => $copy,
            'receivedAs' => $this->app->receivedAs(),
            'plant'      => $this->app->plantRepository()->find($copy->plantId),
            'clones'     => $this->app->growerCopyRepository()->clones($copy->id),
            // Its later receipts, each with its source as this viewer may read it (D159, question f).
            'receipts'   => array_map(
                fn (LaterReceipt $receipt): array => ['receipt' => $receipt, 'source' => $this->app->growerCopyReader()->sourceShownTo($user, $copy, $receipt)],
                $this->app->laterReceiptRepository()->forCopy($copy->id)
            ),
            'customRows' => $fieldValues->displayRows(self::TYPE, $fieldValues->load(self::TYPE, $copy->id), $canManage),
            'canManage'  => $canManage,
            // The note typed when a holding or clone was ended: signed-in members only (D161 point 7).
            'showEndedNotes' => $user !== null,
            // Anyone but the holder gives a reason with each change (D61).
            'needsReason' => $canManage && ModeratorReason::isNeeded($user, $copy->userId),
            // A holder who keeps their name off the plant's page is not named here either (D40).
            'showHolder' => $copy->showHolder || $canManage,
            // The source is read by others only when the holder shows it, and never a source who keeps their own name off this plant.
            'receivedFrom' => $this->app->growerCopyReader()->sourceShownTo($user, $copy),
        ], $copy->plantCode() . ' in a collection');
    }

    /** @param array<string, string> $params */
    public function editForm(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $copy = $this->copyFrom($params);
        $this->app->growerCopyService()->guardManageable($user, $copy);

        $fieldValues = $this->app->fieldValueService();
        $current = $fieldValues->load(self::TYPE, $copy->id);

        return $this->formPage(
            $copy,
            GrowerCopyDetails::toFormInput($copy),
            FieldValueService::toFormInput($fieldValues->formFields(self::TYPE), $current),
            [],
            $current
        );
    }

    /** @param array<string, string> $params */
    public function update(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $copy = $this->copyFrom($params);
        $date = $request->postValue('acquired_date');
        $custom = $request->postValue('custom');
        $input = [
            'acquired_date' => is_array($date) ? $date : [],
            'from_user_id'  => $request->post('from_user_id'),
            'from_name'     => $request->post('from_name'),
            'show_holder'   => $request->checked('show_holder'),
            'received_as'     => $request->post('received_as'),
            'number_received' => $request->post('number_received'),
            'show_source'     => $request->checked('show_source'),
            'reason'        => $request->post('reason'),
        ];
        $customRaw = is_array($custom) ? $custom : [];

        try {
            $changed = $this->app->growerCopyService()->update($user, $copy->id, $input, $customRaw);
        } catch (ValidationException $error) {
            return $this->formPage($copy, $input, $customRaw, $error->errors(), $this->app->fieldValueService()->load(self::TYPE, $copy->id));
        }

        $this->flash()->success($changed ? 'Saved.' : 'No changes to save.');

        return $this->redirect($copy->path());
    }

    /** @param array<string, string> $params */
    public function end(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $copy = $this->copyFrom($params);

        return $this->change($copy, "Recorded that {$copy->plantCode()} is no longer held. It stays on record.", function () use ($user, $copy, $request): void {
            $this->app->growerCopyService()->end($user, $copy->id, self::endedInput($request));
        });
    }

    /** @param array<string, string> $params */
    public function reopen(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $copy = $this->copyFrom($params);

        return $this->change($copy, "{$copy->plantCode()} is recorded as growing again.", function () use ($user, $copy, $request): void {
            $this->app->growerCopyService()->reopen($user, $copy->id, $request->post('reason'));
        });
    }

    /** @param array<string, string> $params */
    public function addClone(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $copy = $this->copyFrom($params);

        return $this->change($copy, 'Added the clone.', function () use ($user, $copy, $request): void {
            $this->app->growerCopyCloneService()->add($user, $copy->id, $request->post('label'), $request->post('reason'));
        });
    }

    /** @param array<string, string> $params */
    public function relabelClone(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $copy = $this->copyFrom($params);
        $cloneId = self::cloneIdFrom($params);

        return $this->change($copy, 'Saved the label.', function () use ($user, $copy, $cloneId, $request): void {
            $this->app->growerCopyCloneService()->relabel($user, $copy->id, $cloneId, $request->post('label'), $request->post('reason'));
        });
    }

    /** @param array<string, string> $params */
    public function endClone(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $copy = $this->copyFrom($params);
        $cloneId = self::cloneIdFrom($params);

        try {
            $copyEnded = $this->app->growerCopyCloneService()->end($user, $copy->id, $cloneId, self::endedInput($request));
            $this->flash()->success($copyEnded
                ? "Recorded that the clone is no longer held. It was the last one growing, so {$copy->plantCode()} is now recorded as no longer held."
                : 'Recorded that the clone is no longer held.');
        } catch (ValidationException $error) {
            $this->flash()->error(implode(' ', $error->errors()));
        }

        return $this->redirect($copy->path());
    }

    /** @param array<string, string> $params */
    public function reopenClone(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $copy = $this->copyFrom($params);
        $cloneId = self::cloneIdFrom($params);

        return $this->change($copy, 'The clone is recorded as growing again.', function () use ($user, $copy, $cloneId, $request): void {
            $this->app->growerCopyCloneService()->reopen($user, $copy->id, $cloneId, $request->post('reason'));
        });
    }

    // ---- Helpers --------------------------------------------------------

    /**
     * Run one of the small changes made from the copy's page, then go back
     * to that page with the outcome as a message. A problem (most often a
     * missing date) is shown the same way.
     *
     * @param callable(): void $work
     */
    private function change(GrowerCopy $copy, string $done, callable $work): Response
    {
        try {
            $work();
            $this->flash()->success($done);
        } catch (ValidationException $error) {
            $this->flash()->error(implode(' ', $error->errors()));
        }

        return $this->redirect($copy->path());
    }

    /**
     * The edit form.
     *
     * @param array<string, mixed>  $old     built-in values in form shape
     * @param array<string, mixed>  $custom  custom values in form shape
     * @param array<string, string> $errors
     * @param array<string, mixed>  $current the record's saved custom values (keeps retired choices on offer)
     */
    private function formPage(GrowerCopy $copy, array $old, array $custom, array $errors, array $current): Response
    {
        $fieldValues = $this->app->fieldValueService();
        $fields = $fieldValues->formFields(self::TYPE);

        return $this->render('collections/form', [
            'copy'     => $copy,
            'members'  => $this->app->growerCopyReader()->possibleSources($copy),
            // The "Received as" choices (an Admin list), with the record's own if since retired.
            'receivedAsChoices' => $this->app->receivedAs()->choices($copy->receivedAs),
            // Only the holder chooses whether their name is shown (D40).
            'isHolder' => $this->currentUser()?->id === $copy->userId,
            'needsReason' => ModeratorReason::isNeeded($this->currentUser(), $copy->userId),
            'old'      => $old,
            'fields'   => $fields,
            'options'  => $fieldValues->formOptions($fields, $current),
            'custom'   => $custom,
            'errors'   => $errors,
        ], 'Edit: ' . $copy->plantCode() . ' in a collection', $errors === [] ? 200 : 422);
    }

    /** @return array<string, mixed> the "no longer held" boxes as submitted, with a Moderator's reason */
    private static function endedInput(Request $request): array
    {
        $date = $request->postValue('ended_date');

        return [
            'ended_date' => is_array($date) ? $date : [],
            'ended_note' => $request->post('ended_note'),
            'reason'     => $request->post('reason'),
        ];
    }

    /** @param array<string, string> $params */
    private function copyFrom(array $params): GrowerCopy
    {
        $id = $params['id'] ?? '';
        $copy = ctype_digit($id) ? $this->app->growerCopyRepository()->find((int) $id) : null;

        return $copy ?? throw HttpException::notFound('There is no collection record at that address.');
    }

    /** @param array<string, string> $params */
    private static function cloneIdFrom(array $params): int
    {
        $id = $params['clone_id'] ?? '';
        if (!ctype_digit($id)) {
            throw HttpException::notFound('That clone is not listed in this collection record.');
        }

        return (int) $id;
    }
}
