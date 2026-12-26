<?php

declare(strict_types=1);

namespace SarrSelectReg\Crosses;

use SarrSelectReg\Core\RecordIdSearch;
use SarrSelectReg\Cultivars\CultivarReader;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Plants\PlantListFilter;
use SarrSelectReg\Plants\PlantListRepository;
use SarrSelectReg\Plants\PlantOtherNameService;

/**
 * The records offered under a search box while someone types (D171).
 *
 * They are found exactly as the box itself finds them, so a suggestion is
 * never something the search would not list: plants as on /plants
 * (PlantListRepository, removed plants never), Directional Crosses as on
 * /crosses (CrossSearch::crossesNamed()), cultivars as on /cultivars
 * (CultivarReader::listed()), and for an ID search the Seed
 * Crosses and Growouts whose ID contains the digits.
 *
 * Only what every visitor may see is offered: the code, the kind, a plant's
 * name (with the other name it was found by, D227) or parents, a cross's parents, a cultivar's name (RecordMatch). Nothing depends on who
 * is signed in, so the answer is the same for everyone.
 *
 * Order: the records whose number an ID search names come first, then each
 * kind takes a turn (a plant, a cross, a plant...), so one kind cannot fill
 * the list while another has good matches.
 */
final class SearchSuggestions
{
    /** The most suggestions given. */
    public const MAX = 8;

    /** Text shorter than this (not counting an ID's digits) is not looked up: too many records match. */
    public const MIN_TEXT = 2;

    public function __construct(
        private readonly CrossSearch $crossSearch,
        private readonly PlantListRepository $plants,
        private readonly PlantOtherNameService $otherNames,
        private readonly CultivarReader $cultivars
    ) {
    }

    /** @return list<RecordMatch> */
    public function for(string $query, SuggestScope $scope): array
    {
        $query = trim(mb_substr($query, 0, CrossSearch::QUERY_MAX));
        $idSearch = RecordIdSearch::from($query);
        if ($idSearch === null && mb_strlen($query) < self::MIN_TEXT) {
            return [];
        }

        $groups = [];
        if ($scope->includesPlants()) {
            $filter = new PlantListFilter($query);
            $plants = $this->plants->page($filter, self::MAX, 0);
            $foundBy = $this->otherNames->foundBy($plants, $filter->searchKey());
            $groups[] = array_map(
                static fn (Plant $plant): RecordMatch => RecordMatch::ofPlant($plant, $foundBy[$plant->id] ?? []),
                $plants
            );
        }
        if ($scope->includesCultivars()) {
            $groups[] = array_map(
                static fn (array $row): RecordMatch => RecordMatch::ofCultivar($row['cultivar']),
                $this->cultivars->listed($query, 1, self::MAX)['rows']
            );
        }
        if ($scope->includesCrosses()) {
            $groups[] = array_map(
                static fn (array $row): RecordMatch => RecordMatch::ofDirectionalCross($row['cross']),
                $this->crossSearch->crossesNamed($query, 1, self::MAX)['rows']
            );
            $others = $this->crossSearch->idMatchesOf($query, self::MAX);
            $groups[] = $others['seed_crosses'];
            $groups[] = $others['growouts'];
        }

        return self::merge($groups, $idSearch);
    }

    /**
     * The groups as one list of at most MAX: the exact matches first, then
     * one from each group in turn.
     *
     * @param list<list<RecordMatch>> $groups
     * @return list<RecordMatch>
     */
    private static function merge(array $groups, ?RecordIdSearch $idSearch): array
    {
        $first = [];
        foreach ($groups as $index => $group) {
            foreach ($group as $place => $match) {
                if ($idSearch !== null && $idSearch->isExactCode($match->code)) {
                    $first[] = $match;
                    unset($groups[$index][$place]);
                }
            }
            $groups[$index] = array_values($groups[$index]);
        }

        $merged = $first;
        for ($turn = 0; count($merged) < self::MAX; $turn++) {
            $added = false;
            foreach ($groups as $group) {
                if (isset($group[$turn]) && count($merged) < self::MAX) {
                    $merged[] = $group[$turn];
                    $added = true;
                }
            }
            if (!$added) {
                break;
            }
        }

        return $merged;
    }
}
