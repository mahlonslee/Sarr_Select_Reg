<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Corrections;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Corrections\CorrectionSuggestion;
use SarrSelectReg\Stages\RequestStatus;

/**
 * Deciding a suggested correction (DECISIONS D162 (5a), (6a), (8)): the
 * creator and the Moderators, whoever acts first; a creator's decline that a
 * Moderator may overturn for 30 days; a Moderator's decline that is final;
 * closing as "not a correction".
 */
final class CorrectionDecisionTest extends CorrectionTestCase
{
    public function testTheCreatorAcceptsItAsAlreadyCorrected(): void
    {
        $made = $this->suggestName();
        $this->assertTrue($this->reader->canAccept($this->grower, $made, $this->plantRecord()));
        $this->assertFalse($this->reader->canAccept($this->thirdGrower, $made, $this->plantRecord()));
        $this->assertFalse($this->reader->canAccept($this->otherGrower, $made, $this->plantRecord()), 'Not the suggester.');
        $this->assertThrows(HttpException::class, fn () => $this->corrections->acceptAlreadyDone($this->otherGrower, $made->id));

        $accepted = $this->corrections->acceptAlreadyDone($this->grower, $made->id, '');
        $this->assertSame([RequestStatus::Approved, 'Accepted'], [$accepted->status, $accepted->statusLabel()]);
        $this->assertSame([$this->grower->id, null], [$accepted->decidedBy, $accepted->decisionNote]);
        $this->assertThrows(HttpException::class, fn () => $this->corrections->decline($this->moderator, $made->id, 'Too late.'));
        $this->assertSame(['create', 'accept'], $this->loggedActions());
    }

    public function testAModeratorDeclineIsFinalAndNeedsANote(): void
    {
        $made = $this->suggestName();
        $error = $this->assertThrows(ValidationException::class, fn () => $this->corrections->decline($this->moderator, $made->id, '  '));
        $this->assertSame(['note'], array_keys($error->errors()));
        $this->assertThrows(HttpException::class, fn () => $this->corrections->decline($this->thirdGrower, $made->id, 'No.'));

        $declined = $this->corrections->decline($this->moderator, $made->id, 'The record is right.');
        $this->assertSame([RequestStatus::Declined, $this->moderator->id, 'The record is right.'], [$declined->status, $declined->decidedBy, $declined->decisionNote]);
        foreach ([$this->grower, $this->admin] as $anyone) {
            $this->assertFalse($this->reader->canAccept($anyone, $declined, $this->plantRecord()));
            $this->assertThrows(HttpException::class, fn () => $this->corrections->acceptAlreadyDone($anyone, $made->id));
        }
    }

    public function testACreatorDeclineLeavesItOpenForModeratorsWhoMayStillAccept(): void
    {
        $made = $this->suggestName();
        $this->assertThrows(ValidationException::class, fn () => $this->corrections->declineAsCreator($this->grower, $made->id, ''));
        $this->assertThrows(HttpException::class, fn () => $this->corrections->declineAsCreator($this->thirdGrower, $made->id, 'No.'));
        $this->assertThrows(HttpException::class, fn () => $this->corrections->declineAsCreator($this->moderator, $made->id, 'No.'), 'A Moderator declines as one.');

        $declined = $this->corrections->declineAsCreator($this->grower, $made->id, 'I named it myself.');
        $this->assertTrue($declined->isOpen(), 'Still open for the Moderators.');
        $this->assertSame([$this->grower->id, 'Gus Grower', 'I named it myself.'], [$declined->creatorDeclinedBy, $declined->creatorDeclinedByName, $declined->creatorNote]);
        $this->assertTrue(str_contains($declined->statusLabel(), "Declined by the record's creator"));
        $this->assertSame(CorrectionSuggestion::windowEnd((string) $declined->creatorDeclinedAt), $declined->moderatorWindowEndsAt());

        // The creator has had their say.
        $this->assertFalse($this->reader->canAccept($this->grower, $declined, $this->plantRecord()));
        $this->assertThrows(HttpException::class, fn () => $this->corrections->declineAsCreator($this->grower, $made->id, 'Again.'));
        $this->assertThrows(HttpException::class, fn () => $this->corrections->acceptAlreadyDone($this->grower, $made->id));
        // It is still in the queue, and the suggester may still withdraw it.
        $this->assertSame(1, $this->reader->openCount());
        $this->assertTrue($this->reader->canWithdraw($this->otherGrower, $declined));

        $accepted = $this->corrections->acceptAlreadyDone($this->moderator, $made->id, 'The ICPS list has the longer name.');
        $this->assertSame([RequestStatus::Approved, $this->moderator->id], [$accepted->status, $accepted->decidedBy]);
        $this->assertSame($this->grower->id, $accepted->creatorDeclinedBy, "The creator's decline stays on record.");
        $this->assertSame(['create', 'creator_decline', 'accept'], $this->loggedActions());
    }

    public function testACreatorDeclineStandsAfterThirtyDays(): void
    {
        $made = $this->suggestName();
        $this->corrections->declineAsCreator($this->grower, $made->id, 'I named it myself.');
        $declinedAt = Clock::secondsAgo((CorrectionSuggestion::MODERATOR_WINDOW_DAYS + 1) * 86400);
        $this->db->updateById('correction_suggestions', $made->id, ['creator_declined_at' => $declinedAt]);

        $lapsed = $this->app()->correctionRepository()->find($made->id);
        $this->assertTrue($lapsed->hasLapsed(Clock::now()));
        $this->assertFalse($this->reader->canAccept($this->moderator, $lapsed, $this->plantRecord()));
        $this->assertFalse($this->reader->canWithdraw($this->otherGrower, $lapsed));
        $this->assertSame([0, []], [$this->reader->openCount(), $this->reader->queue(20, 0)], 'No longer offered.');
        $this->assertThrows(HttpException::class, fn () => $this->corrections->acceptAlreadyDone($this->moderator, $made->id));

        // The service writes it down at its next action that goes through (the refused one above was
        // undone with its transaction): declined by the creator, dated when it stood.
        $this->corrections->settleLapsedDeclines();
        $stood = $this->app()->correctionRepository()->find($made->id);
        $this->assertSame(
            [RequestStatus::Declined, $this->grower->id, 'I named it myself.', CorrectionSuggestion::windowEnd($declinedAt)],
            [$stood->status, $stood->decidedBy, $stood->decisionNote, $stood->decidedAt]
        );
        $this->assertSame(['create', 'creator_decline', 'decline'], $this->loggedActions());
        // So the suggester may suggest that field again.
        $this->assertTrue($this->suggestName()->isOpen());
    }

    public function testAModeratorWithinThirtyDaysOfACreatorDeclineMayStillDecline(): void
    {
        $made = $this->suggestName();
        $this->corrections->declineAsCreator($this->grower, $made->id, 'I named it myself.');
        $this->db->updateById('correction_suggestions', $made->id, [
            'creator_declined_at' => Clock::secondsAgo((CorrectionSuggestion::MODERATOR_WINDOW_DAYS - 1) * 86400),
        ]);

        $declined = $this->corrections->decline($this->moderator, $made->id, 'Agreed with the creator.');
        $this->assertSame([RequestStatus::Declined, $this->moderator->id], [$declined->status, $declined->decidedBy]);
    }

    public function testAModeratorClosesItAsNotACorrection(): void
    {
        $made = $this->suggestName('Buy my plants at example.com');
        $this->assertThrows(HttpException::class, fn () => $this->corrections->closeAsNotACorrection($this->grower, $made->id, 'Spam.'));
        $this->assertThrows(ValidationException::class, fn () => $this->corrections->closeAsNotACorrection($this->moderator, $made->id, ''));
        $this->assertThrows(ValidationException::class, fn () => $this->corrections->closeAsNotACorrection($this->moderator, $made->id, str_repeat('a', 501)));

        $closed = $this->corrections->closeAsNotACorrection($this->moderator, $made->id, 'Advertising.');
        $this->assertSame([RequestStatus::Closed, $this->moderator->id, 'Advertising.'], [$closed->status, $closed->decidedBy, $closed->decisionNote]);
        $this->assertSame(
            ['action' => 'close', 'user_id' => $this->moderator->id, 'note' => 'Advertising.'],
            $this->db->fetchOne("SELECT action, user_id, note FROM change_log WHERE entity_type = 'correction_suggestion' ORDER BY id DESC LIMIT 1")
        );
    }

    public function testAnAdminDecidesAsAModerator(): void
    {
        $made = $this->suggestName();
        $this->assertTrue($this->reader->canModerate($this->admin, $made));
        $this->assertSame(RequestStatus::Approved, $this->corrections->acceptAlreadyDone($this->admin, $made->id)->status);
    }
}
