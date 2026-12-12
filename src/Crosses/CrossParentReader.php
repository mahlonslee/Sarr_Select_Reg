<?php

declare(strict_types=1);

namespace SarrSelectReg\Crosses;

use SarrSelectReg\Photos\PhotoReader;
use SarrSelectReg\Plants\ParentLinkService;
use SarrSelectReg\Plants\PlantRepository;
use SarrSelectReg\Users\User;

/**
 * The two parents of a Directional Cross for the Directional Cross, Seed
 * Cross and Growout pages, which show them alike (D173): each parent's
 * name, its linked plant record, that record's thumbnail and, for a
 * signed-in member, the way to create the record of a parent that has none.
 * Reads only.
 */
final class CrossParentReader
{
    public function __construct(
        private readonly PlantRepository $plants,
        private readonly PhotoReader $photos
    ) {
    }

    /**
     * @return array{0: CrossParent, 1: CrossParent} the pod parent, then the pollen parent
     */
    public function of(?User $viewer, DirectionalCross $cross): array
    {
        $pod = $cross->podParentPlantId === null ? null : $this->plants->find($cross->podParentPlantId);
        // A self's pollen side repeats the pod parent's link (migration 0030); it is shown as "Self" with no link.
        $pollen = $cross->isSelf || $cross->pollenParentPlantId === null ? null : $this->plants->find($cross->pollenParentPlantId);

        // One question to the database for both thumbnails. mainOfPlants() gives only a photo every visitor may see.
        $linkedIds = array_values(array_filter([$pod?->id, $pollen?->id], static fn (?int $id): bool => $id !== null));
        $thumbs = $this->photos->mainOfPlants($linkedIds);

        return [
            new CrossParent('pod', $cross->podParent, false, $pod, $pod === null ? null : ($thumbs[$pod->id] ?? null),
                ParentLinkService::mayCreateRecordFor($viewer, $cross, 'pod')),
            new CrossParent('pollen', $cross->pollenLabel(), $cross->isSelf, $pollen, $pollen === null ? null : ($thumbs[$pollen->id] ?? null),
                ParentLinkService::mayCreateRecordFor($viewer, $cross, 'pollen')),
        ];
    }
}
