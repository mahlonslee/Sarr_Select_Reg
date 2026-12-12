<?php

declare(strict_types=1);

namespace SarrSelectReg\Photos;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Core\Database;

/**
 * SQL for the votes on photos (D49): the photo_votes rows and the number of
 * votes stored on each photo (photos.vote_count, migration 0043). Contains
 * no rules; who may vote is PhotoReader::canVote(), asked by
 * PhotoVoteService::setVote().
 *
 * addVote() and removeVote() are the only places a vote row is written, so
 * the stored number always matches the rows.
 */
final class PhotoVoteRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /**
     * Which of these photos this member has voted for.
     *
     * @param list<int> $photoIds
     * @return list<int>
     */
    public function votedBy(int $userId, array $photoIds): array
    {
        if ($photoIds === []) {
            return [];
        }
        $marks = implode(', ', array_fill(0, count($photoIds), '?'));

        return array_map('intval', $this->db->fetchColumn(
            "SELECT photo_id FROM photo_votes WHERE user_id = ? AND photo_id IN ($marks)",
            array_merge([$userId], $photoIds)
        ));
    }

    /**
     * Add a member's vote, and one to the photo's stored number of votes.
     * Call inside the transaction that checked the vote may be cast
     * (PhotoVoteService::setVote()), so the row and the number change
     * together or not at all.
     */
    public function addVote(int $photoId, int $userId): void
    {
        $this->db->insert('photo_votes', ['photo_id' => $photoId, 'user_id' => $userId, 'created_at' => Clock::now()]);
        $this->db->run('UPDATE photos SET vote_count = vote_count + 1 WHERE id = ?', [$photoId]);
    }

    /**
     * A vote taken back is deleted: it is a preference, not a record
     * (migration 0022). The photo's stored number goes down only when a row
     * was in fact deleted. Call inside a transaction, as addVote().
     */
    public function removeVote(int $photoId, int $userId): void
    {
        $deleted = $this->db->run('DELETE FROM photo_votes WHERE photo_id = ? AND user_id = ?', [$photoId, $userId])->rowCount();
        if ($deleted > 0) {
            $this->db->run('UPDATE photos SET vote_count = vote_count - ? WHERE id = ?', [$deleted, $photoId]);
        }
    }
}
