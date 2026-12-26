<?php

declare(strict_types=1);

namespace SarrSelectReg\Stages;

use SarrSelectReg\Core\Controller;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\Pagination;
use SarrSelectReg\Core\Request;
use SarrSelectReg\Core\Response;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Corrections\CorrectionTarget;
use SarrSelectReg\Plants\CultivarNameRule;
use SarrSelectReg\Plants\Plant;

/**
 * Requests to move a plant up a stage (D82, D83, D90, D92, D93), and the
 * pages of a Moderator's suggestion about the ICPS designation, which is a
 * request of its own kind (D100; made at /plants/{code}/icps, Plants\IcpsController).
 *
 *   /plants/{code}/requests/new   ask for the plant's next stage: the evidence and a reason box (signed-in members)
 *   /requests/{id}                one request: who asked and why, the evidence, what became of it (everyone)
 *   /requests/{id}/withdraw       take an open request back (POST, the member who asked)
 *   /requests/{id}/decide         approve or decline with a note (POST, a Moderator or Admin who may decide it)
 *   /requests/{id}/take-back      take back the first of two approvals (POST, whoever gave it; D110)
 *   /reviews                      the review queue: open requests, oldest first (Moderators and Admins),
 *                                 and a second section of open suggested corrections (Corrections, D162 (6a))
 *   /my/requests                  the signed-in member's own requests and what became of them
 *
 * The rules live in StageRequestService and StageRules; what a page may show is asked of StageRequestReader.
 */
final class StageRequestController extends Controller
{
    /** Suggested corrections shown on one page of the review queue's second section (SUGGEST_CORRECTION_PLAN.md section 3). */
    private const CORRECTIONS_PER_PAGE = 20;

    /** @param array<string, string> $params */
    public function newForm(Request $request, array $params): Response
    {
        $this->requireUser($request);

        return $this->formPage($this->plantFrom($params), ['reason' => '', 'changed_since' => ''], []);
    }

    /** @param array<string, string> $params */
    public function create(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $plant = $this->plantFrom($params);
        $input = ['reason' => $request->post('reason'), 'changed_since' => $request->post('changed_since')];

        try {
            $made = $this->app->stageRequestService()->ask($user, $plant->id, $input['reason'], $input['changed_since']);
        } catch (ValidationException $error) {
            return $this->formPage($plant, $input, $error->errors(), 422);
        }
        $this->flash()->success("Your request for {$plant->code()} to become a {$made->to->label()} is open for review.");

        return $this->redirect($made->path());
    }

    /** @param array<string, string> $params */
    public function show(Request $request, array $params): Response
    {
        return $this->requestPage($this->requestFrom($params), ['decision' => '', 'note' => ''], []);
    }

    /**
     * Approve or decline. Nothing is decided by opening the request: the
     * reviewer chooses one of the two and writes a note.
     *
     * @param array<string, string> $params
     */
    public function decide(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $stageRequest = $this->requestFrom($params);
        $input = ['decision' => $request->post('decision'), 'note' => $request->post('note')];

        try {
            $decided = $this->app->stageRequestService()->decide($user, $stageRequest->id, $input['decision'], $input['note']);
        } catch (ValidationException $error) {
            return $this->requestPage($stageRequest, $input, $error->errors(), 422);
        }
        // Its stage may be higher than asked for: the plant of an ICPS cultivar is a Registered Cultivar (D247).
        $stage = ($this->app->plantRepository()->find($decided->plantId)->stage ?? $decided->to)->label();
        $this->flash()->success(match (true) {
            $decided->status === RequestStatus::Approved && $decided->isIcps() => "Request {$decided->id} is approved and the ICPS designation is changed.",
            $decided->status === RequestStatus::Approved => "Request {$decided->id} is approved. {$decided->plantCode()} is now: {$stage}.",
            // The first of two approvals (D86): nothing is decided yet.
            $decided->awaitsSecondApproval() => "Your approval of request {$decided->id} is recorded. "
                . 'It now needs another Moderator or an Admin to confirm it.',
            default => "Request {$decided->id} is declined.",
        });

        return $this->redirect($decided->path());
    }

    /**
     * Take back the first of two approvals, while the second is not given.
     *
     * @param array<string, string> $params
     */
    public function takeBack(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $stageRequest = $this->requestFrom($params);
        // With no first approval there is nothing to take back (the form sent twice), and nothing to announce.
        $hadApproval = $stageRequest->awaitsSecondApproval();

        try {
            $this->app->stageRequestService()->takeBackApproval($user, $stageRequest->id);
            if ($hadApproval) {
                $this->flash()->success('Your approval was taken back. The request is still open.');
            }
        } catch (ValidationException $error) {
            $this->flash()->error(implode(' ', $error->errors()));
        }

        return $this->redirect($stageRequest->path());
    }

    /** @param array<string, string> $params */
    public function queue(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $reader = $this->app->stageRequestReader();
        $found = $reader->queue($user, Pagination::pageFrom($request->query('page')));

        // Those this reviewer is kept out of (their own request, plant or first approval; D83, D86), by request id.
        $notMine = [];
        foreach ($found['rows'] as $row) {
            $notMine[$row->id] = $reader->whyNotDeciding($user, $row);
        }

        // The second section: suggested corrections waiting for a decision, oldest first, a page of their own (?cpage=).
        $corrections = $this->app->correctionReader();
        $correctionPages = new Pagination(Pagination::pageFrom($request->query('cpage')), self::CORRECTIONS_PER_PAGE, $corrections->openCount());

        return $this->render('stages/review-queue', [
            'requests'    => $found['rows'],
            'pagination'  => $found['pagination'],
            'notMine'     => array_filter($notMine),
            'corrections' => $corrections->queue($correctionPages->perPage, $correctionPages->offset()),
            'correctionPagination' => $correctionPages,
        ], 'Reviews');
    }

    /** @param array<string, string> $params */
    public function mine(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $found = $this->app->stageRequestReader()->madeBy($user, Pagination::pageFrom($request->query('page')));

        return $this->render('stages/my-requests', [
            'requests'   => $found['rows'],
            'pagination' => $found['pagination'],
        ], 'My requests');
    }

    /** @param array<string, string> $params */
    public function withdraw(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $stageRequest = $this->requestFrom($params);

        try {
            $this->app->stageRequestService()->withdraw($user, $stageRequest->id);
            $this->flash()->success('Your request was withdrawn.');
        } catch (ValidationException $error) {
            $this->flash()->error(implode(' ', $error->errors()));
        }

        return $this->redirect($stageRequest->path());
    }

    /**
     * One request's page, with the decision form for a reviewer who may
     * decide it.
     *
     * @param array{decision: string, note: string} $input  what the reviewer chose and typed, after a refused decision
     * @param array<string, string>                 $errors
     */
    private function requestPage(StageRequest $stageRequest, array $input, array $errors, int $status = 200): Response
    {
        $reader = $this->app->stageRequestReader();
        $user = $this->currentUser();
        $plant = $this->app->plantRepository()->find($stageRequest->plantId)
            ?? throw HttpException::notFound('The plant of that request does not exist.');

        return $this->render('stages/request-show', [
            'stageRequest' => $stageRequest,
            'plant'        => $plant,
            // While it is open the reviewer also needs today's numbers; the ones kept with it are from the day it was asked (D107).
            'evidenceNow'  => $stageRequest->isOpen() && !$plant->isRemoved() ? $this->app->evidenceService()->summary($plant) : null,
            // Other plants with one of its names, while the name still matters to the decision (D227).
            'sameNamed'    => $stageRequest->isOpen() && !$plant->isRemoved() ? $this->app->plantService()->sameNamed($plant) : [],
            'nameClashes'  => $stageRequest->isOpen() && !$plant->isRemoved() ? $this->app->plantOtherNameService()->clashesOf($plant) : [],
            // The record its clone name has already, and another label of the plant (D247, D248).
            'cultivarNote' => $stageRequest->isOpen() && !$plant->isRemoved() ? $this->app->cultivarReader()->aboutProposal($plant) : null,
            // The plant's other requests, so an earlier decision can be read beside this one (D108).
            'others'       => array_values(array_filter(
                $reader->forPlant($plant),
                static fn (StageRequest $other): bool => $other->id !== $stageRequest->id
            )),
            'canWithdraw'  => $reader->canWithdraw($user, $stageRequest),
            'canDecide'    => $reader->canDecide($user, $stageRequest),
            // False when this reviewer's approval would be the first of two (D86).
            'approvalSettles' => $user === null || $reader->approvalSettles($user, $stageRequest),
            'canTakeBack'  => $reader->canTakeBackApproval($user, $stageRequest),
            'whyNotDeciding' => $reader->whyNotDeciding($user, $stageRequest),
            'old'          => $input,
            'errors'       => $errors,
        ], "Request for {$plant->code()}: {$stageRequest->asksFor()}", $status);
    }

    /**
     * The page that asks for a stage. When nobody can ask for one right now
     * it says why and shows no form, with what the member can do about it:
     * a link to the open request, or, about the plant's name, its Edit page
     * for whoever may edit it and a suggested correction for anyone else.
     *
     * @param array{reason: string, changed_since: string} $input
     * @param array<string, string>                        $errors
     */
    private function formPage(Plant $plant, array $input, array $errors, int $status = 200): Response
    {
        $reader = $this->app->stageRequestReader();
        $user = $this->currentUser();
        $blockers = $reader->blockers($plant);
        $nameFix = null;
        $nameTaken = $reader->nameIsTaken($plant);
        if ($reader->nameProblem($plant) !== null) {
            $nameFix = $this->app->plantService()->canEdit($user, $plant)
                ? 'edit'
                : ($this->app->correctionReader()->linkFor($user, CorrectionTarget::Plant, $plant->id)['canSuggest'] ? 'suggest' : null);
            if ($nameFix !== 'edit' && !$nameTaken) {
                // The rule's own sentence sends the reader to the Edit page, which this member does not have.
                $blockers = [self::nameProblemForOthers($plant)];
            }
        }

        return $this->render('stages/request-form', [
            'plant'       => $plant,
            'target'      => $reader->target($plant),
            'blockers'    => $blockers,
            'openRequest' => $reader->open($plant),
            'nameFix'     => $nameFix,
            'nameTaken'   => $nameTaken,
            'cultivarNote' => $this->app->cultivarReader()->aboutProposal($plant),
            'declined'    => $reader->declineToAnswer($plant),
            'evidence'    => $this->app->evidenceService()->summary($plant),
            'old'         => $input,
            'errors'      => $errors,
        ], "Ask for a stage: {$plant->code()}", $status);
    }

    /**
     * The name blocker for a member who cannot edit the plant: what is
     * missing and who can change it, without the Edit page.
     */
    private static function nameProblemForOthers(Plant $plant): string
    {
        $from = CultivarNameRule::FROM->label();

        return "Before a stage can be asked for, {$plant->code()} needs a clone name that its name holds once: "
            . "from {$from} upward the site puts the clone name in quotation marks. "
            . 'Only the member who added the plant, a Moderator or an Admin can change its name.';
    }

    /** @param array<string, string> $params */
    private function requestFrom(array $params): StageRequest
    {
        $id = $params['id'] ?? '';

        return (ctype_digit($id) && strlen($id) < 10 ? $this->app->stageRequestReader()->find((int) $id) : null)
            ?? throw HttpException::notFound('There is no request with that number.');
    }
}
