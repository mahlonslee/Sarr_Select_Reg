<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

/**
 * One row of plant_species_shares as stored: ids only. PlantMakeupService
 * turns it into a SpeciesShare against the species and variety lists.
 */
final class StoredShare
{
    public function __construct(
        public readonly int $speciesId,
        public readonly ?int $varietyId,
        public readonly float $percent
    ) {
    }
}
