<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

use SarrSelectReg\Audit\ChangeLog;
use SarrSelectReg\Collections\GrowerCopyMerger;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\RecordCode;
use SarrSelectReg\Core\Text;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Crosses\DirectionalCrossRepository;
use SarrSelectReg\Crosses\GrowoutRepository;
use SarrSelectReg\Crosses\ParentName;
use SarrSelectReg\Cultivars\CultivarLinkService;
use SarrSelectReg\Stages\PlantVoteRepository;
use SarrSelectReg\Stages\RequestCloser;
use SarrSelectReg\Users\User;

/**
 * Rules for removing, restoring and merging plant records (DECISIONS D27):
 *
 * - Only Moderators and Admins do any of these, and a reason is required
 *   for removing and merging.
 * - Nothing is deleted. A removed record is hidden from lists and counts;
 *   its address says it was removed, by whom and why. It can be restored.
 * - A removed record does not hold its name, so another plant may have become
 *   a Cultivar under it since. Such a record is not restored while that is so:
 *   from Cultivar upward each name is used once (CultivarNameRule, D105).
 *   Restored, it is the confirmed plant of its cultivar again (D247).
 * - Merging is for two records of the same plant. The record merged away is
 *   removed and its address forwards to the record that is kept. Parent links
 *   that pointed at it are moved to the kept record, and so are its
 *   collection records with their notes, reports and photos, and its votes of
 *   interest (D211; Collections\GrowerCopyMerger). The kept record also takes
 *   over its name and other names as earlier names, so a search for them still
 *   finds the plant (D229). Its other details (the parts of its name, stage
 *   history, custom fields) stay with it and are not copied, so check the kept
 *   record first (D30). A merge cannot be undone with Restore, because all of
 *   these have moved.
 * - The confirmed plant of a cultivar is not merged away: it is the one to
 *   keep (D248). A record that is only labelled as a cultivar gives the label
 *   to the kept record when that has no cultivar; otherwise the label goes.
 * - Two plants cannot be merged when one is recorded as an ancestor of the
 *   other.
 * - Removing or merging a record closes its open request for a higher stage,
 *   with a note saying so; the request stays on record (D94). Restoring the
 *   record does not reopen it; anyone may ask again.
 * - Every change goes in the change log.
 */
final class PlantRemovalService
{
    private const ENTITY = 'plant';

    public const REASON_MAX = 500;

    public function __construct(
        private readonly Database $db,
        private readonly PlantRepository $plants,
        private readonly DirectionalCrossRepository $crosses,
        private readonly GrowoutRepository $growouts,
        private readonly PlantService $plantService,
        private readonly ParentLinkService $parentLinks,
        private readonly PlantOtherNameService $otherNames,
        private readonly PlantStageService $stages,
        private readonly CultivarLinkService $cultivarLinks,
        private readonly RequestCloser $requestCloser,
        private readonly CultivarNameRule $nameRule,
        private readonly GrowerCopyMerger $copyMerger,
        private readonly PlantVoteRepository $votes,
        private readonly ChangeLog $changeLog
    ) {
    }

    /** May this person remove, restore and merge plant records? */
    public function canModerate(?User $user): bool
    {
        return $user !== null && $user->canModerate();
    }

    /**
     * Remove a plant record: hide it, keeping everything.
     *
     * @throws ValidationException|HttpException
     */
    public function remove(User $actor, int $plantId, string $reason): void
    {
        $this->requireModerator($actor);
        $reason = self::reason($reason, 'Give a reason for removing the record');

        $this->db->transaction(function () use ($actor, $plantId, $reason): void {
            $plant = $this->live($plantId);
            $this->plants->markRemoved($plant->id, $actor->id, $reason);
            $this->changeLog->record($actor->id, 'remove', self::ENTITY, $plant->id, null, null, null, $reason);
            $this->requestCloser->forPlant($plant->id, $actor->id, 'The plant record was removed');
            $this->requestCloser->correctionsOfPlant($plant->id, $actor->id, 'The plant record was removed');
        });
    }

    /**
     * Bring a removed record back. Not for a merged record, not when its
     * Growout has since filled up with other plant records (D22), and not
     * when another plant at Cultivar or above has taken its name meanwhile.
     *
     * @throws ValidationException|HttpException
     */
    public function restore(User $actor, int $plantId): void
    {
        $this->requireModerator($actor);

        $this->db->transaction(function () use ($actor, $plantId): void {
            $plant = $this->existing($plantId);
            $growout = $plant->growoutId === null ? null : $this->growouts->find($plant->growoutId);
            $nameTaken = $plant->isRemoved() && !$plant->isMerged() ? $this->nameTaken($plant) : null;
            $error = match (true) {
                !$plant->isRemoved() => "{$plant->code()} has not been removed.",
                $plant->isMerged()   => "{$plant->code()} was merged into {$plant->mergedIntoCode()} and cannot be restored.",
                $nameTaken !== null  => $nameTaken,
                $growout !== null && !$this->plantService->hasRoom($growout)
                    => "All {$growout->germinated} seedlings that germinated in {$growout->code()} already have plant records, so there is no room to restore this one.",
                default              => null,
            };
            if ($error !== null) {
                throw new ValidationException(['form' => $error]);
            }

            if ($plant->stage->rank() >= CultivarNameRule::FROM->rank()) {
                $this->stages->settleCultivar($actor, $plant->id);
            }
            $this->plants->restore($plant->id);
            $this->changeLog->record($actor->id, 'restore', self::ENTITY, $plant->id);
        });
    }

    /**
     * Merge one record into another record of the same plant.
     *
     * @param int    $plantId  the record to merge away
     * @param string $intoCode the ID of the record to keep, as typed
     * @return Plant the record that was kept
     * @throws ValidationException|HttpException
     */
    public function merge(User $actor, int $plantId, string $intoCode, string $reason): Plant
    {
        $this->requireModerator($actor);
        $reason = self::reason($reason, 'Give a reason for merging the records');

        return $this->db->transaction(function () use ($actor, $plantId, $intoCode, $reason): Plant {
            $plant = $this->live($plantId);
            $kept = $this->keptFrom($intoCode, $plant);

            self::guardConfirmed($plant, $kept);
            $this->moveParentLinks($actor, $plant, $kept);
            $this->otherNames->takeOver($actor, $plant, $kept);
            $this->moveLabel($actor, $plant, $kept);
            $this->copyMerger->moveAll($actor, $plant, $kept, $reason);
            $this->votes->moveToPlant($plant->id, $kept->id, $kept->createdBy);
            $this->unpinMainPhoto($actor, $plant);
            $this->plants->markRemoved($plant->id, $actor->id, $reason, $kept->id);
            $this->changeLog->record($actor->id, 'merge', self::ENTITY, $plant->id, 'merged_into', null, $kept->code(), $reason);
            $this->changeLog->record($actor->id, 'merge', self::ENTITY, $kept->id, 'merged_from', null, $plant->code(), $reason);
            // Only the record merged away: the kept record's own request, if it has one, goes on.
            $this->requestCloser->forPlant($plant->id, $actor->id, "The plant record was merged into {$kept->code()}");
            // Its suggested corrections too (D162 (8)); those about the kept record stay open.
            $this->requestCloser->correctionsOfPlant($plant->id, $actor->id, "The plant record was merged into {$kept->code()}");

            return $kept;
        });
    }

    /**
     * The record a merged plant's address should forward to: the kept
     * record, followed on if that was itself merged later.
     */
    public function forwardedTo(Plant $plant): Plant
    {
        $seen = [];
        while ($plant->mergedIntoId !== null && !isset($seen[$plant->id])) {
            $seen[$plant->id] = true;
            $plant = $this->existing($plant->mergedIntoId);
        }

        return $plant;
    }

    /**
     * The record to keep in a merge, checked against the one being merged away.
     *
     * @throws ValidationException
     */
    private function keptFrom(string $intoCode, Plant $plant): Plant
    {
        $intoCode = trim($intoCode);
        $id = RecordCode::parse(Plant::CODE_PREFIX, $intoCode);
        $kept = $id === null ? null : $this->plants->find($id);
        $error = match (true) {
            $id === null                => 'Type the ID of the record to keep, such as SARR-000012.',
            $kept === null              => "There is no plant with the ID $intoCode.",
            $kept->id === $plant->id    => 'A record cannot be merged into itself.',
            $kept->isRemoved()          => "{$kept->code()} has been removed, so nothing can be merged into it.",
            isset($this->parentLinks->lineage($kept)[$plant->id])
                => "{$plant->code()} is recorded as an ancestor of {$kept->code()}, so they are not the same plant.",
            isset($this->parentLinks->lineage($plant)[$kept->id])
                => "{$kept->code()} is recorded as an ancestor of {$plant->code()}, so they are not the same plant.",
            default                     => null,
        };
        if ($error !== null) {
            throw new ValidationException(['into_code' => $error]);
        }

        return $kept;
    }

    /**
     * Why restoring this record would give two plants at Cultivar or above
     * one name, as a sentence for the page; null when it would not.
     *
     * Only a name that is taken stops a restore. A record with no name comes
     * back as it was: it takes nobody's name, and a removed record cannot be
     * edited to give it one.
     */
    private function nameTaken(Plant $plant): ?string
    {
        if ($plant->name === null || trim($plant->name) === '') {
            return null;
        }
        $problem = $plant->stage->rank() < CultivarNameRule::FROM->rank() ? null : $this->nameRule->takenProblem($plant);

        return $problem === null
            ? null
            : $problem . " {$plant->code()} can be restored once that plant has another name or is below "
                . CultivarNameRule::FROM->label() . '.';
    }

    /**
     * Point every parent link that names $from at $to instead, logging each one.
     *
     * @throws ValidationException when both records have their own self-pollinated
     *                             cross: one plant has one self (D134), and crosses cannot be merged yet
     */
    private function moveParentLinks(User $actor, Plant $from, Plant $to): void
    {
        foreach ($this->crosses->withParentPlant($from->id) as $cross) {
            $other = $cross->isSelf ? $this->crosses->findSelf(ParentName::key($cross->podParent), $to->id) : null;
            if ($other !== null) {
                throw new ValidationException(['into_code' => "Both records have a self-pollinated cross: {$cross->code()} of {$from->code()} and "
                    . "{$other->code()} of {$to->code()}. One plant has one self, so remove the plant link on one of those crosses first."]);
            }
            $changes = array_filter([
                'pod_parent_plant_id'    => $cross->podParentPlantId === $from->id ? $to->id : null,
                'pollen_parent_plant_id' => $cross->pollenParentPlantId === $from->id ? $to->id : null,
            ]);
            $this->crosses->update($cross->id, $changes, $actor->id);
            // A self's pollen link only repeats the pod parent's (migration 0030): logged once.
            $logged = $cross->isSelf ? array_intersect_key($changes, ['pod_parent_plant_id' => true]) : $changes;
            $this->logMoves($actor, 'directional_cross', $cross->id, $logged, $from, $to);
        }
        // Removed plants too: one restored later must not come back linked to the merged record.
        foreach ($this->plants->withOwnParentLink($from->id) as $child) {
            $changes = array_filter([
                'pod_parent_plant_id'    => $child->ownPodParentPlantId === $from->id ? $to->id : null,
                'pollen_parent_plant_id' => $child->ownPollenParentPlantId === $from->id ? $to->id : null,
            ]);
            $this->plants->update($child->id, $changes, $actor->id);
            $this->logMoves($actor, self::ENTITY, $child->id, $changes, $from, $to);
        }
    }

    /**
     * Stop a merge that would take a cultivar's plant away (D248).
     *
     * @throws ValidationException
     */
    private static function guardConfirmed(Plant $plant, Plant $kept): void
    {
        if (!$plant->isConfirmed()) {
            return;
        }
        $name = "{$plant->code()} is the confirmed plant of the cultivar '{$plant->cultivarName}' ({$plant->cultivarCode()})";
        throw new ValidationException(['into_code' => $kept->isConfirmed()
            ? "$name, and {$kept->code()} is that of '{$kept->cultivarName}' ({$kept->cultivarCode()}). Set back the one whose name is given up "
                . 'below ' . CultivarNameRule::FROM->label() . ' first, then merge that one into the other.'
            : "$name, so keep that record: open {$kept->code()} and merge it into {$plant->code()}."]);
    }

    /** The label "received as this cultivar" goes to the kept record when that has no cultivar, and off the merged one. */
    private function moveLabel(User $actor, Plant $plant, Plant $kept): void
    {
        $label = $this->cultivarLinks->labelOf($plant);
        if ($label === null) {
            return;
        }
        $this->cultivarLinks->label($actor, $plant, null, 'records merged');
        if ($kept->cultivarId === null) {
            $this->cultivarLinks->label($actor, $kept, $label, 'records merged');
        }
    }

    /** Its photos are the kept plant's now, so the merged record cannot keep one pinned. The kept plant's own pin stays. */
    private function unpinMainPhoto(User $actor, Plant $plant): void
    {
        if ($plant->mainPhotoId !== null) {
            $this->plants->update($plant->id, ['main_photo_id' => null], $actor->id);
            $this->changeLog->record($actor->id, 'edit', self::ENTITY, $plant->id, 'main_photo_id', (string) $plant->mainPhotoId, null, 'records merged');
        }
    }

    /** @param array<string, int> $changes the link columns that were moved */
    private function logMoves(User $actor, string $entity, int $entityId, array $changes, Plant $from, Plant $to): void
    {
        foreach (array_keys($changes) as $column) {
            $field = substr($column, 0, -strlen('_id')); // pod_parent_plant / pollen_parent_plant
            $this->changeLog->record($actor->id, 'link', $entity, $entityId, $field, $from->code(), $to->code(), 'records merged');
        }
    }

    /** @throws ValidationException when the reason is missing or too long */
    private static function reason(string $reason, string $ask): string
    {
        // One line of text: runs of spaces and line breaks become a single space.
        $reason = Text::oneLine($reason);
        if ($reason === '' || mb_strlen($reason) > self::REASON_MAX) {
            throw new ValidationException(['reason' => $ask . ' (up to ' . self::REASON_MAX . ' characters).']);
        }

        return $reason;
    }

    private function requireModerator(User $actor): void
    {
        if (!$this->canModerate($actor)) {
            throw HttpException::forbidden('Only Moderators and Admins can remove, restore or merge plant records.');
        }
    }

    /** A plant that exists and has not been removed. */
    private function live(int $id): Plant
    {
        $plant = $this->existing($id);
        if ($plant->isRemoved()) {
            throw new ValidationException(['form' => "{$plant->code()} has already been removed."]);
        }

        return $plant;
    }

    private function existing(int $id): Plant
    {
        return $this->plants->find($id) ?? throw HttpException::notFound('That plant does not exist.');
    }
}
