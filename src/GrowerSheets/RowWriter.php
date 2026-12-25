<?php

declare(strict_types=1);

namespace SarrSelectReg\GrowerSheets;

use SarrSelectReg\Collections\GrowerCopy;
use SarrSelectReg\Collections\GrowerCopyRepository;
use SarrSelectReg\Collections\GrowerCopyService;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Import\ImportLedger;
use SarrSelectReg\Import\LedgerRow;
use SarrSelectReg\Import\SheetSource;
use SarrSelectReg\Plants\PlantService;
use SarrSelectReg\Reports\ReportKind;
use SarrSelectReg\Reports\ReportService;
use SarrSelectReg\Reports\ReportVisibility;
use SarrSelectReg\Users\User;

/**
 * Writes one row of a member's sheet, in the member's own name, through the
 * services the site's forms use and in the order a member would do it by
 * hand. So the same rules, IDs and change log entries apply:
 *
 *   1. PlantService::createDirect()  a new plant with "I grow this plant" ticked,
 *      or GrowerCopyService::add()   "I grow this plant" on one the site has. That plant's
 *                                    own details are left as they are: they may be someone else's.
 *   2. GrowerCopyService::update()   where it came from, when, as what and how many
 *   3. ReportService::addToCopy()    the note, when there are words for one
 *   4. ImportLedger::add()           the row, so the same file never makes it twice
 *
 * It runs inside the transaction of SheetImportService and opens none itself.
 */
final class RowWriter
{
    public function __construct(
        private readonly PlantService $plants,
        private readonly GrowerCopyService $growerCopies,
        private readonly GrowerCopyRepository $copies,
        private readonly ReportService $reports,
        private readonly ImportLedger $ledger
    ) {
    }

    /** @throws ValidationException when the site's rules refuse a value */
    public function write(User $member, ReadRow $row, RowChoice $choice, SheetSource $source, ReportVisibility $noteVisibility): void
    {
        $plantId = $choice->existingPlantId();
        $copy = $plantId === null ? $this->newPlant($member, $row) : $this->growerCopies->add($member, $plantId);

        if ($row->receipt !== []) {
            $this->growerCopies->update($member, $copy->id, $row->receipt, []);
        }
        $report = $row->note === '' ? null : $this->reports->addToCopy($member, $copy->id, ReportKind::Note, [
            'report_date' => $row->noteDate,
            'body'        => $row->note,
            'visibility'  => $noteVisibility->value,
        ], []);

        $this->ledger->add($source, self::ledgerRow($row), $copy->plantId, $copy->id, null, $report?->id, $member->id);
    }

    /** Where the row was imported before, in words, or null. */
    public function importedBefore(SheetSource $source, ReadRow $row): ?string
    {
        return $this->ledger->importedBefore($source, self::ledgerRow($row));
    }

    private function newPlant(User $member, ReadRow $row): GrowerCopy
    {
        $plant = $this->plants->createDirect($member, $row->plant, $row->custom);

        return $this->copies->findFor($plant->id, $member->id)
            ?? throw new \LogicException($plant->code() . ' was made without a collection record.');
    }

    /** No list number: those are the owner's own sheets', and another grower's row 12 is not theirs. */
    private static function ledgerRow(ReadRow $row): LedgerRow
    {
        return new LedgerRow($row->number, '', $row->name);
    }
}
