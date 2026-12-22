<?php

declare(strict_types=1);

namespace SarrSelectReg\Core\Wiring;

use SarrSelectReg\GrowerSheets\ColumnTargets;
use SarrSelectReg\GrowerSheets\PlantNameRepository;
use SarrSelectReg\GrowerSheets\RowWriter;
use SarrSelectReg\GrowerSheets\SheetDraftRepository;
use SarrSelectReg\GrowerSheets\SheetImportService;
use SarrSelectReg\Import\ImportLedger;

/**
 * The wiring of importing a member's own spreadsheet (DECISIONS D233 to D235).
 *
 * Part of Core\App, which uses this trait; it is not used anywhere else.
 * `$this` is always the App, so these methods call its other factories
 * (db() and those of the other traits in this folder).
 */
trait GrowerSheetWiring
{
    /** What a column of a sheet can be matched to on this site. */
    public function columnTargets(): ColumnTargets
    {
        return new ColumnTargets($this->plantMakeupService(), $this->plantTraitService(), $this->fieldValueService());
    }

    public function sheetImportService(): SheetImportService
    {
        return new SheetImportService(
            $this->db(),
            new SheetDraftRepository($this->db()),
            $this->columnTargets(),
            new PlantNameRepository($this->db()),
            new RowWriter(
                $this->plantService(),
                $this->growerCopyService(),
                $this->growerCopyRepository(),
                $this->reportService(),
                new ImportLedger($this->db())
            ),
            $this->receivedAs()
        );
    }
}
