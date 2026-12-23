<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

use SarrSelectReg\Audit\ChangeLog;
use SarrSelectReg\Audit\ModeratorReason;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\RecordCode;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Crosses\DirectionalCross;
use SarrSelectReg\Crosses\DirectionalCrossRepository;
use SarrSelectReg\Crosses\DirectionalCrossService;
use SarrSelectReg\Crosses\ParentName;
use SarrSelectReg\Users\User;

/**
 * Rules for linking a parent to the plant record of that parent
 * (DECISIONS D9, D28):
 *
 * - A parent is always a typed name; the link to a plant record is an extra,
 *   made by hand, one parent at a time. Names are never converted
 *   automatically.
 * - A Directional Cross has a link for each parent. So does a plant entered
 *   directly. A plant from a Growout has none of its own: it follows its
 *   cross (D23), so its parents are linked on the cross.
 * - A self-pollinated cross (D98) has one parent to link, the pod parent.
 *   The link says which plant record the self is of, and each plant record
 *   has one self (D134), so a link that would give it a second is refused.
 * - Whoever may edit the cross or the plant may set or remove its links.
 * - Any signed-in member may create the plant record of a cross's parent
 *   that has none, from the cross's page; the new record is linked to the
 *   cross as that parent in the same transaction (D173). A Moderator can
 *   undo the link like any other.
 * - The record linked to must exist and must not have been removed.
 * - No plant can be its own ancestor: a link is refused when it would make a
 *   circle, directly or through other links.
 * - Every change goes in the change log.
 */
final class ParentLinkService
{
    /** Which parent ('pod' or 'pollen', as submitted) => the column holding its link. */
    private const COLUMNS = ['pod' => 'pod_parent_plant_id', 'pollen' => 'pollen_parent_plant_id'];

    public function __construct(
        private readonly Database $db,
        private readonly PlantRepository $plants,
        private readonly DirectionalCrossRepository $crosses,
        private readonly PlantService $plantService,
        private readonly DirectionalCrossService $crossService,
        private readonly ChangeLog $changeLog
    ) {
    }

    /**
     * Set or remove the link from one parent of a plant entered directly.
     *
     * @param string $side 'pod' or 'pollen'
     * @param string $code   the parent's plant ID as typed, e.g. 'sarr-12'; empty removes the link
     * @param string $reason why, from a Moderator or Admin changing someone else's plant (D61)
     * @return Plant|null the plant record now linked, or null when there is none
     * @throws ValidationException|HttpException
     */
    public function setPlantParent(User $actor, int $plantId, string $side, string $code, string $reason = ''): ?Plant
    {
        $column = self::column($side);
        $this->plantService->guardEditable($actor, $this->existingPlant($plantId));

        return $this->db->transaction(function () use ($actor, $plantId, $side, $column, $code, $reason): ?Plant {
            $plant = $this->existingPlant($plantId);
            // Again, on the row as it is now: it may have been removed a moment ago.
            $this->plantService->guardEditable($actor, $plant);
            if ($plant->isFromGrowout()) {
                throw new ValidationException(['plant_code' => "{$plant->code()} takes its parents from {$plant->directionalCrossCode()}. Link the parent on that cross's page."]);
            }
            if (!$plant->hasParents()) {
                throw new ValidationException(['plant_code' => "{$plant->code()} is not from a recorded cross, so it has no parent to link."]);
            }

            $reason = self::reasonFrom($actor, $plant->createdBy, $reason);
            $parent = $this->parentFrom($code);
            if ($parent !== null && $parent->id === $plant->id) {
                throw new ValidationException(['plant_code' => 'A plant cannot be its own parent.']);
            }
            if ($parent !== null && isset($this->lineage($parent)[$plant->id])) {
                throw new ValidationException(['plant_code' => "{$parent->code()} is recorded as descended from {$plant->code()}, so it cannot also be its parent."]);
            }

            $old = $side === 'pod' ? $plant->ownPodParentPlantId : $plant->ownPollenParentPlantId;
            if ($old !== $parent?->id) {
                $this->plants->update($plant->id, [$column => $parent?->id], $actor->id);
                $this->log($actor, 'plant', $plant->id, $side, $old, $parent);
                ModeratorReason::log($this->changeLog, $actor, 'plant', $plant->id, $reason);
            }

            return $parent;
        });
    }

    /**
     * Set or remove the link from one parent of a Directional Cross. Every
     * plant picked out of the cross's Growouts then shows the link too.
     *
     * @param string $side 'pod' or 'pollen'
     * @param string $code   the parent's plant ID as typed; empty removes the link
     * @param string $reason why, from a Moderator or Admin changing someone else's cross (D61)
     * @return Plant|null the plant record now linked, or null when there is none
     * @throws ValidationException|HttpException
     */
    public function setCrossParent(User $actor, int $crossId, string $side, string $code, string $reason = ''): ?Plant
    {
        $column = self::column($side);
        $cross = $this->existingCross($crossId);
        if (!$this->crossService->canEdit($actor, $cross)) {
            throw HttpException::forbidden('Only the person who added this cross, Moderators and Admins can link its parents.')
                ->withBackLink($cross->path(), $cross->code());
        }

        return $this->db->transaction(function () use ($actor, $crossId, $side, $column, $code, $reason): ?Plant {
            $cross = $this->existingCross($crossId);
            $reason = self::reasonFrom($actor, $cross->createdBy, $reason);
            $parent = $this->parentFrom($code);
            foreach ($parent === null ? [] : $this->lineage($parent) as $ancestor) {
                if ($ancestor->directionalCrossId === $cross->id) {
                    $how = $ancestor->id === $parent->id ? '' : " (through {$ancestor->code()})";
                    throw new ValidationException(['plant_code' => "{$parent->code()} comes from this cross{$how}, so it cannot be its parent."]);
                }
            }

            $old = $side === 'pod' ? $cross->podParentPlantId : $cross->pollenParentPlantId;
            if ($old !== $parent?->id) {
                $changes = [$column => $parent?->id];
                if ($cross->isSelf) {
                    $this->guardSelfLink($cross, $side, $parent);
                    // A self's pollen link repeats the pod parent's (migration 0030); logged once, as the pod parent.
                    $changes = array_fill_keys(self::COLUMNS, $parent?->id);
                }
                $this->crosses->update($cross->id, $changes, $actor->id);
                $this->log($actor, 'directional_cross', $cross->id, $side, $old, $parent);
                ModeratorReason::log($this->changeLog, $actor, 'directional_cross', $cross->id, $reason);
            }

            return $parent;
        });
    }

    /**
     * Whether $viewer may create the plant record of one parent of a cross
     * from the cross's page (D173): any signed-in member, for a parent with
     * a name that stands for a plant and no record linked yet. A self has
     * only its pod parent to create (D98).
     *
     * @param string $side 'pod' or 'pollen'
     */
    public static function mayCreateRecordFor(?User $viewer, DirectionalCross $cross, string $side): bool
    {
        [$name, $linked] = match ($side) {
            'pod'    => [$cross->podParent, $cross->podParentPlantId],
            'pollen' => [$cross->isSelf ? null : $cross->pollenParent, $cross->pollenParentPlantId],
            default  => [null, null],
        };

        return $viewer !== null && $name !== null && $linked === null && !ParentName::namesNoPlant($name);
    }

    /**
     * Create the plant record of one parent of a cross and link the cross to
     * it as that parent, both or neither (D173). The plant is entered
     * directly, with the same form and rules as PlantService::createDirect().
     *
     * A new record has no ancestors yet, so the link cannot make a circle;
     * on a self, the new plant cannot already have a self of its own either.
     *
     * @param string               $side      'pod' or 'pollen'
     * @param array<string, mixed> $input     as for PlantService::createDirect()
     * @param array<string, mixed> $customRaw
     * @throws ValidationException when the plant's form has a problem, or the parent has been linked meanwhile
     * @throws HttpException when the cross does not exist or the side is not a parent
     */
    public function createParentRecord(User $actor, int $crossId, string $side, array $input, array $customRaw): Plant
    {
        $column = self::column($side);

        return $this->db->transaction(function () use ($actor, $crossId, $side, $column, $input, $customRaw): Plant {
            // Checked on the row as it is now: someone may have linked the parent a moment ago.
            $cross = $this->existingCross($crossId);
            if (!self::mayCreateRecordFor($actor, $cross, $side)) {
                throw new ValidationException(['form' => "The {$side} parent of {$cross->code()} already has a plant record, or is not one plant. Nothing was added."]);
            }

            $plant = $this->plantService->createDirect($actor, $input, $customRaw);
            // A self's pollen link repeats the pod parent's (migration 0030).
            $changes = $cross->isSelf ? array_fill_keys(self::COLUMNS, $plant->id) : [$column => $plant->id];
            $this->crosses->update($cross->id, $changes, $actor->id);
            $this->log($actor, 'directional_cross', $cross->id, $side, null, $plant);

            return $plant;
        });
    }

    /**
     * Refuse a link on a self-pollinated cross that cannot be made: to its
     * pollen side, or one after which two selfs would be of the same plant.
     *
     * @throws ValidationException
     */
    private function guardSelfLink(DirectionalCross $cross, string $side, ?Plant $parent): void
    {
        if ($side !== 'pod') {
            throw new ValidationException(['plant_code' => 'A self-pollinated cross has no pollen parent to link. Link its pod parent.']);
        }
        $other = $this->crosses->findSelf(ParentName::key($cross->podParent), $parent?->id);
        if ($other !== null && $other->id !== $cross->id) {
            throw new ValidationException(['plant_code' => $parent === null
                ? "Without this link the cross would be the same as {$other->code()} ({$other->title()}, no plant record linked). Link it to another plant record instead."
                : "The self of {$parent->code()} is already recorded as {$other->code()}. Use that cross instead."]);
        }
    }

    /**
     * The reason anyone but the record's own member must give (D61), or null.
     *
     * @throws ValidationException when it is missing or too long
     */
    private static function reasonFrom(User $actor, int $ownerId, string $typed): ?string
    {
        $errors = [];
        $reason = ModeratorReason::read($actor, $ownerId, $typed, $errors);
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return $reason;
    }

    /**
     * A plant and all its recorded ancestors: the plants its parents are
     * linked to, their parents, and so on up. Used to refuse a link or a
     * merge that would make a plant its own ancestor.
     *
     * A record that was merged counts as the record it was merged into, so
     * the walk goes on from there as well: an old link to a merged record
     * cannot hide a circle.
     *
     * @return array<int, Plant> keyed by plant id; includes $plant itself
     */
    public function lineage(Plant $plant): array
    {
        $found = [];
        $toVisit = [$plant];
        while ($toVisit !== []) {
            $current = array_pop($toVisit);
            if (isset($found[$current->id])) {
                continue;
            }
            $found[$current->id] = $current;

            foreach ([$current->podParentPlantId(), $current->pollenParentPlantId(), $current->mergedIntoId] as $parentId) {
                $parent = $parentId === null || isset($found[$parentId]) ? null : $this->plants->find($parentId);
                if ($parent !== null) {
                    $toVisit[] = $parent;
                }
            }
        }

        return $found;
    }

    /**
     * The plant record a typed ID names, or null when nothing was typed.
     *
     * @throws ValidationException when the ID is not a usable plant record
     */
    private function parentFrom(string $code): ?Plant
    {
        $code = trim($code);
        if ($code === '') {
            return null;
        }

        $id = RecordCode::parse(Plant::CODE_PREFIX, $code);
        $parent = $id === null ? null : $this->plants->find($id);
        $error = match (true) {
            $id === null         => 'Type a plant ID such as SARR-000012, or leave it empty to remove the link.',
            $parent === null     => "There is no plant with the ID $code.",
            $parent->isMerged()  => "{$parent->code()} was merged into {$parent->mergedIntoCode()}. Link that record instead.",
            $parent->isRemoved() => "{$parent->code()} has been removed, so it cannot be linked.",
            default              => null,
        };
        if ($error !== null) {
            throw new ValidationException(['plant_code' => $error]);
        }

        return $parent;
    }

    private function log(User $actor, string $entity, int $entityId, string $side, ?int $oldPlantId, ?Plant $new): void
    {
        $this->changeLog->record(
            $actor->id,
            $new === null ? 'unlink' : 'link',
            $entity,
            $entityId,
            $side . '_parent_plant',
            $oldPlantId === null ? null : RecordCode::format(Plant::CODE_PREFIX, $oldPlantId),
            $new?->code()
        );
    }

    /** @throws HttpException when $side is not one of the two parents (the forms only send 'pod' or 'pollen') */
    private static function column(string $side): string
    {
        return self::COLUMNS[$side] ?? throw HttpException::badRequest('Choose the pod parent or the pollen parent.');
    }

    private function existingPlant(int $id): Plant
    {
        return $this->plants->find($id) ?? throw HttpException::notFound('That plant does not exist.');
    }

    private function existingCross(int $id): DirectionalCross
    {
        return $this->crosses->find($id) ?? throw HttpException::notFound('That cross does not exist.');
    }
}
