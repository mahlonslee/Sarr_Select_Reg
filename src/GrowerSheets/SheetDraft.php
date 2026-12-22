<?php

declare(strict_types=1);

namespace SarrSelectReg\GrowerSheets;

use SarrSelectReg\Import\SheetSource;

/**
 * A member's import between its pages: the sheets of the uploaded file and
 * what the member has answered so far (table sheet_drafts).
 */
final class SheetDraft
{
    /**
     * @param list<SheetTable>   $tables   every sheet of the file
     * @param SheetAnswers|null  $answers  null until the columns are matched
     * @param array<int, string> $problems row number => why it cannot be imported, from the rehearsal
     * @param array<int, string> $choices  row number => RowChoice value
     */
    public function __construct(
        public readonly SheetSource $source,
        public readonly array $tables,
        public readonly ?SheetAnswers $answers,
        public readonly array $problems,
        public readonly array $choices
    ) {
    }

    /** The sheet being imported. */
    public function table(): SheetTable
    {
        return self::named($this->tables, $this->source->sheetName)
            ?? throw new \LogicException('The draft has no sheet "' . $this->source->sheetName . '".');
    }

    /** @param list<SheetTable> $tables */
    public static function named(array $tables, string $name): ?SheetTable
    {
        foreach ($tables as $table) {
            if ($table->name === $name) {
                return $table;
            }
        }

        return null;
    }
}
