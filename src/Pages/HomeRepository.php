<?php

declare(strict_types=1);

namespace SarrSelectReg\Pages;

use SarrSelectReg\Core\Database;
use SarrSelectReg\Photos\PhotoListRepository;

/**
 * The SQL behind the Home page: site-wide counts and short lists of ids.
 *
 * Nothing here decides what a visitor may see beyond leaving out removed
 * plants and accounts that cannot sign in, and counting only votes on photos
 * every visitor may see (by PhotoListRepository::SEEN_BY_ALL, not a copy of
 * it); which plants have a photo to show is asked of
 * Photos\PhotoListRepository by HomeReader.
 */
final class HomeRepository
{
    /**
     * The photos of grower copies, directly or through a report about the
     * copy, with the joins PhotoListRepository::SEEN_BY_ALL reads (ph, r, c, p).
     * A Growout's own photos have no copy and are left out by the caller.
     */
    private const PHOTOS_OF_COPIES = "
          FROM photos ph
          LEFT JOIN reports r ON ph.entity_type = 'report' AND r.id = ph.entity_id
          JOIN grower_copies c
            ON c.id = CASE WHEN ph.entity_type = 'grower_copy' THEN ph.entity_id ELSE r.grower_copy_id END
          JOIN plants p ON p.id = c.plant_id";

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
     * @return array<string, int> stage value (Plants\Stage::$value) => count; a stage with no plant is left out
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
     * The plants most worth featuring, best first: those whose photos have
     * the most votes and that are held in the most collections (D172).
     *
     * A plant's score is the votes on its photos that every visitor may see
     * (its holders' photos and those of their reports, PhotoListRepository::SEEN_BY_ALL)
     * added to the number of collections that hold it now (copies not
     * ended, whether or not the holder shows their name: only the number is
     * used). A plant takes part only with at least $minVotes such votes or
     * $minHeld such collections, so a record nobody else has noticed is not
     * featured. Ties go to the newer plant. Removed plants are left out.
     *
     * Whether the plant has a photo to show is not asked here: a plant held
     * widely may have none, and HomeReader checks.
     *
     * @return list<int> plant ids, at most $limit
     */
    public function featuredPlantIds(int $minVotes, int $minHeld, int $limit): array
    {
        return array_map('intval', $this->db->fetchColumn(
            "WITH votes AS (
                 SELECT c.plant_id, SUM(ph.vote_count) AS votes" . self::PHOTOS_OF_COPIES . "
                  WHERE ph.vote_count > 0 AND " . PhotoListRepository::SEEN_BY_ALL . "
                  GROUP BY c.plant_id
             ),
             held AS (
                 SELECT plant_id, COUNT(*) AS held FROM grower_copies WHERE ended_date IS NULL GROUP BY plant_id
             )
             SELECT p.id
               FROM plants p
               LEFT JOIN votes v ON v.plant_id = p.id
               LEFT JOIN held h ON h.plant_id = p.id
              WHERE p.deleted_at IS NULL
                AND (COALESCE(v.votes, 0) >= ? OR COALESCE(h.held, 0) >= ?)
              ORDER BY COALESCE(v.votes, 0) + COALESCE(h.held, 0) DESC, p.id DESC
              LIMIT ?",
            [$minVotes, $minHeld, $limit]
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
