<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

/**
 * "Browse by classification" (/classification, D194): the hierarchy the
 * owner set out (plan section 10.6, D193) as a tree with a count on every
 * branch, each branch a link to the Plants list narrowed to it.
 *
 *   All plants
 *   ├─ Pure Species / Two-species hybrid / Complex Hybrid  (plants.hybrid_class)
 *   │   ├─ a species in the makeup                         (plant_species_shares)
 *   │   │   ├─ var. …                                      (the share's variety)
 *   │   │   │   and, under Pure Species, "No variety recorded": the plants
 *   │   │   │   with no variety of that species on any share (D205)
 *   │   │   └─ traits: shows or carries …                  (plant_traits)
 *   │   └─ Two-species hybrid also: by its two species, "Flava × Leucophylla"
 *   └─ Class not recorded
 *
 * Only branches with plants are listed. The counts come from
 * ClassificationRepository, one grouped query per level (nine in all,
 * whatever the number of branches); this class only arranges them in the
 * order of the species, variety and trait lists. It reads nothing private:
 * every count is of plants anyone may list on /plants. Beside a species, a
 * variety or a pair stand the names others use for it (D228).
 */
final class ClassificationReader
{
    public function __construct(
        private readonly ClassificationRepository $counts,
        private readonly PlantMakeupService $makeups,
        private readonly PlantTraitService $traits,
        private readonly ClassificationNameService $names
    ) {
    }

    /** The whole tree, its root "All plants". */
    public function tree(): ClassificationBranch
    {
        $byClass = self::nest($this->counts->countBy(['class']), ['class']);
        $bySpecies = self::nest($this->counts->countBy(['class', 'species']), ['class', 'species']);
        $byVariety = self::nest($this->counts->countBy(['class', 'species', 'variety']), ['class', 'species', 'variety']);
        $withoutVariety = self::nest($this->counts->withoutVariety(), ['class', 'species']);
        $traitsOfAll = self::nest($this->counts->countBy(['trait']), ['trait']);
        $traitsOfClass = self::nest($this->counts->countBy(['class', 'trait']), ['class', 'trait']);
        $traitsOfSpecies = self::nest($this->counts->countBy(['class', 'species', 'trait']), ['class', 'species', 'trait']);
        $traitsOfVariety = self::nest(
            $this->counts->countBy(['class', 'species', 'variety', 'trait']),
            ['class', 'species', 'variety', 'trait']
        );

        $species = $this->makeups->allSpecies();
        $varieties = $this->makeups->allVarieties();
        $traitList = $this->traits->allTraits();
        $names = $this->names->all();

        $classes = [];
        foreach (HybridClass::cases() as $class) {
            $key = $class->value;
            if (($byClass[$key] ?? 0) === 0) {
                continue;
            }
            $query = ['class' => $key];
            $classes[] = new ClassificationBranch(
                $class->label(),
                $byClass[$key],
                $query,
                $this->speciesBranches(
                    $query,
                    $class === HybridClass::PureSpecies,
                    $species,
                    $varieties,
                    $traitList,
                    $names,
                    $bySpecies[$key] ?? [],
                    $byVariety[$key] ?? [],
                    $withoutVariety[$key] ?? [],
                    $traitsOfSpecies[$key] ?? [],
                    $traitsOfVariety[$key] ?? []
                ),
                self::traitBranches($query, $traitList, $traitsOfClass[$key] ?? []),
                $class === HybridClass::SimpleHybrid ? $this->pairBranches($query, $species, $names) : []
            );
        }
        // The Plants list has no filter for "no class", so this branch is a count only.
        if (($byClass[''] ?? 0) > 0) {
            $classes[] = new ClassificationBranch('Class not recorded', $byClass[''], null);
        }

        return new ClassificationBranch(
            'All plants',
            $this->counts->total(),
            [],
            $classes,
            self::traitBranches([], $traitList, $traitsOfAll)
        );
    }

    /**
     * The species under one class, each with its varieties and traits.
     *
     * @param array<string, string>                        $query           the class's address values
     * @param bool                                         $sayNoVariety    true to add "No variety recorded" (Pure Species only)
     * @param list<Species>                                $species         the species list, retired ones included
     * @param list<Variety>                                $varieties       the variety list, retired ones included
     * @param list<PlantTrait>                             $traitList       the trait list, retired ones included
     * @param ClassificationNames                          $names           what others call them
     * @param array<int, int>                              $bySpecies       species id => plants
     * @param array<int, array<int, int>>                  $byVariety       species id => variety id (0 for none) => plants
     * @param array<int, int>                              $withoutVariety  species id => plants with no variety of it recorded
     * @param array<int, array<int, int>>                  $traitsOfSpecies species id => trait id => plants
     * @param array<int, array<int, array<int, int>>>      $traitsOfVariety species id => variety id => trait id => plants
     * @return list<ClassificationBranch>
     */
    private function speciesBranches(
        array $query,
        bool $sayNoVariety,
        array $species,
        array $varieties,
        array $traitList,
        ClassificationNames $names,
        array $bySpecies,
        array $byVariety,
        array $withoutVariety,
        array $traitsOfSpecies,
        array $traitsOfVariety
    ): array {
        $branches = [];
        foreach ($species as $one) {
            if (($bySpecies[$one->id] ?? 0) === 0) {
                continue;
            }
            $speciesQuery = $query + ['species' => (string) $one->id];
            $ownVarieties = array_values(array_filter($varieties, static fn (Variety $variety): bool => $variety->speciesId === $one->id));

            $children = [];
            foreach ($ownVarieties as $variety) {
                $count = $byVariety[$one->id][$variety->id] ?? 0;
                if ($count === 0) {
                    continue;
                }
                $varietyQuery = $speciesQuery + ['variety' => (string) $variety->id];
                $children[] = new ClassificationBranch(
                    $variety->inName() . ($variety->isActive ? '' : ' (retired)'),
                    $count,
                    $varietyQuery,
                    [],
                    self::traitBranches($varietyQuery, $traitList, $traitsOfVariety[$one->id][$variety->id] ?? []),
                    names: self::nameLines($names, $variety->id)
                );
            }
            // Said only under Pure Species (D197), and only for a species that has varieties to record:
            // for Leucophylla it would be every plant, and a hybrid rarely has a variety, so under the
            // hybrids it would repeat almost the species' whole count.
            $without = $withoutVariety[$one->id] ?? 0;
            if ($sayNoVariety && $ownVarieties !== [] && $without > 0) {
                $children[] = new ClassificationBranch('No variety recorded', $without, null);
            }

            $branches[] = new ClassificationBranch(
                $one->name . ($one->isActive ? '' : ' (retired)'),
                $bySpecies[$one->id],
                $speciesQuery,
                $children,
                self::traitBranches($speciesQuery, $traitList, $traitsOfSpecies[$one->id] ?? []),
                names: self::nameLines($names, $one->id)
            );
        }

        return $branches;
    }

    /**
     * The Two-species hybrids by their two species, in the order of the species
     * list ("Flava × Leucophylla" whichever was the pod parent), each a link to
     * the Plants list narrowed to those two and no other (D228).
     *
     * @param array<string, string> $query   the class's address values
     * @param list<Species>         $species the species list, retired ones included
     * @param ClassificationNames   $names   what others call the hybrids
     * @return list<ClassificationBranch>
     */
    private function pairBranches(array $query, array $species, ClassificationNames $names): array
    {
        $place = [];
        foreach ($species as $index => $one) {
            $place[$one->id] = $index;
        }

        $pairs = [];
        foreach ($this->counts->primaryPairs() as $pair) {
            $first = $species[$place[$pair['first']] ?? -1] ?? null;
            $second = $species[$place[$pair['second']] ?? -1] ?? null;
            if ($first === null || $second === null) {
                continue;
            }
            if ($place[$first->id] > $place[$second->id]) {
                [$first, $second] = [$second, $first];
            }
            $pairs[] = [
                'order'  => [$place[$first->id], $place[$second->id]],
                'branch' => new ClassificationBranch(
                    $first->name . ' × ' . $second->name,
                    $pair['plants'],
                    $query + ['species' => (string) $first->id, 'with' => (string) $second->id],
                    names: $names->pairLines($first->id, $second->id)
                ),
            ];
        }
        usort($pairs, static fn (array $a, array $b): int => $a['order'] <=> $b['order']);

        return array_map(static fn (array $pair): ClassificationBranch => $pair['branch'], $pairs);
    }

    /** @return list<string> what others call a species or variety, a line for each source */
    private static function nameLines(ClassificationNames $names, int $itemId): array
    {
        return array_map(static fn (ClassificationName $name): string => $name->line(), $names->of($itemId));
    }

    /**
     * Per trait, in the trait list's order, how many of a branch's plants show
     * or carry it; each a link to the branch's list narrowed to the trait.
     *
     * @param array<string, string> $query     the branch's address values
     * @param list<PlantTrait>      $traitList the trait list, retired ones included
     * @param array<int, int>       $counts    trait id => plants
     * @return list<ClassificationBranch>
     */
    private static function traitBranches(array $query, array $traitList, array $counts): array
    {
        $branches = [];
        foreach ($traitList as $trait) {
            if (($counts[$trait->id] ?? 0) > 0) {
                $branches[] = new ClassificationBranch(
                    $trait->name,
                    $counts[$trait->id],
                    $query + ['trait' => (string) $trait->id],
                    trait: $trait
                );
            }
        }

        return $branches;
    }

    /**
     * Rows of ClassificationRepository::countBy() as a nested map, one level
     * per key, ending in the number of plants:
     * nest(rows, ['class', 'species']) gives ['pure_species' => [12 => 40, …], …].
     *
     * @param list<array<string, int|string>> $rows
     * @param list<string>                    $keys
     * @return array<int|string, mixed>
     */
    private static function nest(array $rows, array $keys): array
    {
        $nested = [];
        $last = array_pop($keys);
        foreach ($rows as $row) {
            $level = &$nested;
            foreach ($keys as $key) {
                $level[$row[$key]] ??= [];
                $level = &$level[$row[$key]];
            }
            $level[$row[$last]] = (int) $row['plants'];
            unset($level);
        }

        return $nested;
    }
}
