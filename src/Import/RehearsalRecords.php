<?php

declare(strict_types=1);

namespace SarrSelectReg\Import;

/**
 * The record that a workbook's sheet was rehearsed: imported whole on the
 * test copy with nothing refused or failed (IMPORT_PLAN.md section 5). The
 * real run (--real) refuses a sheet that has no such record, so the real
 * database only ever gets a file whose every byte was rehearsed.
 *
 * One small JSON file per file and sheet, in a folder outside the database
 * (storage/imports/rehearsals), so switching the test copy off keeps it.
 * Only tools\import-sheet.php writes it.
 */
final class RehearsalRecords
{
    public function __construct(private readonly string $folder)
    {
    }

    /**
     * Note that this sheet was rehearsed: every one of its $rows rows imported
     * into the test copy as $plants plants, its report in $reportFile.
     */
    public function save(SheetSource $source, int $rows, int $plants, string $reportFile, string $madeAt): void
    {
        if (!is_dir($this->folder) && !mkdir($this->folder, 0775, true) && !is_dir($this->folder)) {
            throw new \RuntimeException('Cannot make the folder ' . $this->folder . '.');
        }
        $record = [
            'fingerprint' => $source->fingerprint,
            'file_name'   => $source->fileName,
            'sheet_name'  => $source->sheetName,
            'rows'        => $rows,
            'plants'      => $plants,
            'report_file' => $reportFile,
            'made_at'     => $madeAt,
        ];
        // A file name with letters that are not UTF-8 must not leave an empty record: they are replaced.
        $json = json_encode($record, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        if (file_put_contents($this->path($source), $json . "\n") === false) {
            throw new \RuntimeException('Cannot write the rehearsal record ' . $this->path($source) . '.');
        }
    }

    /**
     * The rehearsal of this file and sheet, or null when there was none.
     *
     * @return array{fingerprint: string, file_name: string, sheet_name: string, rows: int, plants: int, report_file: string, made_at: string}|null
     */
    public function find(SheetSource $source): ?array
    {
        $path = $this->path($source);
        $record = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
        if (!is_array($record) || ($record['fingerprint'] ?? '') !== $source->fingerprint || ($record['sheet_name'] ?? '') !== $source->sheetName) {
            return null;
        }

        return $record;
    }

    /** The file of one rehearsal: the fingerprint and the sheet's name, made safe for a file name. */
    private function path(SheetSource $source): string
    {
        return $this->folder . '/' . $source->fingerprint . '_' . bin2hex($source->sheetName) . '.json';
    }
}
