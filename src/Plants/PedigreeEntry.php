<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

use SarrSelectReg\Crosses\ParentName;

/**
 * One parent on the Pedigree page (D236): what was typed for it, the plant
 * record it leads to, and the entries of that plant's own parents.
 */
final class PedigreeEntry
{
    /**
     * @param string              $typedName the parent as typed on the plant or its cross
     * @param Plant|null          $plant     the linked record, or the one it was merged into; null when none is
     *                                       linked or it was removed, so nothing of a removed record can be shown
     * @param list<PedigreeEntry> $parents   only for PedigreeState::Linked: pod parent first
     */
    public function __construct(
        public readonly PedigreeSide $side,
        public readonly string $typedName,
        public readonly PedigreeState $state,
        public readonly ?Plant $plant = null,
        public readonly array $parents = []
    ) {
    }

    /** The parent as the page names it: as typed, with "OP" and "?" in plain words. */
    public function name(): string
    {
        return $this->state === PedigreeState::NoOnePlant ? ParentName::inPlainWords($this->typedName) : $this->typedName;
    }

    /** True when the plant's parents are recorded, and the page stops before them. */
    public function goesFurther(): bool
    {
        return $this->state === PedigreeState::Linked && $this->parents === [] && $this->plant?->hasParents() === true;
    }

    /** The name of the linked record when it is not the name typed for the parent, else null. */
    public function recordName(): ?string
    {
        return $this->plant !== null && $this->isAnotherName(PlantName::key($this->plant->name)) ? $this->plant->name : null;
    }

    /**
     * The names among these that the line does not already give as the typed name.
     *
     * @param list<PlantOtherName> $otherNames the other names of the linked record
     * @return list<string>
     */
    public function furtherNames(array $otherNames): array
    {
        $further = array_filter($otherNames, fn (PlantOtherName $name): bool => $this->isAnotherName($name->key()));

        return array_values(array_map(static fn (PlantOtherName $name): string => $name->name, $further));
    }

    private function isAnotherName(?string $nameKey): bool
    {
        return $nameKey !== null && $nameKey !== PlantName::key($this->typedName);
    }
}
