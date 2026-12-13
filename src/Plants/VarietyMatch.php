<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

/**
 * One variety a plant's name seems to name for one of its species shares
 * (D195), found by VarietyMatcher: the share, the variety, how plainly it
 * is named, and the words of the name that name it.
 */
final class VarietyMatch
{
    /**
     * @param SpeciesShare $share    the share recorded without a variety
     * @param Variety      $variety  a variety of the share's species
     * @param string       $evidence the words of the name, as typed: "Flava var. rubricorpora"
     */
    public function __construct(
        public readonly SpeciesShare $share,
        public readonly Variety $variety,
        public readonly VarietyMatchStrength $strength,
        public readonly string $evidence
    ) {
    }

    /** "Flava var. Rubricorpora": the share's name once the variety is set. */
    public function proposedName(): string
    {
        return $this->share->species->name . ' ' . $this->variety->inName();
    }
}
