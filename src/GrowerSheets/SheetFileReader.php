<?php

declare(strict_types=1);

namespace SarrSelectReg\GrowerSheets;

use SarrSelectReg\Import\XlsxReader;

/**
 * Reads a file a member uploaded into its tables: an Excel workbook (.xlsx),
 * or a CSV file, told apart by what is in them and not by their names.
 *
 * The file comes from outside, so it is read with limits: its size, the size
 * its parts unpack to, and the number of sheets, rows and columns. Whatever
 * is wrong with it ends as an UnreadableSheet with words for the member.
 */
final class SheetFileReader
{
    public const MAX_BYTES = 2 * 1024 * 1024;

    /** The most rows under the headings of one sheet. One import is one request, and must end in time. */
    public const MAX_ROWS = 500;

    public const MAX_COLUMNS = 100;

    private const MAX_SHEETS = 20;

    /** The most one part of a workbook may unpack to. */
    private const MAX_UNPACKED = 16 * 1024 * 1024;

    /** The most text all sheets may hold together, in bytes: it is kept in the database between the pages. */
    private const MAX_TEXT = 4 * 1024 * 1024;

    /** How a zip (.xlsx) and an old Office file (.xls) begin. */
    private const ZIP = "PK\x03\x04";
    private const OLD_OFFICE = "\xD0\xCF\x11\xE0";

    /**
     * The tables of the file, in the order of its sheets; sheets with nothing in them are left out.
     *
     * @return non-empty-list<SheetTable>
     * @throws UnreadableSheet
     */
    public static function read(string $path): array
    {
        $bytes = is_file($path) ? file_get_contents($path) : false;
        if ($bytes === false || $bytes === '') {
            throw new UnreadableSheet('The file is empty.');
        }
        if (strlen($bytes) > self::MAX_BYTES) {
            throw new UnreadableSheet('The file can be at most ' . intdiv(self::MAX_BYTES, 1024 * 1024) . ' MB. Pictures inside a spreadsheet make it large; take them out and try again.');
        }

        $tables = [];
        foreach (self::cellsBySheet($path, $bytes) as $name => $cells) {
            $table = SheetTable::fromCells((string) $name, $cells);
            if ($table !== null) {
                self::guardSize($table);
                $tables[] = $table;
            }
        }
        if ($tables === []) {
            throw new UnreadableSheet('No table was found in the file. It needs a row of headings with at least one plant under it.');
        }
        if (strlen(serialize($tables)) > self::MAX_TEXT) {
            throw new UnreadableSheet('There is too much text in the file. Save only the sheet with your plants as a file of its own.');
        }

        return $tables;
    }

    /**
     * @return array<int|string, array<int, array<string, string>>> sheet name => its cells
     * @throws UnreadableSheet
     */
    private static function cellsBySheet(string $path, string $bytes): array
    {
        if (str_starts_with($bytes, self::OLD_OFFICE)) {
            throw new UnreadableSheet('This is an older Excel file (.xls), or one with a password. Open it, save it as "Excel Workbook (.xlsx)" without a password, and choose that file.');
        }
        if (str_starts_with($bytes, self::ZIP)) {
            return self::workbookCells($path);
        }
        // Text never holds a zero byte, except in UTF-16, which says so in its first two bytes.
        if (str_contains($bytes, "\0") && !str_starts_with($bytes, "\xFF\xFE") && !str_starts_with($bytes, "\xFE\xFF")) {
            throw new UnreadableSheet('This is not a spreadsheet the site can read. Save it as .xlsx or .csv.');
        }

        return ['CSV' => CsvReader::rows($bytes)];
    }

    /**
     * @return array<int|string, array<int, array<string, string>>>
     * @throws UnreadableSheet
     */
    private static function workbookCells(string $path): array
    {
        $before = libxml_use_internal_errors(true);
        try {
            $workbook = new XlsxReader($path, self::MAX_UNPACKED);
            $names = $workbook->sheetNames();
            if (count($names) > self::MAX_SHEETS) {
                throw new UnreadableSheet('The file has more than ' . self::MAX_SHEETS . ' sheets. Save only the sheet with your plants as a file of its own.');
            }
            $cells = [];
            foreach ($names as $name) {
                $cells[$name] = $workbook->rows((string) $name);
            }

            return $cells;
        } catch (UnreadableSheet $known) {
            throw $known;
        } catch (\Exception | \Error $damaged) {
            // A damaged or made-up workbook can fail anywhere in the reading; the member needs one answer.
            throw new UnreadableSheet('The file could not be read as an Excel workbook. Open it, save it again as .xlsx or .csv, and choose that file.', 0, $damaged);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($before);
        }
    }

    /** @throws UnreadableSheet */
    private static function guardSize(SheetTable $table): void
    {
        if (count($table->rows) > self::MAX_ROWS) {
            throw new UnreadableSheet(sprintf(
                'The sheet "%s" has %d rows. Up to %d can be imported at once: split it into several files.',
                $table->name,
                count($table->rows),
                self::MAX_ROWS
            ));
        }
        if (count($table->headings) > self::MAX_COLUMNS) {
            throw new UnreadableSheet(sprintf('The sheet "%s" has more than %d columns.', $table->name, self::MAX_COLUMNS));
        }
    }
}
