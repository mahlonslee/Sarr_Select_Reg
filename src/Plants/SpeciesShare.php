<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

/**
 * How much of a plant is one species, in percent (above 0, up to 100).
 */
final class SpeciesShare
{
    public function __construct(
        public readonly Species $species,
        public readonly float $percent
    ) {
    }

    /** "Flava 50%" */
    public function label(): string
    {
        return $this->species->name . ' ' . PlantMakeup::formatPercent($this->percent) . '%';
    }
}
