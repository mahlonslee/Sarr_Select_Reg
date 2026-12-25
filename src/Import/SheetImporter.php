<?php

declare(strict_types=1);

namespace SarrSelectReg\Import;

use SarrSelectReg\Collections\GrowerCopyRepository;
use SarrSelectReg\Collections\GrowerCopyService;
use SarrSelectReg\Collections\LaterReceiptService;
use SarrSelectReg\Core\App;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Plants\PlantService;
use SarrSelectReg\Reports\ReportKind;
use SarrSelectReg\Reports\ReportService;
use SarrSelectReg\Reports\ReportVisibility;
use SarrSelectReg\Users\User;

/**
 * Writes planned plants (PlannedPlant) into the database, for one member:
 * the holder, in whose name and collection every record is made.
 *
 * Every record is made through the services the site's own forms use, in the
 * order a member would do it by hand, so the same rules, the same IDs and the
 * same change log entries apply:
 *
 *   1. PlantService::createDirect()  the plant, with its makeup, traits, "Wild locale" and
 *                                    "Lineage note", "I grow this plant" ticked
 *   2. GrowerCopyService::update()   the first row: who it came from, when, Received as and Number received
 *   3. LaterReceiptService::add()    each later row of a joined plant, and any later receipt a row
 *                                    carries itself (the "Multiples" row 228)
 *   4. ReportService::addToCopy()    each row's note, public (D163 (3)); none for a row with no words
 *   5. GrowerCopyService::end()      when every row has a count of 0: the holding ended, "Passed on"
 *   6. ImportLedger::add()           one line a row: the file, sheet and row, and what it made
 *
 * A plant's rows are one transaction: a plant is imported whole or not at all,
 * and its ledger lines with it. The holder's name is shown on the plant
 * (D163 (2)); who it came from is not, until the holder ticks "Show who I
 * received this from" (the site's default).
 *
 * The site must have what the mapping names: the species and traits of
 * SheetMakeup and the two custom fields of LocaleCell. missingOnSite() lists
 * what it lacks; import() refuses until nothing is missing.
 */
final class SheetImporter
{
    public function __construct(
        private readonly Database $db,
        private readonly PlantService $plants,
        private readonly GrowerCopyService $growerCopies,
        private readonly GrowerCopyRepository $copies,
        private readonly LaterReceiptService $laterReceipts,
        private readonly ReportService $reports,
        private readonly SiteTerms $terms,
        private readonly ImportLedger $ledger
    ) {
    }

    /** The importer wired from the application's own services. */
    public static function forApp(App $app): self
    {
        return new self(
            $app->db(),
            $app->plantService(),
            $app->growerCopyService(),
            $app->growerCopyRepository(),
            $app->laterReceiptService(),
            $app->reportService(),
            new SiteTerms($app->plantMakeupService(), $app->plantTraitService(), $app->fieldValueService()),
            new ImportLedger($app->db())
        );
    }

    /**
     * What the site lacks for the mapping, in words: an empty list when the import can run.
     *
     * @return list<string>
     */
    public function missingOnSite(): array
    {
        return $this->terms->missing();
    }

    /**
     * Where one of the plant's rows was imported before (ImportLedger), or
     * null when none was. Only reads.
     */
    public function importedBefore(SheetSource $source, PlannedPlant $plant): ?string
    {
        foreach ($plant->records as $record) {
            $where = $this->ledger->importedBefore($source, $record->row->forLedger());
            if ($where !== null) {
                return 'row ' . $record->row->rowNumber . ' was imported before: ' . $where;
            }
        }

        return null;
    }

    /**
     * Make the plant, the collection record, its later receipts and the notes
     * of all the plant's rows, and write each row to the import ledger.
     *
     * @throws ValidationException when a service refuses a value (a name that is too long, say); nothing is saved then
     * @throws \RuntimeException   when the site lacks a species, trait or field the mapping names,
     *                             or a row was imported before
     */
    public function import(User $holder, PlannedPlant $planned, SheetSource $source): ImportedRecord
    {
        $missing = $this->terms->missing();
        if ($missing !== []) {
            throw new \RuntimeException('The site is not ready for the import: ' . implode(' ', $missing));
        }

        return $this->db->transaction(function () use ($holder, $planned, $source): ImportedRecord {
            // Checked again inside the transaction, so two runs at once cannot both import a row.
            $before = $this->importedBefore($source, $planned);
            if ($before !== null) {
                throw new \RuntimeException('Not imported: ' . $before . '.');
            }

            $plant = $this->plants->createDirect($holder, [
                'name'     => $planned->name(),
                'no_cross' => true,
                'grows_it' => true,
                'makeup'   => $this->terms->makeupInput($planned),
                'traits'   => $this->terms->traitsInput($planned),
            ], $this->terms->customInput($planned));

            $copy = $this->copies->findFor($plant->id, $holder->id)
                ?? throw new \LogicException('The plant ' . $plant->code() . ' was made without a collection record.');

            $first = $planned->first();
            $this->growerCopies->update($holder, $copy->id, [
                'acquired_date'   => self::dateBoxes($first->received),
                'from_name'       => $first->source,
                'show_holder'     => '1',
                'received_as'     => $first->kind->receivedAs(),
                'number_received' => self::number($first->numberReceived),
            ], []);

            foreach ($planned->records as $record) {
                $receiptId = $record === $first
                    ? null
                    : $this->addReceipt($holder, $copy->id, $record->kind, new PlannedReceipt($record->source, $record->numberReceived, $record->received));
                foreach ($record->laterReceipts as $later) {
                    $this->addReceipt($holder, $copy->id, $record->kind, $later);
                }
                $reportId = $this->addNote($holder, $copy->id, $record->noteDate, $planned->noteBodyOf($record));
                $this->ledger->add($source, $record->row->forLedger(), $plant->id, $copy->id, $receiptId, $reportId, $holder->id);
            }

            if ($planned->isPassedOn()) {
                $this->growerCopies->end($holder, $copy->id, [
                    'ended_date' => self::dateBoxes($first->received),
                    'ended_note' => PlannedRecord::PASSED_ON,
                ]);
            }

            return new ImportedRecord($planned, $plant->code(), $copy->id);
        });
    }

    /** A later receipt on the collection record; returns its id. */
    private function addReceipt(User $holder, int $copyId, RowKind $kind, PlannedReceipt $receipt): int
    {
        return $this->laterReceipts->add($holder, $copyId, [
            'received_date'   => self::dateBoxes($receipt->received),
            'received_as'     => $kind->receivedAs(),
            'number_received' => self::number($receipt->numberReceived),
            'from_name'       => $receipt->source,
        ])->id;
    }

    /** A public note on the collection record; returns its id, or null when there are no words for one. */
    private function addNote(User $holder, int $copyId, string $date, string $body): ?int
    {
        if ($body === '') {
            return null;
        }

        return $this->reports->addToCopy($holder, $copyId, ReportKind::Note, [
            'report_date' => self::dateBoxes($date),
            'body'        => $body,
            'visibility'  => ReportVisibility::Public->value,
        ], [])->id;
    }

    private static function number(?int $number): string
    {
        return $number === null ? '' : (string) $number;
    }

    /**
     * A 'Y-m-d' date as the year, month and day boxes of the site's date
     * input, which is what the services read; no boxes for no date.
     *
     * @return array<string, string>
     */
    private static function dateBoxes(?string $date): array
    {
        if ($date === null) {
            return [];
        }
        [$year, $month, $day] = explode('-', $date);

        return ['year' => $year, 'month' => (string) (int) $month, 'day' => (string) (int) $day];
    }
}
