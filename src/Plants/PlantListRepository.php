<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\RecordIdSearch;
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
    public function __construct(private readonly Database $db)
    {
    }

    /**
     * One page of the plant list, newest first, narrowed as the filter says
     * (see filter() for how each part is read). After an ID search the plant
     * whose number it names comes first (D171).
     *
     * @param int $limit  how many plants to return
     * @param int $offset how many to skip first (see Core\Pagination::offset())
     * @return list<Plant>
     */
    public function page(PlantListFilter $filter, int $limit, int $offset): array
    {
        [$where, $params] = self::filter($filter);
        $exactId = $filter->idSearch()?->exactId();
        $exactFirst = $exactId === null ? '' : 'p.id = ? DESC, ';
        $rows = $this->db->fetchAll(
            PlantRepository::SELECT . $where . ' ORDER BY ' . $exactFirst . 'p.id DESC LIMIT ? OFFSET ?',
            [...$params, ...($exactId === null ? [] : [$exactId]), $limit, $offset]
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
     * The WHERE part shared by page() and count(), so the count always matches
     * the list. Every part of the filter that is in use applies:
     *
     *   search text  the plant's name, ICPS name, breeder code or "pod × pollen"
     *                parents contain it (compared as ParentName::key(), so case,
     *                spaces and "x"/"×" do not matter). The parents searched are
     *                the plant's own, or its cross's. A text with × in the middle
     *                also finds plants whose pod parent contains the first half
     *                and pollen parent the second, as on /crosses. When the
     *                text is an ID search ("001", "SARR-17"), a plant whose
     *                ID contains its digits matches too (D171).
     *   stage        the plant is at that stage.
     *   class        plants.hybrid_class is that class.
     *   species      the plant has a share of that species (any share).
     *   trait        the plant is recorded as showing it, carrying it, or either
     *                (TraitMatch); a possible carrier counts only with "possible
     *                carriers too", and "Unsure" never.
     *
     * The species and trait parts look the plants up through their tables'
     * indexes on the species and the trait (migrations 0036, 0037), never
     * row by row.
     *
     * @return array{0: string, 1: list<string|int>} SQL and its values
     */
    private static function filter(PlantListFilter $filter): array
    {
        $keyContains = $filter->searchKey();
        $podAndPollen = $filter->podAndPollen();
        // A plant's parents in compared form: its own, or its cross's. Both are NULL for
        // a plant not from a recorded cross, which then matches no parent search.
        $pod = 'COALESCE(p.pod_parent_key, dc.pod_parent_key)';
        // The pollen side of a self is searched as "self", as on /crosses.
        $pollen = 'COALESCE(p.pollen_parent_key, ' . DirectionalCrossRepository::POLLEN_SEARCH_KEY . ')';

        $conditions = ['p.deleted_at IS NULL'];
        $params = [];

        if ($keyContains !== null && $keyContains !== '') {
            // Backslash escapes LIKE's own wildcards, so "%" or "_" in the text match only themselves.
            $contains = static fn (string $text): string => '%' . addcslashes($text, '\\%_') . '%';
            $matches = [
                "p.name_key LIKE ? ESCAPE '\\'",
                // The name it is registered under with the ICPS, which may differ from its name here (D112).
                "p.icps_name_key LIKE ? ESCAPE '\\'",
                // The breeder's code, which is not part of the name (D159).
                "p.breeder_code_key LIKE ? ESCAPE '\\'",
                "($pod || ' × ' || $pollen) LIKE ? ESCAPE '\\'",
            ];
            array_push($params, ...array_fill(0, 4, $contains($keyContains)));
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
            $conditions[] = 'p.id IN (SELECT plant_id FROM plant_species_shares WHERE species_item_id = ?)';
            $params[] = $filter->species->id;
        }
        if ($filter->trait !== null) {
            $states = $filter->traitMatch->states();
            $marks = implode(', ', array_fill(0, count($states), '?'));
            $conditions[] = "p.id IN (SELECT plant_id FROM plant_traits WHERE trait_item_id = ? AND state IN ($marks))";
            $params[] = $filter->trait->id;
            array_push($params, ...array_map(static fn (TraitState $state): string => $state->value, $states));
        }

        return [' WHERE ' . implode(' AND ', $conditions), $params];
    }
}
