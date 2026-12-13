<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

/**
 * How much of a plant is one species, in percent (above 0, up to 100), and
 * which variety of it when that is known (D192). A plant can have two shares
 * of one species with different varieties, never two with the same.
 */
final class SpeciesShare
{
    public function __construct(
        public readonly Species $species,
        public readonly float $percent,
        public readonly ?Variety $variety = null
    ) {
    }

    /** "Purpurea var. Venosa", or "Flava" with no variety recorded. */
    public function name(): string
    {
        return $this->species->name . ($this->variety === null ? '' : ' ' . $this->variety->inName());
    }

    /** "Purpurea var. Venosa 50%" */
    public function label(): string
    {
        return $this->name() . ' ' . PlantMakeup::formatPercent($this->percent) . '%';
    }

    /** "P. Venosa", "Leuco.": the name in the Plants list's short line. */
    public function shortName(): string
    {
        return $this->variety === null ? PlantMakeup::shortName($this->species) : $this->variety->shortName($this->species);
    }

    /**
     * The share's colour in the makeup bar: its variety's own colour when it
     * has one (the Purpurea and Rubra forms keep the shades they had as
     * species), else its species' colour.
     */
    public function colour(): string
    {
        $key = $this->variety?->key;

        return $key !== null && in_array($key, PlantMakeup::SPECIES_COLOURS, true) ? $key : $this->species->colour();
    }

    /** The one key a plant's share is known by: "<species id>:<variety id or 0>". */
    public function slot(): string
    {
        return self::slotOf($this->species->id, $this->variety?->id);
    }

    public static function slotOf(int $speciesId, ?int $varietyId): string
    {
        return $speciesId . ':' . ($varietyId ?? 0);
    }
}
