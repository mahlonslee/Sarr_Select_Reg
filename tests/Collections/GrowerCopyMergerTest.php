<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Collections;

use SarrSelectReg\Collections\GrowerCopy;
use SarrSelectReg\Core\Clock;
use SarrSelectReg\Fields\RecordType;
use SarrSelectReg\Integrity\IntegrityCheck;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Reports\ReportKind;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;
use SarrSelectReg\Users\User;

/**
 * What a merge of two plants does with their collection records (DECISIONS
 * D211): nothing a holder recorded is hidden with the record merged away.
 *
 *   $away  SARR-1, added by $grower, merged into
 *   $kept  SARR-2, added by $grower
 */
final class GrowerCopyMergerTest extends ControllerTestCase
{
    private Plant $away;
    private Plant $kept;

    public function setUp(): void
    {
        parent::setUp();
        $plants = $this->app()->plantService();
        $this->away = $plants->createDirect($this->grower, ['no_cross' => true, 'name' => 'Big Red'], []);
        $this->kept = $plants->createDirect($this->grower, ['no_cross' => true, 'name' => 'Big Red'], []);
    }

    public function testAHolderOfTheMergedPlantHoldsTheKeptOneWithEverythingOnIt(): void
    {
        $copy = $this->hold($this->otherGrower, $this->away, ['acquired_date' => ['year' => '2024']]);
        $this->note($this->otherGrower, $copy, 'Pitchers early this year');
        $photo = $this->photo($copy, $this->otherGrower);

        $this->merge();

        $moved = $this->copyOf($this->otherGrower);
        $this->assertSame($copy->id, $moved->id, 'The same record, so its address still works.');
        $this->assertSame('2024', $moved->acquiredDate->toStored());
        $this->assertTrue(str_contains($this->send('GET', '/my/collection', $this->otherGrower)->body(), $this->kept->code()));
        $this->assertTrue(str_contains($this->send('GET', $this->kept->path())->body(), 'Pitchers early this year'));
        $this->assertSame([$photo], array_map(static fn ($p): int => $p->id, $this->app()->photoRepository()->forPlant($this->kept->id)));
        $this->assertSame(
            [['old_value' => $this->away->code(), 'new_value' => $this->kept->code(), 'note' => 'Same plant']],
            $this->db->fetchAll("SELECT old_value, new_value, note FROM change_log WHERE entity_type = 'grower_copy' AND action = 'merge'")
        );
        $this->assertSound();
    }

    public function testAHolderOfBothHasOneRecordWithEverythingFromBoth(): void
    {
        $copy = $this->hold($this->grower, $this->away, ['acquired_date' => ['year' => '2023'], 'from_name' => 'First Nursery', 'show_source' => '1']);
        $kept = $this->hold($this->grower, $this->kept, ['acquired_date' => ['year' => '2025'], 'from_name' => 'Second Nursery']);
        $this->app()->laterReceiptService()->add($this->grower, $copy->id, ['received_date' => ['year' => '2024'], 'from_name' => 'Third Nursery']);
        $clone = $this->app()->growerCopyCloneService()->add($this->grower, $copy->id, 'Bog bed');
        $this->note($this->grower, $copy, 'From the merged record');
        $this->note($this->grower, $kept, 'From the kept record');
        $this->photo($copy, $this->grower, ['clone_id' => $clone->id]);

        $this->merge();

        $one = $this->copyOf($this->grower);
        $this->assertSame($kept->id, $one->id);
        // The earliest receipt is the record's own; the others follow, each with its source and its "show" box.
        $this->assertSame(['2023', 'First Nursery', true], [$one->acquiredDate->toStored(), $one->fromName, $one->showSource]);
        $this->assertSame(
            [['2024', 'Third Nursery', false], ['2025', 'Second Nursery', false]],
            array_map(static fn ($r): array => [$r->receivedDate->toStored(), $r->fromName, $r->showSource], $this->app()->laterReceiptRepository()->forCopy($one->id))
        );
        $this->assertSame(['Bog bed'], array_map(static fn ($c): string => $c->label, $this->app()->growerCopyRepository()->clones($one->id)));
        $page = $this->send('GET', $one->path(), $this->grower)->body();
        $this->assertTrue(str_contains($page, 'From the merged record') && str_contains($page, 'From the kept record'));
        $this->assertSame(1, count($this->app()->photoRepository()->forPlant($this->kept->id)));
        $this->assertSame(1, $this->app()->growerCopyRepository()->countForUser($this->grower->id));
        // The emptied record stays with the merged plant; its address leads on to the kept one.
        $this->assertRedirect($this->send('GET', $copy->path(), $this->grower), $this->away->path());
        $this->assertSound();
    }

    public function testTheSameReceiptOnBothIsNotCountedTwiceAndAnEmptyOneIsNotAdded(): void
    {
        $same = ['acquired_date' => ['year' => '2024'], 'from_name' => 'Bog Nursery'];
        $this->hold($this->grower, $this->away, $same);
        $this->hold($this->grower, $this->kept, $same);
        $this->hold($this->otherGrower, $this->away, []);
        $this->hold($this->otherGrower, $this->kept, $same);

        $this->merge();

        $this->assertSame(0, (int) $this->db->fetchValue('SELECT COUNT(*) FROM copy_receipts'));
    }

    public function testThePlantIsStillHeldWhenEitherRecordSaysSo(): void
    {
        $this->hold($this->grower, $this->away, []);
        $kept = $this->hold($this->grower, $this->kept, []);
        $this->app()->growerCopyService()->end($this->grower, $kept->id, ['ended_date' => ['year' => '2025'], 'ended_note' => 'Died']);

        $this->merge();

        $this->assertTrue($this->copyOf($this->grower)->isGrowing());
        $this->assertSame('2025', $this->db->fetchValue("SELECT old_value FROM change_log WHERE entity_id = ? AND field = 'ended_date' AND note = 'records merged'", [$kept->id]));
    }

    public function testOfTwoEndedRecordsTheLaterEndCounts(): void
    {
        $copies = $this->app()->growerCopyService();
        foreach ([[$this->away, '2025', 'Given away'], [$this->kept, '2023', 'Died']] as [$plant, $year, $note]) {
            $copies->end($this->grower, $this->hold($this->grower, $plant, [])->id, ['ended_date' => ['year' => $year], 'ended_note' => $note]);
        }

        $this->merge();

        $one = $this->copyOf($this->grower);
        $this->assertSame(['2025', 'Given away'], [$one->endedDate->toStored(), $one->endedNote]);
    }

    public function testANameHiddenOnEitherRecordStaysHidden(): void
    {
        $this->hold($this->grower, $this->away, ['show_holder' => '']);
        $this->hold($this->grower, $this->kept, []);

        $this->merge();

        $this->assertFalse($this->copyOf($this->grower)->showHolder);
    }

    public function testEmptyCustomFieldsAreFilledAndOthersLeftAsTheyWere(): void
    {
        $this->makeField(RecordType::GrowerCopy, 'Soil', 'short_text');
        $this->makeField(RecordType::GrowerCopy, 'Place', 'short_text');
        [$species, $kinds] = $this->makeList('Kind', ['Flava', 'Rubra']);
        [$varieties, $ornata] = $this->makeList('Sort', ['Ornata'], $species, $kinds['Flava']);
        $kind = $this->makeField(RecordType::GrowerCopy, 'Kind', 'dropdown', ['option_list_id' => $species->id]);
        $this->makeField(RecordType::GrowerCopy, 'Sort', 'dropdown', ['option_list_id' => $varieties->id, 'depends_on_field_id' => $kind->id]);
        $this->hold($this->grower, $this->away, [], ['soil' => 'Peat', 'place' => 'Bog bed', 'kind' => (string) $kinds['Flava']->id, 'sort' => (string) $ornata['Ornata']->id]);
        $this->hold($this->grower, $this->kept, [], ['place' => 'Greenhouse', 'kind' => (string) $kinds['Rubra']->id]);

        $this->merge();

        // "Ornata" belongs to Flava, so it is not put beside the kept record's Rubra.
        $this->assertSame(
            ['soil' => 'Peat', 'place' => 'Greenhouse', 'kind' => $kinds['Rubra']->id],
            $this->app()->fieldValueService()->load(RecordType::GrowerCopy, $this->copyOf($this->grower)->id)
        );
    }

    public function testVotesOfInterestMoveOncePerMember(): void
    {
        $votes = $this->app()->plantVoteService();
        $votes->set($this->otherGrower, $this->away->id, true);
        $votes->set($this->otherGrower, $this->kept->id, true);
        $votes->set($this->moderator, $this->away->id, true);

        $this->merge();

        $this->assertSame(2, $votes->summary(null, $this->kept)['count']);
    }

    public function testAPhotoPinnedOnTheMergedPlantIsUnpinned(): void
    {
        $photo = $this->photo($this->hold($this->grower, $this->away, []), $this->grower);
        $this->app()->photoService()->pinMain($this->grower, $this->away->id, $photo, '');

        $this->merge();

        $this->assertSame(null, $this->app()->plantRepository()->find($this->away->id)->mainPhotoId);
        $this->assertSound();
    }

    private function merge(): void
    {
        $this->app()->plantRemovalService()->merge($this->moderator, $this->away->id, $this->kept->code(), 'Same plant');
    }

    /**
     * @param array<string, mixed> $details
     * @param array<string, mixed> $custom
     */
    private function hold(User $user, Plant $plant, array $details, array $custom = []): GrowerCopy
    {
        $copies = $this->app()->growerCopyService();
        $copy = $copies->add($user, $plant->id);
        $copies->update($user, $copy->id, $details + ['show_holder' => '1'], $custom);

        return $this->app()->growerCopyRepository()->find($copy->id);
    }

    private function note(User $user, GrowerCopy $copy, string $text): void
    {
        $this->app()->reportService()->addToCopy($user, $copy->id, ReportKind::Note, [
            'report_date' => ['year' => '2025'], 'body' => $text, 'visibility' => 'public',
        ], []);
    }

    /** @param array<string, mixed> $columns */
    private function photo(GrowerCopy $copy, User $by, array $columns = []): int
    {
        return $this->db->insert('photos', $columns + [
            'entity_type' => 'grower_copy', 'entity_id' => $copy->id, 'file_name' => bin2hex(random_bytes(8)),
            'width' => 800, 'height' => 600, 'uploaded_by' => $by->id, 'created_at' => Clock::now(),
        ]);
    }

    /** The member's record of the kept plant. */
    private function copyOf(User $user): GrowerCopy
    {
        return $this->app()->growerCopyRepository()->findFor($this->kept->id, $user->id);
    }

    private function assertSound(): void
    {
        // The check reads a database file, so it is given a copy of the test database.
        $file = sys_get_temp_dir() . '/sarrreg-merge-' . bin2hex(random_bytes(4)) . '.sqlite';
        try {
            $this->db->run('VACUUM INTO ?', [$file]);
            foreach (IntegrityCheck::open($file, self::photoFolder())->run() as $finding) {
                // The test photos are rows without files.
                if ($finding->title !== 'Photo rows have their files') {
                    $this->assertSame([], $finding->problems, $finding->title);
                }
            }
        } finally {
            @unlink($file);
        }
    }
}
