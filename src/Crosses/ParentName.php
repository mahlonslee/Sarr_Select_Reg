<?php

declare(strict_types=1);

namespace SarrSelectReg\Crosses;

use SarrSelectReg\Core\Text;

/**
 * A parent typed as a name ("S. flava var. rubricaulis", "OP", ...).
 *
 * Two forms of the same name:
 *   clean()  what is stored and shown: spaces tidied, otherwise as typed
 *   key()    what is compared, so small typing differences still match
 *
 * The key is stored next to the name, and a UNIQUE rule on the keys stops a
 * cross being recorded twice (see migration 0007).
 */
final class ParentName
{
    public const MAX_LENGTH = 150;

    /**
     * Keys of the names that stand for no plant in particular, which the
     * forms suggest typing when a parent is not known (key() form).
     */
    private const NO_PLANT = ['unknown', '?', 'op', 'o.p.', 'open pollinated', 'open-pollinated'];

    /** Trim, and turn runs of spaces, tabs or line breaks into one space. */
    public static function clean(string $name): string
    {
        return Text::oneLine($name);
    }

    /**
     * The comparable form of a name:
     * - lower case ("S. Flava" matches "s. flava")
     * - single spaces
     * - a lone "x" between words is the hybrid sign "×" ("a x b" matches "a × b")
     * - no spaces just inside brackets ("( a × b )" matches "(a × b)")
     */
    public static function key(string $name): string
    {
        $key = mb_strtolower(self::clean($name));
        $key = (string) preg_replace('/(?<=\s)x(?=\s)/u', '×', $key);

        return (string) preg_replace(['/\(\s+/u', '/\s+\)/u'], ['(', ')'], $key);
    }

    /** True for "unknown", "OP", "open pollinated" and the like: a parent that is no one plant. */
    public static function namesNoPlant(string $name): bool
    {
        return in_array(self::key($name), self::NO_PLANT, true);
    }
}
