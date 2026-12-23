<?php

declare(strict_types=1);

namespace SarrSelectReg\Stages;

use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Plants\PlantRepository;
use SarrSelectReg\Users\User;

/**
 * Votes of interest in a plant (DECISIONS D88):
 *
 * - Any signed-in member has one vote per plant and can take it back.
 * - Nobody votes for a plant they added themselves.
 * - A removed plant record takes no votes; the ones it has are kept.
 *
 * The number of votes is shown to everyone and counts as evidence when a
 * higher stage is asked for. It decides nothing on its own, and votes are
 * not written to the change log.
 */
final class PlantVoteService
{
    public function __construct(
        private readonly Database $db,
        private readonly PlantRepository $plants,
        private readonly PlantVoteRepository $votes
    ) {
    }

    /**
     * Give this member's vote to the plant, or take it back. The form says
     * which, so sending the same form twice changes nothing the second time.
     *
     * @param bool $wanted true to have a vote on the plant, false to have none
     * @return bool whether the member now has a vote on the plant
     * @throws HttpException 404 for an unknown plant, 403 when this member may not vote for it
     */
    public function set(User $actor, int $plantId, bool $wanted): bool
    {
        return $this->db->transaction(function () use ($actor, $plantId, $wanted): bool {
            $plant = $this->plants->find($plantId) ?? throw HttpException::notFound('That plant does not exist.');
            if (!$this->canVote($actor, $plant)) {
                throw HttpException::forbidden($plant->isRemoved()
                    ? "{$plant->code()} has been removed, so votes for it cannot change."
                    : 'You cannot vote for a plant you added yourself.')
                    ->withBackLink($plant->path(), $plant->code());
            }

            $has = $this->votes->has($plant->id, $actor->id);
            if ($wanted && !$has) {
                $this->votes->add($plant->id, $actor->id);
            } elseif (!$wanted && $has) {
                $this->votes->remove($plant->id, $actor->id);
            }

            return $wanted;
        });
    }

    /** May this person vote for the plant? A signed-in member who did not add it, while it is not removed. */
    public function canVote(?User $user, Plant $plant): bool
    {
        return $user !== null && $user->id !== $plant->createdBy && !$plant->isRemoved();
    }

    /**
     * What a plant's page shows about its votes: how many, and what this
     * viewer may do.
     *
     * @return array{count: int, canVote: bool, voted: bool}
     */
    public function summary(?User $viewer, Plant $plant): array
    {
        $canVote = $this->canVote($viewer, $plant);

        return [
            'count'   => $this->votes->count($plant->id),
            'canVote' => $canVote,
            'voted'   => $canVote && $this->votes->has($plant->id, $viewer->id),
        ];
    }
}
