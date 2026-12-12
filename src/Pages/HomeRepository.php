<?php

declare(strict_types=1);

namespace SarrSelectReg\Pages;

use SarrSelectReg\Core\Database;
use SarrSelectReg\Plants\Stage;

/**
 * The SQL behind the Home page: site-wide counts and short lists of ids.
 *
 * Nothing here decides what a visitor may see beyond leaving out removed
 * plants and accounts that cannot sign in; which plants have a photo everyone
 * may see is asked of Photos\PhotoListRepository by HomeReader.
 */
final class HomeRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /**
     * How many records of each kind the site holds. Removed plants (merged
     * ones included) are not counted. "Growers" are the accounts that can
     * sign in: approved and not blocked.
     *
     * @return array{plants: int, crosses: int, growouts: int, growers: int}
     */
    public function totals(): array
    {
        $row = $this->db->fetchOne(
            "SELECT (SELECT COUNT(*) FROM plants WHERE deleted_at IS NULL) AS plants,
                    (SELECT COUNT(*) FROM directional_crosses) AS crosses,
                    (SELECT COUNT(*) FROM growouts) AS growouts,
                    (SELECT COUNT(*) FROM users WHERE is_blocked = 0 AND approval = 'approved') AS growers"
        ) ?? [];

        return [
            'plants'   => (int) ($row['plants'] ?? 0),
            'crosses'  => (int) ($row['crosses'] ?? 0),
            'growouts' => (int) ($row['growouts'] ?? 0),
            'growers'  => (int) ($row['growers'] ?? 0),
        ];
    }

    /**
     * How many plants stand at each stage, removed ones left out.
     *
     * @return array<string, int> stage value (Stage::$value) => count; a stage with no plant is left out
     */
    public function plantsByStage(): array
    {
        $counts = [];
        $rows = $this->db->fetchAll('SELECT stage, COUNT(*) AS plants FROM plants WHERE deleted_at IS NULL GROUP BY stage');
        foreach ($rows as $row) {
            $counts[(string) $row['stage']] = (int) $row['plants'];
        }

        return $counts;
    }

    /**
     * The ids of the newest plants, newest first, removed ones left out.
     *
     * @return list<int>
     */
    public function newestPlantIds(int $limit): array
    {
        return array_map('intval', $this->db->fetchColumn(
            'SELECT id FROM plants WHERE deleted_at IS NULL ORDER BY id DESC LIMIT ?',
            [$limit]
        ));
    }

    /**
     * The ids of every plant at one of these stages, oldest first, removed
     * ones left out.
     *
     * @param list<Stage> $stages at least one
     * @return list<int>
     */
    public function plantIdsAtStages(array $stages): array
    {
        $marks = implode(', ', array_fill(0, count($stages), '?'));

        return array_map('intval', $this->db->fetchColumn(
            "SELECT id FROM plants WHERE deleted_at IS NULL AND stage IN ($marks) ORDER BY id",
            array_map(static fn (Stage $stage): string => $stage->value, $stages)
        ));
    }

    /** How many plants a member is growing now: copies not ended, of plants not removed. */
    public function growingCountFor(int $userId): int
    {
        return (int) $this->db->fetchValue(
            'SELECT COUNT(*) FROM grower_copies c JOIN plants p ON p.id = c.plant_id
              WHERE c.user_id = ? AND c.ended_date IS NULL AND p.deleted_at IS NULL',
            [$userId]
        );
    }

    /** How many of a member's own requests are still waiting for a decision. */
    public function openRequestCountFor(int $userId): int
    {
        return (int) $this->db->fetchValue(
            "SELECT COUNT(*) FROM stage_requests WHERE requested_by = ? AND status = 'open'",
            [$userId]
        );
    }
}
