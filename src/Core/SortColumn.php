<?php

declare(strict_types=1);

namespace SarrSelectReg\Core;

/**
 * One column a list can be sorted by (see SortOrder): its name in the
 * address, its heading, the way a first click sorts it, and how each way
 * is said in the line above the list ("A to Z", "newest first").
 *
 * Which SQL a column sorts by is not here: the list's repository maps each
 * name to an expression of its own, so no text from the address ever
 * reaches the SQL.
 */
final class SortColumn
{
    /**
     * @param string        $name           the column's name in the address (a-z and _ only)
     * @param string        $label          the column's heading, as the visitor sees it
     * @param SortDirection $firstDirection the way a first click on the heading sorts
     * @param string        $ascendingWords how sorting ascending reads ("A to Z", "oldest first")
     * @param string        $descendingWords how sorting descending reads ("Z to A", "newest first")
     */
    public function __construct(
        public readonly string $name,
        public readonly string $label,
        public readonly SortDirection $firstDirection,
        public readonly string $ascendingWords,
        public readonly string $descendingWords
    ) {
        if (preg_match('/\A[a-z_]+\z/', $name) !== 1) {
            throw new \InvalidArgumentException('A sort column needs a plain name (a-z and _ only).');
        }
    }

    /** How sorting this column the given way reads: "Name (A to Z)". */
    public function describe(SortDirection $direction): string
    {
        $words = $direction === SortDirection::Ascending ? $this->ascendingWords : $this->descendingWords;

        return $this->label . ' (' . $words . ')';
    }
}
