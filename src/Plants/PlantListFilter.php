<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

use SarrSelectReg\Core\RecordIdSearch;
use SarrSelectReg\Crosses\CrossSearch;

/**
 * What the Plants list (/plants) is narrowed by: the search text, a stage,
 * and the filters of D159 answer i: a hybrid class, a species ("every plant
 * with Flava in it") and a trait the plant shows, carries, or either.
 *
 * Every part is optional and they all apply together. The values travel in
 * the address (?q=…&stage=…&class=…&species=…&trait=…&trait_is=…), so a
 * filtered list can be linked to and paged: fromQuery() reads them and
 * toQuery() writes them back. A value the site does not know (a stage that
 * does not exist, a species id not in the list) is ignored, as the stage
 * filter always did, so an old link still opens a list.
 *
 * This class only holds the choices and puts them into words; the SQL is in
 * PlantListRepository::filter().
 */
final class PlantListFilter
{
    /** The address names of the values, in the order they are written. */
    public const PARAMS = ['q', 'stage', 'class', 'species', 'trait', 'trait_is'];

    /**
     * @param string           $query   the search text, '' for none
     * @param Species|null     $species list only plants with a share of this species
     * @param PlantTrait|null  $trait   list only plants with this trait, as $traitMatch says
     */
    public function __construct(
        public readonly string $query = '',
        public readonly ?Stage $stage = null,
        public readonly ?HybridClass $class = null,
        public readonly ?Species $species = null,
        public readonly ?PlantTrait $trait = null,
        public readonly TraitMatch $traitMatch = TraitMatch::Either
    ) {
    }

    /**
     * The filter the address asks for.
     *
     * @param array<string, string> $values the address values named in PARAMS (a missing one counts as '')
     * @param list<Species>         $species every species of the list, retired ones included
     * @param list<PlantTrait>      $traits  every trait of the list, retired ones included
     */
    public static function fromQuery(array $values, array $species, array $traits): self
    {
        $value = static fn (string $name): string => trim($values[$name] ?? '');
        $byId = static function (array $choices, string $id): ?object {
            foreach ($choices as $choice) {
                if ((string) $choice->id === $id) {
                    return $choice;
                }
            }

            return null;
        };

        return new self(
            $value('q'),
            Stage::tryFrom($value('stage')),
            HybridClass::tryFrom($value('class')),
            $byId($species, $value('species')),
            $byId($traits, $value('trait')),
            TraitMatch::tryFrom($value('trait_is')) ?? TraitMatch::Either
        );
    }

    /**
     * The values to keep in the address, for page links: only the parts in
     * use, so the plain list has the plain address.
     *
     * @return array<string, string>
     */
    public function toQuery(): array
    {
        $query = [
            'q'       => $this->query,
            'stage'   => $this->stage?->value ?? '',
            'class'   => $this->class?->value ?? '',
            'species' => $this->species === null ? '' : (string) $this->species->id,
            'trait'   => $this->trait === null ? '' : (string) $this->trait->id,
            // "Either" is what a trait means without a choice, so it is left out.
            'trait_is' => $this->trait === null || $this->traitMatch === TraitMatch::Either ? '' : $this->traitMatch->value,
        ];

        return array_filter($query, static fn (string $value): bool => $value !== '');
    }

    /** True when any part narrows the list. */
    public function isNarrowed(): bool
    {
        return $this->toQuery() !== [];
    }

    /**
     * True when a filter kept under the list's "More filters" fold (species
     * or trait) is in use, so the fold opens by itself and shows it (D160,
     * item 3).
     */
    public function usesMoreFilters(): bool
    {
        return $this->species !== null || $this->trait !== null;
    }

    /**
     * The search text in the form the database compares (ParentName::key()),
     * or null when there is none. Read the same way as on /crosses.
     */
    public function searchKey(): ?string
    {
        $key = CrossSearch::searchKey($this->query);

        return $key === '' ? null : $key;
    }

    /**
     * The search text as a plant ID search ("001", "SARR-17"), or null when it
     * is not one or names another kind of record (D171). The plants whose ID
     * contains its digits are then listed with those the text finds by name.
     */
    public function idSearch(): ?RecordIdSearch
    {
        $idSearch = RecordIdSearch::from($this->query);

        return $idSearch !== null && $idSearch->covers(Plant::CODE_PREFIX) ? $idSearch : null;
    }

    /**
     * The two halves of a "pod × pollen" search, or null (CrossSearch::podAndPollen()).
     *
     * @return array{0: string, 1: string}|null
     */
    public function podAndPollen(): ?array
    {
        return CrossSearch::podAndPollen(CrossSearch::searchKey($this->query));
    }

    /**
     * Each part in use, in words, for the line above the list:
     * ['at the stage Selection', 'Primary Hybrid', 'with Flava in their makeup'].
     *
     * @return list<string>
     */
    public function describe(): array
    {
        $parts = [];
        if ($this->query !== '') {
            $what = $this->idSearch() === null ? 'name or parent' : 'ID, name or parent';
            $parts[] = $what . ' matching “' . $this->query . '”';
        }
        if ($this->stage !== null) {
            $parts[] = 'at the stage ' . $this->stage->label();
        }
        if ($this->class !== null) {
            $parts[] = $this->class->label();
        }
        if ($this->species !== null) {
            $parts[] = 'with ' . $this->species->name . ' in their makeup';
        }
        if ($this->trait !== null) {
            $parts[] = $this->traitMatch->describe($this->trait->name);
        }

        return $parts;
    }
}
