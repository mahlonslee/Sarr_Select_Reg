<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

use SarrSelectReg\Core\Database;

/**
 * SQL for "Browse by classification" (/classification, D194): how many
 * plants stand at each level of the hierarchy, All plants > hybrid class >
 * species > variety > traits (D193). Returns plain arrays; contains no rules.
 *
 * Every count is one grouped query for a whole level, never a query per
 * branch. A plant is counted as the Plants list counts it, so a count and
 * the list it links to agree:
 *
 *   - removed plants are left out (p.deleted_at IS NULL, as PlantListRepository);
 *   - a plant is under a species when it has a share of it, and under a
 *     variety when that share names the variety (one plant can be under two
 *     varieties, or two species, so the counts of a level may add up to more
 *     than the branch above them);
 *   - a plant is under a trait when it shows or carries it
 *     (TraitMatch::Either, what the list's trait filter means by default).
 */
final class ClassificationRepository
{
    /**
     * The columns a count can be grouped by, each as its SQL expression. A
     * missing class is '' and a missing variety is 0, so every key of the
     * result is a plain string or number.
     */
    private const GROUP_COLUMNS = [
        'class'   => "COALESCE(p.hybrid_class, '')",
        'species' => 's.species_item_id',
        'variety' => 'COALESCE(s.variety_item_id, 0)',
        'trait'   => 't.trait_item_id',
    ];

    public function __construct(private readonly Database $db)
    {
    }

    /** How many plants are on record in all (removed ones left out), as /plants counts them. */
    public function total(): int
    {
        return (int) $this->db->fetchValue('SELECT COUNT(*) FROM plants p WHERE p.deleted_at IS NULL');
    }

    /**
     * How many plants there are for each combination of the named columns,
     * those with none left out.
     *
     * countBy(['class', 'species']) gives one row per class and species:
     * ['class' => 'pure_species', 'species' => 12, 'plants' => 40]. Naming
     * 'species' or 'variety' counts plants through their species shares;
     * naming 'trait' counts the plants that show or carry each trait.
     *
     * @param list<string> $columns names from GROUP_COLUMNS, in the order wanted
     * @return list<array<string, int|string>>
     */
    public function countBy(array $columns): array
    {
        if ($columns === []) {
            throw new \InvalidArgumentException('Name at least one column to count by; total() is the plain count.');
        }
        $select = [];
        foreach ($columns as $name) {
            if (!isset(self::GROUP_COLUMNS[$name])) {
                throw new \InvalidArgumentException("Unknown classification column \"$name\".");
            }
            $select[] = self::GROUP_COLUMNS[$name] . ' AS ' . $name;
        }

        $from = 'plants p';
        $params = [];
        if (array_intersect($columns, ['species', 'variety']) !== []) {
            $from .= ' JOIN plant_species_shares s ON s.plant_id = p.id';
        }
        if (in_array('trait', $columns, true)) {
            $states = TraitMatch::Either->states();
            $marks = implode(', ', array_fill(0, count($states), '?'));
            $from .= " JOIN plant_traits t ON t.plant_id = p.id AND t.state IN ($marks)";
            $params = array_map(static fn (TraitState $state): string => $state->value, $states);
        }

        // DISTINCT: a plant with two varieties of one species has two shares of it, but is one plant of that species.
        $rows = $this->db->fetchAll(
            'SELECT ' . implode(', ', $select) . ', COUNT(DISTINCT p.id) AS plants'
            . " FROM $from WHERE p.deleted_at IS NULL"
            . ' GROUP BY ' . implode(', ', array_map(static fn (string $name): string => self::GROUP_COLUMNS[$name], $columns)),
            $params
        );

        return array_map(static function (array $row) use ($columns): array {
            $typed = ['plants' => (int) $row['plants']];
            foreach ($columns as $name) {
                $typed[$name] = $name === 'class' ? (string) $row[$name] : (int) $row[$name];
            }

            return $typed;
        }, $rows);
    }

    /**
     * How many plants of each class have a species in their makeup with no
     * variety recorded on any share of it: one row per class and species.
     * A plant with "Flava 50%, Flava var. Ornata 50%" has a variety of Flava
     * recorded, so it is not among them (D205); countBy() with 'variety'
     * would count it under both.
     *
     * @return list<array{class: string, species: int, plants: int}>
     */
    public function withoutVariety(): array
    {
        $rows = $this->db->fetchAll(
            "SELECT class, species, COUNT(*) AS plants
             FROM (
                 SELECT COALESCE(p.hybrid_class, '') AS class, s.species_item_id AS species
                 FROM plants p
                 JOIN plant_species_shares s ON s.plant_id = p.id
                 WHERE p.deleted_at IS NULL
                 GROUP BY p.id, s.species_item_id
                 HAVING COUNT(s.variety_item_id) = 0
             )
             GROUP BY class, species"
        );

        return array_map(static fn (array $row): array => [
            'class'   => (string) $row['class'],
            'species' => (int) $row['species'],
            'plants'  => (int) $row['plants'],
        ], $rows);
    }

    /**
     * The Two-species hybrids whose makeup names exactly two species, counted by
     * the pair, either direction (plan 10.6, assumption 4): one row per pair,
     * the lower species id first. A Two-species hybrid with one, three or no
     * species recorded is in no pair.
     *
     * @return list<array{first: int, second: int, plants: int}>
     */
    public function primaryPairs(): array
    {
        $rows = $this->db->fetchAll(
            'SELECT first, second, COUNT(*) AS plants
             FROM (
                 SELECT MIN(s.species_item_id) AS first, MAX(s.species_item_id) AS second
                 FROM plants p
                 JOIN plant_species_shares s ON s.plant_id = p.id
                 WHERE p.deleted_at IS NULL AND p.hybrid_class = ?
                 GROUP BY p.id
                 HAVING COUNT(DISTINCT s.species_item_id) = 2
             )
             GROUP BY first, second',
            [HybridClass::SimpleHybrid->value]
        );

        return array_map(static fn (array $row): array => [
            'first'  => (int) $row['first'],
            'second' => (int) $row['second'],
            'plants' => (int) $row['plants'],
        ], $rows);
    }
}
