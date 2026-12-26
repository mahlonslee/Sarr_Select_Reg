<?php

declare(strict_types=1);

namespace SarrSelectReg\Audit;

/**
 * The plain words for a change log's field, as the history pages show it
 * (D160, item 11).
 *
 * The change log stores the column a change was made to ("species_or_hybrid")
 * or a name built from it ("species_share:Flava", "trait:Lidless",
 * "receipt 4: received_as", "custom:wild_locale"). Those names stay as they
 * are in the table, old rows included; only the words shown are made here,
 * when a row is shown, so old rows read the same as new ones.
 */
final class FieldWords
{
    /** Columns whose words cannot be made from their name alone. */
    private const WORDS = [
        'hybrid_class'  => 'Hybrid class',
        'icps_name'     => 'ICPS name',
        'icps_note'     => 'ICPS publication',
        'backcross_to'  => 'Crossed back to',
        'acquired_date' => 'Received',
        'show_holder'   => 'Show holder\'s name',
        'show_source'   => 'Show who it came from',
    ];

    /** "species_share:Flava" → "Flava share"; "receipt 4: received_as" → "Receipt 4: received as". */
    public static function of(string $field): string
    {
        if (str_starts_with($field, 'species_share:')) {
            return substr($field, strlen('species_share:')) . ' share';
        }
        if (str_starts_with($field, 'trait:')) {
            return 'Trait: ' . substr($field, strlen('trait:'));
        }
        if (str_starts_with($field, 'custom:')) {
            return 'Custom field: ' . self::column(substr($field, strlen('custom:')), false);
        }
        if (preg_match('/^receipt (\d+)(?:: (.+))?$/', $field, $match) === 1) {
            return 'Receipt ' . $match[1] . (isset($match[2]) ? ': ' . self::column($match[2], false) : '');
        }

        return self::column($field, true);
    }

    /**
     * A column's name in words: "species_or_hybrid" → "Species or hybrid",
     * "from_user_id" → "From user". Lower case after a colon ($capital false).
     */
    private static function column(string $column, bool $capital): string
    {
        $words = self::WORDS[$column] ?? str_replace('_', ' ', preg_replace('/_id$/', '', $column) ?? $column);

        return $capital ? ucfirst($words) : lcfirst($words);
    }
}
