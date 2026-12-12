<?php

declare(strict_types=1);

namespace SarrSelectReg\Core;

/**
 * Which slice of a long list one page shows.
 *
 * A repository counts the matching rows, then fetches perPage rows starting at
 * offset(); templates/partials/pagination.php draws the Previous / Next links.
 * A page number past the end is treated as the last page, so an old link
 * still shows something after the list has shrunk.
 */
final class Pagination
{
    /** The page shown, from 1 to pageCount. */
    public readonly int $page;

    /** How many pages there are; 1 even when the list is empty. */
    public readonly int $pageCount;

    public function __construct(int $requestedPage, public readonly int $perPage, public readonly int $total)
    {
        if ($perPage < 1 || $total < 0) {
            throw new \InvalidArgumentException('A page holds at least one row, and a list cannot have fewer than none.');
        }

        $this->pageCount = max(1, (int) ceil($total / $perPage));
        $this->page = min(max(1, $requestedPage), $this->pageCount);
    }

    /**
     * The page number in an address (?page=3). Anything that is not a plain
     * number from 1 to 999999 gives page 1.
     */
    public static function pageFrom(string $text): int
    {
        return preg_match('/\A[1-9]\d{0,5}\z/', $text) === 1 ? (int) $text : 1;
    }

    /** How many rows to skip (SQL OFFSET). */
    public function offset(): int
    {
        return ($this->page - 1) * $this->perPage;
    }

    /** Position in the whole list of the first row on this page, counting from 1 (0 when empty). */
    public function firstItem(): int
    {
        return $this->total === 0 ? 0 : $this->offset() + 1;
    }

    /** Position in the whole list of the last row on this page. */
    public function lastItem(): int
    {
        return min($this->total, $this->offset() + $this->perPage);
    }

    public function hasPrevious(): bool
    {
        return $this->page > 1;
    }

    public function hasNext(): bool
    {
        return $this->page < $this->pageCount;
    }
}
