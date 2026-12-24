<?php

declare(strict_types=1);

namespace SarrSelectReg\Stages;

use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\Pagination;
use SarrSelectReg\Plants\CultivarNameRule;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Plants\Stage;
use SarrSelectReg\Users\User;

/**
 * What a page may show about requests, and the lists of them. Nothing here
 * changes anything: every method only reads.
 *
 * - What this person may do with a request: canDecide(), approvalSettles(),
 *   canTakeBackApproval(), canWithdraw(), and whyNotDeciding() for a reviewer
 *   who is kept out.
 * - What can be asked for a plant: target(), blockers(), nameProblem(),
 *   declineToAnswer().
 * - The lists: queue(), openCount(), madeBy(), open(), forPlant(), find().
 *
 * The four actions that change something (ask, withdraw, decide,
 * takeBackApproval) are in StageRequestService. It is given this class and
 * asks it the same questions inside its transactions (blockers() when asking,
 * whyNotDeciding() and approvalSettles() when deciding), so a page and the
 * action behind it cannot answer differently.
 *
 * The rules themselves are in StageRules; the class comment of
 * StageRequestService lists them with their decisions.
 */
final class StageRequestReader
{
    /** How many requests the review queue and "My requests" show on a page. */
    public const PER_PAGE = 25;

    public function __construct(
        private readonly StageRequestRepository $requests,
        private readonly CultivarNameRule $nameRule,
        private readonly ApprovalRule $approvalRule
    ) {
    }

    /** May this person approve or decline the request now? (StageRules::canDecide(), while it is open.) */
    public function canDecide(?User $user, StageRequest $request): bool
    {
        return $user !== null && $request->isOpen() && StageRules::canDecide($user, $request);
    }

    /**
     * Would this reviewer's approval move the plant at once? False when it
     * would be the first of two (StageRules::approvalSettles()); the page
     * words the decision form accordingly.
     */
    public function approvalSettles(User $user, StageRequest $request): bool
    {
        return StageRules::approvalSettles($user, $request, $this->approvalRule);
    }

    /** May this person take the first approval back? Whoever gave it, while the request is open (D110). */
    public function canTakeBackApproval(?User $user, StageRequest $request): bool
    {
        return $user !== null && $request->isOpen() && StageRules::canTakeBack($user, $request);
    }

    /**
     * For a Moderator or Admin who is kept out of an open request's decision
     * (D83): the reason, as a sentence for the page. Null for everyone else.
     */
    public function whyNotDeciding(?User $user, StageRequest $request): ?string
    {
        if ($user === null || !$user->canModerate() || !$request->isOpen() || StageRules::canDecide($user, $request)) {
            return null;
        }

        return match (true) {
            $request->isIcps() && !StageRules::canSetIcps($user) => 'An Admin decides a suggestion about the ICPS designation.',
            $user->id === $request->requestedBy    => $request->isIcps()
                ? 'You made this suggestion, so another Admin decides it.'
                : 'You made this request, so another Moderator or Admin decides it.',
            $user->id === $request->plantCreatedBy => 'You added this plant, so another Moderator or Admin decides its requests.',
            $user->id === $request->firstApprovedBy => 'You gave the first approval. Another Moderator or an Admin confirms it.',
            default                                => 'A blocked account cannot decide requests.',
        };
    }

    /**
     * The review queue: one page of the open requests, oldest first, for
     * Moderators and Admins.
     *
     * @return array{rows: list<StageRequest>, pagination: Pagination}
     * @throws HttpException 403
     */
    public function queue(User $actor, int $page = 1): array
    {
        if (!$actor->canModerate()) {
            throw HttpException::forbidden('Only Moderators and Admins can open the review queue.');
        }
        $pagination = new Pagination($page, self::PER_PAGE, $this->requests->countOpen());

        return ['rows' => $this->requests->open($pagination->perPage, $pagination->offset()), 'pagination' => $pagination];
    }

    /** How many requests are waiting for a decision; shown beside the queue in the menu. */
    public function openCount(): int
    {
        return $this->requests->countOpen();
    }

    /**
     * One page of the requests a member made, newest first, with what became
     * of each (D93).
     *
     * @return array{rows: list<StageRequest>, pagination: Pagination}
     */
    public function madeBy(User $user, int $page = 1): array
    {
        $pagination = new Pagination($page, self::PER_PAGE, $this->requests->countByRequester($user->id));

        return ['rows' => $this->requests->byRequester($user->id, $pagination->perPage, $pagination->offset()), 'pagination' => $pagination];
    }

    /** May this person withdraw the request? The member who asked, while it is open. */
    public function canWithdraw(?User $user, StageRequest $request): bool
    {
        return $user !== null && $request->isOpen() && $request->requestedBy === $user->id;
    }

    /**
     * Why nobody can ask for a stage for this plant right now, in sentences
     * for the page; empty when a request can be made.
     *
     * @return list<string>
     */
    public function blockers(Plant $plant): array
    {
        $first = $this->blockerBeforeName($plant);
        if ($first !== null) {
            return [$first];
        }
        $nameProblem = $this->nameProblem($plant);

        return $nameProblem === null ? [] : [$nameProblem];
    }

    /**
     * The one blocker that is about the plant's name (CultivarNameRule): it
     * has no clone name, its name does not hold the clone name once, or
     * another plant has the name (nameIsTaken()). Null
     * when the name is fine, or when another blocker comes first. The form
     * page asks it to tell a member who cannot edit the plant what they can
     * do instead (suggest a correction).
     */
    public function nameProblem(Plant $plant): ?string
    {
        if ($this->blockerBeforeName($plant) !== null) {
            return null;
        }
        $to = StageRules::requestTarget($plant);

        return $to === null ? null : $this->nameRule->problemFor($plant, $to);
    }

    /** Is that blocker that another plant at Cultivar or above has the name already, and not that the clone name is wrong? */
    public function nameIsTaken(Plant $plant): bool
    {
        $problem = $this->nameProblem($plant);

        return $problem !== null && $problem === $this->nameRule->takenProblem($plant, (string) $plant->name);
    }

    /** The blockers checked before the name: removed, no stage to ask for, a request already open. */
    private function blockerBeforeName(Plant $plant): ?string
    {
        if ($plant->isRemoved()) {
            return "{$plant->code()} has been removed, so no stage can be asked for it.";
        }
        if (StageRules::requestTarget($plant) === null) {
            // Below Select the grower sets the stages; a Registered Cultivar has no stage above it.
            return $plant->stage->rank() < StageRules::GROWER_TOP->rank()
                ? self::grownBySetting($plant)
                : "{$plant->code()} is a {$plant->stage->label()}, the highest stage, so there is none to ask for.";
        }
        if ($this->requests->openForPlant($plant->id) !== null) {
            return "{$plant->code()} already has an open request. A plant has one at a time.";
        }

        return null;
    }

    /**
     * Why a plant below Select has nothing to ask for, and how it moves on (D190): "SARR-000490 is an
     * Individual Plant Record. Its grower moves it to Candidate and to Select on its page; a request
     * is needed from Select upward, for Cultivar."
     */
    private static function grownBySetting(Plant $plant): string
    {
        $label = $plant->stage->label();
        $article = in_array(strtolower($label[0]), ['a', 'e', 'i', 'o', 'u'], true) ? 'an' : 'a';
        $next = array_filter(
            Stage::cases(),
            static fn (Stage $stage): bool => $stage->rank() > $plant->stage->rank()
                && $stage->rank() <= StageRules::GROWER_TOP->rank()
        );
        $steps = implode(' and ', array_map(static fn (Stage $stage): string => 'to ' . $stage->label(), $next));

        return "{$plant->code()} is $article $label. Its grower moves it $steps on its page; "
            . 'a request is needed from ' . StageRules::GROWER_TOP->label() . ' upward, for ' . Stage::Cultivar->label() . '.';
    }

    /** The stage that can be asked for, or null (StageRules::requestTarget()). */
    public function target(Plant $plant): ?Stage
    {
        return $plant->isRemoved() ? null : StageRules::requestTarget($plant);
    }

    /** The plant's open request, if it has one. */
    public function open(Plant $plant): ?StageRequest
    {
        return $this->requests->openForPlant($plant->id);
    }

    /**
     * Every request made for the plant, newest first.
     *
     * @return list<StageRequest>
     */
    public function forPlant(Plant $plant): array
    {
        return $this->requests->forPlant($plant->id);
    }

    /**
     * The decline a new request for this plant must answer (D108): its most
     * recent declined request for the stage that can be asked for now.
     */
    public function declineToAnswer(Plant $plant): ?StageRequest
    {
        $to = $this->target($plant);

        return $to === null ? null : $this->requests->lastDeclined($plant->id, $to);
    }

    public function find(int $id): ?StageRequest
    {
        return $this->requests->find($id);
    }
}
