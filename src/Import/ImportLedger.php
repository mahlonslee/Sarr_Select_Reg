<?php

declare(strict_types=1);

namespace SarrSelectReg\Import;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\RecordCode;
use SarrSelectReg\Crosses\ParentName;
use SarrSelectReg\Plants\Plant;

/**
 * The import ledger (table import_ledger, migration 0047): one line for every
 * spreadsheet row imported, naming the file, sheet and row and what it became.
 *
 * A row counts as imported before when either
 *   - the same file (by fingerprint), sheet and row is in the ledger, or
 *   - a line has the same list number (the owner's running number, column A)
 *     and the same name: the same row in an edited or re-saved copy of the
 *     file, whose fingerprint is new. A row with no list number is matched
 *     by the first rule only.
 * So a sheet cannot be imported twice, an edited note cannot cause a second
 * import, and another sheet of the owner's, with its own rows, does not
 * collide with this one (DECISIONS D165).
 */
final class ImportLedger
{
    private const TABLE = 'import_ledger';

    public function __construct(private readonly Database $db)
    {
    }

    /**
     * Where this row was imported before, in words ("DB Sample.xlsx, sheet
     * "Sarracenia", row 7, as SARR-000004"), or null when it was not.
     */
    public function importedBefore(SheetSource $source, SheetRow $row): ?string
    {
        $line = $this->db->fetchOne(
            'SELECT * FROM import_ledger WHERE file_fingerprint = ? AND sheet_name = ? AND row_number = ?',
            [$source->fingerprint, $source->sheetName, $row->rowNumber]
        );
        if ($line === null && $row->listNumber !== '') {
            foreach ($this->db->fetchAll('SELECT * FROM import_ledger WHERE list_number = ? ORDER BY id', [$row->listNumber]) as $candidate) {
                if (ParentName::key((string) $candidate['row_name']) === ParentName::key($row->name)) {
                    $line = $candidate;
                    break;
                }
            }
        }

        return $line === null ? null : self::describe($line);
    }

    /**
     * Write the line for one imported row. Called inside the transaction that made the records.
     */
    public function add(
        SheetSource $source,
        SheetRow $row,
        int $plantId,
        int $copyId,
        ?int $receiptId,
        ?int $reportId,
        int $importedBy
    ): void {
        $this->db->insert(self::TABLE, [
            'file_fingerprint' => $source->fingerprint,
            'file_name'        => $source->fileName,
            'sheet_name'       => $source->sheetName,
            'row_number'       => $row->rowNumber,
            'list_number'      => $row->listNumber,
            'row_name'         => $row->name,
            'plant_id'         => $plantId,
            'grower_copy_id'   => $copyId,
            'copy_receipt_id'  => $receiptId,
            'report_id'        => $reportId,
            'imported_by'      => $importedBy,
            'imported_at'      => Clock::now(),
        ]);
    }

    /** How many rows of this file and sheet are in the ledger. */
    public function countFor(SheetSource $source): int
    {
        return (int) $this->db->fetchValue(
            'SELECT COUNT(*) FROM import_ledger WHERE file_fingerprint = ? AND sheet_name = ?',
            [$source->fingerprint, $source->sheetName]
        );
    }

    /** @param array<string, mixed> $line */
    private static function describe(array $line): string
    {
        return sprintf(
            '%s, sheet "%s", row %d, as %s, on %s',
            $line['file_name'],
            $line['sheet_name'],
            $line['row_number'],
            RecordCode::format(Plant::CODE_PREFIX, (int) $line['plant_id']),
            substr((string) $line['imported_at'], 0, 10)
        );
    }
}
