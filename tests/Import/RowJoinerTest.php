<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Import;

use SarrSelectReg\Import\ImportOutcome;
use SarrSelectReg\Import\ImportReport;
use SarrSelectReg\Import\PlannedPlant;
use SarrSelectReg\Import\PlannedRecord;
use SarrSelectReg\Import\RowJoiner;
use SarrSelectReg\Import\SheetRowMapper;
use SarrSelectReg\Plants\TraitState;
use SarrSelectReg\Tests\TestCase;

/**
 * Which rows are one plant (RowJoiner, PlannedPlant): the owner's rule for
 * repeated names, IMPORT_PLAN.md section 3. Reads and writes no database.
 */
final class RowJoinerTest extends TestCase
{
    public function testRowsOfOneNameAreOnePlantAndTheEarliestMakesTheRecord(): void
    {
        $result = self::join([
            ['rowNumber' => 75, 'listNumber' => '74', 'name' => 'Flava Atropurpurea MK F174', 'source' => 'DC', 'dateReceived' => '2025-02-19',
                'locale' => '100% het. for Lidless', 'traits' => ['Lidless' => '1']],
            ['rowNumber' => 80, 'name' => 'Another plant'],
            ['rowNumber' => 290, 'listNumber' => '289', 'name' => 'flava atropurpurea  MK F174', 'source' => 'TerreAcrocs', 'dateReceived' => '2025-02-11',
                'locale' => 'MK F174 Marston Exotics 1999', 'traits' => ['Lidless' => '1']],
        ]);

        $this->assertSame([], $result['refused']);
        $this->assertSame([[290, 75], [80]], array_map(static fn (PlannedPlant $p): array => $p->rowNumbers(), $result['plants']),
            'Joined by the site\'s own name comparison; the earliest first; plants in sheet order.');
        $joined = $result['plants'][0];
        $this->assertSame('TerreAcrocs', $joined->first()->source);
        $this->assertSame([75], array_map(static fn (PlannedRecord $r): int => $r->row->rowNumber, $joined->later()));
        $this->assertSame('MK F174 Marston Exotics 1999; 100% het. for Lidless', $joined->lineageNote, 'No row\'s words are lost.');
        $this->assertSame(['Lidless' => TraitState::Carrier], $joined->traits);
        $this->assertSame(['Rows 290, 75 have one name and are one plant: row 290 (received first) makes the collection record; row 75 is a later receipt on it.'],
            $joined->remarks);
        $this->assertSame([], $result['plants'][1]->remarks);
    }

    public function testASeedRowIsNeverJoined(): void
    {
        $result = self::join([
            ['rowNumber' => 46, 'name' => 'xCatesbaei CYJ'],
            ['rowNumber' => 280, 'name' => 'xCatesbaei CYJ', 'type' => 'Seed'],
            ['rowNumber' => 15, 'name' => 'xExcellens AF', 'type' => 'Seed'],
            ['rowNumber' => 97, 'name' => 'xExcellens AF', 'type' => 'Seed'],
        ]);

        $this->assertSame([[15], [46], [97], [280]], array_map(static fn (PlannedPlant $p): array => $p->rowNumbers(), $result['plants']));
        $remarks = array_merge(...array_map(static fn (PlannedPlant $p): array => $p->remarks, $result['plants']));
        $this->assertTrue(str_contains($remarks[0], 'a seed row is never joined'));
        $this->assertTrue(str_contains($remarks[1], 'the other rows of this name are seed or unsure rows'));
    }

    public function testAnUnsureRowIsNotJoined(): void
    {
        $result = self::join([['rowNumber' => 10, 'name' => 'Rubra X'], ['rowNumber' => 11, 'name' => 'Rubra X', 'type' => '?']]);

        $this->assertSame(2, count($result['plants']));
        $this->assertTrue(str_contains($result['plants'][1]->remarks[0], 'its Type is unsure'));
    }

    public function testTheNamesTheOwnerDoubtsAreKeptApart(): void
    {
        $result = self::join([
            ['rowNumber' => 118, 'name' => 'Flava Atropurpurea (MK F27A × MK F195 KRR)'],
            ['rowNumber' => 289, 'name' => 'Flava Atropurpurea (MK F27A x MK F195 KRR)'],
            ['rowNumber' => 357, 'name' => 'xMoorei (Hot Lips x Adrian Slack)'],
            ['rowNumber' => 436, 'name' => 'XMOOREI (Hot Lips x Adrian Slack)'],
            ['rowNumber' => 481, 'name' => 'xMoorei (Hot Lips x Adrian Slack)', 'type' => 'Seed'],
        ]);

        $this->assertSame([[118], [289], [357], [436], [481]], array_map(static fn (PlannedPlant $p): array => $p->rowNumbers(), $result['plants']));
        $this->assertTrue(str_contains($result['plants'][0]->remarks[0], 'the owner doubts'));
        $this->assertTrue(str_contains($result['plants'][4]->remarks[0], 'the owner doubts'), 'Row 481 is seed as well; the doubt is named first.');
    }

    public function testRowsWhoseMakeupOrTraitsDisagreeAreRefusedWhole(): void
    {
        $classes = self::join([['rowNumber' => 7, 'hybridClass' => 'Pure'], ['rowNumber' => 8, 'hybridClass' => 'SH']]);
        $this->assertSame([], $classes['plants']);
        $this->assertSame([7, 8], $classes['refused'][0]->rowNumbers());
        $this->assertTrue(str_contains($classes['refused'][0]->getMessage(), 'Pure, Simple or Complex Hybrid'));

        $shares = self::join([['rowNumber' => 7, 'species' => ['Flava' => '1']], ['rowNumber' => 8, 'species' => ['Flava' => '0.5', 'Leuco.' => '0.5']]]);
        $this->assertTrue(str_contains($shares['refused'][0]->getMessage(), 'species shares differ'));

        $traits = self::join([['rowNumber' => 7, 'traits' => ['AF' => '2']], ['rowNumber' => 8, 'traits' => ['AF' => '1']]]);
        $this->assertTrue(str_contains($traits['refused'][0]->getMessage(), 'Anthocyanin-free differently'));
    }

    public function testWhatOnlyOneRowRecordsIsKept(): void
    {
        $result = self::join([
            ['rowNumber' => 112, 'dateReceived' => '2025-02-26', 'hybridClass' => 'SH', 'species' => ['Flava' => '0.5', 'Leuco.' => '0.5'],
                'locale' => 'Wild collected plant from N. Florida'],
            ['rowNumber' => 225, 'dateReceived' => '2025-03-25', 'traits' => ['Veinless' => '?'], 'locale' => 'Registered Cultivar'],
        ]);

        $plant = $result['plants'][0];
        $this->assertSame(['flava' => 50.0, 'leucophylla' => 50.0], $plant->shares);
        $this->assertSame(['Veinless' => TraitState::Unsure], $plant->traits);
        $this->assertSame(['N. Florida', 'Wild collected plant; Registered Cultivar'], [$plant->wildLocale, $plant->lineageNote]);
    }

    public function testACountOfNoughtAmongOthersIsAReceiptPassedOn(): void
    {
        $plant = self::join([
            ['rowNumber' => 124, 'dateReceived' => '2025-03-13', 'notes' => 'Large.'],
            ['rowNumber' => 134, 'dateReceived' => '2025-05-12', 'count' => '0', 'notes' => 'One being sent to Steve G.'],
        ])['plants'][0];

        $this->assertFalse($plant->isPassedOn(), 'Row 124 is still held, so the holding is not ended.');
        [$first, $later] = $plant->records;
        $this->assertSame('Large.', $plant->noteBodyOf($first));
        $this->assertSame("One being sent to Steve G.\n" . PlannedPlant::PASSED_ON_LINE, $plant->noteBodyOf($later));

        $allNought = self::join([['rowNumber' => 7, 'count' => '0'], ['rowNumber' => 8, 'count' => '0', 'notes' => 'Gone.']])['plants'][0];
        $this->assertTrue($allNought->isPassedOn());
        $this->assertSame('Gone.', $allNought->noteBodyOf($allNought->records[1]), 'The ended holding says it; the note does not repeat it.');
    }

    public function testNamesThatDifferOnlyByTheirQuotationMarksAreOnePlant(): void
    {
        $result = self::join([
            // The dates and sources are the sheet's own (the rehearsal of 2026-12-10).
            ['rowNumber' => 102, 'name' => 'xMoorei "Wilkerson\'s Red"', 'dateReceived' => '2024-12-19', 'source' => 'FTK'],
            ['rowNumber' => 133, 'name' => 'Flava Rubricorpora "Claret" MK F25C', 'dateReceived' => '2025-05-12', 'count' => '0'],
            ['rowNumber' => 199, 'name' => 'Flava Rubricorpora Claret MK F25C', 'dateReceived' => '2025-04-11'],
            ['rowNumber' => 207, 'name' => "Flava Rubricorpora 'Claret' MK F25C", 'dateReceived' => '2024-08-27'],
            ['rowNumber' => 229, 'name' => 'xMoorei \'Wilkerson\'s Red"', 'dateReceived' => '2024-11-26', 'source' => 'Rob Co'],
            ['rowNumber' => 230, 'name' => "xMoorei 'Wilkerson's Red' F2", 'dateReceived' => '2025-04-11'],
        ]);

        $this->assertSame([[229, 102], [207, 199, 133], [230]], array_map(static fn (PlannedPlant $p): array => $p->rowNumbers(), $result['plants']),
            'Stripping makes the two groups one name each (NAME_MARKS_PLAN.md section 6); an F2 stays a plant of its own.');
        [$wilkerson, $claret, $f2] = $result['plants'];
        $this->assertSame(["xMoorei Wilkerson's Red", 'Flava Rubricorpora Claret MK F25C', "xMoorei Wilkerson's Red F2"],
            [$wilkerson->name(), $claret->name(), $f2->name()]);
        $this->assertSame(['Rob Co', 'FTK'], [$wilkerson->first()->source, $wilkerson->later()[0]->source],
            'Row 229 (from Rob Co) was received first and makes the record; row 102 is a later receipt.');

        $this->assertFalse($claret->isPassedOn(), 'Rows 199 and 207 are still held, so the plant is not ended.');
        $this->assertSame(PlannedPlant::PASSED_ON_LINE, $claret->noteBodyOf($claret->records[2]),
            'Row 133 (count 0) is a later receipt whose note says it was passed on.');

        $outcomes = array_map(static fn (PlannedPlant $p): ImportOutcome => new ImportOutcome(ImportOutcome::PLANNED, $p->rowNumbers(), $p, ''), $result['plants']);
        $this->assertTrue(in_array('Names whose quotation marks were taken out (D166; the ledger keeps the sheet\'s text): 5 rows.',
            ImportReport::lines($outcomes), true));
    }

    /**
     * Map the rows (each a SheetRowMapperTest::row() change set) and join them.
     *
     * @param list<array<string, mixed>> $changes
     * @return array{plants: list<PlannedPlant>, refused: list<\SarrSelectReg\Import\RowRefused>}
     */
    private static function join(array $changes): array
    {
        $mapper = new SheetRowMapper('2026-12-10');

        return RowJoiner::join(array_map(static fn (array $change): PlannedRecord => $mapper->plan(SheetRowMapperTest::row($change)), $changes));
    }
}
