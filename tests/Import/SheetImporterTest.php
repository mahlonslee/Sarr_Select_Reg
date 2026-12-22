<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Import;

use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Fields\RecordType;
use SarrSelectReg\Import\ImportedRecord;
use SarrSelectReg\Import\LocaleCell;
use SarrSelectReg\Import\PlannedPlant;
use SarrSelectReg\Import\PlannedRecord;
use SarrSelectReg\Import\SheetImporter;
use SarrSelectReg\Import\SheetRow;
use SarrSelectReg\Import\SheetRowMapper;
use SarrSelectReg\Import\SheetSource;
use SarrSelectReg\Plants\HybridClass;
use SarrSelectReg\Plants\TraitState;
use SarrSelectReg\Reports\ReportVisibility;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * Writing planned rows through the site's services (SheetImporter). The base
 * class gives the database, the members ($grower is the holder) and one
 * sample cross, seed cross and growout, which an import must leave alone.
 */
final class SheetImporterTest extends ControllerTestCase
{
    private SheetImporter $importer;

    public function setUp(): void
    {
        parent::setUp();
        $this->importer = SheetImporter::forApp($this->app());
        // The two custom fields the owner makes under Admin > Fields before a run (IMPORT_PLAN.md section 5).
        $this->makeField(RecordType::Plant, LocaleCell::WILD_LOCALE, 'short_text', ['section' => 'Origin']);
        $this->makeField(RecordType::Plant, LocaleCell::LINEAGE_NOTE, 'long_text', ['section' => 'Origin']);
    }

    public function testARowBecomesAPlantWithItsFieldsACollectionRecordAndAPublicNote(): void
    {
        $planned = self::plan(SheetRowMapperTest::row([
            'notes' => 'Clone from MW.', 'hybridClass' => 'SH', 'count' => '3', 'locale' => '100% Psittacina  Locale: Covington Co., AL',
            'species' => ['Flava' => '0.87490000000000001', 'Purp.' => '0.12509999999999999'], 'traits' => ['AF' => '2', 'Dwarf' => '0.25'],
        ]));

        $made = $this->made($planned);

        $this->assertSame('SARR-000001', $made->plantCode);
        $plant = $this->db->fetchOne('SELECT * FROM plants');
        $this->assertSame('Moorei A', $plant['name']);
        $this->assertSame('individual', $plant['stage'], 'Every imported plant starts as an Individual Plant Record.');
        $this->assertSame([null, null, null], [$plant['growout_id'], $plant['pod_parent'], $plant['pollen_parent']]);
        $this->assertSame($this->grower->id, (int) $plant['created_by']);
        $plantId = (int) $plant['id'];

        $makeup = $this->app()->plantMakeupService()->of($plantId);
        $this->assertSame(HybridClass::SimpleHybrid, $makeup->class);
        $shares = [];
        foreach ($makeup->shares as $share) {
            $shares[$share->species->key] = $share->percent;
        }
        $this->assertSame(['flava' => 87.49, 'purpurea' => 12.51], $shares);

        $this->assertSame([TraitState::Shows, TraitState::Possible25], array_values($this->app()->plantTraitService()->of($plantId)->states));

        $custom = array_values($this->app()->fieldValueService()->load(RecordType::Plant, $plantId));
        $this->assertSame(['Covington Co., AL', '100% Psittacina'], $custom);

        $copy = $this->app()->growerCopyRepository()->find($made->copyId);
        $this->assertSame($this->grower->id, $copy->userId);
        $this->assertSame(['Mike Wang', '2025-02-13', 'division', 3], [$copy->receivedFrom(), $copy->acquiredDate->toStored(), $copy->receivedAs, $copy->numberReceived]);
        $this->assertTrue($copy->showHolder, 'Holdings show their holder (D163 (2)).');
        $this->assertFalse($copy->showSource, 'The source shows only once the holder ticks it.');
        $this->assertTrue($copy->isGrowing());

        $report = $this->db->fetchOne('SELECT * FROM reports');
        $this->assertSame([$made->copyId, 'note', '2025-02-13'], [(int) $report['grower_copy_id'], $report['kind'], $report['report_date']]);
        $this->assertSame($planned->noteBody, $report['body']);
        $this->assertSame(ReportVisibility::Public, ReportVisibility::fromFlags((bool) $report['is_public'], (bool) $report['is_draft']), 'Every imported note starts public (D163 (3)).');

        // Made through the services, so the change log has each step, in the holder's name.
        foreach (['plant', 'grower_copy', 'report'] as $entity) {
            $this->assertTrue(
                (int) $this->db->fetchValue("SELECT COUNT(*) FROM change_log WHERE entity_type = ? AND action = 'create' AND user_id = ?", [$entity, $this->grower->id]) === 1,
                "The change log should have the new $entity."
            );
        }
    }

    public function testTheAlabamensisColumnBecomesRubraWithItsVariety(): void
    {
        $planned = self::plan(SheetRowMapperTest::row(['hybridClass' => 'SH', 'species' => ['Alabamensis' => '0.5', 'Rubra' => '0.25', 'Flava' => '0.25']]));

        $made = $this->made($planned);

        $plantId = (int) $this->db->fetchValue('SELECT plant_id FROM grower_copies WHERE id = ?', [$made->copyId]);
        $this->assertSame(
            'Two-species hybrid: Flava 25%, Rubra 25%, Rubra var. Alabamensis 50%',
            $this->app()->plantMakeupService()->of($plantId)->line()
        );
        $this->assertSame([], $this->importer->missingOnSite(), 'Nothing the mapping names is missing.');
    }

    public function testASeedRowIsReceivedAsSeedAndMakesNoCross(): void
    {
        $before = $this->recordCounts();

        $made = $this->made(self::plan(SheetRowMapperTest::row(['type' => 'Seed', 'count' => '25'])));

        $this->assertSame($before, $this->recordCounts());
        $this->assertSame(null, $this->db->fetchValue('SELECT growout_id FROM plants'));
        $copy = $this->app()->growerCopyRepository()->find($made->copyId);
        $this->assertSame(['seed', 25], [$copy->receivedAs, $copy->numberReceived]);
    }

    public function testAnUnsureRowWithNoDateAndNoFieldsStillImports(): void
    {
        $made = $this->made(self::plan(SheetRowMapperTest::row(['type' => 'Seed?', 'dateReceived' => 'Transit', 'count' => ''])));

        $copy = $this->app()->growerCopyRepository()->find($made->copyId);
        $this->assertSame([null, 'unsure', null], [$copy->acquiredDate, $copy->receivedAs, $copy->numberReceived]);
        $this->assertSame('2026-12-09', $this->db->fetchValue('SELECT report_date FROM reports'));
        $this->assertSame([], $this->app()->fieldValueService()->load(RecordType::Plant, (int) $this->db->fetchValue('SELECT id FROM plants')));
    }

    public function testACountOfNoughtIsAHoldingPassedOn(): void
    {
        $made = $this->made(self::plan(SheetRowMapperTest::row(['count' => '0', 'notes' => 'One being sent to Steve G.'])));

        $copy = $this->app()->growerCopyRepository()->find($made->copyId);
        $this->assertFalse($copy->isGrowing());
        $this->assertSame(['2025-02-13', 'Passed on', null], [$copy->endedDate->toStored(), $copy->endedNote, $copy->numberReceived]);
        $this->assertSame(1, (int) $this->db->fetchValue('SELECT is_public FROM reports'), 'Its note is public like the rest.');
    }

    public function testTheMultiplesRowGetsItsLaterReceipt(): void
    {
        $row = SheetRowMapperTest::row(['rowNumber' => 228, 'name' => 'Flava Ornata "Lidless" MK F221', 'source' => 'Multiples', 'count' => '2']);

        $made = $this->made(self::plan($row));

        $copy = $this->app()->growerCopyRepository()->find($made->copyId);
        $this->assertSame(['SPROUSE', 1], [$copy->receivedFrom(), $copy->numberReceived]);
        $receipts = $this->app()->laterReceiptRepository()->forCopy($made->copyId);
        $this->assertSame(1, count($receipts));
        $this->assertSame(['Danny Powell', 1, '2025-02-13', 'division', false],
            [$receipts[0]->fromName, $receipts[0]->numberReceived, $receipts[0]->receivedDate->toStored(), $receipts[0]->receivedAs, $receipts[0]->showSource]);
    }

    public function testTheImportRefusesWhileTheSiteLacksAField(): void
    {
        $this->assertSame([], $this->importer->missingOnSite(), 'With both fields, nothing is missing.');

        $this->db->run("UPDATE field_definitions SET is_active = 0 WHERE label = 'Lineage note'");
        $importer = SheetImporter::forApp($this->app());

        $this->assertSame(['Plants have no custom field "Lineage note" (make it under Admin > Fields, section Origin).'], $importer->missingOnSite());
        $error = $this->assertThrows(\RuntimeException::class, fn () => $importer->import($this->grower, PlannedPlant::single(self::plan(SheetRowMapperTest::row())), self::source()));
        $this->assertTrue(str_contains($error->getMessage(), 'The site is not ready for the import'));
        $this->assertSame(0, (int) $this->db->fetchValue('SELECT COUNT(*) FROM plants'));
    }

    public function testARowTheSiteRefusesLeavesNothingBehind(): void
    {
        // The source is longer than the site allows: the plant was made first, and must go again.
        $planned = self::plan(SheetRowMapperTest::row(['source' => str_repeat('A very long source name ', 6)]));

        $error = $this->assertThrows(ValidationException::class, fn () => $this->made($planned));

        $this->assertTrue(isset($error->errors()['from_name']));
        $this->assertSame(0, (int) $this->db->fetchValue('SELECT COUNT(*) FROM plants'));
        $this->assertSame(0, (int) $this->db->fetchValue('SELECT COUNT(*) FROM grower_copies'));
        $this->assertSame(0, (int) $this->db->fetchValue("SELECT COUNT(*) FROM change_log WHERE entity_type = 'plant'"));
        $this->assertSame(0, (int) $this->db->fetchValue('SELECT COUNT(*) FROM import_ledger'), 'Nor a ledger line.');
    }

    /** @return array<string, int> */
    private function recordCounts(): array
    {
        $counts = [];
        foreach (['directional_crosses', 'seed_crosses', 'growouts'] as $table) {
            $counts[$table] = (int) $this->db->fetchValue('SELECT COUNT(*) FROM ' . $table);
        }

        return $counts;
    }

    private static function plan(SheetRow $row): PlannedRecord
    {
        return new SheetRowMapper('2026-12-09')->plan($row);
    }

    /** Import one planned row as a plant of its own, for the holder. */
    private function made(PlannedRecord $planned): ImportedRecord
    {
        return $this->importer->import($this->grower, PlannedPlant::single($planned), self::source());
    }

    private static function source(): SheetSource
    {
        return new SheetSource(str_repeat('ab', 32), 'DB Sample.xlsx', 'Sarracenia');
    }
}
