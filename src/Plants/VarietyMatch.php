<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

/**
 * One variety a plant's name seems to name for one of its species shares
 * (D195), found by VarietyMatcher: the share, the variety, how plainly it
 * is named, the words of the name that name it, and how much of the plant
 * those words can speak for.
 */
final class VarietyMatch
{
    /** Shares are typed rounded (12.5 and 87.49), so up to one percent over is no difference. */
    private const ROUNDING = 1.0;

    /**
     * @param SpeciesShare $share    the share recorded without a variety
     * @param Variety      $variety  a variety of the share's species
     * @param string       $evidence the words of the name, as typed: "Flava var. rubricorpora"
     * @param float        $spokenFor the most of the plant, in percent, the name gives this variety to (CrossedName):
     *                               100 unless it is named for one side of a cross only
     */
    public function __construct(
        public readonly SpeciesShare $share,
        public readonly Variety $variety,
        public readonly VarietyMatchStrength $strength,
        public readonly string $evidence,
        public readonly float $spokenFor = 100.0
    ) {
    }

    /**
     * True when the name gives the variety to the whole share. False when the
     * share is larger than the plants so named can bring: "Flava Goldie x Flava
     * Ornata" names var. Ornata for half of a Flava share of 100%.
     */
    public function coversShare(): bool
    {
        return $this->share->percent - $this->spokenFor <= self::ROUNDING;
    }

    /** "Flava var. Rubricorpora": the share's name once the variety is set. */
    public function proposedName(): string
    {
        return $this->share->species->name . ' ' . $this->variety->inName();
    }
}
