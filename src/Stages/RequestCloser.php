<?php

declare(strict_types=1);

namespace SarrSelectReg\Stages;

use SarrSelectReg\Audit\ChangeLog;
use SarrSelectReg\Corrections\CorrectionCloser;
use SarrSelectReg\Corrections\CorrectionTarget;

/**
 * Closes open requests that can no longer be decided, with the site's note
 * saying why. The status is "closed", which is not a decline: the next
 * request for the plant need not answer it (D108).
 *
 * - The plant was moved by hand (DECISIONS D106): its request for a stage.
 *   A suggestion about its ICPS designation stays open; it does not depend
 *   on the stage.
 * - The plant record was removed or merged (D94): every open request.
 * - The ICPS designation was set or cleared (D100): every open request.
 * - The member who asked was blocked (D109): every open request they made.
 * - A Moderator was made a Grower again (D123): the suggestions about ICPS
 *   they made, since only a Moderator suggests (D100).
 *
 * It also lets a first approval lapse when whoever gave it is blocked or is
 * no longer a Moderator (D123). That request is not closed: it waits for a
 * first approval again.
 *
 * It also closes suggested corrections in two of these cases, through
 * Corrections\CorrectionCloser: a removed or merged plant's, and a blocked
 * member's (D162 (8)). Those are separate calls (correctionsOfPlant(),
 * correctionsBy()), since setting the ICPS designation closes requests only.
 *
 * The service that makes the change calls this inside its own transaction,
 * so the change and the closing are saved together. $actorId is the person
 * whose action closed the request; it is kept in decided_by.
 */
final class RequestCloser
{
    private const ENTITY = 'stage_request';

    // Notes that are shown with who did it ("Placed directly by <name>", D106).
    // The name is added when the note is shown (StageRequest::decisionNoteShown()),
    // so it follows the account and is gone when the account is closed (D186).
    public const PLACED_DIRECTLY = 'Placed directly';
    public const ICPS_SET = 'The ICPS designation was set';
    public const ICPS_CLEARED = 'The ICPS designation was cleared';

    public function __construct(
        private readonly StageRequestRepository $requests,
        private readonly ChangeLog $changeLog,
        private readonly CorrectionCloser $corrections
    ) {
    }

    /** Close every open request of the plant, whatever its kind. */
    public function forPlant(int $plantId, int $actorId, string $note): void
    {
        foreach ($this->requests->allOpenForPlant($plantId) as $open) {
            $this->close($open, $actorId, $note);
        }
    }

    /** Close the plant's open request for a stage, if it has one; a suggestion about ICPS is left open. */
    public function stageRequestOf(int $plantId, int $actorId, string $note): void
    {
        $open = $this->requests->openForPlant($plantId, RequestKind::Stage);
        if ($open !== null) {
            $this->close($open, $actorId, $note);
        }
    }

    /** Close every open request this member made. */
    public function forRequester(int $userId, int $actorId, string $note): void
    {
        foreach ($this->requests->openByRequester($userId) as $open) {
            $this->close($open, $actorId, $note);
        }
    }

    /** Close every open suggested correction to the plant: it was removed or merged (D94, D162 (8)). */
    public function correctionsOfPlant(int $plantId, int $actorId, string $note): void
    {
        $this->corrections->forRecord(CorrectionTarget::Plant, $plantId, $actorId, $note);
    }

    /** Close every open suggested correction this member made: they were blocked (D162 (8)). */
    public function correctionsBy(int $userId, int $actorId, string $note): void
    {
        $this->corrections->forSuggester($userId, $actorId, $note);
    }

    /**
     * Close every open suggestion about an ICPS designation this member made.
     * Their requests for a stage stay open: any member may ask for a stage.
     */
    public function suggestionsOf(int $userId, int $actorId, string $note): void
    {
        foreach ($this->requests->openByRequester($userId) as $open) {
            if ($open->isIcps()) {
                $this->close($open, $actorId, $note);
            }
        }
    }

    /**
     * Let lapse every first approval this person gave on a request that still
     * waits for its second. The request stays open with no approval, as after
     * "Take back my approval" (StageRequestService::takeBackApproval()).
     */
    public function firstApprovalsOf(int $userId, int $actorId, string $note): void
    {
        foreach ($this->requests->openFirstApprovedBy($userId) as $waiting) {
            $this->requests->clearFirstApproval($waiting->id);
            $this->changeLog->record($actorId, 'lapse_approval', self::ENTITY, $waiting->id, 'first_approved_by', (string) $userId, null, $note);
        }
    }

    private function close(StageRequest $request, int $actorId, string $note): void
    {
        $this->requests->close($request->id, RequestStatus::Closed, $actorId, $note);
        $this->changeLog->record(
            $actorId,
            'close',
            self::ENTITY,
            $request->id,
            'status',
            RequestStatus::Open->value,
            RequestStatus::Closed->value,
            $note
        );
    }
}
