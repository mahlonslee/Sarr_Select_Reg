<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

/**
 * The traits of one plant (D159, answer d): the traits that apply to it, in
 * the order of the trait list, and what is recorded for each.
 *
 * "The traits that apply" are every trait in use, and a retired trait only
 * when this plant has it recorded (PlantTraitService::of()). The same run of
 * traits is what the form offers and what the Traits card lists, so a trait
 * with nothing recorded reads "Not recorded" in both.
 *
 * This class only holds the traits and puts them into words; the rules are
 * in PlantTraitService.
 */
final class PlantTraits
{
    /**
     * @param list<PlantTrait>       $traits in the order of the trait list
     * @param array<int, TraitState> $states trait id => what is recorded; a trait without an entry is not recorded
     */
    public function __construct(
        public readonly array $traits,
        public readonly array $states
    ) {
    }

    /** Nothing recorded for any trait. */
    public function isEmpty(): bool
    {
        return $this->states === [];
    }

    /** What is recorded for one trait, or null for "Not recorded". */
    public function stateOf(PlantTrait $trait): ?TraitState
    {
        return $this->states[$trait->id] ?? null;
    }

    /**
     * The words of the header pills, in list order: one for each trait the
     * plant shows or carries (TraitState::pillLabel()), with the trait's short
     * name ("AF Het.", PlantTrait::shortName()) and its full name
     * ("Anthocyanin-free Het."), which templates/plants/trait-pills.php gives
     * as the pill's title and to screen readers.
     *
     * @return list<array{short: string, full: string}>
     */
    public function pills(): array
    {
        $pills = [];
        foreach ($this->traits as $trait) {
            $state = $this->stateOf($trait);
            $short = $state?->pillLabel($trait->shortName());
            $full = $state?->pillLabel($trait->name);
            if ($short !== null && $full !== null) {
                $pills[] = ['short' => $short, 'full' => $full];
            }
        }

        return $pills;
    }

    /**
     * The inheritance types of the traits listed, each once, in list order:
     * the ones whose meaning the Traits card explains.
     *
     * @return list<TraitInheritance>
     */
    public function inheritanceTypes(): array
    {
        $types = [];
        foreach ($this->traits as $trait) {
            if ($trait->inheritance !== null && !in_array($trait->inheritance, $types, true)) {
                $types[] = $trait->inheritance;
            }
        }

        return $types;
    }
}
