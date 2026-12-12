<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Import;

use SarrSelectReg\Fields\RecordType;
use SarrSelectReg\Import\ImportOutcome;
use SarrSelectReg\Import\ImportRun;
use SarrSelectReg\Import\LocaleCell;
use SarrSelectReg\Import\PlannedPlant;
use SarrSelectReg\Import\SheetImporter;
use SarrSelectReg\Import\SheetRow;
use SarrSelectReg\Import\SheetSource;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * A whole run of the import (ImportRun) into a test database: joined rows
 * written as one plant, and the import ledger (migration 0047) that makes a
 * second run, an edited note or an edited copy of the file add nothing,
 * while another sheet of the owner's does not collide.
 */
final class ImportLedgerTest extends ControllerTestCase
{
    private SheetImporter $importer;

    public function setUp(): void
    {
        parent::setUp();
        $this->importer = SheetImporter::forApp($this->app());
        $this->makeField(RecordType::Plant, LocaleCell::WILD_LOCALE, 'short_text', ['section' => 'Origin']);
        $this->makeField(RecordType::Plant, LocaleCell::LINEAGE_NOTE, 'long_text', ['section' => 'Origin']);
    }

    public function testJoinedRowsAreOnePlantWithALaterReceiptAndANoteEach(): void
    {
        $outcomes = $this->importRows(self::sheet(), self::rowsOfFlavaOrnata());

        $this->assertSame([ImportOutcome::IMPORTED], array_map(static fn (ImportOutcome $o): string => $o->status, $outcomes));
        $this->assertSame([1, 1], [$this->count('plants'), $this->count('grower_copies')]);
        $copy = $this->app()->growerCopyRepository()->find((int) $this->db->fetchValue('SELECT id FROM grower_copies'));
        $this->assertSame(['GC Italia', '2025-03-13', 1], [$copy->receivedFrom(), $copy->acquiredDate->toStored(), $copy->numberReceived]);
        $this->assertTrue($copy->isGrowing(), 'Row 124 is still held.');

        $receipts = $this->app()->laterReceiptRepository()->forCopy($copy->id);
        $this->assertSame(1, count($receipts));
        $this->assertSame(['GC Italia', null, '2025-05-12'], [$receipts[0]->fromName, $receipts[0]->numberReceived, $receipts[0]->receivedDate->toStored()]);

        $notes = $this->db->fetchAll('SELECT body, report_date, is_public FROM reports ORDER BY id');
        $this->assertSame([
            ['body' => 'Large.', 'report_date' => '2025-03-13', 'is_public' => 1],
            ['body' => "One being sent to Steve G.\n" . PlannedPlant::PASSED_ON_LINE, 'report_date' => '2025-05-12', 'is_public' => 1],
        ], $notes, 'Each row its own public note, dated its own date.');

        $ledger = $this->db->fetchAll('SELECT row_number, list_number, plant_id, grower_copy_id, copy_receipt_id, report_id, imported_by FROM import_ledger ORDER BY row_number');
        $reportIds = array_map('intval', $this->db->fetchColumn('SELECT id FROM reports ORDER BY id'));
        $plantId = (int) $this->db->fetchValue('SELECT id FROM plants');
        $this->assertSame([
            ['row_number' => 124, 'list_number' => '123', 'plant_id' => $plantId, 'grower_copy_id' => $copy->id, 'copy_receipt_id' => null, 'report_id' => $reportIds[0], 'imported_by' => $this->grower->id],
            ['row_number' => 134, 'list_number' => '133', 'plant_id' => $plantId, 'grower_copy_id' => $copy->id, 'copy_receipt_id' => $receipts[0]->id, 'report_id' => $reportIds[1], 'imported_by' => $this->grower->id],
        ], $ledger);
    }

    public function testASecondRunOfTheSameSheetAddsNothing(): void
    {
        $rows = [...self::rowsOfFlavaOrnata(), SheetRowMapperTest::row(['rowNumber' => 9, 'listNumber' => '8', 'name' => 'Rubra B'])];
        $this->importRows(self::sheet(), $rows);
        $before = $this->counts();

        $again = $this->importRows(self::sheet(), $rows);

        $this->assertSame([ImportOutcome::SKIPPED, ImportOutcome::SKIPPED], array_map(static fn (ImportOutcome $o): string => $o->status, $again));
        $this->assertTrue(str_contains($again[0]->detail, 'DB Sample.xlsx, sheet "Sarracenia", row 9, as SARR-'));
        $this->assertSame($before, $this->counts());
    }

    public function testANameComesInWithoutMarksWhileTheLedgerKeepsTheSheetsText(): void
    {
        $rows = [
            SheetRowMapperTest::row(['rowNumber' => 102, 'listNumber' => '101', 'name' => 'xMoorei "Wilkerson\'s Red"']),
            SheetRowMapperTest::row(['rowNumber' => 229, 'listNumber' => '228', 'name' => 'xMoorei \'Wilkerson\'s Red"',
                'source' => 'Rob Co', 'dateReceived' => '2025-04-10']),
        ];
        $this->importRows(self::sheet(), $rows);

        $this->assertSame([['name' => "xMoorei Wilkerson's Red", 'name_key' => "xmoorei wilkerson's red"]],
            $this->db->fetchAll('SELECT name, name_key FROM plants'), 'One plant, at Individual, with no marks.');
        $this->assertSame(['xMoorei "Wilkerson\'s Red"', 'xMoorei \'Wilkerson\'s Red"'],
            $this->db->fetchColumn('SELECT row_name FROM import_ledger ORDER BY row_number'));
        $this->assertSame([ImportOutcome::SKIPPED], array_map(static fn (ImportOutcome $o): string => $o->status, $this->importRows(self::sheet(), $rows)));
    }

    public function testAnEditedNoteDoesNotCauseASecondImport(): void
    {
        $rows = [SheetRowMapperTest::row(['notes' => 'Large.'])];
        $this->importRows(self::sheet(), $rows);
        $this->db->run("UPDATE reports SET body = 'Rewritten by the owner.'");

        $again = $this->importRows(self::sheet(), $rows);

        $this->assertSame(ImportOutcome::SKIPPED, $again[0]->status);
        $this->assertSame(1, $this->count('plants'));
    }

    public function testAnEditedCopyOfTheFileIsKnownByItsListNumbersAndNames(): void
    {
        $this->importRows(self::sheet(), [SheetRowMapperTest::row()]);

        // The owner tidied a source and saved: new bytes, a new fingerprint, the same row.
        $again = $this->importRows(self::sheet('cd'), [SheetRowMapperTest::row(['source' => 'Mike  Wang'])]);

        $this->assertSame(ImportOutcome::SKIPPED, $again[0]->status);
        $this->assertTrue(str_contains($again[0]->detail, 'row 7'));
        $this->assertSame(1, $this->count('plants'));
    }

    public function testAnotherSheetOfTheOwnersDoesNotCollide(): void
    {
        $this->importRows(self::sheet(), [SheetRowMapperTest::row()]);

        // The same row numbers, in another file and in another sheet of the same file, with their own list numbers and names.
        $otherFile = $this->importRows(self::sheet('cd'), [SheetRowMapperTest::row(['listNumber' => '600', 'name' => 'Leucophylla C'])]);
        $otherSheet = $this->importRows(new SheetSource(str_repeat('ab', 32), 'DB Sample.xlsx', 'Sarracenia 2'), [SheetRowMapperTest::row(['listNumber' => '', 'name' => 'Minor D'])]);

        $this->assertSame([ImportOutcome::IMPORTED, ImportOutcome::IMPORTED], [$otherFile[0]->status, $otherSheet[0]->status]);
        $this->assertSame(3, $this->count('plants'));
        $this->assertSame(['Sarracenia', 'Sarracenia', 'Sarracenia 2'], $this->db->fetchColumn('SELECT sheet_name FROM import_ledger ORDER BY id'));
    }

    public function testADryRunWritesNothing(): void
    {
        $outcomes = $this->importRows(self::sheet(), self::rowsOfFlavaOrnata(), dryRun: true);

        $this->assertSame(ImportOutcome::PLANNED, $outcomes[0]->status);
        $this->assertSame([0, 0, 0], [$this->count('plants'), $this->count('reports'), $this->count('import_ledger')]);
    }

    public function testARefusedRowIsReportedAndTheRestImport(): void
    {
        $plan = ImportRun::plan([SheetRowMapperTest::row(['traits' => ['AF' => '0.33']]), SheetRowMapperTest::row(['rowNumber' => 8, 'name' => 'Rubra B'])], '2026-12-10');

        $this->assertSame([7], $plan['refused'][0]->rowNumbers);
        $this->assertSame(ImportOutcome::REFUSED, $plan['refused'][0]->status);
        $this->assertSame(1, count($plan['plants']));
    }

    /**
     * Rows 124 and 134 of the owner's sheet, cut down: one name, the second a count of 0.
     *
     * @return list<SheetRow>
     */
    private static function rowsOfFlavaOrnata(): array
    {
        return [
            SheetRowMapperTest::row(['rowNumber' => 124, 'listNumber' => '123', 'name' => 'Flava Ornata RvL FL09', 'source' => 'GC Italia',
                'dateReceived' => '2025-03-13', 'notes' => 'Large.']),
            SheetRowMapperTest::row(['rowNumber' => 134, 'listNumber' => '133', 'name' => 'Flava Ornata RvL FL09', 'source' => 'GC Italia',
                'dateReceived' => '2025-05-12', 'count' => '0', 'notes' => 'One being sent to Steve G.']),
        ];
    }

    /** The owner's file, or (another two hex digits) an edited copy of it. */
    private static function sheet(string $digits = 'ab'): SheetSource
    {
        return new SheetSource(str_repeat($digits, 32), 'DB Sample.xlsx', 'Sarracenia');
    }

    /**
     * @param list<SheetRow> $rows
     * @return list<ImportOutcome>
     */
    private function importRows(SheetSource $source, array $rows, bool $dryRun = false): array
    {
        return ImportRun::import($this->importer, $this->grower, $source, ImportRun::plan($rows, '2026-12-10')['plants'], $dryRun);
    }

    private function count(string $table): int
    {
        return (int) $this->db->fetchValue('SELECT COUNT(*) FROM ' . $table);
    }

    /** @return array<string, int> */
    private function counts(): array
    {
        $counts = [];
        foreach (['plants', 'grower_copies', 'copy_receipts', 'reports', 'import_ledger', 'change_log'] as $table) {
            $counts[$table] = $this->count($table);
        }

        return $counts;
    }
}
