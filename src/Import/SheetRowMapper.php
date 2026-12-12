<?php

declare(strict_types=1);

namespace SarrSelectReg\Import;

use SarrSelectReg\Collections\CopyReceipt;
use SarrSelectReg\Core\NameMarks;

/**
 * Works out what a row of the spreadsheet becomes on the site (a PlannedRecord).
 * Nothing here reads or writes the database.
 *
 * The mapping is IMPORT_PLAN.md section 4, which the owner approved (D163):
 *
 * - Name: the plant's name, with its quotation marks taken out (D166,
 *   Core\NameMarks::strip(): every plant comes in at Individual, where a name
 *   has no marks). The import ledger keeps the name as typed in the sheet.
 *   Every plant is "Not from a recorded cross"; no Directional Cross, Seed
 *   Cross or Growout is made.
 * - Pure / SH / CH, the species and the trait columns: the plant's makeup
 *   and traits (SheetMakeup).
 * - Locale or Genetics: the custom fields "Wild locale" and "Lineage note" (LocaleCell).
 * - Type: "Received as" (RowKind): Division, Seed, or Unsure.
 * - #: "Number received". A count of 0 is a holding that has ended, "Passed on".
 * - Source: the typed name (SourceCell, which also places the "Multiples" rows).
 * - Date Received: the record's date; a cell that is not a date gives none.
 * - Notes: one public note, the owner's words as written.
 *
 * Rows of one name are joined into one plant afterwards, by RowJoiner.
 *
 * Where a row does not fit, nothing is guessed: the cell's own words are kept
 * in a line of the note ("Type in the sheet: "Seed?"", a "?" share, "Transit"),
 * and a remark says so for the report. A value with no rule at all (a trait
 * of 0.33, say) makes plan() refuse the row (RowRefused).
 */
final class SheetRowMapper
{
    private const UNKNOWN = '?';

    /**
     * @param string $today 'Y-m-d', the date for a note whose row has no usable date
     */
    public function __construct(private readonly string $today)
    {
    }

    /** @throws RowRefused when a cell holds a value the mapping has no rule for */
    public function plan(SheetRow $row): PlannedRecord
    {
        $kind = RowKind::fromSheet($row->type);
        $received = self::isDate($row->dateReceived) ? $row->dateReceived : null;
        $source = SourceCell::read($row, $received);
        $locale = LocaleCell::read($row->locale);
        $passedOn = $row->count === '0';
        if ($passedOn && $received === null) {
            throw RowRefused::cell($row, '#', $row->count, 'a count of 0 ends the holding, and ending it needs the date received.');
        }

        return new PlannedRecord(
            row: $row,
            kind: $kind,
            plantName: NameMarks::strip($row->name),
            source: $source->source,
            received: $received,
            numberReceived: $source->numberReceived ?? self::count($row),
            passedOn: $passedOn,
            hybridClass: SheetMakeup::hybridClass($row),
            shares: SheetMakeup::shares($row),
            traits: SheetMakeup::traits($row),
            wildLocale: $locale->wildLocale,
            lineageNote: $locale->lineageNote,
            laterReceipts: $source->laterReceipts,
            noteDate: $received ?? $this->today,
            noteBody: self::noteBody($row, $kind, $received),
            remarks: self::remarks($row, $kind, $received, $source, $locale)
        );
    }

    /**
     * "Number received" from the "#" cell: none for an empty cell or 0.
     *
     * @throws RowRefused for anything but a whole number the site accepts
     */
    private static function count(SheetRow $row): ?int
    {
        if ($row->count === '' || $row->count === '0') {
            return null;
        }
        if (!ctype_digit($row->count) || (int) $row->count > CopyReceipt::NUMBER_MAX) {
            throw RowRefused::cell($row, '#', $row->count, 'not a whole number from 0 to ' . CopyReceipt::NUMBER_MAX . '.');
        }

        return (int) $row->count;
    }

    /**
     * The note: the owner's own words, then one line for each cell whose
     * words have no other place on the site; '' when there is nothing to say.
     * Which row it came from is kept in the import ledger, not in the note.
     */
    private static function noteBody(SheetRow $row, RowKind $kind, ?string $received): string
    {
        $lines = [];
        if ($row->notes !== '') {
            $lines[] = $row->notes;
        }
        if ($kind === RowKind::Unsure && $row->type !== '') {
            $lines[] = 'Type in the sheet: "' . $row->type . '".';
        }
        if ($received === null && $row->dateReceived !== '') {
            $lines[] = 'Date received in the sheet: "' . $row->dateReceived . '".';
        }
        $unknown = SheetMakeup::unknownShares($row);
        if ($row->locale === self::UNKNOWN) {
            $unknown[] = 'Locale or Genetics';
        }
        if ($unknown !== []) {
            $lines[] = 'Marked "?" in the sheet: ' . implode('; ', $unknown);
        }

        return implode("\n", $lines);
    }

    /**
     * What did not fit, or was placed by a list in the tool, in words for the owner.
     *
     * @return list<string>
     */
    private static function remarks(SheetRow $row, RowKind $kind, ?string $received, SourceCell $source, LocaleCell $locale): array
    {
        $remarks = [];
        if ($kind === RowKind::Unsure) {
            $remarks[] = 'Type is "' . $row->type . '": Received as Unsure; the word is kept in the note.';
        }
        if ($received === null) {
            $remarks[] = 'Date received is ' . ($row->dateReceived === '' ? 'empty' : '"' . $row->dateReceived . '", not a date')
                . ': no date received recorded; the note is dated the day of the import.';
        }
        if ($row->count === '0') {
            $remarks[] = 'Count is 0: no number received, passed on. Alone, the holding is ended "' . PlannedRecord::PASSED_ON
                . '" on the date received; joined to a row still held, it is a later receipt whose note says so.';
        }
        foreach (SheetMakeup::unknownShares($row) as $heading) {
            $remarks[] = $heading . ' is "?": left out of the makeup; kept as "?" in the note.';
        }
        if ($row->locale === self::UNKNOWN) {
            $remarks[] = 'Locale or Genetics is "?": kept as "?" in the note.';
        }
        if ($locale->listed) {
            $remarks[] = 'Locale or Genetics is a cell listed in the tool: Wild locale ' . self::quoted($locale->wildLocale)
                . ', Lineage note ' . self::quoted($locale->lineageNote) . '.';
        }
        if ($source->listed) {
            $remarks[] = 'Source is "' . $row->source . '", listed in the tool: from ' . $source->source
                . implode('', array_map(static fn (PlannedReceipt $later): string => ', and a later receipt from ' . $later->source, $source->laterReceipts))
                . '.';
        }
        return $remarks;
    }

    private static function quoted(?string $text): string
    {
        return $text === null ? 'none' : '"' . $text . '"';
    }

    /** True for a real calendar date written 'Y-m-d', the way XlsxReader gives a date cell. */
    private static function isDate(string $text): bool
    {
        return preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $text, $parts) === 1
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }
}
