<?php

declare(strict_types=1);

namespace SarrSelectReg\Stages;

use SarrSelectReg\Audit\ChangeLog;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\Text;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Plants\CultivarNameRule;
use SarrSelectReg\Plants\IcpsService;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Plants\PlantRepository;
use SarrSelectReg\Plants\PlantStageService;
use SarrSelectReg\Users\User;

/**
 * Requests to move a plant up a stage: asking, withdrawing and deciding.
 *
 * - Any signed-in member who is not blocked may ask, for any plant, with a
 *   written reason (DECISIONS D82). Which stage can be asked for is
 *   StageRules::requestTarget() (D104).
 * - A plant has one open request at a time (D82).
 * - The plant must have a name, and no other plant at Cultivar or above may
 *   have the same name (Plants\CultivarNameRule, D105). Checked when asking
 *   and again when approving.
 * - After a decline, a new request must say what has changed since (D108).
 *   A later approval for the same stage clears that
 *   (StageRequestRepository::lastDeclined(), D122).
 * - The evidence summary is kept as it stood when asked (D107).
 * - The member who asked can withdraw the request while it is open (D92).
 * - One Moderator or Admin who neither asked nor added the plant approves or
 *   declines, with a required note (StageRules::canDecide(), D83). Opening a
 *   request never decides it: the reviewer chooses and writes the note.
 * - Approving moves the plant in the same transaction. The evidence summary
 *   is kept again as it stood at the decision (D107).
 * - A request for Registered Cultivar may need two approvals
 *   (StageRules::approvalSettles(), D86, D99). The first is kept on the
 *   request, which stays open; whoever gave it can take it back until the
 *   second is given (D110). A decline needs one reviewer only.
 *
 * A Moderator's suggestion about the ICPS designation (kind Icps) is made
 * by IcpsSuggestionService and withdrawn and decided here: an Admin approves
 * or declines it, and approving carries it out (Plants\IcpsService, D100).
 *
 * This class holds the four actions that change something: ask(), withdraw(),
 * decide() and takeBackApproval(). What a page may show (who may decide or
 * withdraw, what can be asked for, the queue and the other lists) is read
 * from StageRequestReader, which this class is given and asks too.
 *
 * A request that can no longer be decided is closed by RequestCloser.
 * Requests and what became of them are open to everyone (D90).
 */
final class StageRequestService
{
    private const ENTITY = 'stage_request';

    /** The longest reason, "what has changed" and decision note. */
    public const REASON_MAX = 2000;

    /** The two decisions, as the form sends them. */
    public const APPROVE = 'approve';
    public const DECLINE = 'decline';

    public function __construct(
        private readonly Database $db,
        private readonly PlantRepository $plants,
        private readonly StageRequestRepository $requests,
        private readonly EvidenceService $evidence,
        private readonly CultivarNameRule $nameRule,
        private readonly PlantStageService $stages,
        private readonly ChangeLog $changeLog,
        private readonly StageRequestReader $reader,
        private readonly IcpsService $icps
    ) {
    }

    /**
     * Ask for the plant's next stage. The plant and its requests are read
     * inside the transaction, so two members asking at the same moment
     * cannot both open a request.
     *
     * @param string $changedSince what has changed since the last decline; used only when there was one
     * @throws ValidationException|HttpException
     */
    public function ask(User $actor, int $plantId, string $reason, string $changedSince): StageRequest
    {
        if ($actor->isBlocked) {
            throw HttpException::forbidden('A blocked account cannot ask for a stage.');
        }
        $reason = Text::manyLines($reason);
        $changedSince = Text::manyLines($changedSince);

        $id = $this->db->transaction(function () use ($actor, $plantId, $reason, $changedSince): int {
            $plant = $this->plants->find($plantId) ?? throw HttpException::notFound('That plant does not exist.');
            $blockers = $this->reader->blockers($plant);
            if ($blockers !== []) {
                throw new ValidationException(['form' => implode(' ', $blockers)]);
            }
            $to = StageRules::requestTarget($plant);
            $afterDecline = $this->requests->lastDeclined($plant->id, $to) !== null;

            $errors = self::textErrors('reason', $reason, "Say why {$plant->code()} should be a {$to->label()}.");
            if ($afterDecline) {
                $errors += self::textErrors('changed_since', $changedSince, 'Say what has changed since the earlier request was declined.');
            }
            if ($errors !== []) {
                throw new ValidationException($errors);
            }

            $id = $this->requests->add(
                $plant->id,
                $plant->stage,
                $to,
                $reason,
                $afterDecline ? $changedSince : null,
                $this->evidence->summary($plant),
                $actor->id
            );
            $this->changeLog->record($actor->id, 'create', self::ENTITY, $id, 'to_stage', $plant->stage->value, $to->value, $plant->code());

            return $id;
        });

        return $this->existing($id);
    }

    /**
     * Take back an open request. Only the member who asked may. Sending the
     * form twice changes nothing the second time.
     *
     * @throws ValidationException|HttpException
     */
    public function withdraw(User $actor, int $requestId): StageRequest
    {
        $this->db->transaction(function () use ($actor, $requestId): void {
            $request = $this->existing($requestId);
            if ($request->requestedBy !== $actor->id) {
                throw HttpException::forbidden('Only the member who made a request can withdraw it.')
                    ->withBackLink($request->path(), 'the request');
            }
            if ($request->status === RequestStatus::Withdrawn) {
                return;
            }
            if (!$request->isOpen()) {
                throw new ValidationException(['form' => 'This request is no longer open, so it cannot be withdrawn.']);
            }

            $this->requests->close($request->id, RequestStatus::Withdrawn, $actor->id, null);
            $this->changeLog->record(
                $actor->id,
                'withdraw',
                self::ENTITY,
                $request->id,
                'status',
                RequestStatus::Open->value,
                RequestStatus::Withdrawn->value
            );
        });

        return $this->existing($requestId);
    }

    /**
     * Approve or decline an open request. The request and the plant are read
     * again inside the transaction, so two reviewers deciding at the same
     * moment cannot both succeed. Sending the form twice changes nothing the
     * second time.
     *
     * An approval that is the first of two (StageRules::approvalSettles())
     * is kept on the request and decides nothing yet: the request comes back
     * still open, with awaitsSecondApproval() true.
     *
     * @param string $decision self::APPROVE or self::DECLINE, as submitted
     * @throws ValidationException|HttpException
     */
    public function decide(User $actor, int $requestId, string $decision, string $note): StageRequest
    {
        if (!$actor->canModerate()) {
            throw HttpException::forbidden('Only Moderators and Admins decide requests.');
        }
        $status = match ($decision) {
            self::APPROVE => RequestStatus::Approved,
            self::DECLINE => RequestStatus::Declined,
            default       => null,
        };
        $note = Text::manyLines($note);
        $errors = self::textErrors('note', $note, 'Add a note saying why. It is shown to everyone with the decision.');
        if ($status === null) {
            $errors['decision'] = 'Choose whether to approve or decline the request.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $this->db->transaction(function () use ($actor, $requestId, $status, $decision, $note): void {
            $request = $this->existing($requestId);
            $plant = $this->plantToDecideFor($actor, $request, $status);
            if ($plant === null) {
                return;
            }

            if ($status === RequestStatus::Approved && !$this->reader->approvalSettles($actor, $request)) {
                // The first of two approvals: kept, and the plant stays where it is.
                $this->requests->approveFirst($request->id, $actor->id, $note);
                $this->changeLog->record($actor->id, 'approve_first', self::ENTITY, $request->id, 'first_approved_by', null, (string) $actor->id, $plant->code());

                return;
            }

            $this->requests->decide($request->id, $status, $actor->id, $note, $this->evidence->summary($plant));
            $this->changeLog->record($actor->id, $decision, self::ENTITY, $request->id, 'status', RequestStatus::Open->value, $status->value, $plant->code());
            if ($status === RequestStatus::Approved && $request->isIcps()) {
                $this->icps->applySuggestion($actor, $plant, $request);
            } elseif ($status === RequestStatus::Approved) {
                $this->stages->moveByRequest($actor, $plant, $request);
            }
        });

        return $this->existing($requestId);
    }

    /**
     * The checks decide() makes inside its transaction, in this order,
     * before anything is saved.
     *
     * @return Plant|null the plant the request is about; null when the same
     *                    decision was already given (the form sent twice),
     *                    so there is nothing left to do
     * @throws ValidationException|HttpException
     */
    private function plantToDecideFor(User $actor, StageRequest $request, RequestStatus $status): ?Plant
    {
        if ($request->status === $status && $request->decidedBy === $actor->id) {
            return null;
        }
        // The first approval sent twice.
        if ($status === RequestStatus::Approved && $request->isOpen() && $request->firstApprovedBy === $actor->id) {
            return null;
        }
        if (!$request->isOpen()) {
            throw new ValidationException(['form' => 'This request is no longer open, so it cannot be decided.']);
        }
        if (!StageRules::canDecide($actor, $request)) {
            throw HttpException::forbidden($this->reader->whyNotDeciding($actor, $request) ?? 'You cannot decide this request.')
                ->withBackLink($request->path(), 'the request');
        }

        $plant = $this->plants->find($request->plantId) ?? throw HttpException::notFound('That plant does not exist.');
        // RequestCloser closes the request when either happens; checked all the same, so a decision never moves the wrong plant.
        // A suggestion about the ICPS designation does not depend on the stage the plant had.
        if ($plant->isRemoved()) {
            throw new ValidationException(['form' => "{$plant->code()} has been removed, so this request cannot be decided."]);
        }
        if (!$request->isIcps() && $plant->stage !== $request->from) {
            throw new ValidationException(['form' => "{$plant->code()} is no longer a {$request->from->label()}, so this request cannot be decided."]);
        }
        // For a suggestion, IcpsService asks the name rule itself when it moves the plant.
        $nameProblem = $status === RequestStatus::Approved && !$request->isIcps() ? $this->nameRule->problemFor($plant, $request->to) : null;
        if ($nameProblem !== null) {
            throw new ValidationException(['form' => $nameProblem . ' The request cannot be approved until that is put right.']);
        }

        return $plant;
    }

    /**
     * Take back the first of two approvals, while the request still waits
     * for the second (D110). Only whoever gave it may. The request stays
     * open with no approval, as if it had just been made. Sending the form
     * twice changes nothing the second time.
     *
     * @throws ValidationException|HttpException
     */
    public function takeBackApproval(User $actor, int $requestId): StageRequest
    {
        $this->db->transaction(function () use ($actor, $requestId): void {
            $request = $this->existing($requestId);
            if (!$request->isOpen()) {
                throw new ValidationException(['form' => 'This request is no longer open, so the approval cannot be taken back.']);
            }
            if ($request->firstApprovedBy === null) {
                return;
            }
            if (!StageRules::canTakeBack($actor, $request)) {
                throw HttpException::forbidden('Only the person who gave the first approval can take it back.')
                    ->withBackLink($request->path(), 'the request');
            }

            $this->requests->clearFirstApproval($request->id);
            $this->changeLog->record($actor->id, 'take_back_approval', self::ENTITY, $request->id, 'first_approved_by', (string) $actor->id, null, $request->plantCode());
        });

        return $this->existing($requestId);
    }

    private function existing(int $id): StageRequest
    {
        return $this->requests->find($id) ?? throw HttpException::notFound('That request does not exist.');
    }

    /** @return array<string, string> the problem with a required text, under its field name; empty when fine */
    private static function textErrors(string $field, string $text, string $whenEmpty): array
    {
        if ($text === '') {
            return [$field => $whenEmpty];
        }
        if (mb_strlen($text) > self::REASON_MAX) {
            return [$field => 'This can be at most ' . self::REASON_MAX . ' characters.'];
        }

        return [];
    }
}
