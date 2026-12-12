<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Core\Database;

/**
 * SQL for plant_stage_history. Entries are only added and read; contains no rules.
 */
final class StageHistoryRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /**
     * A plant's stage changes, newest first.
     *
     * @return list<StageChange>
     */
    public function forPlant(int $plantId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT h.*, u.display_name AS changed_by_name
             FROM plant_stage_history h
             JOIN users u ON u.id = h.changed_by
             WHERE h.plant_id = ?
             ORDER BY h.id DESC',
            [$plantId]
        );

        return array_map([StageChange::class, 'fromRow'], $rows);
    }

    /** @param int|null $requestId the approved request the change came from; null for a change made by hand */
    public function add(int $plantId, Stage $from, Stage $to, string $note, int $userId, ?int $requestId = null): int
    {
        return $this->db->insert('plant_stage_history', [
            'plant_id'   => $plantId,
            'from_stage' => $from->value,
            'to_stage'   => $to->value,
            'note'       => $note,
            'changed_by' => $userId,
            'changed_at' => Clock::now(),
            'request_id' => $requestId,
        ]);
    }
}
