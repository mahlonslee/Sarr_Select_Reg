<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Import;

use SarrSelectReg\Import\PlannedRecord;
use SarrSelectReg\Import\PlanTally;
use SarrSelectReg\Import\RowKind;
use SarrSelectReg\Import\RowPicker;
use SarrSelectReg\Import\RowRefused;
use SarrSelectReg\Import\SarraceniaSheet;
use SarrSelectReg\Import\SheetRow;
use SarrSelectReg\Import\SheetRowMapper;
use SarrSelectReg\Plants\HybridClass;
use SarrSelectReg\Plants\TraitState;
use SarrSelectReg\Tests\TestCase;

/**
 * From the cells of the owner's sheet to what each row becomes: the columns
 * (SarraceniaSheet), the random pick (RowPicker) and the mapping with every
 * kind of row and every oddity the sheet has (SheetRowMapper).
 */
final class SheetRowMapperTest extends TestCase
{
    private const TODAY = '2026-12-09';

    /** The heading row of the sheet, as the owner's workbook has it. */
    private const HEADINGS = [
        'B' => 'Name', 'C' => 'Pure, Simple, or Complex Hybrid', 'D' => 'Locale or Genetics', 'E' => 'Type',
        'F' => 'Source', 'G' => 'Date Received', 'H' => '#', 'I' => 'Notes:', 'J' => 'Alata', 'K' => 'Flava',
        'L' => 'Leuco.', 'M' => 'Minor', 'N' => 'Psitt.', 'O' => 'Purp.', 'P' => 'Rubra', 'Q' => 'Alabamensis',
        'R' => 'Oreo', 'S' => 'AF', 'T' => 'Lidless', 'U' => 'Veinless', 'V' => 'Dwarf',
    ];

    public function testTheSheetIsReadByItsColumnsAndRowsWithoutANameAreLeftOut(): void
    {
        $rows = SarraceniaSheet::rows([
            1 => self::HEADINGS,
            2 => ['A' => '1', 'B' => ' Flava Ornata \'Dipped Lip\' ', 'C' => 'Pure', 'D' => 'Locale: Bulloch Co, GA', 'E' => 'Division',
                'F' => 'Mike Wang', 'G' => '2025-02-13', 'H' => '2', 'I' => 'Large.', 'K' => '1', 'S' => '2'],
            3 => ['A' => '2'],   // the running number goes on below the last plant
        ]);

        $this->assertSame(1, count($rows));
        $row = $rows[0];
        $this->assertSame(2, $row->rowNumber);
        $this->assertSame('1', $row->listNumber);
        $this->assertSame("Flava Ornata 'Dipped Lip'", $row->name, 'Spaces at the ends are taken off.');
        $this->assertSame(['Pure', 'Locale: Bulloch Co, GA', 'Division', 'Mike Wang', '2025-02-13', '2', 'Large.'],
            [$row->hybridClass, $row->locale, $row->type, $row->source, $row->dateReceived, $row->count, $row->notes]);
        $this->assertSame(['Flava' => '1'], $row->species);
        $this->assertSame(['AF' => '2'], $row->traits);
    }

    public function testASheetWithOtherColumnsIsRefused(): void
    {
        $moved = self::HEADINGS;
        $moved['F'] = 'Date Received';
        $error = $this->assertThrows(\RuntimeException::class, static fn () => SarraceniaSheet::rows([1 => $moved]));
        $this->assertTrue(str_contains($error->getMessage(), 'column F should be headed "Source"'));

        $added = self::HEADINGS + ['W' => 'Price'];
        $error = $this->assertThrows(\RuntimeException::class, static fn () => SarraceniaSheet::rows([1 => $added]));
        $this->assertTrue(str_contains($error->getMessage(), 'W, headed "Price"'));

        $this->assertThrows(\RuntimeException::class, static fn () => SarraceniaSheet::rows([]));
    }

    public function testTheSameSeedPicksTheSameRows(): void
    {
        $rowNumbers = range(2, 504);

        $first = RowPicker::pick($rowNumbers, 100, 20261209);
        $this->assertSame(100, count(array_unique($first)));
        $this->assertSame($first, RowPicker::pick(array_reverse($rowNumbers), 100, 20261209), 'The order handed over does not matter.');
        $this->assertTrue($first !== RowPicker::pick($rowNumbers, 100, 20261210), 'Another seed picks other rows.');
        $this->assertSame([], array_diff($first, $rowNumbers));

        $sorted = $first;
        sort($sorted);
        $this->assertSame($sorted, $first, 'Lowest row first.');
        $this->assertSame($rowNumbers, RowPicker::pick($rowNumbers, 503, 1));
        $this->assertThrows(\InvalidArgumentException::class, static fn () => RowPicker::pick($rowNumbers, 504, 1));
        $this->assertThrows(\InvalidArgumentException::class, static fn () => RowPicker::pick($rowNumbers, 0, 1));
    }

    public function testADivisionRowMapsToItsFields(): void
    {
        $row = self::row(['hybridClass' => 'SH', 'locale' => '50% Flava 50% Leucophylla', 'count' => '2',
            'notes' => 'Freebie.', 'species' => ['Flava' => '0.5', 'Leuco.' => '0.5'], 'traits' => ['AF' => '2', 'Dwarf' => '0.66']]);
        $planned = self::plan($row);

        $this->assertSame(RowKind::Division, $planned->kind);
        $this->assertSame('division', $planned->kind->receivedAs());
        $this->assertSame(['Moorei A', 'Mike Wang', '2025-02-13', 2, false],
            [$planned->plantName, $planned->source, $planned->received, $planned->numberReceived, $planned->passedOn]);
        $this->assertSame(HybridClass::SimpleHybrid, $planned->hybridClass);
        $this->assertSame(['flava' => 50.0, 'leucophylla' => 50.0], $planned->shares);
        $this->assertSame(['Anthocyanin-free' => TraitState::Shows, 'WDwarf (Waccamaw Dwarf)' => TraitState::Possible66], $planned->traits);
        $this->assertSame([null, '50% Flava 50% Leucophylla'], [$planned->wildLocale, $planned->lineageNote]);
        $this->assertSame([], $planned->laterReceipts);
        $this->assertSame('2025-02-13', $planned->noteDate, 'The note is dated the day the plant was received.');
        $this->assertSame([], $planned->remarks, 'A row that fits needs no judgement.');
    }

    public function testTheNameComesInWithoutItsQuotationMarks(): void
    {
        $this->assertSame('x Dragon Queen', self::plan(self::row(['name' => "x'Dragon Queen'"]))->plantName);
        $planned = self::plan(self::row(['name' => 'xMoorei \'Wilkerson\'s Red"']));
        $this->assertSame("xMoorei Wilkerson's Red", $planned->plantName, 'Mixed marks go; the apostrophe stays.');
        $this->assertSame('xMoorei \'Wilkerson\'s Red"', $planned->row->name, 'The row keeps the sheet\'s text, for the ledger.');
        $this->assertSame([], $planned->remarks, 'Taking the marks out is counted in the report, not a judgement per row.');
    }

    public function testTheNoteHoldsOnlyTheOwnersWords(): void
    {
        $planned = self::plan(self::row(['hybridClass' => 'Pure', 'locale' => 'Locale: Walton Co, FL', 'notes' => 'Freebie.  Large.',
            'species' => ['Flava' => '1'], 'traits' => ['Lidless' => '1']]));

        $this->assertSame('Freebie.  Large.', $planned->noteBody, 'The row and list number are kept in the import ledger, not in the note.');
        $this->assertSame('', self::plan(self::row())->noteBody, 'A row with no words for a note gets none.');
    }

    public function testDivisionsIsADivisionWhateverItsCapitals(): void
    {
        $this->assertSame(RowKind::Division, self::plan(self::row(['type' => 'Divisions']))->kind);
        $this->assertSame(RowKind::Division, self::plan(self::row(['type' => 'division']))->kind);
        $this->assertSame([], self::plan(self::row(['type' => 'Divisions']))->remarks);
    }

    public function testASeedRowIsReceivedAsSeedWithItsCount(): void
    {
        $planned = self::plan(self::row(['type' => 'Seed', 'count' => '25']));

        $this->assertSame(['seed', 25], [$planned->kind->receivedAs(), $planned->numberReceived]);
        $this->assertSame([], $planned->remarks);
        $this->assertFalse(str_contains($planned->noteBody, 'Type'), 'Received as says it; the note does not.');
    }

    public function testAnUnsureTypeIsReceivedAsUnsureWithItsWordsInTheNote(): void
    {
        foreach (['?', 'Seed?'] as $type) {
            $planned = self::plan(self::row(['type' => $type]));

            $this->assertSame('unsure', $planned->kind->receivedAs());
            $this->assertSame(['Type is "' . $type . '": Received as Unsure; the word is kept in the note.'], $planned->remarks);
            $this->assertTrue(str_ends_with($planned->noteBody, "Type in the sheet: \"$type\"."));
        }
        $this->assertSame(RowKind::Unsure, self::plan(self::row(['type' => '']))->kind);
    }

    public function testADateThatIsNotADateIsKeptInTheNoteAndNotRecorded(): void
    {
        $planned = self::plan(self::row(['dateReceived' => 'Transit']));

        $this->assertSame([null, self::TODAY], [$planned->received, $planned->noteDate]);
        $this->assertTrue(str_ends_with($planned->noteBody, "Date received in the sheet: \"Transit\"."));
        $this->assertSame(
            ['Date received is "Transit", not a date: no date received recorded; the note is dated the day of the import.'],
            $planned->remarks
        );

        // A day that does not exist, and an empty cell, are no dates either.
        $this->assertSame(null, self::plan(self::row(['dateReceived' => '2025-02-30']))->received);
        $empty = self::plan(self::row(['dateReceived' => '']));
        $this->assertFalse(str_contains($empty->noteBody, 'Date received'));
        $this->assertTrue(str_contains($empty->remarks[0], 'Date received is empty'));
    }

    public function testACountIsNumberReceivedAndNoughtIsPassedOn(): void
    {
        $this->assertSame(null, self::plan(self::row(['count' => '']))->numberReceived);
        $this->assertSame(9999, self::plan(self::row(['count' => '9999']))->numberReceived);

        $planned = self::plan(self::row(['count' => '0']));
        $this->assertSame([null, true], [$planned->numberReceived, $planned->passedOn]);
        $this->assertSame(['Count is 0: no number received, passed on. Alone, the holding is ended "Passed on" on the date received; '
            . 'joined to a row still held, it is a later receipt whose note says so.'], $planned->remarks);

        foreach (['a few', '2.5', '10000'] as $wrong) {
            $error = $this->assertThrows(RowRefused::class, static fn () => self::plan(self::row(['count' => $wrong])));
            $this->assertTrue(str_starts_with($error->getMessage(), 'Row 7, # "' . $wrong . '": not a whole number'));
        }
        // Ending a holding needs a date: a 0 with no date received is refused, not guessed.
        $this->assertThrows(RowRefused::class, static fn () => self::plan(self::row(['count' => '0', 'dateReceived' => 'Transit'])));
    }

    public function testAQuestionMarkIsLeftOutOfTheFieldsAndKeptInTheNote(): void
    {
        $planned = self::plan(self::row(['locale' => '?', 'species' => ['Flava' => '0.5', 'Purp.' => '?'], 'traits' => ['Veinless' => '?']]));

        $this->assertSame(['flava' => 50.0], $planned->shares);
        $this->assertSame(['Veinless' => TraitState::Unsure], $planned->traits);
        $this->assertSame([null, null], [$planned->wildLocale, $planned->lineageNote]);
        $this->assertTrue(str_ends_with($planned->noteBody, "Marked \"?\" in the sheet: Purp.; Locale or Genetics"));
        $this->assertSame([
            'Purp. is "?": left out of the makeup; kept as "?" in the note.',
            'Locale or Genetics is "?": kept as "?" in the note.',
        ], $planned->remarks);

        // A question mark inside a longer text is the owner's own wording, not an unknown.
        $this->assertSame([], self::plan(self::row(['locale' => 'Locale: Baldwin Co, AL?']))->remarks);
    }

    public function testAListedLocaleCellAndAMultiplesRowAreNamedInTheRemarks(): void
    {
        $planned = self::plan(self::row(['rowNumber' => 228, 'name' => 'Flava Ornata "Lidless" MK F221', 'source' => 'Multiples',
            'count' => '2', 'locale' => 'Wilkerson Bog Plant']));

        $this->assertSame(['SPROUSE', 1, 1], [$planned->source, $planned->numberReceived, count($planned->laterReceipts)]);
        $this->assertSame(['Wilkerson Bog', 'Wilkerson Bog Plant'], [$planned->wildLocale, $planned->lineageNote]);
        $this->assertSame([
            'Locale or Genetics is a cell listed in the tool: Wild locale "Wilkerson Bog", Lineage note "Wilkerson Bog Plant".',
            'Source is "Multiples", listed in the tool: from SPROUSE, and a later receipt from Danny Powell.',
        ], $planned->remarks);
    }

    public function testARowWithAValueThatHasNoRuleIsRefused(): void
    {
        $this->assertThrows(RowRefused::class, static fn () => self::plan(self::row(['traits' => ['AF' => '0.33']])));
        $this->assertThrows(RowRefused::class, static fn () => self::plan(self::row(['hybridClass' => 'F1'])));
        $this->assertThrows(RowRefused::class, static fn () => self::plan(self::row(['source' => 'Multiples'])));
    }

    public function testTheTallyCountsEachMappedValue(): void
    {
        $planned = [
            self::plan(self::row(['hybridClass' => 'Pure', 'locale' => 'Locale: Walton Co, FL', 'species' => ['Flava' => '1'], 'traits' => ['AF' => '2']])),
            self::plan(self::row(['type' => 'Seed', 'count' => '0', 'locale' => 'SG 20-029', 'species' => ['Flava' => '?']])),
        ];

        $tally = PlanTally::of($planned, 1);

        $this->assertSame(['planned' => 2, 'refused' => 1], $tally['Rows']);
        $this->assertSame(['Division' => 1, 'Seed' => 1], $tally['Received as']);
        $this->assertSame(['(none, passed on)' => 1, '1' => 1], $tally['Number received']);
        $this->assertSame(['Lineage note only' => 1, 'Wild locale only' => 1], $tally['Locale or Genetics']);
        $this->assertSame(['"?" left out (Flava)' => 1, 'flava' => 1], $tally['Species shares']);
        $this->assertSame(['Homozygous (200%)' => 1], $tally['Trait states']);
    }

    /** Plan one row. */
    private static function plan(SheetRow $row): PlannedRecord
    {
        return new SheetRowMapper(self::TODAY)->plan($row);
    }

    /**
     * A plain division row, with the given values changed.
     *
     * @param array<string, mixed> $changes by SheetRow property name
     */
    public static function row(array $changes = []): SheetRow
    {
        $values = $changes + [
            'rowNumber' => 7, 'listNumber' => '6', 'name' => 'Moorei A', 'hybridClass' => '', 'locale' => '',
            'type' => 'Division', 'source' => 'Mike Wang', 'dateReceived' => '2025-02-13', 'count' => '1',
            'notes' => '', 'species' => [], 'traits' => [],
        ];

        return new SheetRow(...$values);
    }
}
