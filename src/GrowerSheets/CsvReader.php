<?php

declare(strict_types=1);

namespace SarrSelectReg\GrowerSheets;

/**
 * Reads a CSV file into cells, in the shape Import\XlsxReader::rows() gives:
 * row number => column letters => text.
 *
 * Spreadsheet programs write CSV in several ways, so two things are found out
 * from the file itself:
 * - what separates the cells: a comma, a semicolon (Excel where the comma is
 *   the decimal sign) or a tab, whichever the first filled line has most of;
 * - the alphabet: UTF-8 or UTF-16 when the file says so or is valid UTF-8,
 *   otherwise Windows-1252, which older Excel writes.
 */
final class CsvReader
{
    private const SEPARATORS = [',', ';', "\t"];

    /**
     * @return array<int, array<string, string>>
     */
    public static function rows(string $bytes): array
    {
        $text = self::toUtf8($bytes);
        $separator = self::separatorOf($text);

        $file = fopen('php://temp', 'r+b') ?: throw new \RuntimeException('No room for a temporary file.');
        fwrite($file, $text);
        rewind($file);
        $rows = [];
        for ($number = 1; ($cells = fgetcsv($file, null, $separator, '"', '')) !== false; $number++) {
            foreach ($cells as $index => $cell) {
                // An empty line is one cell of null.
                if ($cell !== null && $cell !== '') {
                    $rows[$number][self::columnLetters($index)] = $cell;
                }
            }
        }
        fclose($file);

        return $rows;
    }

    /** 0 is "A", 25 is "Z", 26 is "AA". */
    private static function columnLetters(int $index): string
    {
        $letters = '';
        for ($left = $index + 1; $left > 0; $left = intdiv($left - 1, 26)) {
            $letters = chr(ord('A') + ($left - 1) % 26) . $letters;
        }

        return $letters;
    }

    private static function toUtf8(string $bytes): string
    {
        return match (true) {
            str_starts_with($bytes, "\xEF\xBB\xBF") => mb_scrub(substr($bytes, 3), 'UTF-8'),
            str_starts_with($bytes, "\xFF\xFE")     => mb_convert_encoding(substr($bytes, 2), 'UTF-8', 'UTF-16LE'),
            str_starts_with($bytes, "\xFE\xFF")     => mb_convert_encoding(substr($bytes, 2), 'UTF-8', 'UTF-16BE'),
            mb_check_encoding($bytes, 'UTF-8')      => $bytes,
            default                                 => mb_convert_encoding($bytes, 'UTF-8', 'Windows-1252'),
        };
    }

    private static function separatorOf(string $text): string
    {
        $firstLine = strtok(ltrim($text), "\r\n") ?: '';
        $counts = array_map(static fn (string $separator): int => substr_count($firstLine, $separator), self::SEPARATORS);

        return self::SEPARATORS[(int) array_search(max($counts), $counts, true)];
    }
}
