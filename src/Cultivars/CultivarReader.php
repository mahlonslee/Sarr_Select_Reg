<?php

declare(strict_types=1);

namespace SarrSelectReg\Cultivars;

use SarrSelectReg\Core\Pagination;
use SarrSelectReg\Core\RecordCode;
use SarrSelectReg\Core\RecordIdSearch;
use SarrSelectReg\Core\ShowMore;
use SarrSelectReg\Crosses\CrossSearch;
use SarrSelectReg\Crosses\ParentName;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Plants\PlantName;
use SarrSelectReg\Plants\PlantRepository;

/**
 * What the pages show about cultivars (D249): the list and its search, the
 * plants of one cultivar, and what a reviewer should know when a plant is
 * proposed for a name that has a record already. Reads only; everything it
 * gives is open to every visitor.
 */
final class CultivarReader
{
    /** Cultivars on one page of /cultivars. */
    public const PER_PAGE = 50;

    /** Labelled plants a cultivar's page lists at first, and adds with each "Show more". */
    private const LABELLED_SHOWN = 20;

    /** The most names a form suggests; any other cultivar's name can still be typed. */
    private const NAMES_SUGGESTED = 1000;

    public function __construct(
        private readonly CultivarRepository $cultivars,
        private readonly CultivarListRepository $lists,
        private readonly PlantRepository $plants
    ) {
    }

    /**
     * One page of the cultivars a search text finds (all of them when it is
     * empty), by name, each with its confirmed plant and how many plants are
     * labelled as it.
     *
     * @return array{rows: list<array{cultivar: Cultivar, plant: ?Plant, labelled: int}>, pagination: Pagination}
     */
    public function listed(string $query, int $page = 1, int $perPage = self::PER_PAGE): array
    {
        $key = CrossSearch::searchKey($query);
        $idSearch = RecordIdSearch::from($query);
        $pagination = new Pagination($page, $perPage, $this->lists->count($key, $idSearch));
        $found = $this->lists->page($key, $idSearch, $pagination->perPage, $pagination->offset());

        $cultivars = $this->cultivars->findAll(array_column($found, 'id'));
        $plants = $this->plants->findAll(array_values(array_filter(array_column($found, 'plant_id'))));

        return [
            'rows' => array_map(static fn (array $row): array => [
                'cultivar' => $cultivars[$row['id']],
                'plant'    => $row['plant_id'] === null ? null : $plants[$row['plant_id']],
                'labelled' => $row['labelled'],
            ], $found),
            'pagination' => $pagination,
        ];
    }

    /**
     * The cultivar a text names exactly: by its ID, its name, or the name it
     * is registered under with the ICPS; quotation marks, capitals and spaces
     * do not matter. Null when none has it, or when it is the ICPS name of
     * more than one.
     */
    public function called(string $text): ?Cultivar
    {
        $id = RecordCode::parse(Cultivar::CODE_PREFIX, $text);
        if ($id !== null) {
            return $this->cultivars->find($id);
        }
        $name = PlantName::clean($text);

        return $name === ''
            ? null
            : $this->cultivars->named((string) PlantName::key($name)) ?? $this->cultivars->withIcpsName(ParentName::key($name));
    }

    /** @return list<string> the names a form suggests for a cultivar */
    public function names(): array
    {
        return $this->lists->names(self::NAMES_SUGGESTED);
    }

    /** The plant that is the cultivar, or null when none is confirmed. */
    public function plantOf(Cultivar $cultivar): ?Plant
    {
        $id = $this->cultivars->confirmedPlantId($cultivar->id);

        return $id === null ? null : $this->plants->find($id);
    }

    /**
     * The plants labelled as the cultivar, oldest record first.
     *
     * @return array{items: list<Plant>, more: ShowMore}
     */
    public function labelledAs(Cultivar $cultivar, int $batches): array
    {
        $more = new ShowMore('labelled', self::LABELLED_SHOWN, $batches, $this->lists->countLabelled($cultivar->id));

        return ['items' => $this->inOrder($this->lists->labelledIds($cultivar->id, $more->limit())), 'more' => $more];
    }

    /**
     * The plants that were the cultivar's confirmed plant before: one whose
     * record was removed, or that was set back below Cultivar. One whose clone
     * name is another now is left out: it was at Cultivar under that name.
     *
     * @return list<Plant>
     */
    public function earlierPlants(Cultivar $cultivar): array
    {
        return array_values(array_filter(
            $this->inOrder($this->lists->onceConfirmedIds($cultivar->id)),
            static fn (Plant $plant): bool => PlantName::key($plant->cloneName) === $cultivar->nameKey
        ));
    }

    /**
     * What to know before a plant below Cultivar becomes one: the record its
     * clone name has already, with that record's present and earlier plants,
     * and the other cultivar the plant is labelled as. Null when there is
     * nothing to say.
     *
     * @return array{cultivar: ?Cultivar, plants: list<Plant>, label: ?Cultivar}|null
     */
    public function aboutProposal(Plant $plant): ?array
    {
        if ($plant->isConfirmed()) {
            return null;
        }
        $cultivar = $plant->cloneName === null ? null : $this->cultivars->named((string) PlantName::key($plant->cloneName));
        $label = $plant->cultivarId === null || $plant->cultivarId === $cultivar?->id ? null : $this->cultivars->find($plant->cultivarId);
        if ($cultivar === null && $label === null) {
            return null;
        }
        $plants = $cultivar === null ? [] : array_filter([$this->plantOf($cultivar), ...$this->earlierPlants($cultivar)]);

        return [
            'cultivar' => $cultivar,
            'plants'   => array_values(array_filter($plants, static fn (Plant $other): bool => $other->id !== $plant->id)),
            'label'    => $label,
        ];
    }

    /**
     * @param list<int> $ids
     * @return list<Plant> the plants with these ids, in this order
     */
    private function inOrder(array $ids): array
    {
        $plants = $this->plants->findAll($ids);

        return array_map(static fn (int $id): Plant => $plants[$id], $ids);
    }
}
