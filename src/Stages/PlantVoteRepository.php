<?php

declare(strict_types=1);

namespace SarrSelectReg\Stages;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Core\Database;

/**
 * SQL for plant_votes: the votes of interest members give to plants
 * (migration 0025).
 */
final class PlantVoteRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** How many members have a vote on this plant. */
    public function count(int $plantId): int
    {
        return (int) $this->db->fetchValue('SELECT COUNT(*) FROM plant_votes WHERE plant_id = ?', [$plantId]);
    }

    public function has(int $plantId, int $userId): bool
    {
        return $this->db->fetchValue('SELECT 1 FROM plant_votes WHERE plant_id = ? AND user_id = ?', [$plantId, $userId]) !== null;
    }

    public function add(int $plantId, int $userId): void
    {
        $this->db->insert('plant_votes', ['plant_id' => $plantId, 'user_id' => $userId, 'created_at' => Clock::now()]);
    }

    /**
     * Move the votes of a plant merged away to the plant that is kept (D211).
     * A member who voted for both has one vote there; the other stays where it
     * was, uncounted. $exceptUserId added the kept plant, so has no vote on it (D88).
     */
    public function moveToPlant(int $fromPlantId, int $toPlantId, ?int $exceptUserId): void
    {
        $this->db->run(
            'UPDATE OR IGNORE plant_votes SET plant_id = ? WHERE plant_id = ? AND user_id IS NOT ?',
            [$toPlantId, $fromPlantId, $exceptUserId]
        );
    }

    /** A vote taken back is deleted: it is a preference, not a record (migration 0025). */
    public function remove(int $plantId, int $userId): void
    {
        $this->db->run('DELETE FROM plant_votes WHERE plant_id = ? AND user_id = ?', [$plantId, $userId]);
    }
}
