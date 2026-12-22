<?php

declare(strict_types=1);

namespace SarrSelectReg\GrowerSheets;

/**
 * A row of the sheet with what the check found: a problem that stops it, an
 * import before this one, plants it may already be, and what is to be done
 * with it.
 */
final class CheckedRow
{
    public readonly RowChoice $choice;

    /**
     * @param string|null      $problem        why the row cannot be imported, or null
     * @param string|null      $importedBefore where this row was imported before (Import\ImportLedger), or null
     * @param list<KnownPlant> $plants         plants on the site with its name
     * @param int|null         $sameAsRow      an earlier row of the sheet with its name, or null
     * @param string|null      $chosen         what the member chose, or null when they have not
     */
    public function __construct(
        public readonly ReadRow $row,
        public readonly ?string $problem,
        public readonly ?string $importedBefore,
        public readonly array $plants,
        public readonly ?int $sameAsRow,
        ?string $chosen
    ) {
        $this->choice = $this->choiceFrom($chosen);
    }

    /** Can anything be made of the row at all? */
    public function canBeImported(): bool
    {
        return $this->problem === null && $this->importedBefore === null;
    }

    /** May the row be a plant that is recorded already, so that the member has to say? */
    public function isPossibleDuplicate(): bool
    {
        return $this->plants !== [] || $this->sameAsRow !== null;
    }

    public function willBeImported(): bool
    {
        return !$this->choice->isLeftOut();
    }

    /**
     * What the member can choose, by RowChoice value; only leaving out for a row that cannot be imported.
     *
     * @return array<string, string>
     */
    public function options(): array
    {
        $options = [RowChoice::leaveOut()->value => 'Leave out'];
        if (!$this->canBeImported()) {
            return $options;
        }
        foreach ($this->plants as $plant) {
            if (!$plant->isInOwnCollection) {
                $options[RowChoice::existing($plant->id)->value] = 'Add ' . $plant->code() . ' to my collection';
            }
        }

        return $options + [RowChoice::newPlant()->value => 'Make a new plant record'];
    }

    /** The member's choice while it is still on offer; otherwise a new plant, but left out when it may be a duplicate (D234). */
    private function choiceFrom(?string $chosen): RowChoice
    {
        $choice = $chosen !== null && isset($this->options()[$chosen]) ? RowChoice::tryFrom($chosen) : null;
        $unasked = $this->canBeImported() && !$this->isPossibleDuplicate() ? RowChoice::newPlant() : RowChoice::leaveOut();

        return $choice ?? $unasked;
    }
}
