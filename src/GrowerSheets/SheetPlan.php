<?php

declare(strict_types=1);

namespace SarrSelectReg\GrowerSheets;

use SarrSelectReg\Core\Text;

/**
 * Every row of the sheet being imported, checked: what the "Check the rows"
 * and "Confirm" pages show, and what an import does.
 */
final class SheetPlan
{
    /** @param list<CheckedRow> $rows in sheet order */
    public function __construct(public readonly array $rows)
    {
    }

    /** @return list<CheckedRow> rows that may be a plant recorded already */
    public function toDecide(): array
    {
        return $this->only(static fn (CheckedRow $row): bool => $row->canBeImported() && $row->isPossibleDuplicate());
    }

    /** @return list<CheckedRow> rows with a problem */
    public function withProblems(): array
    {
        return $this->only(static fn (CheckedRow $row): bool => $row->importedBefore === null && $row->problem !== null);
    }

    /** @return list<CheckedRow> rows an earlier import made */
    public function importedBefore(): array
    {
        return $this->only(static fn (CheckedRow $row): bool => $row->importedBefore !== null);
    }

    /** @return list<CheckedRow> the rest: nothing stands in their way */
    public function ready(): array
    {
        return $this->only(static fn (CheckedRow $row): bool => $row->canBeImported() && !$row->isPossibleDuplicate());
    }

    /** @return list<CheckedRow> what the import will make, as chosen now */
    public function toImport(): array
    {
        return $this->only(static fn (CheckedRow $row): bool => $row->willBeImported());
    }

    public function newPlants(): int
    {
        return count($this->only(static fn (CheckedRow $row): bool => $row->choice->isNewPlant()));
    }

    public function addedPlants(): int
    {
        return count($this->only(static fn (CheckedRow $row): bool => $row->choice->existingPlantId() !== null));
    }

    /** What the import makes: "3 new plant records, and 1 plant added to your collection". */
    public function inWords(): string
    {
        $new = $this->newPlants();
        $added = $this->addedPlants();
        $parts = array_filter([
            $new === 0 ? '' : Text::number($new) . ($new === 1 ? ' new plant record' : ' new plant records') . ' in your collection',
            $added === 0 ? '' : Text::number($added) . ($added === 1 ? ' plant' : ' plants') . ' of the registry added to your collection',
        ]);

        return $parts === [] ? 'nothing' : implode(', and ', $parts);
    }

    /**
     * A mark of exactly what the import would do. The confirm page sends it
     * back, so what is made is what the member was shown: when a plant with
     * one of the names was added meanwhile, or a choice changed in another
     * tab, the mark differs and the member looks again.
     */
    public function mark(): string
    {
        return hash('sha256', serialize($this->rows));
    }

    /**
     * @param callable(CheckedRow): bool $test
     * @return list<CheckedRow>
     */
    private function only(callable $test): array
    {
        return array_values(array_filter($this->rows, $test));
    }
}
