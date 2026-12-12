<?php

declare(strict_types=1);

namespace SarrSelectReg\Core;

/**
 * Which way one column of a list is sorted (see SortOrder). The values are
 * the words of the HTML aria-sort attribute, so a template can use them as
 * they are.
 */
enum SortDirection: string
{
    case Ascending = 'ascending';
    case Descending = 'descending';

    /** The other way round: what a second click on the same heading asks for. */
    public function flipped(): self
    {
        return $this === self::Ascending ? self::Descending : self::Ascending;
    }

    /** The SQL keyword. */
    public function sql(): string
    {
        return $this === self::Ascending ? 'ASC' : 'DESC';
    }
}
