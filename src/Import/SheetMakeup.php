<?php

declare(strict_types=1);

namespace SarrSelectReg\Import;

use SarrSelectReg\Plants\HybridClass;
use SarrSelectReg\Plants\TraitState;

/**
 * A row's makeup and traits, read from its cells into the site's own terms
 * (IMPORT_PLAN.md section 4; D163 (4) and (9)). Nothing here reads the
 * database: species are named by their fixed key in the list "Sarracenia
 * species" and traits by their label in "Plant traits"; SheetImporter finds
 * their ids on the site.
 *
 * - Pure / SH / CH: the hybrid class. Empty: no class.
 * - The nine species columns: a share such as 0.5 is 50%, rounded to the two
 *   decimals the site keeps (Excel stores 0.8749 as 0.87490000000000001).
 *   A "?" leaves that share out; SheetRowMapper keeps the "?" in the note.
 * - The four trait columns: 2, 1, 0.66, 0.5, 0.25 and "?" are the site's
 *   six trait states; 0 is "Not present (0%)" (see NOT_PRESENT).
 *
 * Any other value is refused (RowRefused), naming the row and the cell.
 */
final class SheetMakeup
{
    /**
     * The value of the state a trait cell of 0 maps to, "Not present (0%)"
     * (TraitState::NotPresent, added by import step 1).
     */
    public const NOT_PRESENT = TraitState::NotPresent->value;

    /** Column heading => the species' key in the list "Sarracenia species" (option_items.system_key). */
    public const SPECIES = [
        'Alata'       => 'alata',
        'Flava'       => 'flava',
        'Leuco.'      => 'leucophylla',
        'Minor'       => 'minor',
        'Psitt.'      => 'psittacina',
        'Purp.'       => 'purpurea',
        'Rubra'       => 'rubra',
        'Alabamensis' => 'alabamensis',   // "Rubra Alabamensis" on the site
        'Oreo'        => 'oreophila',
    ];

    /** Column heading => the trait's label in the list "Plant traits". */
    public const TRAITS = [
        'AF'       => 'Anthocyanin-free',
        'Lidless'  => 'Lidless',
        'Veinless' => 'Veinless',
        'Dwarf'    => 'Dwarf',
    ];

    private const CLASSES = [
        'pure' => HybridClass::PureSpecies,
        'sh'   => HybridClass::SimpleHybrid,
        'ch'   => HybridClass::ComplexHybrid,
    ];

    /** A trait cell, written as SheetMakeup::number() gives it => the state's value. */
    private const TRAIT_STATES = [
        '2'    => TraitState::Shows->value,        // homozygous, 200%
        '1'    => TraitState::Carrier->value,      // heterozygous, 100%
        '0.66' => TraitState::Possible66->value,
        '0.5'  => TraitState::Possible50->value,
        '0.25' => TraitState::Possible25->value,
        '?'    => TraitState::Unsure->value,
        '0'    => self::NOT_PRESENT,               // not present, 0%
    ];

    public const UNKNOWN = '?';

    /** @throws RowRefused for a class that is not Pure, SH or CH */
    public static function hybridClass(SheetRow $row): ?HybridClass
    {
        if ($row->hybridClass === '') {
            return null;
        }

        return self::CLASSES[strtolower($row->hybridClass)]
            ?? throw RowRefused::cell($row, 'Pure, Simple, or Complex Hybrid', $row->hybridClass, 'not Pure, SH or CH.');
    }

    /**
     * The species shares, in percent, by species key. "?" cells are left out.
     *
     * @return array<string, float> species key => percent
     * @throws RowRefused for a cell that is not a share from 0 to 1, or a column this class does not know
     */
    public static function shares(SheetRow $row): array
    {
        $shares = [];
        foreach ($row->species as $heading => $value) {
            $key = self::SPECIES[$heading] ?? throw RowRefused::cell($row, $heading, $value, 'a species column the import does not know.');
            if ($value === self::UNKNOWN) {
                continue;
            }
            if (!is_numeric($value) || (float) $value < 0 || (float) $value > 1) {
                throw RowRefused::cell($row, $heading, $value, 'a share must be a number from 0 to 1, or "?".');
            }
            $percent = round((float) $value * 100, 2);
            if ($percent > 0) {
                $shares[$key] = $percent;
            }
        }

        return $shares;
    }

    /**
     * The species columns that hold "?", by heading.
     *
     * @return list<string>
     */
    public static function unknownShares(SheetRow $row): array
    {
        return array_keys(array_filter($row->species, static fn (string $value): bool => $value === self::UNKNOWN));
    }

    /**
     * The traits, by the trait's label on the site.
     *
     * @return array<string, TraitState> trait label => state
     * @throws RowRefused for a value with no state (0.33, 0.75 ...)
     */
    public static function traits(SheetRow $row): array
    {
        $traits = [];
        foreach ($row->traits as $heading => $value) {
            $label = self::TRAITS[$heading] ?? throw RowRefused::cell($row, $heading, $value, 'a trait column the import does not know.');
            $stateValue = self::TRAIT_STATES[self::number($value)]
                ?? throw RowRefused::cell($row, $heading, $value, 'not one of 2, 1, 0.66, 0.5, 0.25, 0 or "?".');
            $traits[$label] = TraitState::from($stateValue);
        }

        return $traits;
    }

    /**
     * A number without the noise Excel stores ("0.50000000000000001" is
     * "0.5", "6.25E-2" is "0.0625"), to four decimals. Anything that is not a
     * number stays as written.
     */
    public static function number(string $value): string
    {
        if (!is_numeric($value)) {
            return $value;
        }
        $text = number_format((float) $value, 4, '.', '');

        return str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text;
    }
}
