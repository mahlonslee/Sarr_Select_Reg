<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\RecordIdSearch;
use SarrSelectReg\Core\SortDirection;
use SarrSelectReg\Crosses\DirectionalCrossRepository;

/**
 * SQL for the Plants list (/plants): one page of plants, and how many there
 * are in all, narrowed by a PlantListFilter. Returns Plant objects; contains
 * no rules. Removed plants are never listed (D27).
 *
 * The plant's columns and its chain come from PlantRepository::SELECT and
 * PlantRepository::FROM, so a listed plant is read exactly as find() reads it.
 */
final class PlantListRepository
{
    /**
     * A plant's parents in compared form: its own, or its cross's. Both are
     * NULL for a plant not from a recorded cross. The pollen side of a self
     * reads "self", as on /crosses.
     */
    private const POD_KEY = 'COALESCE(p.pod_parent_key, dc.pod_parent_key)';
    private const POLLEN_KEY = 'COALESCE(p.pollen_parent_key, ' . DirectionalCrossRepository::POLLEN_SEARCH_KEY . ')';

    /** The sort columns some plants have no value for (no name, no recorded cross, no Growout). */
    private const SORTS_WITH_GAPS = ['name', 'parents', 'from'];

    public function __construct(private readonly Database $db)
    {
    }

    /**
     * One page of the plant list, narrowed as the filter says (see filter()
     * for how each part is read) and sorted as it says (orderBy()).
     *
     * @param int $limit  how many plants to return
     * @param int $offset how many to skip first (see Core\Pagination::offset())
     * @return list<Plant>
     */
    public function page(PlantListFilter $filter, int $limit, int $offset): array
    {
        [$where, $params] = self::filter($filter);
        [$orderBy, $orderParams] = self::orderBy($filter);
        $rows = $this->db->fetchAll(
            PlantRepository::SELECT . $where . $orderBy . ' LIMIT ? OFFSET ?',
            [...$params, ...$orderParams, $limit, $offset]
        );

        return array_map([Plant::class, 'fromRow'], $rows);
    }

    /**
     * How many plants page() would list in all, for the same filter.
     */
    public function count(PlantListFilter $filter): int
    {
        [$where, $params] = self::filter($filter);

        return (int) $this->db->fetchValue('SELECT COUNT(*)' . PlantRepository::FROM . $where, $params);
    }

    /**
     * The ORDER BY part of page(), built from the filter's sort order (D175).
     * Each column the list can be sorted by (PlantListFilter::sortFrom()) has
     * its expression here, so only these fixed texts reach the SQL, never a
     * value from the address. The plant's ID always comes last, so plants
     * that tie keep one order from page to page.
     *
     *   id        the plant's number.
     *   name      the name in compared form (case does not matter); plants
     *             with no name come last, whichever way.
     *   parents   pod parent, then pollen parent, compared form, the plant's
     *             own or its cross's; plants not from a recorded cross last.
     *   from      the Growout's number; direct entries last.
     *   stage     the stage's place on the ladder (Stage::rank()).
     *   added_by  the name of who added it, case not mattering.
     *   added     when it was added.
     *
     * In the default order (newest first), after an ID search the plant whose
     * number it names comes first (D171). A sort the visitor chose is kept as
     * chosen.
     *
     * @return array{0: string, 1: list<string|int>} SQL and its values
     */
    private static function orderBy(PlantListFilter $filter): array
    {
        $terms = [];
        $params = [];

        $exactId = $filter->sort->isDefault() ? $filter->idSearch()?->exactId() : null;
        if ($exactId !== null) {
            $terms[] = 'p.id = ? DESC';
            $params[] = $exactId;
        }

        foreach ($filter->sort->columns() as $name => $direction) {
            foreach (self::sortExpressions($name) as $expression) {
                if (in_array($name, self::SORTS_WITH_GAPS, true)) {
                    // A missing value goes last either way; SQLite would put it first when ascending.
                    $terms[] = "$expression IS NULL";
                }
                $terms[] = $expression . ' ' . $direction->sql();
            }
            if ($name === 'stage') {
                array_push($params, ...array_map(static fn (Stage $stage): string => $stage->value, Stage::cases()));
            }
        }
        if ($filter->sort->directionOf('id') === null) {
            $terms[] = 'p.id ' . SortDirection::Descending->sql();
        }

        return [' ORDER BY ' . implode(', ', $terms), $params];
    }

    /**
     * The SQL a sort column sorts by (see orderBy()). The stage's expression
     * takes the stage values, in the order of Stage::cases(), as its values.
     *
     * @return list<string>
     */
    private static function sortExpressions(string $name): array
    {
        return match ($name) {
            'id'       => ['p.id'],
            'name'     => ['p.name_key'],
            'parents'  => [self::POD_KEY, self::POLLEN_KEY],
            'from'     => ['p.growout_id'],
            'stage'    => ['CASE p.stage ' . implode(' ', array_map(
                static fn (Stage $stage): string => 'WHEN ? THEN ' . $stage->rank(),
                Stage::cases()
            )) . ' END'],
            'added_by' => ['cu.display_name COLLATE NOCASE'],
            'added'    => ['p.created_at'],
        };
    }

    /**
     * The WHERE part shared by page() and count(), so the count always matches
     * the list. Every part of the filter that is in use applies:
     *
     *   search text  the plant's name, an other name (D227), ICPS name, breeder code or "pod × pollen"
     *                parents contain it (compared as ParentName::key(), so case,
     *                spaces and "x"/"×" do not matter). The parents searched are
     *                the plant's own, or its cross's. A text with × in the middle
     *                also finds plants whose pod parent contains the first half
     *                and pollen parent the second, as on /crosses. When the
     *                text is an ID search ("001", "SARR-17"), a plant whose
     *                ID contains its digits matches too (D171).
     *   stage        the plant is at that stage.
     *   class        plants.hybrid_class is that class.
     *   species      the plant has a share of that species (any share);
     *                with a variety, a share of that species and variety (D193).
     *   crossed with the plant has a share of that second species (or variety)
     *                too, and of no third species (D228).
     *   trait        the plant is recorded as showing it, carrying it, or either
     *                (TraitMatch, which also knows that a dominant trait shows
     *                in a Heterozygous plant); a possible carrier counts only with "possible
     *                carriers too", and "Unsure" never.
     *   generation   the plant's cross is of that generation, or the plant
     *                itself when it was entered directly (D230).
     *
     * The species and trait parts look the plants up through their tables'
     * indexes on the species, the variety and the trait (migrations 0051, 0037), never
     * row by row.
     *
     * @return array{0: string, 1: list<string|int>} SQL and its values
     */
    private static function filter(PlantListFilter $filter): array
    {
        $keyContains = $filter->searchKey();
        $podAndPollen = $filter->podAndPollen();
        // A plant not from a recorded cross has no parents here, so it matches no parent search.
        $pod = self::POD_KEY;
        $pollen = self::POLLEN_KEY;

        $conditions = ['p.deleted_at IS NULL'];
        $params = [];

        if ($keyContains !== null && $keyContains !== '') {
            // Backslash escapes LIKE's own wildcards, so "%" or "_" in the text match only themselves.
            $contains = static fn (string $text): string => '%' . addcslashes($text, '\\%_') . '%';
            $matches = [
                "p.name_key LIKE ? ESCAPE '\\'",
                // A name it is also known by (D227).
                "p.id IN (SELECT plant_id FROM plant_other_names WHERE name_key LIKE ? ESCAPE '\\')",
                // The name it is registered under with the ICPS, which may differ from its name here (D112).
                '(' . PlantRepository::IS_CONFIRMED . " AND cv.icps_name_key LIKE ? ESCAPE '\\')",
                // The breeder's code, which is not part of the name (D159).
                "p.breeder_code_key LIKE ? ESCAPE '\\'",
                "($pod || ' × ' || $pollen) LIKE ? ESCAPE '\\'",
            ];
            array_push($params, ...array_fill(0, 5, $contains($keyContains)));
            if ($podAndPollen !== null) {
                $matches[] = "($pod LIKE ? ESCAPE '\\' AND $pollen LIKE ? ESCAPE '\\')";
                array_push($params, $contains($podAndPollen[0]), $contains($podAndPollen[1]));
            }
            $idSearch = $filter->idSearch();
            if ($idSearch !== null) {
                $matches[] = RecordIdSearch::sqlMatch('p.id');
                $params[] = $idSearch->likePattern();
            }
            $conditions[] = '(' . implode(' OR ', $matches) . ')';
        }
        if ($filter->stage !== null) {
            $conditions[] = 'p.stage = ?';
            $params[] = $filter->stage->value;
        }
        if ($filter->class !== null) {
            $conditions[] = 'p.hybrid_class = ?';
            $params[] = $filter->class->value;
        }
        if ($filter->species !== null) {
            $items = [new ClassificationItem($filter->species, $filter->variety)];
            if ($filter->crossedWith !== null) {
                $items[] = $filter->crossedWith;
            }
            foreach ($items as $item) {
                $conditions[] = 'p.id IN (SELECT plant_id FROM plant_species_shares WHERE species_item_id = ?'
                    . ($item->variety === null ? '' : ' AND variety_item_id = ?') . ')';
                array_push($params, $item->species->id, ...($item->variety === null ? [] : [$item->variety->id]));
            }
            if ($filter->crossedWith !== null) {
                $conditions[] = 'NOT EXISTS (SELECT 1 FROM plant_species_shares WHERE plant_id = p.id AND species_item_id NOT IN (?, ?))';
                array_push($params, $filter->species->id, $filter->crossedWith->species->id);
            }
        }
        if ($filter->trait !== null) {
            $states = $filter->traitMatch->states($filter->trait->inheritance);
            $marks = implode(', ', array_fill(0, count($states), '?'));
            $conditions[] = "p.id IN (SELECT plant_id FROM plant_traits WHERE trait_item_id = ? AND state IN ($marks))";
            $params[] = $filter->trait->id;
            array_push($params, ...array_map(static fn (TraitState $state): string => $state->value, $states));
        }
        if ($filter->generation !== null) {
            $conditions[] = 'COALESCE(dc.generation, p.generation) = ?';
            $params[] = $filter->generation->value;
        }

        return [' WHERE ' . implode(' AND ', $conditions), $params];
    }
}
