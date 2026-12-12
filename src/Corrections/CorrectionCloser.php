<?php

declare(strict_types=1);

namespace SarrSelectReg\Corrections;

use SarrSelectReg\Audit\ChangeLog;
use SarrSelectReg\Core\Clock;
use SarrSelectReg\Stages\RequestStatus;

/**
 * Closes open suggested corrections that can no longer be decided, with the
 * site's note saying why (DECISIONS D162 (8)):
 *
 * - the plant record was removed or merged (D94): every open suggestion about it;
 * - the member who suggested was blocked: every open suggestion they made.
 *
 * Called through Stages\RequestCloser, which closes stage requests in the same
 * cases, by the service that makes the change and inside its transaction, so
 * the change and the closing are saved together. $actorId is the person whose
 * action closed the suggestion; it is kept in decided_by.
 *
 * A creator's decline that has already stood for 30 days is left as it is:
 * CorrectionService writes it down as declined at its next action.
 */
final class CorrectionCloser
{
    private const ENTITY = 'correction_suggestion';

    public function __construct(
        private readonly CorrectionRepository $suggestions,
        private readonly ChangeLog $changeLog
    ) {
    }

    /** Close every open suggestion about the record. */
    public function forRecord(CorrectionTarget $target, int $recordId, int $actorId, string $note): void
    {
        foreach ($this->suggestions->openForRecord($target, $recordId) as $open) {
            $this->close($open, $actorId, $note);
        }
    }

    /** Close every open suggestion this member made. */
    public function forSuggester(int $userId, int $actorId, string $note): void
    {
        foreach ($this->suggestions->openBySuggester($userId) as $open) {
            $this->close($open, $actorId, $note);
        }
    }

    private function close(CorrectionSuggestion $suggestion, int $actorId, string $note): void
    {
        if ($suggestion->hasLapsed(Clock::now())) {
            return;
        }
        $this->suggestions->end($suggestion->id, RequestStatus::Closed, $actorId, $note);
        $this->changeLog->record(
            $actorId,
            'close',
            self::ENTITY,
            $suggestion->id,
            'status',
            RequestStatus::Open->value,
            RequestStatus::Closed->value,
            $note
        );
    }
}
