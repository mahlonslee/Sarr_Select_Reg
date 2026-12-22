<?php

declare(strict_types=1);

namespace SarrSelectReg\Photos;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Users\User;

/**
 * What is counted on a photo: members' votes (D49) and views of its page
 * (D73, D135). Neither goes in the change log.
 *
 * Who may vote is PhotoReader::canVote(), asked inside setVote()'s
 * transaction. That transaction is the only caller of
 * PhotoVoteRepository::addVote() and removeVote(), so a vote row and the
 * photo's stored number of votes change together. Which views count is
 * decided by PhotoViewCounter.
 */
final class PhotoVoteService
{
    public function __construct(
        private readonly Database $db,
        private readonly PhotoRepository $photos,
        private readonly PhotoVoteRepository $votes,
        private readonly PhotoReader $reader,
        private readonly PhotoViewCounter $viewCounter
    ) {
    }

    /**
     * Give this member's vote to a photo, or take it back (D49). The form
     * says which, so sending the same form twice changes nothing the second
     * time.
     *
     * @param bool $wanted true to have a vote on the photo, false to have none
     * @return bool whether the member now has a vote on the photo
     * @throws HttpException
     */
    public function setVote(User $actor, int $photoId, bool $wanted): bool
    {
        return $this->db->transaction(function () use ($actor, $photoId, $wanted): bool {
            $photo = $this->existing($photoId);
            if (!$this->reader->canSee($actor, $photo)) {
                throw HttpException::notFound('There is no photo at that address.');
            }
            if (!$this->reader->canVote($actor, $photo)) {
                throw HttpException::forbidden($actor->id === $photo->uploadedBy
                    ? 'You cannot vote for your own photo.'
                    : 'This photo cannot be voted for while its plant record is removed.')
                    ->withBackLink($photo->viewPath(), 'the photo');
            }
            $has = $this->votes->votedBy($actor->id, [$photo->id]) !== [];
            if ($wanted && !$has) {
                $this->votes->addVote($photo->id, $actor->id);
            } elseif (!$wanted && $has) {
                $this->votes->removeVote($photo->id, $actor->id);
            }

            return $wanted;
        });
    }

    /**
     * Count a view of the photo's page: once per visitor per day, and not the
     * uploader's own or a known bot's (D73, D135; see PhotoViewCounter).
     *
     * @param string $address the visitor's IP address; used for today's count only and not stored
     * @param string $browser the browser's name (the User-Agent header)
     */
    public function recordView(?User $viewer, Photo $photo, string $address, string $browser): void
    {
        $this->viewCounter->count($photo, $viewer, $address, $browser, PhotoViewCounter::dayOf(Clock::now()));
    }

    private function existing(int $id): Photo
    {
        return $this->photos->find($id) ?? throw HttpException::notFound('There is no photo at that address.');
    }
}
