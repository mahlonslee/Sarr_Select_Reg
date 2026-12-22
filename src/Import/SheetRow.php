<?php

declare(strict_types=1);

namespace SarrSelectReg\Import;

/**
 * One row of the owner's spreadsheet, exactly as it was written: a plant or a
 * batch of seed the owner received. Every value is the cell's text with the
 * spaces at its ends taken off, and '' for an empty cell. Nothing is
 * interpreted here; that is SheetRowMapper's work.
 *
 * Built by SarraceniaSheet, which knows the columns.
 */
final class SheetRow
{
    /**
     * @param int                   $rowNumber    the row in the sheet, as Excel shows it
     * @param string                $listNumber   the owner's own running number (column A)
     * @param string                $hybridClass  "Pure", "SH" (simple hybrid) or "CH" (complex hybrid)
     * @param string                $type         "Division", "Seed", "?" ...
     * @param string                $dateReceived "2025-02-13" for a real date, otherwise the text that was typed
     * @param string                $count        how many were received
     * @param array<string, string> $species      column heading => share, filled cells only ("Flava" => "0.5")
     * @param array<string, string> $traits       column heading => value, filled cells only ("AF" => "2")
     */
    public function __construct(
        public readonly int $rowNumber,
        public readonly string $listNumber,
        public readonly string $name,
        public readonly string $hybridClass,
        public readonly string $locale,
        public readonly string $type,
        public readonly string $source,
        public readonly string $dateReceived,
        public readonly string $count,
        public readonly string $notes,
        public readonly array $species,
        public readonly array $traits
    ) {
    }

    /** What the import ledger keeps of this row. */
    public function forLedger(): LedgerRow
    {
        return new LedgerRow($this->rowNumber, $this->listNumber, $this->name);
    }
}
