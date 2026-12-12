<?php

declare(strict_types=1);

namespace SarrSelectReg\Import;

/**
 * The layout of the owner's spreadsheet: which column holds what on the sheet
 * named "Sarracenia". Turns the cells XlsxReader gives into SheetRow objects.
 *
 * The first row holds the headings. They are checked against HEADINGS before
 * anything is read, so a sheet whose columns were moved, renamed or added to
 * is refused rather than imported into the wrong fields.
 *
 * Column A is the owner's running number and is filled far below the last
 * plant; a row counts only when it has a name (column B).
 */
final class SarraceniaSheet
{
    public const NAME = 'Sarracenia';

    private const HEADING_ROW = 1;

    private const LIST_NUMBER = 'A';   // has no heading
    private const PLANT_NAME = 'B';
    private const HYBRID_CLASS = 'C';
    private const LOCALE = 'D';
    private const TYPE = 'E';
    private const SOURCE = 'F';
    private const DATE_RECEIVED = 'G';
    private const COUNT = 'H';
    private const NOTES = 'I';

    /** The nine species columns: each holds the share of that species in the plant. */
    private const SPECIES = ['J', 'K', 'L', 'M', 'N', 'O', 'P', 'Q', 'R'];

    /** The four trait columns. */
    private const TRAITS = ['S', 'T', 'U', 'V'];

    /** Column => the heading it must have. */
    private const HEADINGS = [
        'B' => 'Name',
        'C' => 'Pure, Simple, or Complex Hybrid',
        'D' => 'Locale or Genetics',
        'E' => 'Type',
        'F' => 'Source',
        'G' => 'Date Received',
        'H' => '#',
        'I' => 'Notes:',
        'J' => 'Alata',
        'K' => 'Flava',
        'L' => 'Leuco.',
        'M' => 'Minor',
        'N' => 'Psitt.',
        'O' => 'Purp.',
        'P' => 'Rubra',
        'Q' => 'Alabamensis',
        'R' => 'Oreo',
        'S' => 'AF',
        'T' => 'Lidless',
        'U' => 'Veinless',
        'V' => 'Dwarf',
    ];

    /**
     * The sheet's rows that name a plant, in sheet order.
     *
     * @param array<int, array<string, string>> $cells row number => column letter => text (XlsxReader::rows())
     * @return list<SheetRow>
     * @throws \RuntimeException when the headings are not the ones this class was written for
     */
    public static function rows(array $cells): array
    {
        self::assertHeadings($cells[self::HEADING_ROW] ?? []);

        $rows = [];
        foreach ($cells as $rowNumber => $row) {
            $cell = static fn (string $column): string => trim($row[$column] ?? '');
            if ($rowNumber === self::HEADING_ROW || $cell(self::PLANT_NAME) === '') {
                continue;
            }

            $rows[] = new SheetRow(
                $rowNumber,
                $cell(self::LIST_NUMBER),
                $cell(self::PLANT_NAME),
                $cell(self::HYBRID_CLASS),
                $cell(self::LOCALE),
                $cell(self::TYPE),
                $cell(self::SOURCE),
                $cell(self::DATE_RECEIVED),
                $cell(self::COUNT),
                $cell(self::NOTES),
                self::filled($row, self::SPECIES),
                self::filled($row, self::TRAITS)
            );
        }

        return $rows;
    }

    /**
     * The filled cells among the given columns, by column heading.
     *
     * @param array<string, string> $row
     * @param list<string>          $columns
     * @return array<string, string>
     */
    private static function filled(array $row, array $columns): array
    {
        $values = [];
        foreach ($columns as $column) {
            $text = trim($row[$column] ?? '');
            if ($text !== '') {
                $values[self::HEADINGS[$column]] = $text;
            }
        }

        return $values;
    }

    /**
     * @param array<string, string> $headingRow
     * @throws \RuntimeException naming the first column that differs
     */
    private static function assertHeadings(array $headingRow): void
    {
        foreach (self::HEADINGS as $column => $expected) {
            $found = trim($headingRow[$column] ?? '');
            if ($found !== $expected) {
                throw new \RuntimeException(
                    "The sheet's columns are not as expected: column $column should be headed \"$expected\""
                    . ($found === '' ? ' but is empty.' : " but is headed \"$found\".")
                );
            }
        }
        // A heading past the last known column means a column was added that nothing here would read.
        foreach (array_diff_key($headingRow, self::HEADINGS, [self::LIST_NUMBER => true]) as $column => $found) {
            throw new \RuntimeException("The sheet has a column this import does not know: $column, headed \"$found\".");
        }
    }
}
