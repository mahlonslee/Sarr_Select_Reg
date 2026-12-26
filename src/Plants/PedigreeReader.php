<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

use SarrSelectReg\Crosses\ParentName;

/**
 * Reads a plant's parents, their parents and so on, for its Pedigree page
 * (D236). It only reads what is recorded, for every visitor alike.
 *
 * - The parents of a plant from a Growout are those of its cross (D23), and a
 *   plant from a self-pollinated cross has one (D98).
 * - A link to a merged record leads to the record that was kept (D27). A
 *   removed record gives only the name typed for the parent (D35), and nothing
 *   behind it.
 * - An ancestor found more than once is written out once, where it is the
 *   closest ancestor, because the most generations fit behind it there; between
 *   two equally close places, the first on the page. Its other places say
 *   "shown above" or "shown below". That also ends a circle, which linking
 *   refuses (ParentLinkService) but bad data could hold.
 *
 * The plants are read one generation at a time, so the number of queries goes
 * by the generations, not by the plants.
 */
final class PedigreeReader
{
    /** How many generations the page shows at first. */
    public const GENERATIONS = 3;

    /** The most it shows: 126 ancestors. */
    public const MAX_GENERATIONS = 6;

    /** How many merges in a row are followed; more than that is taken for bad data. */
    private const MAX_MERGES = 10;

    public function __construct(private readonly PlantRepository $plants)
    {
    }

    /** The number of generations in an address (?generations=4): 3 to 6, and 3 for anything else. */
    public static function generationsFrom(string $text): int
    {
        return in_array($text, array_map('strval', range(self::GENERATIONS, self::MAX_GENERATIONS)), true)
            ? (int) $text
            : self::GENERATIONS;
    }

    public function of(Plant $plant, int $generations = self::GENERATIONS): Pedigree
    {
        // Every linked id => the record it leads to; and each record's one place on the page (place()).
        $records = [$plant->id => $plant];
        $places = [$plant->id => ''];

        $children = [$plant];
        for ($generation = 1; $generation <= $generations && $children !== []; $generation++) {
            $records += $this->records(self::linkedIds($children, $records));
            $found = [];
            foreach ($children as $child) {
                foreach (self::parentsOf($child) as $parent) {
                    $record = $records[$parent['plantId'] ?? 0] ?? null;
                    if ($record !== null && !$record->isRemoved() && !isset($places[$record->id])) {
                        $places[$record->id] = self::place($child, $parent['side']);
                        $found[] = $record;
                    }
                }
            }
            $children = $found;
        }

        $written = [$plant->id => true];

        return new Pedigree($plant, self::entriesOf($plant, $generations, $records, $places, $written));
    }

    /**
     * The entries of a plant's parents, with those behind them. It goes down
     * the page as a reader does, so $written knows what stands above.
     *
     * @param int               $generations how many generations to write, this one included
     * @param array<int, Plant>  $records     linked plant id => the record it leads to
     * @param array<int, string> $places      plant id => the one place it is written out
     * @param array<int, true>   $written     the plants written out so far; added to
     * @return list<PedigreeEntry>
     */
    private static function entriesOf(Plant $child, int $generations, array $records, array $places, array &$written): array
    {
        if ($generations === 0) {
            return [];
        }

        $entries = [];
        foreach (self::parentsOf($child) as ['side' => $side, 'name' => $name, 'plantId' => $plantId]) {
            $record = $plantId === null ? null : ($records[$plantId] ?? null);
            if ($plantId === null) {
                $entries[] = new PedigreeEntry($side, $name, ParentName::namesNoPlant($name) ? PedigreeState::NoOnePlant : PedigreeState::NameOnly);
            } elseif ($record === null || $record->isRemoved()) {
                $entries[] = new PedigreeEntry($side, $name, PedigreeState::Removed);
            } elseif (($places[$record->id] ?? null) !== self::place($child, $side)) {
                $entries[] = new PedigreeEntry($side, $name, isset($written[$record->id]) ? PedigreeState::ShownAbove : PedigreeState::ShownBelow, $record);
            } else {
                $written[$record->id] = true;
                $entries[] = new PedigreeEntry($side, $name, PedigreeState::Linked, $record, self::entriesOf($record, $generations - 1, $records, $places, $written));
            }
        }

        return $entries;
    }

    /**
     * A plant's recorded parents, pod parent first: the usual way to write a cross.
     *
     * @return list<array{side: PedigreeSide, name: string, plantId: ?int}>
     */
    private static function parentsOf(Plant $plant): array
    {
        if (!$plant->hasParents()) {
            return [];
        }
        $pod = ['name' => (string) $plant->podParent(), 'plantId' => $plant->podParentPlantId()];

        return $plant->isFromSelf
            ? [['side' => PedigreeSide::Selfed] + $pod]
            : [
                ['side' => PedigreeSide::Pod] + $pod,
                ['side' => PedigreeSide::Pollen, 'name' => (string) $plant->pollenParent(), 'plantId' => $plant->pollenParentPlantId()],
            ];
    }

    /** A place on the page: a side of a plant that is itself written out only once. */
    private static function place(Plant $child, PedigreeSide $side): string
    {
        return $child->id . ' ' . $side->value;
    }

    /**
     * The linked parents of these plants that have not been read yet.
     *
     * @param list<Plant>       $children
     * @param array<int, Plant> $records
     * @return list<int>
     */
    private static function linkedIds(array $children, array $records): array
    {
        $ids = [];
        foreach ($children as $child) {
            foreach (self::parentsOf($child) as $parent) {
                if ($parent['plantId'] !== null && !isset($records[$parent['plantId']])) {
                    $ids[$parent['plantId']] = $parent['plantId'];
                }
            }
        }

        return array_values($ids);
    }

    /**
     * These plants, a merged one replaced by the record that was kept.
     *
     * @param list<int> $ids
     * @return array<int, Plant> the id asked for => the record it leads to
     */
    private function records(array $ids): array
    {
        $records = $this->plants->findAll($ids);
        for ($merges = 0; $merges < self::MAX_MERGES; $merges++) {
            $keptIds = array_filter(array_map(static fn (Plant $record): ?int => $record->mergedIntoId, $records));
            if ($keptIds === []) {
                break;
            }
            $kept = $this->plants->findAll(array_values(array_unique($keptIds)));
            foreach ($keptIds as $id => $keptId) {
                $records[$id] = $kept[$keptId] ?? $records[$id];
            }
        }

        return $records;
    }
}
