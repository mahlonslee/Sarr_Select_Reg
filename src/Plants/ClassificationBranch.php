<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

/**
 * One branch of "Browse by classification" (D194): a level of the hierarchy
 * All plants > hybrid class > species > variety, with how many plants stand
 * there, the branches under it, and how many of its plants show or carry
 * each trait. Built by ClassificationReader; drawn by
 * templates/plants/classification.php.
 *
 * Traits are the last level but not a branch a plant sits in once: a plant
 * can have several, or none. So they are counts of the branch's plants
 * ("of these 31, 4 show or carry AF"), kept apart from the children.
 */
final class ClassificationBranch
{
    /**
     * @param string                     $label    "Pure Species", "Purpurea", "var. Venosa", "Flava × Leucophylla"
     * @param int                        $count    how many plants stand here
     * @param array<string, string>|null $query    the Plants list's address values (PlantListFilter::PARAMS) that
     *                                             list exactly these plants; null when the list has no filter for them
     * @param list<ClassificationBranch> $children the next level down, in list order, only those with plants
     * @param list<ClassificationBranch> $traits   per trait, how many of these plants show or carry it, only those with any
     * @param list<ClassificationBranch> $pairs    Two-species hybrid only: its plants by their two species, either direction
     * @param PlantTrait|null            $trait    a trait's count only: the trait, whose short name the page shows (D197)
     * @param list<string>               $names    what others call it, a line each: "Kew: Sarracenia jonesii, a species" (D228)
     */
    public function __construct(
        public readonly string $label,
        public readonly int $count,
        public readonly ?array $query,
        public readonly array $children = [],
        public readonly array $traits = [],
        public readonly array $pairs = [],
        public readonly ?PlantTrait $trait = null,
        public readonly array $names = []
    ) {
    }
}
