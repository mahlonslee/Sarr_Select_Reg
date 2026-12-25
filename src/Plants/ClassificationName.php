<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

use SarrSelectReg\Core\NameMarks;
use SarrSelectReg\Crosses\ParentName;

/**
 * What one source calls a species, a variety or a hybrid of two species
 * (D228): "Sarracenia jonesii" is Kew's name for Rubra var. Jonesii, and
 * "Sarracenia × moorei" for Flava × Leucophylla. A row of
 * classification_names. The rules are ClassificationNameService's.
 */
final class ClassificationName
{
    /**
     * @param string                  $source who uses the name; the part before the first comma is the short form
     * @param string|null             $note   what the source takes it for, 'a species'
     * @param ClassificationItem      $item   the species or variety; for a hybrid, the first in the species list
     * @param ClassificationItem|null $with   the other parent of a hybrid
     */
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly string $source,
        public readonly ?string $note,
        public readonly ClassificationItem $item,
        public readonly ?ClassificationItem $with = null
    ) {
    }

    /**
     * What a name is found by. Growers write one hybrid as "S. × moorei",
     * "x moorei" or "xMoorei", so the genus and the hybrid sign in front are
     * left out, and so are "var.", "subsp." and the like. For looking up these
     * names only: a parent's name is compared by ParentName::key(), which
     * keeps crosses unique and must not change.
     */
    public static function keyOf(string $name): string
    {
        $bare = NameMarks::strip($name);
        $bare = (string) preg_replace('/^(?:sarracenia\s+|s\.\s*|s\s+)/iu', '', $bare);
        // The hybrid sign: ×, an x standing alone, or an x written against a capital ("xMoorei").
        $bare = (string) preg_replace('/^(?:×\s*|[xX]\s+|[xX](?=\p{Lu}))/u', '', $bare);

        return (string) preg_replace('/(?<=\s)(?:' . implode('|', VarietyMatcher::MARKERS) . ')\.?\s+/u', '', ParentName::key($bare));
    }

    public function key(): string
    {
        return self::keyOf($this->name);
    }

    /** "Rubra var. Jonesii", or "Flava × Leucophylla" for a hybrid. */
    public function meaning(): string
    {
        return $this->item->name() . ($this->with === null ? '' : ' × ' . $this->with->name());
    }

    /** "Kew", from "Kew, Plants of the World Online, 2026-12-22". */
    public function shortSource(): string
    {
        return trim(explode(',', $this->source, 2)[0]);
    }

    /** "Kew: Sarracenia jonesii, a species" */
    public function line(): string
    {
        return "{$this->shortSource()}: {$this->name}" . ($this->note === null ? '' : ", {$this->note}");
    }

    /**
     * The address values that list the plants it is a name of
     * (PlantListFilter). Of a hybrid's two parents the one with a variety goes
     * first where only one has it, as the page's own dropdowns are filled.
     *
     * @return array<string, string>
     */
    public function toQuery(): array
    {
        if ($this->with === null) {
            return $this->item->toQuery();
        }
        [$first, $second] = $this->item->variety === null && $this->with->variety !== null
            ? [$this->with, $this->item]
            : [$this->item, $this->with];

        return $first->toQuery() + ['with' => (string) $second->id()];
    }
}
