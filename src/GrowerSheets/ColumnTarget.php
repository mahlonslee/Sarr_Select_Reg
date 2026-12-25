<?php

declare(strict_types=1);

namespace SarrSelectReg\GrowerSheets;

/**
 * One thing a column of a spreadsheet can be matched to, such as "Plant name"
 * or "Share of Flava". The list of them is ColumnTargets.
 */
final class ColumnTarget
{
    /**
     * @param string       $key      what the form sends and SheetAnswers keeps: 'name', 'species:12', 'field:wild_locale'
     * @param string       $group    the heading it stands under in the dropdown
     * @param list<string> $guesses  column headings that propose it, as ColumnTargets::plain() writes them
     * @param bool         $severalColumns true when more than one column may be matched to it
     */
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly string $group,
        public readonly array $guesses = [],
        public readonly bool $severalColumns = false
    ) {
    }
}
