<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Corrections;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Corrections\CorrectionService;
use SarrSelectReg\Corrections\CorrectionTarget;
use SarrSelectReg\Plants\PlantService;
use SarrSelectReg\Stages\RequestStatus;
use SarrSelectReg\Users\UserRepository;

/**
 * Making and withdrawing a suggested correction, its limits, and who sees it
 * (DECISIONS D162 (1a), (2a), (3a), (4a), (7a), (8), (9a)).
 */
final class CorrectionServiceTest extends CorrectionTestCase
{
    public function testAMemberSuggestsAndTheValueThenIsKept(): void
    {
        $made = $this->corrections->suggest(
            $this->otherGrower,
            CorrectionTarget::Plant,
            $this->plant->id,
            'name',
            "  Big Red Sunset  ",
            "  The label on the pot\r\nsays so.  "
        );

        $this->assertTrue($made->isOpen());
        $this->assertSame([CorrectionTarget::Plant, $this->plant->id], [$made->target, $made->recordId]);
        $this->assertSame(['name', 'Name', 'Big Red'], [$made->fieldKey, $made->fieldLabel, $made->valueThen]);
        $this->assertSame('Big Red Sunset', $made->suggestedValue);
        $this->assertSame("The label on the pot\nsays so.", $made->reason);
        $this->assertSame('Olive Other', $made->suggestedByName);
        // Suggesting changes nothing on the record.
        $this->assertSame('Big Red', $this->app()->plantRepository()->find($this->plant->id)->name);
        $this->assertSame(
            [['action' => 'create', 'field' => 'name', 'old_value' => 'Big Red', 'new_value' => 'Big Red Sunset', 'note' => 'SARR-000001']],
            $this->db->fetchAll("SELECT action, field, old_value, new_value, note FROM change_log WHERE entity_type = 'correction_suggestion'")
        );
    }

    public function testTheThreeCrossLevelsTakeSuggestionsToo(): void
    {
        $cases = [
            [CorrectionTarget::DirectionalCross, $this->cross->id, 'pod_parent', 'S. flava var. rubricorpora'],
            [CorrectionTarget::SeedCross, $this->seedCross->id, 'seed_count', 'About 200'],
            [CorrectionTarget::Growout, $this->growout->id, 'germinated', '12, not 10'],
        ];
        foreach ($cases as [$target, $id, $key, $value]) {
            $made = $this->corrections->suggest($this->otherGrower, $target, $id, $key, $value, 'Checked my own notes.');
            $this->assertSame([$target, $id, $key], [$made->target, $made->recordId, $made->fieldKey]);
        }
        $this->assertSame('S. flava', $this->corrections->suggest(
            $this->thirdGrower, CorrectionTarget::DirectionalCross, $this->cross->id, 'pod_parent', 'S. flava ssp. x', 'Checked the tag.'
        )->valueThen);
    }

    public function testWhoeverCanEditTheRecordIsRefusedAndSoIsABlockedMember(): void
    {
        // The creator and a Moderator can edit it themselves (D162 (1a)).
        foreach ([$this->grower, $this->moderator, $this->admin] as $editor) {
            $this->assertFalse($this->reader->canSuggest($editor, $this->plantRecord()));
            $this->assertThrows(HttpException::class, fn () => $this->suggestName('X', $editor));
        }
        $this->assertFalse($this->reader->canSuggest(null, $this->plantRecord()), 'A visitor cannot.');

        $users = new UserRepository($this->db);
        $users->update($this->thirdGrower->id, ['is_blocked' => 1, 'blocked_reason' => 'Spam']);
        $blocked = $users->findById($this->thirdGrower->id);
        $this->assertFalse($this->reader->canSuggest($blocked, $this->plantRecord()));
        $this->assertThrows(HttpException::class, fn () => $this->suggestName('X', $blocked));

        // A removed plant takes none (D94).
        $this->app()->plantRemovalService()->remove($this->moderator, $this->plant->id, 'Entered by mistake');
        $this->assertFalse($this->reader->canSuggest($this->otherGrower, $this->plantRecord()));
        $this->assertThrows(HttpException::class, fn () => $this->suggestName());
        $this->assertSame(0, (int) $this->db->fetchValue('SELECT COUNT(*) FROM correction_suggestions'));
    }

    public function testTheFieldTheValueAndTheReasonAreChecked(): void
    {
        $refused = function (string $key, string $value, string $reason): array {
            $error = $this->assertThrows(ValidationException::class, fn () => $this->corrections->suggest(
                $this->otherGrower, CorrectionTarget::Plant, $this->plant->id, $key, $value, $reason
            ));

            return array_keys($error->errors());
        };

        $this->assertSame(['field_key'], $refused('stage', 'Cultivar', 'It is a Cultivar by now.'));
        $this->assertSame(['suggested_value'], $refused('name', '   ', 'The label says otherwise.'));
        $this->assertSame(['suggested_value'], $refused('name', 'Big Red', 'The label says otherwise.'), 'The same as now.');
        $this->assertSame(['suggested_value'], $refused('name', str_repeat('a', PlantService::NAME_MAX + 1), 'Too long a name.'));
        $this->assertSame(['reason'], $refused('name', 'Big Red Sunset', 'Wrong.'), 'At least 10 characters.');
        $this->assertSame(['reason'], $refused('name', 'Big Red Sunset', str_repeat('a', CorrectionService::REASON_MAX + 1)));
        $this->assertSame(['suggested_value', 'reason'], $refused('other', '', ''));

        // "Something else" has no value now, and up to 500 characters.
        $other = $this->corrections->suggest($this->otherGrower, CorrectionTarget::Plant, $this->plant->id, 'other', 'This is a duplicate of SARR-000002.', 'Same plant, two records.');
        $this->assertSame(['Something else', ''], [$other->fieldLabel, $other->valueThen]);
    }

    public function testOneOpenSuggestionPerMemberRecordAndField(): void
    {
        $first = $this->suggestName();
        $error = $this->assertThrows(ValidationException::class, fn () => $this->suggestName('Big Red Dawn'));
        $this->assertTrue(str_contains($error->errors()['form'], "suggestion {$first->id}"), 'It names the first one.');

        // Another field, or another member, is a new suggestion.
        $this->corrections->suggest($this->otherGrower, CorrectionTarget::Plant, $this->plant->id, 'other', 'A duplicate.', 'Same plant twice.');
        $this->suggestName('Big Red Dawn', $this->thirdGrower);

        // Once withdrawn, the member may suggest again.
        $this->corrections->withdraw($this->otherGrower, $first->id);
        $this->assertTrue($this->suggestName('Big Red Dawn')->isOpen());
    }

    public function testAtMostTwentyOpenAndTenNewADay(): void
    {
        $this->addRows(CorrectionService::OPEN_MAX, 'open', '2026-01-01 00:00:00');
        $error = $this->assertThrows(ValidationException::class, fn () => $this->suggestName());
        $this->assertTrue(str_contains($error->errors()['form'], 'waiting for an answer'));

        $this->db->run("UPDATE correction_suggestions SET status = 'withdrawn', decided_by = suggested_by, decided_at = created_at");
        $this->assertTrue($this->suggestName()->isOpen(), 'Old suggestions that ended do not count.');

        // Ten made in the last 24 hours, whatever became of them.
        $this->addRows(CorrectionService::DAY_MAX - 1, 'withdrawn', Clock::now());
        $error = $this->assertThrows(ValidationException::class, fn () => $this->corrections->suggest(
            $this->otherGrower, CorrectionTarget::Plant, $this->plant->id, 'picked_date', '2024', 'From my records.'
        ));
        $this->assertTrue(str_contains($error->errors()['form'], '24 hours'));
    }

    public function testOnlyTheSuggesterWithdrawsAndTwiceChangesNothing(): void
    {
        $made = $this->suggestName();
        foreach ([$this->grower, $this->moderator, $this->thirdGrower] as $someoneElse) {
            $this->assertFalse($this->reader->canWithdraw($someoneElse, $made));
            $this->assertThrows(HttpException::class, fn () => $this->corrections->withdraw($someoneElse, $made->id));
        }

        $withdrawn = $this->corrections->withdraw($this->otherGrower, $made->id);
        $this->assertSame([RequestStatus::Withdrawn, $this->otherGrower->id], [$withdrawn->status, $withdrawn->decidedBy]);
        $this->corrections->withdraw($this->otherGrower, $made->id);
        $this->assertSame(['create', 'withdraw'], $this->loggedActions());
    }

    public function testOnlyTheSuggesterTheCreatorAndModeratorsSeeIt(): void
    {
        $mine = $this->suggestName();
        $theirs = $this->suggestName('Big Red Dawn', $this->thirdGrower);
        $record = $this->plantRecord();

        foreach ([$this->otherGrower, $this->grower, $this->moderator, $this->admin] as $allowed) {
            $this->assertTrue($this->reader->canSee($allowed, $mine, $record), $allowed->displayName);
        }
        $this->assertFalse($this->reader->canSee($this->thirdGrower, $mine, $record));
        $this->assertFalse($this->reader->canSee(null, $mine, $record));

        $ids = static fn (array $list): array => array_map(static fn ($s): int => $s->id, $list);
        $this->assertSame([$theirs->id, $mine->id], $ids($this->reader->forRecord($this->grower, $record)));
        $this->assertSame([$theirs->id, $mine->id], $ids($this->reader->forRecord($this->moderator, $record)));
        $this->assertSame([$mine->id], $ids($this->reader->forRecord($this->otherGrower, $record)), 'Only their own.');
        $this->assertSame([], $this->reader->forRecord(null, $record));
    }

    public function testTheListsAndCounts(): void
    {
        $first = $this->suggestName();
        $second = $this->corrections->suggest($this->thirdGrower, CorrectionTarget::Growout, $this->growout->id, 'seeds_sown', '25', 'I sowed them with Gus.');

        $ids = static fn (array $list): array => array_map(static fn ($s): int => $s->id, $list);
        $this->assertSame([$first->id, $second->id], $ids($this->reader->queue(20, 0)), 'Oldest first.');
        $this->assertSame(2, $this->reader->openCount());
        $this->assertSame([$second->id, $first->id], $ids($this->reader->forMyRecords($this->grower)), 'Both are about records Gus added.');
        $this->assertSame(2, $this->reader->openForMyRecords($this->grower));
        $this->assertSame([$first->id], $ids($this->reader->mine($this->otherGrower)));

        // The suggester's count: decided since they last looked (D162 (7a)).
        $this->assertSame(0, $this->reader->decidedSinceSeen($this->otherGrower));
        $this->corrections->decline($this->moderator, $first->id, 'The pot label is wrong, not the record.');
        $this->assertSame(1, $this->reader->decidedSinceSeen($this->otherGrower));
        $this->assertSame([1, 1], [$this->reader->openCount(), $this->reader->openForMyRecords($this->grower)]);
        $this->db->run("UPDATE correction_suggestions SET decided_at = '2026-01-01 00:00:00' WHERE decided_at IS NOT NULL");
        $this->corrections->markSeen($this->otherGrower);
        $this->assertSame(0, $this->reader->decidedSinceSeen($this->otherGrower));
    }

    /** Add suggestions by $otherGrower straight to the table, each about another "Something else" plant number. */
    private function addRows(int $count, string $status, string $at): void
    {
        $repository = $this->app()->correctionRepository();
        for ($i = 1; $i <= $count; $i++) {
            $id = $repository->add([
                'record_kind' => 'plant', 'record_id' => 1000 + $i, 'field_key' => 'other', 'field_label' => 'Something else',
                'value_then' => '', 'suggested_value' => 'Row ' . $i, 'reason' => 'Made for the test.',
            ], $this->otherGrower->id);
            $decided = $status === 'open' ? [] : ['decided_by' => $this->otherGrower->id, 'decided_at' => $at];
            $this->db->updateById('correction_suggestions', $id, ['status' => $status, 'created_at' => $at] + $decided);
        }
    }
}
