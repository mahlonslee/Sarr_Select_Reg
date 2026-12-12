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
 * database and is shown as "Primary Hybrid" (D160, item 9).
 */
enum HybridClass: string
{
    case PureSpecies = 'pure_species';
    case SimpleHybrid = 'simple_hybrid';
    case ComplexHybrid = 'complex_hybrid';

    /** The words shown on pages, in the form and in the change log: the owner's (D160, item 9). */
    public function label(): string
    {
        return match ($this) {
            self::PureSpecies   => 'Pure Species',
            self::SimpleHybrid  => 'Primary Hybrid',
            self::ComplexHybrid => 'Complex Hybrid',
        };
    }
}
