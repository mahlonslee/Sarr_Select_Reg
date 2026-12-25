<?php

declare(strict_types=1);

namespace SarrSelectReg\GrowerSheets;

/**
 * One sheet of an uploaded file: the headings and the rows under them, every
 * cell as text. Nothing is interpreted here; that is RowReader's work.
 *
 * Columns go by their letters ("A", "B", ... "AA") and rows by their numbers,
 * both as the spreadsheet program shows them, so a message can name a row the
 * member can find.
 */
final class SheetTable
{
    /** How many different cells of a column samples() shows. */
    private const SAMPLES = 3;

    /**
     * @param array<string, string>             $headings column => heading
     * @param array<int, array<string, string>> $rows     row number => column => text, filled cells only
     */
    public function __construct(
        public readonly string $name,
        public readonly int $headingRow,
        public readonly array $headings,
        public readonly array $rows
    ) {
    }

    /**
     * The table in a sheet's cells, or null for a sheet without one (no
     * headings, or nothing under them).
     *
     * The headings are the first row with at least two filled cells, so a
     * title above the table is passed over; in a sheet of one column, the
     * first filled row. A column with cells but no heading is named by its
     * letters.
     *
     * @param array<int, array<string, string>> $cells row number => column => text
     */
    public static function fromCells(string $name, array $cells): ?self
    {
        $rows = [];
        foreach ($cells as $number => $row) {
            $filled = array_filter(array_map(self::trimmed(...), $row), static fn (string $text): bool => $text !== '');
            if ($filled !== []) {
                $rows[$number] = $filled;
            }
        }
        if ($rows === []) {
            return null;
        }

        $headingRow = array_key_first($rows);
        foreach ($rows as $number => $row) {
            if (count($row) > 1) {
                $headingRow = $number;
                break;
            }
        }
        $under = array_filter($rows, static fn (int $number): bool => $number > $headingRow, ARRAY_FILTER_USE_KEY);
        if ($under === []) {
            return null;
        }

        $headings = $rows[$headingRow];
        foreach ($under as $row) {
            foreach (array_keys($row) as $column) {
                $headings[$column] ??= 'Column ' . $column;
            }
        }
        // By place in the sheet: "B" before "AA".
        uksort($headings, static fn (string $a, string $b): int => [strlen($a), $a] <=> [strlen($b), $b]);

        return new self($name, $headingRow, $headings, $under);
    }

    /**
     * The first few different cells of a column, so the member sees what it holds.
     *
     * @return list<string>
     */
    public function samples(string $column): array
    {
        return array_slice(array_values(array_unique($this->cellsOf($column))), 0, self::SAMPLES);
    }

    /** @return list<string> the filled cells of a column, from the top */
    public function cellsOf(string $column): array
    {
        return array_column($this->rows, $column);
    }

    /** @return array{name: string, heading_row: int, headings: array<string, string>, rows: array<int, array<string, string>>} */
    public function toArray(): array
    {
        return ['name' => $this->name, 'heading_row' => $this->headingRow, 'headings' => $this->headings, 'rows' => $this->rows];
    }

    /** @param array{name: string, heading_row: int, headings: array<string, string>, rows: array<int, array<string, string>>} $stored from toArray() */
    public static function fromArray(array $stored): self
    {
        return new self($stored['name'], $stored['heading_row'], $stored['headings'], $stored['rows']);
    }

    /** Without the spaces at its ends, the non-breaking ones of a pasted table included. */
    private static function trimmed(string $text): string
    {
        return (string) preg_replace('/\A[\s\x{A0}]+|[\s\x{A0}]+\z/u', '', $text);
    }
}
