<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

/** A plant's recorded ancestors, as PedigreeReader read them (D236). */
final class Pedigree
{
    /** @param list<PedigreeEntry> $parents the plant's own parents, pod parent first; empty when none are recorded */
    public function __construct(
        public readonly Plant $plant,
        public readonly array $parents
    ) {
    }

    /**
     * The ancestors the page writes out, each once.
     *
     * @return list<Plant>
     */
    public function ancestors(): array
    {
        $plants = [];
        foreach ($this->entries() as $entry) {
            if ($entry->state === PedigreeState::Linked && $entry->plant !== null) {
                $plants[] = $entry->plant;
            }
        }

        return $plants;
    }

    /** True when an ancestor has recorded parents that this many generations do not reach. */
    public function goesFurther(): bool
    {
        return array_any($this->entries(), static fn (PedigreeEntry $entry): bool => $entry->goesFurther());
    }

    /**
     * Every entry, in the order of the page.
     *
     * @return list<PedigreeEntry>
     */
    private function entries(): array
    {
        $entries = [];
        $toVisit = $this->parents;
        while ($toVisit !== []) {
            $entry = array_shift($toVisit);
            $entries[] = $entry;
            $toVisit = [...$entry->parents, ...$toVisit];
        }

        return $entries;
    }
}
