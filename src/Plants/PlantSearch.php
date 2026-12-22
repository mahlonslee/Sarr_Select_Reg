<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

use SarrSelectReg\Core\Pagination;

/**
 * The Plants list (/plants): its search box, for text that is not a whole
 * record ID (those go straight to the record through Crosses\CrossSearch,
 * which knows every kind of ID; digits and part of an ID are listed here,
 * D171), and its filters (PlantListFilter).
 *
 * The text finds plants whose name, other names (D227) or parents contain it, compared the same
 * way as cross parents (ParentName::key()), so "big RED" finds "Big Red" and
 * "flava x" finds "S. flava × ...". The list can also be narrowed to one
 * stage, one hybrid class, one species and one trait (D159, answer i), all
 * together. It is shown a page at a time, newest first, with each plant's
 * makeup and traits read for the whole page at once (never a query per row).
 */
final class PlantSearch
{
    /** Plants listed on one page of /plants. */
    public const PER_PAGE = 50;

    public function __construct(
        private readonly PlantListRepository $plants,
        private readonly PlantMakeupService $makeups,
        private readonly PlantTraitService $traits,
        private readonly PlantOtherNameService $otherNames,
        private readonly ClassificationNameService $classificationNames
    ) {
    }

    /**
     * The filter an address asks for, with its species and trait looked up in their lists.
     *
     * @param array<string, string> $values the address values named in PlantListFilter::PARAMS
     */
    public function filterFrom(array $values): PlantListFilter
    {
        return PlantListFilter::fromQuery($values, $this->makeups->allSpecies(), $this->traits->allTraits(), $this->makeups->allVarieties());
    }

    /**
     * One page of the plants the filter lets through (of every plant when it
     * narrows nothing), with the makeup and traits of each.
     *
     * 'makeupColumn' says whether any plant of the page has shares recorded:
     * when none has, the list leaves its Makeup column out, so a page of dashes
     * takes no room from the others (D187, as the Collections table, D183).
     * 'foundBy' holds, for a plant whose own name does not have the search
     * text, its other names that do, so the list can say why it is there.
     *
     * @return array{rows: list<Plant>, pagination: Pagination, makeups: array<int, PlantMakeup>, traits: array<int, PlantTraits>, makeupColumn: bool, foundBy: array<int, list<string>>}
     */
    public function plantsListed(PlantListFilter $filter, int $page = 1, int $perPage = self::PER_PAGE): array
    {
        $pagination = new Pagination($page, $perPage, $this->plants->count($filter));
        $rows = $this->plants->page($filter, $pagination->perPage, $pagination->offset());
        $ids = array_map(static fn (Plant $plant): int => $plant->id, $rows);
        $makeups = $this->makeups->ofPlants($ids);

        return [
            'rows'         => $rows,
            'pagination'   => $pagination,
            'makeups'      => $makeups,
            'traits'       => $this->traits->ofPlants($ids),
            'makeupColumn' => self::anyShortLine($makeups),
            'foundBy'      => $this->otherNames->foundBy($rows, $filter->searchKey()),
        ];
    }

    /**
     * True when any of the makeups has something to show in the Makeup column.
     *
     * @param array<int, PlantMakeup> $makeups
     */
    private static function anyShortLine(array $makeups): bool
    {
        foreach ($makeups as $makeup) {
            if ($makeup->shortLine() !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * One page of the plants whose name or parents contain the text (of every
     * plant when it is empty), at the given stage when there is one: the
     * search box alone, without the other filters.
     *
     * @return array{rows: list<Plant>, pagination: Pagination, makeups: array<int, PlantMakeup>, traits: array<int, PlantTraits>, makeupColumn: bool, foundBy: array<int, list<string>>}
     */
    public function plantsNamed(string $query, ?Stage $stage = null, int $page = 1, int $perPage = self::PER_PAGE): array
    {
        return $this->plantsListed(new PlantListFilter(trim($query), $stage), $page, $perPage);
    }

    /**
     * The choices of the species filter: every species, and a retired one
     * that may still be on plants. The six forms that became varieties in 0051
     * are not offered (D193): their plants are under their species now.
     *
     * @return list<Species>
     */
    public function speciesChoices(): array
    {
        return array_values(array_filter(
            $this->makeups->allSpecies(),
            static fn (Species $species): bool => !$species->becameVariety()
        ));
    }

    /**
     * The species a search text names, when it names exactly one, for the
     * "Find by ancestry" link (D205). The text finds plants by their names and
     * parents; most plants with Flava in their makeup do not say so in their
     * name, so the species filter lists others. Null when a species is
     * already chosen, or when the text names none or several.
     */
    public function speciesNamedIn(PlantListFilter $filter): ?Species
    {
        if ($filter->species !== null) {
            return null;
        }
        preg_match_all('/\p{L}+/u', mb_strtolower($filter->query), $words);
        $named = array_values(array_filter(
            $this->speciesChoices(),
            static fn (Species $species): bool => in_array(mb_strtolower($species->name), $words[0], true)
        ));

        return count($named) === 1 ? $named[0] : null;
    }

    /**
     * The species, varieties or hybrids the search text is another name of
     * (D228): "S. × moorei" is Flava × Leucophylla. The page says so and links
     * to the plants with that makeup, few of which have the name in theirs.
     * Empty when a species is already chosen, or the text is no such name.
     *
     * @return array<string, list<ClassificationName>> what it means => the names
     */
    public function otherNamesIn(PlantListFilter $filter): array
    {
        return $filter->species !== null || $filter->query === '' ? [] : $this->classificationNames->all()->named($filter->query);
    }

    /**
     * The choices of the variety filter (D194): every variety, retired ones
     * included, each under its species. The form shows only those of the
     * species chosen (dependent-select.js); PlantListFilter::fromQuery()
     * ignores a variety of another species.
     *
     * @return list<Variety>
     */
    public function varietyChoices(): array
    {
        return $this->makeups->allVarieties();
    }

    /**
     * The choices of the trait filter: every trait, retired ones included.
     *
     * @return list<PlantTrait>
     */
    public function traitChoices(): array
    {
        return $this->traits->allTraits();
    }
}
