<?php

declare(strict_types=1);

namespace SarrSelectReg\Corrections;

use SarrSelectReg\Core\Controller;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\Request;
use SarrSelectReg\Core\Response;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Users\User;

/**
 * The pages of suggested corrections (DECISIONS D161 point 14, D162;
 * docs/SUGGEST_CORRECTION_PLAN.md). Every page needs a sign-in and none is
 * indexed: a suggestion is seen only by the suggester, the record's creator,
 * Moderators and Admins (D162 (4a)).
 *
 *   /corrections/new?kind=&id=   the form: which field, what it should say, why (a member who cannot edit the record)
 *   /corrections/{id}            one suggestion: now / suggested / changed since, and what this person may do
 *   /corrections/{id}/withdraw   take it back (POST, the suggester, while open)
 *   /corrections/{id}/accept     "Already corrected": accept it without a change (POST, the creator or a Moderator)
 *   /corrections/{id}/decline    decline it with a note (POST; the creator's decline leaves 30 days to the Moderators, D162 (6a))
 *   /corrections/{id}/close      close it as "not a correction" (POST, a Moderator or Admin)
 *   /my/suggestions              the member's own suggestions and those about records they added
 *
 * "Make this change" on a suggestion's page links to the record's own edit
 * form with ?suggestion=<id>, handled there by the trait AppliesCorrections.
 * The review queue's section of open suggestions is drawn by
 * Stages\StageRequestController::queue(), which owns /reviews.
 *
 * The rules live in CorrectionService; what a page may show is asked of CorrectionReader.
 */
final class CorrectionController extends Controller
{
    /** The values of the form that makes a suggestion, as first shown. */
    private const EMPTY_FORM = ['field_key' => '', 'suggested_value' => '', 'reason' => ''];

    /** @param array<string, string> $params */
    public function newForm(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $record = $this->recordFrom($request->query('kind'), $request->query('id'));

        return $this->formPage($user, $record, ['field_key' => $request->query('field')] + self::EMPTY_FORM, []);
    }

    /** @param array<string, string> $params */
    public function create(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $record = $this->recordFrom($request->post('kind'), $request->post('id'));
        $input = [
            'field_key'       => $request->post('field_key'),
            'suggested_value' => $request->post('suggested_value'),
            'reason'          => $request->post('reason'),
        ];

        try {
            $made = $this->app->correctionService()->suggest(
                $user,
                $record->target,
                $record->id,
                $input['field_key'],
                $input['suggested_value'],
                $input['reason']
            );
        } catch (ValidationException $error) {
            return $this->formPage($user, $record, $input, $error->errors(), 422);
        }
        $this->flash()->success("Your suggestion about {$record->code()} is sent. The member who added it and the Moderators can see it.");

        return $this->redirect($made->path());
    }

    /** @param array<string, string> $params */
    public function show(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        // A creator's decline that has stood 30 days is written down first, so the page shows its true state.
        $this->app->correctionService()->settleLapsedDeclines();

        return $this->suggestionPage($user, $this->suggestionFrom($params, $user), '', ['note' => ''], []);
    }

    /** @param array<string, string> $params */
    public function withdraw(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $suggestion = $this->suggestionFrom($params, $user);
        $this->app->correctionService()->withdraw($user, $suggestion->id);
        $this->flash()->success('Your suggestion was withdrawn.');

        return $this->redirect($suggestion->path());
    }

    /**
     * "Already corrected": the record already says what was suggested, or
     * the creator or a Moderator changed it by hand.
     *
     * @param array<string, string> $params
     */
    public function accept(Request $request, array $params): Response
    {
        return $this->decide($request, $params, 'accept', static fn (CorrectionService $service, User $user, CorrectionSuggestion $s, string $note) =>
            $service->acceptAlreadyDone($user, $s->id, $note), 'The suggestion is marked accepted.');
    }

    /**
     * Decline with a note. A Moderator's or Admin's decline is final; the
     * creator's leaves the Moderators 30 days (D162 (6a)).
     *
     * @param array<string, string> $params
     */
    public function decline(Request $request, array $params): Response
    {
        $reader = $this->app->correctionReader();

        return $this->decide($request, $params, 'decline', static fn (CorrectionService $service, User $user, CorrectionSuggestion $s, string $note) =>
            $reader->canModerate($user, $s)
                ? $service->decline($user, $s->id, $note)
                : $service->declineAsCreator($user, $s->id, $note), 'The suggestion is declined.');
    }

    /**
     * Close as "not a correction" (spam, abuse), with a note; Moderators and Admins (D162 (8)).
     *
     * @param array<string, string> $params
     */
    public function close(Request $request, array $params): Response
    {
        return $this->decide($request, $params, 'close', static fn (CorrectionService $service, User $user, CorrectionSuggestion $s, string $note) =>
            $service->closeAsNotACorrection($user, $s->id, $note), 'The suggestion is closed as not a correction.');
    }

    /**
     * "My suggestions": what the member suggested and what became of it, and
     * the suggestions about records they added. Opening it starts the menu's
     * count again (D162 (7a)).
     *
     * @param array<string, string> $params
     */
    public function mine(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $service = $this->app->correctionService();
        $reader = $this->app->correctionReader();
        // A creator's decline that has stood 30 days is written down first, so each list shows its true state.
        $service->settleLapsedDeclines();
        $decidedSinceSeen = $reader->decidedSinceSeen($user);

        $page = $this->render('corrections/mine', [
            'mine'             => $reader->mine($user),
            'forMyRecords'     => $reader->forMyRecords($user),
            'openForMyRecords' => $reader->openForMyRecords($user),
            'decidedSinceSeen' => $decidedSinceSeen,
        ], 'My suggestions');
        $service->markSeen($user);

        return $page;
    }

    /**
     * One of the three decisions. A refused one (a note missing or too long)
     * shows the page again with the note kept and the error by its form.
     *
     * @param array<string, string>                                                          $params
     * @param string                                                                         $action  'accept', 'decline' or 'close': which form was sent
     * @param callable(CorrectionService, User, CorrectionSuggestion, string): CorrectionSuggestion $act
     */
    private function decide(Request $request, array $params, string $action, callable $act, string $done): Response
    {
        $user = $this->requireUser($request);
        $suggestion = $this->suggestionFrom($params, $user);
        $note = $request->post('note');

        try {
            $act($this->app->correctionService(), $user, $suggestion, $note);
        } catch (ValidationException $error) {
            return $this->suggestionPage($user, $suggestion, $action, ['note' => $note], $error->errors(), 422);
        }
        $this->flash()->success($done);

        return $this->redirect($suggestion->path());
    }

    /**
     * The form that makes a suggestion. When this member may not suggest
     * (they can edit the record, are blocked, or the plant was removed) the
     * page says why and shows no form.
     *
     * @param array{field_key: string, suggested_value: string, reason: string} $input
     * @param array<string, string>                                            $errors
     */
    private function formPage(User $user, CorrectionRecord $record, array $input, array $errors, int $status = 200): Response
    {
        $reader = $this->app->correctionReader();
        $why = match (true) {
            $reader->canSuggest($user, $record) => null,
            $user->isBlocked                    => 'A blocked account cannot suggest a correction.',
            $record->isRemoved                  => 'This plant was removed from the registry, so it takes no suggestions.',
            default                             => 'You can edit this record yourself, so there is nothing to suggest: change it on its Edit page.',
        };

        return $this->render('corrections/new', [
            'record'   => $record,
            'fields'   => $why === null ? $reader->fieldsOf($record) : [],
            'why'      => $why,
            'canEdit'  => $reader->canEditRecord($user, $record),
            'old'      => $input,
            'errors'   => $errors,
        ], "Suggest a correction: {$record->code()}", $why === null ? $status : 403);
    }

    /**
     * One suggestion's page, with the forms this person may use.
     *
     * @param string                $failed which form was refused ('accept', 'decline', 'close'), or ''
     * @param array{note: string}   $input  the note typed into it
     * @param array<string, string> $errors
     */
    private function suggestionPage(User $user, CorrectionSuggestion $suggestion, string $failed, array $input, array $errors, int $status = 200): Response
    {
        $reader = $this->app->correctionReader();
        $record = $reader->recordOf($suggestion) ?? throw HttpException::notFound('The record of that suggestion does not exist.');

        return $this->render('corrections/show', [
            'suggestion'   => $suggestion,
            'record'       => $record,
            // Null when the record no longer offers the field (a custom field retired or made private).
            'valueNow'     => $reader->valueNow($suggestion, $record),
            'changedSince' => $record->changedAfter($suggestion->createdAt),
            'canWithdraw'  => $reader->canWithdraw($user, $suggestion),
            'canAccept'    => $reader->canAccept($user, $suggestion, $record),
            'asModerator'  => $reader->canModerate($user, $suggestion),
            'failed'       => $failed,
            'old'          => $input,
            'errors'       => $errors,
        ], "Suggested correction {$suggestion->id}: {$record->code()}", $status);
    }

    /**
     * The record an address names, as ?kind=plant&id=17. An unknown kind or
     * a record that does not exist is "not found".
     */
    private function recordFrom(string $kind, string $id): CorrectionRecord
    {
        $target = CorrectionTarget::fromSlug($kind);

        return ($target !== null && ctype_digit($id) && strlen($id) < 10
            ? $this->app->correctionReader()->record($target, (int) $id)
            : null)
            ?? throw HttpException::notFound('There is no such record to suggest a correction to.');
    }

    /**
     * The suggestion an address names. One this person may not see is "not
     * found" too, so its address tells nobody that it exists (D162 (4a)).
     *
     * @param array<string, string> $params
     */
    private function suggestionFrom(array $params, User $user): CorrectionSuggestion
    {
        $id = $params['id'] ?? '';
        $reader = $this->app->correctionReader();
        $suggestion = ctype_digit($id) && strlen($id) < 10 ? $reader->find((int) $id) : null;
        $record = $suggestion === null ? null : $reader->recordOf($suggestion);
        if ($suggestion === null || $record === null || !$reader->canSee($user, $suggestion, $record)) {
            throw HttpException::notFound('There is no suggestion with that number.');
        }

        return $suggestion;
    }
}
