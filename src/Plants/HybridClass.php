<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

/**
 * What kind of plant a record is, by its species (D159, answer c).
 *
 * The grower chooses it; it is never worked out from the species shares,
 * because the shares do not settle it, and a grower
 * may know the class without knowing the shares. The three classes are fixed
 * here, as the stages are in Stage; the values are what plants.hybrid_class
 * stores (and its CHECK lists); SimpleHybrid keeps its first name in the
 * database and is shown as "Two-species hybrid" (D208).
 *
 * The site never changes a class to fit the shares; it only says when the two
 * contradict each other (contradiction(), D205).
 */
enum HybridClass: string
{
    case PureSpecies = 'pure_species';
    case SimpleHybrid = 'simple_hybrid';
    case ComplexHybrid = 'complex_hybrid';

    /** The words shown on pages, in the form and in the change log: the owner's (D160, item 9; D208). */
    public function label(): string
    {
        return match ($this) {
            self::PureSpecies   => 'Pure Species',
            self::SimpleHybrid  => 'Two-species hybrid',
            self::ComplexHybrid => 'Complex Hybrid',
        };
    }

    /**
     * How the class and the species shares contradict each other, as a
     * sentence, or null when they do not. Used for the warning on the plant
     * form (PlantMakeup::classContradiction()) and by the integrity check.
     *
     * Too many species always contradicts the class. Too few does so only when
     * the shares account for the whole plant: the part that is "Unknown" may
     * hold the species not named.
     *
     * @param list<string> $speciesNames the species in the shares, each once
     * @param float        $total        the shares added up, in percent
     */
    public function contradiction(array $speciesNames, float $total): ?string
    {
        $count = count($speciesNames);
        // Three shares of 33.33 are the whole plant.
        $isWhole = $total >= 99.5;
        [$fewest, $most, $means] = match ($this) {
            self::PureSpecies   => [1, 1, 'one species'],
            self::SimpleHybrid  => [2, 2, 'two species'],
            self::ComplexHybrid => [3, PHP_INT_MAX, 'three or more species'],
        };
        $tooFew = $count < $fewest && $isWhole;
        if (!$tooFew && $count <= $most) {
            return null;
        }

        return sprintf(
            'The class is %s (%s), but the shares name %s%d: %s.',
            $this->label(),
            $means,
            $tooFew ? 'only ' : '',
            $count,
            implode(', ', $speciesNames)
        );
    }
}
