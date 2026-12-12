<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

/**
 * One species a plant's makeup can be recorded in: a choice of the system
 * list "Sarracenia species" (Fields\OptionList::SPECIES), which an Admin
 * keeps under Admin > Dropdown lists.
 */
final class Species
{
    /**
     * @param int    $id       the choice's id in option_items
     * @param bool   $isActive false once retired: kept on plants that have it, not offered to others
     * @param string|null $key the choice's fixed key (option_items.system_key, 'flava'), which
     *                         picks its colour in the makeup bar; null for a species an Admin added
     */
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly bool $isActive,
        public readonly ?string $key = null
    ) {
    }

    /**
     * The species' colour in the makeup bar, as the end of its CSS name
     * (.makeup-bar__part--flava, --species-flava in site.css): its key when
     * the site has a colour for it, else PlantMakeup::OTHER_COLOUR. Fixed
     * for the species whatever its place in the list or its label (D160,
     * item 13).
     */
    public function colour(): string
    {
        return $this->key !== null && in_array($this->key, PlantMakeup::SPECIES_COLOURS, true)
            ? $this->key
            : PlantMakeup::OTHER_COLOUR;
    }
}
