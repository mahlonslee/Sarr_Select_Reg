<?php

declare(strict_types=1);

namespace SarrSelectReg\Core;

/**
 * Names in the order a person counts them, not the order of their letters:
 * "Load User 2" before "Load User 10". A number anywhere in the name counts
 * as a number, zeros in front of it are passed over ("007" is 7), and
 * capitals make no difference.
 *
 * SQL sorts by it too: Database gives compare() to SQLite as the collation
 * NAME, so a query can say
 *
 *     ORDER BY u.display_name COLLATE natural_nocase
 *
 * Only for ORDER BY. An index or a table must not use the collation: it
 * exists only while the site has the database open, so another SQLite
 * program could not read such an index.
 */
final class NaturalOrder
{
    /** The collation's name in SQL. (NATURAL alone is a word of SQL's own.) */
    public const NAME = 'natural_nocase';

    /**
     * Negative when $one comes first, positive when $other does, 0 when they
     * differ in capitals at most.
     */
    public static function compare(string $one, string $other): int
    {
        // Names the first comparison finds equal ("Bea 7" and "Bea 007") still need an order of their own.
        return strnatcasecmp(self::withoutLeadingZeros($one), self::withoutLeadingZeros($other))
            ?: strcasecmp($one, $other);
    }

    /**
     * strnatcasecmp() reads digits that start with a zero as a fraction, so
     * "007" would come before "1".
     */
    private static function withoutLeadingZeros(string $name): string
    {
        return str_contains($name, '0') ? (string) preg_replace('/(?<!\d)0+(?=\d)/', '', $name) : $name;
    }
}
