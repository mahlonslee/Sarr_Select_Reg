<?php

declare(strict_types=1);

namespace SarrSelectReg\Crosses;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\RecordIdSearch;

/**
 * SQL for growouts and growout_losses. Returns Growout and GrowoutLoss
 * objects; contains no rules.
 */
final class GrowoutRepository
{
    /**
     * The growout plus the names of its grower (if a member), who added it and who last
     * changed it, and its total lost (struck-out loss entries do not count).
     */
    private const SELECT = 'SELECT g.*, gu.display_name AS grower_user_name,
            cu.display_name AS created_by_name, uu.display_name AS updated_by_name,
            (SELECT COALESCE(SUM(l.lost), 0) FROM growout_losses l
             WHERE l.growout_id = g.id AND l.struck_at IS NULL) AS total_lost
        FROM growouts g
        LEFT JOIN users gu ON gu.id = g.grower_user_id
        JOIN users cu ON cu.id = g.created_by
        LEFT JOIN users uu ON uu.id = g.updated_by';

    public function __construct(private readonly Database $db)
    {
    }

    public function find(int $id): ?Growout
    {
        $row = $this->db->fetchOne(self::SELECT . ' WHERE g.id = ?', [$id]);

        return $row === null ? null : Growout::fromRow($row);
    }

    /**
     * The Growouts whose code contains the digits of an ID search (D171): the one
     * whose number they are first, then the newest. Each comes with the id of its
     * Directional Cross (one more query for the whole list), so a list of them can name
     * their parents.
     *
     * @param int $limit at most this many
     * @return list<array{growout: Growout, directional_cross_id: int}>
     */
    public function withCodeContaining(RecordIdSearch $idSearch, int $limit): array
    {
        $growouts = array_map([Growout::class, 'fromRow'], $this->db->fetchAll(
            self::SELECT . ' WHERE ' . RecordIdSearch::sqlMatch('g.id') . ' ORDER BY g.id = ? DESC, g.id DESC LIMIT ?',
            [$idSearch->likePattern(), $idSearch->exactId() ?? 0, $limit]
        ));
        if ($growouts === []) {
            return [];
        }

        $seedCrossIds = array_values(array_unique(array_map(static fn (Growout $growout): int => $growout->seedCrossId, $growouts)));
        $marks = implode(', ', array_fill(0, count($seedCrossIds), '?'));
        $crossOf = [];
        foreach ($this->db->fetchAll("SELECT id, directional_cross_id FROM seed_crosses WHERE id IN ($marks)", $seedCrossIds) as $row) {
            $crossOf[(int) $row['id']] = (int) $row['directional_cross_id'];
        }

        return array_map(
            static fn (Growout $growout): array => [
                'growout'              => $growout,
                'directional_cross_id' => $crossOf[$growout->seedCrossId],
            ],
            $growouts
        );
    }

    /**
     * The growouts of one Seed Cross, earliest sown first.
     *
     * @param int|null $limit at most this many, or null for all of them (countForSeedCross() counts them)
     * @return list<Growout>
     */
    public function forSeedCross(int $seedCrossId, ?int $limit = null): array
    {
        $rows = $this->db->fetchAll(
            self::SELECT . ' WHERE g.seed_cross_id = ? ORDER BY g.sown_date, g.id'
                . ($limit === null ? '' : ' LIMIT ?'),
            [$seedCrossId, ...(array) $limit]
        );

        return array_map([Growout::class, 'fromRow'], $rows);
    }

    /**
     * The Growouts added most recently, newest first (the Home page).
     *
     * @return list<Growout>
     */
    public function newest(int $limit): array
    {
        $rows = $this->db->fetchAll(self::SELECT . ' ORDER BY g.id DESC LIMIT ?', [$limit]);

        return array_map([Growout::class, 'fromRow'], $rows);
    }

    public function countForSeedCross(int $seedCrossId): int
    {
        return (int) $this->db->fetchValue('SELECT COUNT(*) FROM growouts WHERE seed_cross_id = ?', [$seedCrossId]);
    }

    /** @param array<string, mixed> $columns */
    public function create(array $columns, int $userId): int
    {
        return $this->db->insert('growouts', $columns + [
            'created_by' => $userId,
            'created_at' => Clock::now(),
        ]);
    }

    /** @param array<string, mixed> $changes column => new value */
    public function update(int $id, array $changes, int $userId): void
    {
        $this->db->updateById('growouts', $id, $changes + [
            'updated_by' => $userId,
            'updated_at' => Clock::now(),
        ]);
    }

    /** A loss entry plus the names of who added it and who struck it out (if anyone). */
    private const SELECT_LOSS = 'SELECT l.*, cu.display_name AS created_by_name, su.display_name AS struck_by_name
        FROM growout_losses l
        JOIN users cu ON cu.id = l.created_by
        LEFT JOIN users su ON su.id = l.struck_by';

    /**
     * The loss entries of one growout, earliest first, struck-out ones included.
     * For the sums of GrowoutService; the page lists them with firstLosses().
     *
     * @return list<GrowoutLoss>
     */
    public function losses(int $growoutId): array
    {
        $rows = $this->db->fetchAll(
            self::SELECT_LOSS . ' WHERE l.growout_id = ? ORDER BY l.loss_date, l.id',
            [$growoutId]
        );

        return array_map([GrowoutLoss::class, 'fromRow'], $rows);
    }

    /**
     * The first loss entries of one growout, earliest date first (of two with
     * the same date, the one added first), struck-out ones included: what the
     * Growout's page lists, 10 then "Show more" (D156, D161 point 5, which
     * amends D149 choice 12). Every viewer sees the same.
     *
     * @return list<GrowoutLoss>
     */
    public function firstLosses(int $growoutId, int $limit): array
    {
        $rows = $this->db->fetchAll(
            self::SELECT_LOSS . ' WHERE l.growout_id = ? ORDER BY l.loss_date, l.id LIMIT ?',
            [$growoutId, $limit]
        );

        return array_map([GrowoutLoss::class, 'fromRow'], $rows);
    }

    /** How many loss entries firstLosses() would return with no limit. */
    public function countLosses(int $growoutId): int
    {
        return (int) $this->db->fetchValue('SELECT COUNT(*) FROM growout_losses WHERE growout_id = ?', [$growoutId]);
    }

    public function findLoss(int $lossId): ?GrowoutLoss
    {
        $row = $this->db->fetchOne(self::SELECT_LOSS . ' WHERE l.id = ?', [$lossId]);

        return $row === null ? null : GrowoutLoss::fromRow($row);
    }

    /** Mark a loss entry as struck out. It stays in the table but no longer counts. */
    public function strikeLoss(int $lossId, int $userId, string $reason): void
    {
        $this->db->updateById('growout_losses', $lossId, [
            'struck_by'     => $userId,
            'struck_at'     => Clock::now(),
            'struck_reason' => $reason,
        ]);
    }

    /** @param array<string, mixed> $columns */
    public function addLoss(array $columns, int $userId): int
    {
        return $this->db->insert('growout_losses', $columns + [
            'created_by' => $userId,
            'created_at' => Clock::now(),
        ]);
    }

    /** Seedlings recorded as lost so far (struck-out entries do not count). */
    public function totalLost(int $growoutId): int
    {
        return (int) $this->db->fetchValue(
            'SELECT COALESCE(SUM(lost), 0) FROM growout_losses WHERE growout_id = ? AND struck_at IS NULL',
            [$growoutId]
        );
    }
}
