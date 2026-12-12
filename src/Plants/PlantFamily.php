<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

use SarrSelectReg\Core\ShowMore;
use SarrSelectReg\Photos\Photo;
use SarrSelectReg\Photos\PhotoListRepository;
use SarrSelectReg\Photos\PhotoReader;

/**
 * The "Family" strip of a plant's page (D47): the main photos of its
 * recorded relatives, each a way to that relative's page.
 *
 * A relative is a linked parent, a plant picked out of the same Growout, or
 * one of this plant's offspring (a plant that has it linked as a parent, on
 * its own record or through its cross, D136); in that order, and within one
 * kind the oldest record first. Only relatives with a photo that every
 * visitor may see are shown, because the strip is made of photos.
 *
 * A big Growout gives a plant hundreds of relatives, so the strip shows the
 * first of them and "Show more" (D130). Only ids are read for the whole
 * family; the plant records and photos are loaded for the ones shown.
 */
final class PlantFamily
{
    /** How many relatives the strip shows at first, and adds with each "Show more". */
    public const SHOWN = 12;

    public function __construct(
        private readonly PlantRepository $plants,
        private readonly PhotoListRepository $photoRows,
        private readonly PhotoReader $photos
    ) {
    }

    /**
     * The first relatives of a plant that have a main photo.
     *
     * @param int $batches how many batches to show (ShowMore::batchesFrom())
     * @return array{items: list<array{plant: Plant, photo: Photo, relation: string}>, more: ShowMore}
     */
    public function strip(Plant $plant, int $batches = 1): array
    {
        $relations = $this->relations($plant);
        // A removed plant has no photo everyone may see, so this also leaves removed relatives out.
        $withPhoto = array_flip($this->photoRows->plantsSeenByAll(array_keys($relations)));
        $relations = array_intersect_key($relations, $withPhoto);

        $more = new ShowMore('family', self::SHOWN, $batches, count($relations));
        $shown = array_slice($relations, 0, $more->limit(), true);
        $records = $this->plants->findAll(array_keys($shown));
        $main = $this->photos->mainOfPlants(array_keys($shown));

        $items = [];
        foreach ($shown as $id => $relation) {
            if (isset($records[$id], $main[$id])) {
                $items[] = ['plant' => $records[$id], 'photo' => $main[$id], 'relation' => $relation];
            }
        }

        return ['items' => $items, 'more' => $more];
    }

    /**
     * Every relative of the plant, in the order of the strip.
     *
     * @return array<int, string> plant id => how it is related; a plant that is two things at once keeps the first
     */
    private function relations(Plant $plant): array
    {
        $relations = [];
        $add = static function (?int $id, string $relation) use (&$relations, $plant): void {
            if ($id !== null && $id !== $plant->id) {
                $relations[$id] ??= $relation;
            }
        };

        $add($plant->podParentPlantId(), 'pod parent');
        $add($plant->pollenParentPlantId(), 'pollen parent');
        foreach ($plant->growoutId === null ? [] : $this->plants->idsForGrowout($plant->growoutId) as $id) {
            $add($id, 'same Growout');
        }
        foreach ($this->plants->offspringIdsOf($plant->id) as $id) {
            $add($id, 'offspring');
        }

        return $relations;
    }
}
