<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

/**
 * One place in the site's classification below the class: a species, or a
 * variety with the species it belongs to. The id is that of its choice in the
 * species list or the variety list, which share one table, so it says which.
 */
final class ClassificationItem
{
    public function __construct(
        public readonly Species $species,
        public readonly ?Variety $variety = null
    ) {
    }

    /**
     * The item with this id, or null when neither list has it. A species that
     * became a variety in 0051 is none (Species::FORMS_MOVED_TO_VARIETIES).
     *
     * @param list<Species> $species   the species list
     * @param list<Variety> $varieties the variety list
     */
    public static function withId(int $id, array $species, array $varieties): ?self
    {
        $variety = null;
        foreach ($varieties as $one) {
            if ($one->id === $id) {
                $variety = $one;
            }
        }
        foreach ($species as $one) {
            if ($one->id === ($variety?->speciesId ?? $id) && !$one->becameVariety()) {
                return new self($one, $variety);
            }
        }

        return null;
    }

    public function id(): int
    {
        return $this->variety?->id ?? $this->species->id;
    }

    /** "Purpurea var. Rosea", or "Flava". */
    public function name(): string
    {
        return $this->species->name . ($this->variety === null ? '' : ' ' . $this->variety->inName());
    }

    /**
     * The address values that narrow the Plants list to it.
     *
     * @return array<string, string>
     */
    public function toQuery(): array
    {
        return ['species' => (string) $this->species->id]
            + ($this->variety === null ? [] : ['variety' => (string) $this->variety->id]);
    }
}
