<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Import;

use SarrSelectReg\Import\LocaleCell;
use SarrSelectReg\Import\RowRefused;
use SarrSelectReg\Import\SheetMakeup;
use SarrSelectReg\Import\SourceCell;
use SarrSelectReg\Plants\HybridClass;
use SarrSelectReg\Plants\TraitState;
use SarrSelectReg\Tests\TestCase;

/**
 * The cells of the owner's sheet read into the site's terms
 * (IMPORT_PLAN.md sections 4 and 4a): the Locale column (LocaleCell), the
 * makeup and traits (SheetMakeup) and the source (SourceCell). Every kind of
 * cell the plan counts, and each cell it lists by row, has a case here.
 */
final class SheetCellsTest extends TestCase
{
    public function testAPlaceWrittenLocaleGoesToWildLocale(): void
    {
        $this->assertLocale('Walton Co, FL', null, 'Locale: Walton Co, FL');
        $this->assertLocale('Liberty Co, FL near Sumatra', null, 'Locale: Liberty Co, FL near Sumatra');
        $this->assertLocale('Outlaw Site', null, 'locale:Outlaw Site');
        // Spellings stay as typed (D163 (8)).
        $this->assertLocale('LIberty Co', null, 'Locale: LIberty Co');
    }

    public function testAWholeCellInQuotationMarksIsAPlace(): void
    {
        $this->assertLocale('Berkeley Co, SC', null, '“Berkeley Co, SC”');   // row 312
        $this->assertLocale('Columbus Co, NC', null, '"Columbus Co, NC"');
    }

    public function testWordsBeforeLocaleAreALineageNote(): void
    {
        $this->assertLocale('Covington Co., AL', '100% Psittacina', '100% Psittacina  Locale: Covington Co., AL');   // row 214
        $this->assertLocale('Washington Co, AL', 'Antho Free', 'Antho Free  Locale:  Washington Co, AL');             // row 33
    }

    public function testEverythingElseIsALineageNoteAsTyped(): void
    {
        foreach ([
            '50% Flava 50% Leucophylla',                     // makeup in words
            '50% Flava 50% Leucophylla SG 21-828',           // makeup with a code
            '100% het. for Lidless',                         // trait words
            'Claret MK F25 x Kimber Red Ruffles MK F195',    // lineage
            'Registered Cultivar',                           // a remark
            '50% Minor 50% Flava. Locale Specific F2',       // row 87: no "Locale:", so not a place
        ] as $cell) {
            $this->assertLocale(null, $cell, $cell);
        }
    }

    public function testNothingGoesAnywhereForAnEmptyCellAQuestionMarkOrABareLocale(): void
    {
        foreach (['', '?', 'Locale:'] as $cell) {
            $this->assertLocale(null, null, $cell);
            $this->assertFalse(LocaleCell::read($cell)->listed);
        }
    }

    public function testTheSevenListedCellsArePlacedAsTheOwnerApproved(): void
    {
        foreach ([
            'Locale: Bulloch Co GA clone from Fred P'  => ['Bulloch Co GA', 'clone from Fred P'],      // 92
            'Locale: George Co, MS MK A52a'            => ['George Co, MS', 'MK A52a'],                // 504
            "Bulloch, Co BV Damon's Clone"             => ['Bulloch Co', "BV Damon's Clone"],          // 20
            'Wild collected plant from N. Florida'     => ['N. Florida', 'Wild collected plant'],      // 112
            'Wilkerson Bog Plant'                      => ['Wilkerson Bog', 'Wilkerson Bog Plant'],    // 461
            'Unknown clone/locale, from MW originally' => [null, 'Unknown clone/locale, from MW originally'], // 248
            '100% Flava Locale?'                       => [null, '100% Flava Locale?'],                // 160
        ] as $cell => [$place, $lineage]) {
            $this->assertLocale($place, $lineage, $cell);
            $this->assertTrue(LocaleCell::read($cell)->listed, $cell);
        }
        // Typed with two spaces, still the listed cell.
        $this->assertTrue(LocaleCell::read('Wilkerson  Bog Plant')->listed);
        $this->assertFalse(LocaleCell::read('Locale: Walton Co, FL')->listed);
    }

    public function testTheClassComesFromPureSHOrCH(): void
    {
        $this->assertSame(HybridClass::PureSpecies, SheetMakeup::hybridClass(SheetRowMapperTest::row(['hybridClass' => 'Pure'])));
        $this->assertSame(HybridClass::SimpleHybrid, SheetMakeup::hybridClass(SheetRowMapperTest::row(['hybridClass' => 'SH'])));
        $this->assertSame(HybridClass::ComplexHybrid, SheetMakeup::hybridClass(SheetRowMapperTest::row(['hybridClass' => 'ch'])));
        $this->assertSame(null, SheetMakeup::hybridClass(SheetRowMapperTest::row(['hybridClass' => ''])));

        $error = $this->assertThrows(RowRefused::class, static fn () => SheetMakeup::hybridClass(SheetRowMapperTest::row(['hybridClass' => 'Hybrid'])));
        $this->assertSame('Row 7, Pure, Simple, or Complex Hybrid "Hybrid": not Pure, SH or CH.', $error->getMessage());
    }

    public function testSharesArePercentsByTheSpeciesKeyWithoutExcelsNoise(): void
    {
        $row = SheetRowMapperTest::row(['species' => [
            'Flava' => '0.87490000000000001', 'Purp.' => '0.12509999999999999', 'Psitt.' => '6.25E-2',
            'Alabamensis' => '0.5', 'Oreo' => '1', 'Leuco.' => '?', 'Minor' => '0',
        ]]);

        $this->assertSame(['flava' => 87.49, 'purpurea' => 12.51, 'psittacina' => 6.25, 'rubra_alabamensis' => 50.0, 'oreophila' => 100.0],
            SheetMakeup::shares($row), 'A "?" and a 0 give no share.');
        $this->assertSame(['Leuco.'], SheetMakeup::unknownShares($row));

        foreach (['0.5x', '1.5', '-0.25'] as $wrong) {
            $this->assertThrows(RowRefused::class, static fn () => SheetMakeup::shares(SheetRowMapperTest::row(['species' => ['Flava' => $wrong]])));
        }
    }

    public function testEachTraitNumberIsOneOfTheSitesStates(): void
    {
        $row = SheetRowMapperTest::row(['traits' => ['AF' => '2', 'Lidless' => '1', 'Veinless' => '0.66', 'Dwarf' => '0.50000000000000001']]);
        $this->assertSame(
            ['Anthocyanin-free' => TraitState::Shows, 'Lidless' => TraitState::Carrier, 'Veinless' => TraitState::Possible66, 'WDwarf (Waccamaw Dwarf)' => TraitState::Possible50],
            SheetMakeup::traits($row)
        );
        $this->assertSame(['WDwarf (Waccamaw Dwarf)' => TraitState::Possible25], SheetMakeup::traits(SheetRowMapperTest::row(['traits' => ['Dwarf' => '0.25']])));
        $this->assertSame(['Lidless' => TraitState::Unsure], SheetMakeup::traits(SheetRowMapperTest::row(['traits' => ['Lidless' => '?']])));

        foreach (['0.33', '0.75', 'yes'] as $other) {
            $error = $this->assertThrows(RowRefused::class, static fn () => SheetMakeup::traits(SheetRowMapperTest::row(['traits' => ['AF' => $other]])));
            $this->assertTrue(str_contains($error->getMessage(), 'Row 7, AF "' . $other . '": not one of'));
        }
    }

    /** A 0 is "Not present (0%)", the state import step 1 added. */
    public function testANoughtIsNotPresent(): void
    {
        $row = SheetRowMapperTest::row(['traits' => ['Dwarf' => '0']]);

        $this->assertSame(['WDwarf (Waccamaw Dwarf)' => TraitState::NotPresent], SheetMakeup::traits($row));
        $this->assertSame(TraitState::NotPresent->value, SheetMakeup::NOT_PRESENT);
    }

    public function testASourceIsKeptAsTyped(): void
    {
        $source = SourceCell::read(SheetRowMapperTest::row(['source' => 'Cooks EBAY']), '2025-02-13');

        $this->assertSame(['Cooks EBAY', null, [], false], [$source->source, $source->numberReceived, $source->laterReceipts, $source->listed]);
    }

    public function testTheTwoMultiplesRowsAreSplitAsTheOwnerSaid(): void
    {
        $row228 = SheetRowMapperTest::row(['rowNumber' => 228, 'name' => 'Flava Ornata "Lidless" MK F221', 'source' => 'Multiples', 'count' => '2']);
        $source = SourceCell::read($row228, '2024-07-03');
        $this->assertSame(['SPROUSE', 1, true], [$source->source, $source->numberReceived, $source->listed]);
        $this->assertSame(1, count($source->laterReceipts));
        $later = $source->laterReceipts[0];
        $this->assertSame(['Danny Powell', 1, '2024-07-03'], [$later->source, $later->numberReceived, $later->received]);

        $row229 = SheetRowMapperTest::row(['rowNumber' => 229, 'name' => "xMoorei 'Wilkerson's Red\"", 'source' => 'Multiples']);
        $source = SourceCell::read($row229, '2024-11-26');
        $this->assertSame(['Rob Co', null, [], true], [$source->source, $source->numberReceived, $source->laterReceipts, $source->listed]);
    }

    public function testAnyOtherMultiplesRowIsRefused(): void
    {
        // Another row, and row 228 of a later sheet with another plant on it.
        foreach ([['rowNumber' => 300], ['rowNumber' => 228, 'name' => 'Minor Okee Giant']] as $changes) {
            $row = SheetRowMapperTest::row($changes + ['source' => 'multiples']);
            $error = $this->assertThrows(RowRefused::class, static fn () => SourceCell::read($row, null));
            $this->assertTrue(str_contains($error->getMessage(), 'Source "multiples": say who each plant came from'));
        }
    }

    private function assertLocale(?string $place, ?string $lineage, string $cell): void
    {
        $read = LocaleCell::read($cell);
        $this->assertSame([$place, $lineage], [$read->wildLocale, $read->lineageNote], "The cell \"$cell\".");
    }
}
