<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

/**
 * One trait that can be recorded on a plant, such as "Lidless": a choice of
 * the system list "Plant traits" (Fields\OptionList::TRAITS), which an Admin
 * keeps under Admin > Dropdown lists.
 *
 * A trait occurs in some species (trait_species, 0051, D193): the plant form
 * offers a plant the traits of the species in its makeup. A trait with no
 * species applies to every species.
 *
 * ("Trait" alone is a word PHP keeps for itself, so the class is PlantTrait.)
 */
final class PlantTrait
{
    /**
     * The short name of a trait on the pills beside a plant's name, by its key
     * (option_items.system_key), as the owner writes them (D193). A trait with
     * no key, or a key not here, shows its full name.
     */
    public const SHORT_NAMES = [
        'anthocyanin_free' => 'AF',
        'veinless'         => 'VL',
        'waccamaw_dwarf'   => 'WDwarf',
    ];

    /**
     * @param int                   $id          the choice's id in option_items
     * @param bool                  $isActive    false once retired: kept on plants that have it, not offered to others
     * @param TraitInheritance|null $inheritance how it is inherited, as an Admin set it (null only on a database without 0046's values)
     * @param list<int>             $speciesIds  the species it occurs in; empty for every species
     * @param string|null           $key         the choice's fixed key ('waccamaw_dwarf'); null for a trait an Admin added
     * @param string|null           $description a sentence about it, shown on the Traits card
     */
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly bool $isActive,
        public readonly ?TraitInheritance $inheritance = null,
        public readonly array $speciesIds = [],
        public readonly ?string $key = null,
        public readonly ?string $description = null
    ) {
    }

    /** "AF" for "Anthocyanin-free" (SHORT_NAMES); the full name when it has no short one. */
    public function shortName(): string
    {
        return self::SHORT_NAMES[$this->key ?? ''] ?? $this->name;
    }

    /**
     * What the short name stands for, for a key of the pills (D197):
     * "Anthocyanin-free" for AF, and "Waccamaw Dwarf" for WDwarf, whose full
     * name "WDwarf (Waccamaw Dwarf)" already starts with the short one. Null
     * when the pill shows the full name (Lidless), so there is nothing to explain.
     */
    public function spelledOut(): ?string
    {
        $short = $this->shortName();
        if ($short === $this->name) {
            return null;
        }
        $prefix = $short . ' (';
        if (str_starts_with($this->name, $prefix) && str_ends_with($this->name, ')')) {
            return substr($this->name, strlen($prefix), -1);
        }

        return $this->name;
    }

    /**
     * True when the trait occurs in one of these species, or in every species.
     * No species at all (a plant whose makeup is not recorded) is offered
     * every trait.
     *
     * @param list<int> $speciesIds the species of a plant's makeup
     */
    public function appliesTo(array $speciesIds): bool
    {
        return $this->speciesIds === [] || $speciesIds === [] || array_intersect($this->speciesIds, $speciesIds) !== [];
    }
}
