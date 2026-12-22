<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

use SarrSelectReg\Core\RecordIdSearch;
use SarrSelectReg\Core\SortColumn;
use SarrSelectReg\Core\SortDirection;
use SarrSelectReg\Core\SortOrder;
use SarrSelectReg\Crosses\CrossSearch;

/**
 * What the Plants list (/plants) is narrowed by: the search text, a stage,
 * and the filters of D159 answer i: a hybrid class, a species ("every plant
 * with Flava in it", or with one variety of it, D193), a second species it is
 * crossed with ("Flava and Leucophylla and no other", D228), a trait the plant
 * shows, carries, or either, and a generation (D230). It also carries the
 * order the list is sorted in (D175), which narrows nothing.
 *
 * Every part is optional and they all apply together. The values travel in
 * the address (?q=…&stage=…&class=…&species=…&variety=…&with=…&trait=…&trait_is=…&generation=…&sort=…), so
 * a filtered, sorted list can be linked to and paged: fromQuery() reads them
 * and toQuery() writes them back. A value the site does not know (a stage that
 * does not exist, a species id not in the list) is ignored, as the stage
 * filter always did, so an old link still opens a list.
 *
 * This class only holds the choices and puts them into words; the SQL is in
 * PlantListRepository::filter() and ::orderBy().
 */
final class PlantListFilter
{
    /** The address names of the values, in the order they are written. */
    public const PARAMS = ['q', 'stage', 'class', 'species', 'variety', 'with', 'trait', 'trait_is', 'generation', 'sort'];

    /** The list's own order, newest plant first, in the form of SortOrder::toText(). */
    public const DEFAULT_SORT = '-id';

    /** The order the list is shown in (D175); newest first unless a heading was clicked. */
    public readonly SortOrder $sort;

    /**
     * @param string           $query   the search text, '' for none
     * @param Species|null     $species list only plants with a share of this species
     * @param PlantTrait|null  $trait   list only plants with this trait, as $traitMatch says
     * @param SortOrder|null   $sort    the order of the list; null for the default, newest first
     * @param Variety|null     $variety list only plants with a share of $species with this variety
     * @param Variety|null     $droppedVariety a variety the address asked for that is not one of $species, so it
     *                                  narrows nothing; the page says so (droppedVarietyNote(), D205)
     * @param ClassificationItem|null $crossedWith with $species: list only plants whose makeup has that one,
     *                                  this one and no other species (D228)
     * @param Generation|null  $generation list only plants of this generation, their cross's or their own (D230)
     */
    public function __construct(
        public readonly string $query = '',
        public readonly ?Stage $stage = null,
        public readonly ?HybridClass $class = null,
        public readonly ?Species $species = null,
        public readonly ?PlantTrait $trait = null,
        public readonly TraitMatch $traitMatch = TraitMatch::Either,
        ?SortOrder $sort = null,
        public readonly ?Variety $variety = null,
        public readonly ?Variety $droppedVariety = null,
        public readonly ?ClassificationItem $crossedWith = null,
        public readonly ?Generation $generation = null
    ) {
        $this->sort = $sort ?? self::sortFrom('');
    }

    /**
     * The order the address asks for, read against the columns the list can
     * be sorted by. The SQL for each column is PlantListRepository::orderBy().
     * The Photo and Makeup columns are not sortable: a photo has no order, and
     * a makeup is several shares.
     *
     * @param string $text the address value, '-stage,name' ('' for newest first)
     */
    public static function sortFrom(string $text): SortOrder
    {
        $ascending = SortDirection::Ascending;
        $descending = SortDirection::Descending;

        return new SortOrder([
            new SortColumn('id', 'ID', $ascending, 'lowest first', 'highest first'),
            new SortColumn('name', 'Name', $ascending, 'A to Z', 'Z to A'),
            new SortColumn('parents', 'Parents', $ascending, 'A to Z', 'Z to A'),
            new SortColumn('from', 'From', $ascending, 'lowest Growout ID first', 'highest Growout ID first'),
            // A first click shows the furthest along first: the plants most likely sought.
            new SortColumn('stage', 'Stage', $descending, 'lowest first', 'highest first'),
            new SortColumn('added_by', 'Added by', $ascending, 'A to Z', 'Z to A'),
            new SortColumn('added', 'Added', $descending, 'oldest first', 'newest first'),
        ], self::DEFAULT_SORT, $text);
    }

    /**
     * The filter the address asks for.
     *
     * @param array<string, string> $values the address values named in PARAMS (a missing one counts as '')
     * @param list<Species>         $species every species of the list, retired ones included
     * @param list<PlantTrait>      $traits  every trait of the list, retired ones included
     * @param list<Variety>         $varieties every variety of the list, retired ones included
     *
     * A variety is kept only with its own species (a variety alone brings its
     * species); one of another species is set aside as $droppedVariety. A species that became a variety in 0051 ("Purpurea Venosa",
     * Species::FORMS_MOVED_TO_VARIETIES) is read as its species and that
     * variety, so an old address lists the same plants as before (D193).
     * The second species ("with") is the id of a species or of a variety; it
     * is ignored without a first one, or when it is of the same species.
     */
    public static function fromQuery(array $values, array $species, array $traits, array $varieties = []): self
    {
        $value = static fn (string $name): string => trim($values[$name] ?? '');
        $chosenSpecies = self::withId($species, $value('species'));
        $variety = self::withId($varieties, $value('variety'));
        if ($variety === null && $chosenSpecies !== null && $chosenSpecies->becameVariety()) {
            $varietyKey = Species::FORMS_MOVED_TO_VARIETIES[(string) $chosenSpecies->key];
            foreach ($varieties as $one) {
                if ($one->key === $varietyKey) {
                    $variety = $one;
                    $chosenSpecies = null;
                    break;
                }
            }
        }
        if ($variety !== null && $chosenSpecies === null) {
            $chosenSpecies = self::withId($species, (string) $variety->speciesId);
        }
        $dropped = null;
        if ($variety !== null && $variety->speciesId !== $chosenSpecies?->id) {
            [$variety, $dropped] = [null, $variety];
        }
        $with = ctype_digit($value('with')) ? ClassificationItem::withId((int) $value('with'), $species, $varieties) : null;
        if ($chosenSpecies === null || $with?->species->id === $chosenSpecies->id) {
            $with = null;
        }

        return new self(
            $value('q'),
            Stage::tryFrom($value('stage')),
            HybridClass::tryFrom($value('class')),
            $chosenSpecies,
            self::withId($traits, $value('trait')),
            TraitMatch::tryFrom($value('trait_is')) ?? TraitMatch::Either,
            self::sortFrom($value('sort')),
            $variety,
            $dropped,
            $with,
            Generation::tryFrom($value('generation'))
        );
    }

    /**
     * The choice with this id, as the address writes it; null when there is none.
     *
     * @template T of Species|PlantTrait|Variety
     * @param list<T> $choices
     * @return T|null
     */
    private static function withId(array $choices, string $id): Species|PlantTrait|Variety|null
    {
        foreach ($choices as $choice) {
            if ((string) $choice->id === $id) {
                return $choice;
            }
        }

        return null;
    }

    /**
     * The values to keep in the address, for page links: only the parts in
     * use, so the plain list has the plain address. The sort order is one of
     * them; withoutSort() leaves it out, for the column headings that set it.
     *
     * @return array<string, string>
     */
    public function toQuery(): array
    {
        return $this->withoutSort() + $this->sortQuery();
    }

    /**
     * The values that narrow the list, without the sort order.
     *
     * @return array<string, string>
     */
    public function withoutSort(): array
    {
        $query = [
            'q'       => $this->query,
            'stage'   => $this->stage?->value ?? '',
            'class'   => $this->class?->value ?? '',
            'species' => $this->species === null ? '' : (string) $this->species->id,
            'variety' => $this->variety === null ? '' : (string) $this->variety->id,
            'with'    => $this->crossedWith === null ? '' : (string) $this->crossedWith->id(),
            'trait'   => $this->trait === null ? '' : (string) $this->trait->id,
            // "Either" is what a trait means without a choice, so it is left out.
            'trait_is' => $this->trait === null || $this->traitMatch === TraitMatch::Either ? '' : $this->traitMatch->value,
            'generation' => $this->generation?->value ?? '',
        ];

        return array_filter($query, static fn (string $value): bool => $value !== '');
    }

    /**
     * The sort order as an address value, or nothing for the default order.
     *
     * @return array<string, string>
     */
    public function sortQuery(): array
    {
        $text = $this->sort->toText();

        return $text === '' ? [] : ['sort' => $text];
    }

    /**
     * True when the second line of filters (species, trait, generation) narrows the list.
     * On a phone that line is folded under "More filters" unless it is in use
     * (D180), so a filter in use is never out of sight.
     */
    public function usesSecondLine(): bool
    {
        return $this->species !== null || $this->variety !== null || $this->trait !== null || $this->generation !== null;
    }

    /** True when any part narrows the list. The sort order narrows nothing. */
    public function isNarrowed(): bool
    {
        return $this->withoutSort() !== [];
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
     * What to say when the variety asked for was set aside, or null when none was.
     *
     * @param list<Species> $species the species list, for the name of the variety's own species
     */
    public function droppedVarietyNote(array $species): ?string
    {
        if ($this->droppedVariety === null || $this->species === null) {
            return null;
        }
        $own = '';
        foreach ($species as $one) {
            if ($one->id === $this->droppedVariety->speciesId) {
                $own = ' of ' . $one->name;
            }
        }

        return "{$this->droppedVariety->name} is a variety{$own}, not of {$this->species->name}, so the list is not narrowed to it.";
    }

    /**
     * Each part in use, in words, for the line above the list:
     * ['at the stage Selection', 'Two-species hybrid', 'with Flava in their makeup'].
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
            $first = (new ClassificationItem($this->species, $this->variety))->name();
            $parts[] = $this->crossedWith === null
                ? "with {$first} in their makeup"
                : "with {$first} and {$this->crossedWith->name()}, and no other species, in their makeup";
        }
        if ($this->trait !== null) {
            $parts[] = $this->traitMatch->describe($this->trait);
        }
        if ($this->generation !== null) {
            $parts[] = 'of the generation ' . $this->generation->label();
        }

        return $parts;
    }
}
