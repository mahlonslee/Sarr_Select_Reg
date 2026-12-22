<?php

declare(strict_types=1);

namespace SarrSelectReg\GrowerSheets;

use SarrSelectReg\Reports\ReportVisibility;

/**
 * What the member answered on the "Match the columns" page.
 */
final class SheetAnswers
{
    /**
     * @param array<string, string> $matches         column => target key (ColumnTargets); a column left out is not here
     * @param bool                  $dayFirst        "3/4/2024" is 3 April, not March 4
     * @param ReportVisibility      $noteVisibility  who can read the notes the import makes
     */
    public function __construct(
        public readonly array $matches,
        public readonly bool $dayFirst,
        public readonly ReportVisibility $noteVisibility
    ) {
    }

    /** The column matched to a target that takes one, or null. */
    public function columnOf(string $target): ?string
    {
        $column = array_search($target, $this->matches, true);

        return $column === false ? null : (string) $column;
    }

    /** @return list<string> every column matched to the target */
    public function columnsOf(string $target): array
    {
        return array_map(strval(...), array_keys($this->matches, $target, true));
    }

    /** @return array{matches: array<string, string>, day_first: bool, notes: string} */
    public function toArray(): array
    {
        return ['matches' => $this->matches, 'day_first' => $this->dayFirst, 'notes' => $this->noteVisibility->value];
    }

    /** @param array<mixed> $stored what toArray() gave */
    public static function fromArray(array $stored): self
    {
        return new self($stored['matches'], $stored['day_first'], ReportVisibility::from($stored['notes']));
    }
}
