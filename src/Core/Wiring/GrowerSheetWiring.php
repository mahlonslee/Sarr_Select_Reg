<?php

declare(strict_types=1);

namespace SarrSelectReg\Core\Wiring;

use SarrSelectReg\GrowerSheets\ColumnTargets;
use SarrSelectReg\GrowerSheets\ImportAccess;
use SarrSelectReg\GrowerSheets\PlantNameRepository;
use SarrSelectReg\GrowerSheets\RowWriter;
use SarrSelectReg\GrowerSheets\SheetDraftRepository;
use SarrSelectReg\GrowerSheets\SheetImportService;
use SarrSelectReg\Import\ImportLedger;
use SarrSelectReg\Settings\Setting;

/**
 * The wiring of importing a member's own spreadsheet (DECISIONS D233 to D235).
 *
 * Part of Core\App, which uses this trait; it is not used anywhere else.
 * `$this` is always the App, so these methods call its other factories
 * (db(), settings(), and those of the other traits in this folder).
 */
trait GrowerSheetWiring
{
    /** Who may import. Apart from the service, so a page that only shows the link does no other work. */
    public function importAccess(): ImportAccess
    {
        return new ImportAccess($this->settings()->bool(Setting::MembersMayImport));
    }

    /** What a column of a sheet can be matched to on this site. */
    public function columnTargets(): ColumnTargets
    {
        return new ColumnTargets($this->plantMakeupService(), $this->plantTraitService(), $this->fieldValueService());
    }

    public function sheetImportService(): SheetImportService
    {
        return new SheetImportService(
            $this->db(),
            $this->importAccess(),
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
