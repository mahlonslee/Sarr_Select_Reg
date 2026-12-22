<?php

declare(strict_types=1);

namespace SarrSelectReg\Import;

/**
 * Reads the cells of one sheet of an Excel workbook (.xlsx) as text.
 *
 * Only what the import needs: every filled cell of a sheet, as the text a
 * person would call its value. Formulas give their last calculated value.
 * Colours, widths, merged cells and the like are ignored.
 *
 * An .xlsx file is a zip (ZipFile) of XML files:
 *   xl/workbook.xml             the sheets, by name, each with a relationship id
 *   xl/_rels/workbook.xml.rels  relationship id -> the sheet's file
 *   xl/sharedStrings.xml        every text used in the workbook, once; a text cell holds its position here
 *   xl/styles.xml               the cell styles; the only way to tell a date from a number
 *   xl/worksheets/sheetN.xml    the cells: <c r="B7" t="s" s="3"><v>12</v></c>
 *
 * Dates: Excel stores a date as a number of days, and only the cell's style
 * says it is a date. Such a cell is returned as "2024-04-05". A date somebody
 * typed as text stays the text they typed.
 */
final class XlsxReader
{
    private const RELATIONSHIPS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /** Excel's built-in number formats that show a date (ECMA-376, part 1, 18.8.30). */
    private const BUILT_IN_DATE_FORMATS = [14, 15, 16, 17, 22, 27, 28, 29, 30, 31, 34, 35, 36, 50, 51, 52, 53, 54, 55, 56, 57, 58];

    /** Day 0 of Excel's day count (it is the 30th, not the 31st, because Excel counts a 29 Feb 1900 that never was). */
    private const DAY_ZERO = '1899-12-30';

    private readonly ZipFile $zip;

    /** @var list<string>|null the workbook's texts, read when first needed */
    private ?array $sharedStrings = null;

    /** @var array<int, bool>|null style number => true when it shows a date */
    private ?array $dateStyles = null;

    /**
     * @param int|null $maxUnpacked the largest part of the workbook that is read, in bytes (ZipFile); null for no limit
     * @throws \RuntimeException when the file is not a readable workbook
     */
    public function __construct(string $path, ?int $maxUnpacked = null)
    {
        $this->zip = new ZipFile($path, $maxUnpacked);
        if (!$this->zip->has('xl/workbook.xml')) {
            throw new \RuntimeException('This file is not an Excel workbook (.xlsx): ' . $path);
        }
    }

    /**
     * The names of the workbook's sheets, in their order.
     *
     * @return list<string>
     */
    public function sheetNames(): array
    {
        return array_keys($this->sheetFiles());
    }

    /**
     * Every filled cell of a sheet: row number (as Excel shows it, from 1) =>
     * column letters ("A", "B", ... "AA") => text. Empty cells and empty rows
     * are left out.
     *
     * @return array<int, array<string, string>>
     * @throws \RuntimeException when the workbook has no such sheet
     */
    public function rows(string $sheetName): array
    {
        $file = $this->sheetFiles()[$sheetName]
            ?? throw new \RuntimeException('The workbook has no sheet named "' . $sheetName . '".');

        $rows = [];
        foreach ($this->xml($file)->sheetData->row as $row) {
            $cells = [];
            foreach ($row->c as $cell) {
                $text = $this->cellText($cell);
                if ($text !== '') {
                    $cells[rtrim((string) $cell['r'], '0123456789')] = $text;
                }
            }
            if ($cells !== []) {
                $rows[(int) $row['r']] = $cells;
            }
        }

        return $rows;
    }

    /** The text of one <c> cell. */
    private function cellText(\SimpleXMLElement $cell): string
    {
        $value = (string) $cell->v;

        return match ((string) $cell['t']) {
            's'         => $this->sharedStrings()[(int) $value] ?? '',
            'inlineStr' => self::richText($cell->is),
            'b'         => $value === '1' ? 'TRUE' : 'FALSE',
            'str', 'e'  => $value,                          // a formula's text, or an error such as #N/A
            default     => $this->numberText($value, (int) $cell['s']),
        };
    }

    /** A number cell as text: a date when its style says so, otherwise the number as stored. */
    private function numberText(string $value, int $style): string
    {
        if ($value === '' || !is_numeric($value) || !($this->dateStyles()[$style] ?? false)) {
            return $value;
        }

        // The part after the point is the time of day, which the import does not use.
        return new \DateTimeImmutable(self::DAY_ZERO)->modify('+' . (int) floor((float) $value) . ' days')->format('Y-m-d');
    }

    /**
     * Sheet name => its file in the archive.
     *
     * @return array<string, string>
     */
    private function sheetFiles(): array
    {
        $targets = [];
        foreach ($this->xml('xl/_rels/workbook.xml.rels')->Relationship as $relationship) {
            $target = (string) $relationship['Target'];
            // A target is relative to xl/ unless it starts with a slash.
            $targets[(string) $relationship['Id']] = str_starts_with($target, '/') ? substr($target, 1) : 'xl/' . $target;
        }

        $files = [];
        foreach ($this->xml('xl/workbook.xml')->sheets->sheet as $sheet) {
            $id = (string) $sheet->attributes(self::RELATIONSHIPS)['id'];
            if (isset($targets[$id])) {
                $files[(string) $sheet['name']] = $targets[$id];
            }
        }

        return $files;
    }

    /** @return list<string> */
    private function sharedStrings(): array
    {
        if ($this->sharedStrings === null) {
            $this->sharedStrings = [];
            if ($this->zip->has('xl/sharedStrings.xml')) {
                foreach ($this->xml('xl/sharedStrings.xml')->si as $item) {
                    $this->sharedStrings[] = self::richText($item);
                }
            }
        }

        return $this->sharedStrings;
    }

    /**
     * The text of a string item: one <t>, or several <r><t> runs when parts of
     * the text are formatted differently. Phonetic hints (<rPh>) are not text.
     */
    private static function richText(\SimpleXMLElement $item): string
    {
        if (isset($item->t)) {
            return (string) $item->t;
        }
        $text = '';
        foreach ($item->r as $run) {
            $text .= (string) $run->t;
        }

        return $text;
    }

    /**
     * Which cell styles show a date: a style points at a number format, either
     * a built-in one or one written in the workbook ("d-mmm-yy").
     *
     * @return array<int, bool>
     */
    private function dateStyles(): array
    {
        if ($this->dateStyles !== null) {
            return $this->dateStyles;
        }
        $this->dateStyles = [];
        if (!$this->zip->has('xl/styles.xml')) {
            return $this->dateStyles;
        }
        $styles = $this->xml('xl/styles.xml');

        $dateFormats = array_fill_keys(self::BUILT_IN_DATE_FORMATS, true);
        foreach ($styles->numFmts->numFmt ?? [] as $format) {
            $dateFormats[(int) $format['numFmtId']] = self::isDateFormat((string) $format['formatCode']);
        }
        foreach ($styles->cellXfs->xf ?? [] as $style) {
            $this->dateStyles[] = $dateFormats[(int) $style['numFmtId']] ?? false;
        }

        return $this->dateStyles;
    }

    /**
     * Does a number format written in the workbook show a date? It does when a
     * day, month or year letter is left after taking out quoted text, colours
     * and the like in [brackets], and escaped characters.
     */
    private static function isDateFormat(string $code): bool
    {
        $bare = preg_replace('/"[^"]*"|\[[^\]]*\]|\\\\./', '', $code) ?? '';

        return preg_match('/[dmy]/i', $bare) === 1;
    }

    /** One XML file of the archive, parsed. */
    private function xml(string $name): \SimpleXMLElement
    {
        $text = $this->zip->read($name);
        if (str_contains($text, '<!DOCTYPE')) {
            // No spreadsheet program writes one; it can be used to make a small file fill the memory.
            throw new \RuntimeException('The workbook is damaged: ' . $name . ' has a document type.');
        }
        $xml = simplexml_load_string($text, options: LIBXML_NONET);
        if ($xml === false) {
            throw new \RuntimeException('The workbook is damaged: ' . $name . ' is not valid XML.');
        }

        return $xml;
    }
}
