<?php

declare(strict_types=1);

namespace SarrSelectReg\Import;

/**
 * What the import ledger keeps of a spreadsheet row: where it stands and the
 * name typed in it. Every kind of import gives its rows to ImportLedger this way.
 */
final class LedgerRow
{
    /**
     * @param int    $rowNumber  the row in the sheet, as Excel shows it
     * @param string $listNumber the running number the owner's own sheets have, '' for a sheet without one
     * @param string $name       the name as typed in the sheet
     */
    public function __construct(
        public readonly int $rowNumber,
        public readonly string $listNumber,
        public readonly string $name
    ) {
    }
}
