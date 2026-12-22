<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\GrowerSheets;

/**
 * Made-up growers' sheets for the import tests, written as CSV files in the
 * temp folder. The test that asks for one deletes it, or leaves it to cleanUp().
 */
final class MadeUpSheet
{
    /** @var list<string> the files made by this run */
    private static array $files = [];

    /**
     * Write a CSV file and return its path.
     *
     * @param list<list<string>> $rows the headings first
     */
    public static function csv(array $rows): string
    {
        $path = sys_get_temp_dir() . '/sarrreg-grower-sheet-' . bin2hex(random_bytes(6)) . '.csv';
        $file = fopen($path, 'wb') ?: throw new \RuntimeException("Cannot write $path.");
        foreach ($rows as $row) {
            fputcsv($file, $row, ',', '"', '');
        }
        fclose($file);
        self::$files[] = $path;

        return $path;
    }

    /**
     * The file as Core\Request::uploads() gives it to a service.
     *
     * @return list<array{name: string, path: string, error: int, size: int}>
     */
    public static function upload(string $path, string $name = 'my plants.csv'): array
    {
        return [['name' => $name, 'path' => $path, 'error' => UPLOAD_ERR_OK, 'size' => (int) filesize($path)]];
    }

    /**
     * The file as a browser's form sends it, shaped as PHP's $_FILES.
     *
     * @return array<string, array<string, string|int>>
     */
    public static function formFile(string $path, string $name = 'my plants.csv'): array
    {
        return ['sheet' => ['name' => $name, 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => (int) filesize($path)]];
    }

    public static function cleanUp(): void
    {
        foreach (self::$files as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        self::$files = [];
    }
}
