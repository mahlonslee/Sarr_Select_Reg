<?php

declare(strict_types=1);

namespace SarrSelectReg\Import;

use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Users\User;

/**
 * One run of the import over a sheet's rows: map every row (SheetRowMapper),
 * join rows of one name into plants (RowJoiner), then import each plant
 * (SheetImporter) unless the import ledger has it already. Every row ends in
 * exactly one ImportOutcome line, so the report accounts for every row.
 */
final class ImportRun
{
    /**
     * The plants the rows make, and the refused rows: each row is in exactly one of the two.
     *
     * @param list<SheetRow> $rows
     * @param string         $today 'Y-m-d', the date for a note whose row has no usable date
     * @return array{plants: list<PlannedPlant>, refused: list<ImportOutcome>}
     */
    public static function plan(array $rows, string $today): array
    {
        $mapper = new SheetRowMapper($today);
        $records = [];
        $refused = [];
        foreach ($rows as $row) {
            try {
                $records[] = $mapper->plan($row);
            } catch (RowRefused $refusal) {
                // A value with no rule: the row is left out whole and reported, never guessed at.
                $refused[] = ImportOutcome::refused($refusal);
            }
        }
        $joined = RowJoiner::join($records);
        foreach ($joined['refused'] as $refusal) {
            $refused[] = ImportOutcome::refused($refusal);
        }

        return ['plants' => $joined['plants'], 'refused' => $refused];
    }

    /**
     * Import each plant, or (a dry run) only say what would be made.
     *
     * @param list<PlannedPlant> $plants
     * @return list<ImportOutcome> one per plant, in the order given
     */
    public static function import(SheetImporter $importer, User $holder, SheetSource $source, array $plants, bool $dryRun): array
    {
        $outcomes = [];
        foreach ($plants as $plant) {
            $outcomes[] = self::importOne($importer, $holder, $source, $plant, $dryRun);
        }

        return $outcomes;
    }

    private static function importOne(SheetImporter $importer, User $holder, SheetSource $source, PlannedPlant $plant, bool $dryRun): ImportOutcome
    {
        $before = $importer->importedBefore($source, $plant);
        if ($before !== null) {
            return new ImportOutcome(ImportOutcome::SKIPPED, $plant->rowNumbers(), $plant, $before);
        }
        if ($dryRun) {
            return new ImportOutcome(ImportOutcome::PLANNED, $plant->rowNumbers(), $plant, '');
        }

        try {
            $made = $importer->import($holder, $plant, $source);

            return new ImportOutcome(ImportOutcome::IMPORTED, $plant->rowNumbers(), $plant, $made->plantCode . ', /copies/' . $made->copyId);
        } catch (ValidationException $error) {
            // A value the site's own rules refuse: the plant is left out whole and reported.
            return new ImportOutcome(ImportOutcome::FAILED, $plant->rowNumbers(), $plant, implode(' ', $error->errors()));
        }
    }
}
