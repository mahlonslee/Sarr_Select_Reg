<?php

declare(strict_types=1);

namespace SarrSelectReg\Stages;

use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Plants\Stage;
use SarrSelectReg\Users\Role;
use SarrSelectReg\Users\User;

/**
 * Who may move a plant from which stage to which by hand, which stage can be
 * asked for by request, and who may decide a request. The one place for these
 * rules; services and pages ask here and hold no copy of them.
 *
 * - The person who added the plant takes the grower's stages one at a time,
 *   up or down: Individual Plant Record, Candidate, Select (DECISIONS D26,
 *   D79, D80, D89). Cultivar and Registered Cultivar are not theirs to set.
 * - A Moderator places someone else's plant at any stage up to Cultivar, and
 *   moves one down from Cultivar (D80, D89). On a plant they added
 *   themselves they have the grower's moves only, so nobody but an Admin
 *   raises their own plant past Select without a second person.
 * - An Admin places any plant at any stage. Only an Admin makes a plant a
 *   Registered Cultivar directly or moves one down from it (D86, D89).
 *
 * - A request for Cultivar is decided by one Moderator or Admin who neither
 *   made the request nor added the plant (D83).
 * - A request for Registered Cultivar is declined by one such reviewer, and
 *   approved by an Admin alone or by two different Moderators: the first
 *   approves, a second confirms (D86). How many, and whether an Admin alone
 *   is enough, are settings (ApprovalRule, D99).
 *
 * - A plant with the ICPS designation is a Registered Cultivar and nobody
 *   moves it from there while it has it (D103, D115). Only an Admin sets,
 *   changes or clears the designation; a Moderator may suggest it, and an
 *   Admin decides the suggestion (D100).
 *
 * Whether the person may change the plant at all (it is not removed, and
 * they added it or are a Moderator or Admin) is PlantService::canEdit();
 * callers check that first. A note is required for every move (D26), which
 * is also the Moderator's reason (D61).
 */
final class StageRules
{
    /** The highest stage a plant's own grower sets; the stages above need review. */
    public const GROWER_TOP = Stage::Select;

    /** The highest stage a Moderator places someone else's plant at directly. */
    public const MODERATOR_TOP = Stage::Cultivar;

    /**
     * The stage a member may ask for on this plant's behalf, or null when its
     * stage has none. A request starts from one stage only (D104): Cultivar
     * is asked for from Select, Registered Cultivar from Cultivar.
     */
    public static function requestTarget(Plant $plant): ?Stage
    {
        return match ($plant->stage) {
            Stage::Select   => Stage::Cultivar,
            Stage::Cultivar => Stage::RegisteredCultivar,
            default         => null,
        };
    }

    /**
     * May this person approve or decline the request? A Moderator or Admin
     * who is neither the requester nor the person who added the plant (D83,
     * D86). Whoever gave the first of two approvals takes no further part:
     * the second must come from someone else, and they can only take their
     * own approval back (canTakeBack(), D110).
     */
    public static function canDecide(User $actor, StageRequest $request): bool
    {
        // A suggestion about the ICPS designation is an Admin's to decide (D100).
        if ($request->isIcps()) {
            return self::canSetIcps($actor) && $actor->id !== $request->requestedBy;
        }

        return $actor->canModerate()
            && !$actor->isBlocked
            && $actor->id !== $request->requestedBy
            && $actor->id !== $request->plantCreatedBy
            && $actor->id !== $request->firstApprovedBy;
    }

    /**
     * Would this person's approval settle the request and move the plant?
     * False when it would be the first of two (D86): the request then stays
     * open for a second reviewer. Ask only for someone who canDecide().
     *
     * - A request for Cultivar: always, one approval is enough (D83).
     * - A request for Registered Cultivar: when an Admin approves and the
     *   settings let an Admin approve alone; when the settings ask for one
     *   Moderator approval only; or when a first approval is already there.
     */
    public static function approvalSettles(User $actor, StageRequest $request, ApprovalRule $rule): bool
    {
        if ($request->isIcps() || $request->to !== Stage::RegisteredCultivar) {
            return true;
        }
        if ($rule->adminAlone && $actor->role->atLeast(Role::Admin)) {
            return true;
        }

        return $rule->moderatorApprovals <= 1 || $request->firstApprovedBy !== null;
    }

    /** May this person take the first approval back? Only whoever gave it (D110). */
    public static function canTakeBack(User $actor, StageRequest $request): bool
    {
        return $request->firstApprovedBy !== null && $actor->id === $request->firstApprovedBy;
    }

    /** May this person set, change or clear a plant's ICPS designation? An Admin only (D100). */
    public static function canSetIcps(User $actor): bool
    {
        return $actor->role->atLeast(Role::Admin) && !$actor->isBlocked;
    }

    /** May this person suggest a change to a plant's ICPS designation? A Moderator; an Admin makes it directly (D100). */
    public static function canSuggestIcps(User $actor): bool
    {
        return $actor->canModerate() && !$actor->isBlocked && !self::canSetIcps($actor);
    }

    /**
     * The stages this person may move the plant to by hand, lowest first.
     * Empty when there are none.
     *
     * @return list<Stage>
     */
    public static function targets(User $actor, Plant $plant): array
    {
        return array_values(array_filter(
            Stage::cases(),
            static fn (Stage $to): bool => self::allows($actor, $plant, $to)
        ));
    }

    /** May this person move the plant to this stage by hand? */
    public static function allows(User $actor, Plant $plant, Stage $to): bool
    {
        $from = $plant->stage;
        if ($to === $from) {
            return false;
        }
        // With the ICPS designation it stays a Registered Cultivar; an Admin clears the designation first (D115).
        if ($plant->icpsRegistered) {
            return false;
        }
        if ($actor->role->atLeast(Role::Admin)) {
            return true;
        }

        // The higher of the two stages decides: leaving a stage needs the same standing as reaching it.
        $highest = max($from->rank(), $to->rank());
        $isAdder = $actor->id === $plant->createdBy;

        if ($actor->canModerate() && !$isAdder) {
            return $highest <= self::MODERATOR_TOP->rank();
        }

        return $isAdder
            && $highest <= self::GROWER_TOP->rank()
            && abs($from->rank() - $to->rank()) === 1;
    }
}
