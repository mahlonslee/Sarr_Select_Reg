<?php

declare(strict_types=1);

namespace SarrSelectReg\Import;

use SarrSelectReg\Plants\HybridClass;
use SarrSelectReg\Plants\TraitState;

/**
 * What one row of the spreadsheet will become on the site, worked out by
 * SheetRowMapper and written by SheetImporter (IMPORT_PLAN.md section 4):
 *
 *   - a plant record named $plantName, with no recorded parents, its makeup
 *     ($hybridClass, $shares), its traits, and the custom text fields
 *     "Wild locale" and "Lineage note"
 *   - a record of it in the holder's collection: received from $source on
 *     $received, Received as $kind, $numberReceived; ended "Passed on" when
 *     $passedOn; with any $laterReceipts
 *   - one public note on that record, dated $noteDate, holding $noteBody
 *     (no note when $noteBody is '': the row had no words for one)
 *
 * Rows of one name are joined into one plant by RowJoiner (PlannedPlant):
 * then the first row makes the record and each later row becomes a later
 * receipt on it, with its own note.
 *
 * $remarks lists what did not fit and what was done about it, for the report
 * the owner reads. An empty list means the row fitted as it stood.
 */
final class PlannedRecord
{
    /** The words an ended holding is ended with (a count of 0, D163 (6)). */
    public const PASSED_ON = 'Passed on';

    /**
     * @param string|null                $received       'Y-m-d', or null when the sheet gives no usable date
     * @param int|null                   $numberReceived "Number received", or null for none (empty, or 0)
     * @param array<string, float>       $shares         species key => percent (SheetMakeup::SPECIES)
     * @param array<string, TraitState>  $traits         trait label => state (SheetMakeup::TRAITS)
     * @param list<PlannedReceipt>       $laterReceipts
     * @param string                     $noteDate       'Y-m-d': the date received, or today when there is none
     * @param string                     $noteBody       the note's words, '' for no note
     * @param list<string>               $remarks
     */
    public function __construct(
        public readonly SheetRow $row,
        public readonly RowKind $kind,
        public readonly string $plantName,
        public readonly string $source,
        public readonly ?string $received,
        public readonly ?int $numberReceived,
        public readonly bool $passedOn,
        public readonly ?HybridClass $hybridClass,
        public readonly array $shares,
        public readonly array $traits,
        public readonly ?string $wildLocale,
        public readonly ?string $lineageNote,
        public readonly array $laterReceipts,
        public readonly string $noteDate,
        public readonly string $noteBody,
        public readonly array $remarks
    ) {
    }
}
