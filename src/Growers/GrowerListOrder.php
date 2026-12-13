<?php

declare(strict_types=1);

namespace SarrSelectReg\Growers;

use SarrSelectReg\Core\SortColumn;
use SarrSelectReg\Core\SortDirection;
use SarrSelectReg\Core\SortOrder;

/**
 * The columns the Growers list (/growers) can be sorted by, clicking their
 * headings (D178, as the Plants list does, D175). The SQL each one sorts by
 * is GrowerRepository::orderBy(). Every column of the list is sortable.
 */
final class GrowerListOrder
{
    /** The list's own order, by name, in the form of SortOrder::toText(). */
    public const DEFAULT = 'name';

    /**
     * The order the address asks for (?sort=-holdings,name).
     *
     * @param string $text the address value ('' for by name)
     */
    public static function from(string $text): SortOrder
    {
        $ascending = SortDirection::Ascending;
        $descending = SortDirection::Descending;
        // The four numbers show the most first on a first click, and Joined the newest:
        // what a visitor most likely wants at the top.
        $count = static fn (string $name, string $label): SortColumn
            => new SortColumn($name, $label, $descending, 'fewest first', 'most first');

        return new SortOrder([
            new SortColumn('name', 'Name', $ascending, 'A to Z', 'Z to A'),
            new SortColumn('zone', 'Growing zone', $ascending, 'A to Z', 'Z to A'),
            new SortColumn('location', 'Where they grow', $ascending, 'A to Z', 'Z to A'),
            new SortColumn('joined', 'Joined', $descending, 'oldest first', 'newest first'),
            $count('records', 'Records added'),
            $count('holdings', 'Plants held'),
            $count('reports', 'Reports'),
            $count('photos', 'Photos'),
        ], self::DEFAULT, $text);
    }
}
