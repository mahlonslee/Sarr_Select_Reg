<?php

declare(strict_types=1);

namespace SarrSelectReg\Import;

/**
 * What a row of the spreadsheet is, read from its "Type" column; it becomes
 * the collection record's "Received as" (IMPORT_PLAN.md section 4; D163 (5),
 * (10) and the owner's "keep as Seed").
 *
 * - Division: a piece of an existing plant ("Division", "Divisions").
 * - Seed: seed ("Seed"). Still one plant record, with its count.
 * - Unsure: anything else ("?", "Seed?"), unless the owner settles it in the
 *   sheet. The cell's own words are kept in the note.
 */
enum RowKind: string
{
    case Division = 'division';
    case Seed = 'seed';
    case Unsure = 'unsure';

    /** Read the "Type" cell; capitals do not matter. */
    public static function fromSheet(string $type): self
    {
        return match (strtolower(trim($type))) {
            'division', 'divisions' => self::Division,
            'seed'                  => self::Seed,
            default                 => self::Unsure,
        };
    }

    /**
     * The choice of "Received as" (Collections\ReceivedAs) by its fixed key
     * in the list: 'division', 'seed' and 'unsure' are three of its keys
     * (migration 0042).
     */
    public function receivedAs(): string
    {
        return $this->value;
    }

    public function label(): string
    {
        return match ($this) {
            self::Division => 'Division',
            self::Seed     => 'Seed',
            self::Unsure   => 'Unsure',
        };
    }
}
