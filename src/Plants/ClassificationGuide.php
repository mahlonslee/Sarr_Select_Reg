<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

/**
 * The classification as the About page explains it (D196): each species in
 * use, with its varieties and the traits that occur in it, and the WDwarf
 * trait with its description.
 *
 * Read from the site's own lists (species, varieties, traits and
 * trait_species, D193), never typed into the page, so a change an Admin
 * makes under Admin > Lists shows on About at once. Counts of plants are not
 * here: they are on "Browse by classification" (ClassificationReader, D194).
 *
 * Built by from() out of lists already read; it reads no database itself.
 */
final class ClassificationGuide
{
    /** The fixed key of the WDwarf (Waccamaw Dwarf) trait (option_items.system_key, 0051). */
    public const WACCAMAW_DWARF = 'waccamaw_dwarf';

    /**
     * @param list<array{species: Species, varieties: list<Variety>, traits: list<PlantTrait>}> $species
     *        each species in use, in the list's order, with its varieties in use and the traits in use
     *        that occur in it (a trait set for no species occurs in every species, PlantTrait::appliesTo())
     * @param PlantTrait|null $waccamawDwarf the WDwarf trait, or null when it is retired or not in the list
     */
    private function __construct(
        public readonly array $species,
        public readonly ?PlantTrait $waccamawDwarf
    ) {
    }

    /**
     * The guide from the three lists, retired entries included (as
     * PlantMakeupService::allSpecies(), allVarieties() and
     * PlantTraitService::allTraits() give them). Retired entries are left
     * out: About describes what a grower can choose today.
     *
     * @param list<Species>    $species
     * @param list<Variety>    $varieties
     * @param list<PlantTrait> $traits
     */
    public static function from(array $species, array $varieties, array $traits): self
    {
        $varieties = array_filter($varieties, static fn (Variety $variety): bool => $variety->isActive);
        $traits = array_filter($traits, static fn (PlantTrait $trait): bool => $trait->isActive);

        $entries = [];
        foreach ($species as $one) {
            if (!$one->isActive) {
                continue;
            }
            $entries[] = [
                'species'   => $one,
                'varieties' => array_values(array_filter(
                    $varieties,
                    static fn (Variety $variety): bool => $variety->speciesId === $one->id
                )),
                'traits'    => array_values(array_filter(
                    $traits,
                    static fn (PlantTrait $trait): bool => $trait->appliesTo([$one->id])
                )),
            ];
        }

        $dwarf = null;
        foreach ($traits as $trait) {
            if ($trait->key === self::WACCAMAW_DWARF) {
                $dwarf = $trait;
                break;
            }
        }

        return new self($entries, $dwarf);
    }
}
