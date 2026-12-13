<?php

declare(strict_types=1);

namespace SarrSelectReg\Crosses;

use SarrSelectReg\Core\SortColumn;
use SarrSelectReg\Core\SortDirection;
use SarrSelectReg\Core\SortOrder;

/**
 * The columns the Crosses list (/crosses) can be sorted by, clicking their
 * headings (D178, as the Plants list does, D175). The SQL each one sorts by
 * is DirectionalCrossRepository::overviewOrderBy().
 *
 * The photo column has no order to sort by, and the Reciprocal column is a
 * link to another cross, so neither is sortable.
 */
final class CrossListOrder
{
    /** The list's own order, newest cross first, in the form of SortOrder::toText(). */
    public const DEFAULT = '-id';

    /**
     * The order the address asks for (?sort=-growouts,parents).
     *
     * @param string $text the address value ('' for newest first)
     */
    public static function from(string $text): SortOrder
    {
        $ascending = SortDirection::Ascending;
        $descending = SortDirection::Descending;

        return new SortOrder([
            new SortColumn('id', 'ID', $ascending, 'lowest first', 'highest first'),
            new SortColumn('parents', 'Parents', $ascending, 'A to Z', 'Z to A'),
            // The counts show the busiest crosses first on a first click: those most likely sought.
            new SortColumn('seed_crosses', 'Seed Crosses', $descending, 'fewest first', 'most first'),
            new SortColumn('growouts', 'Growouts', $descending, 'fewest first', 'most first'),
            new SortColumn('added_by', 'Added by', $ascending, 'A to Z', 'Z to A'),
            new SortColumn('added', 'Added', $descending, 'oldest first', 'newest first'),
        ], self::DEFAULT, $text);
    }
}
