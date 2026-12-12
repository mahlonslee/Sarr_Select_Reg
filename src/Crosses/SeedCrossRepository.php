<?php

declare(strict_types=1);

namespace SarrSelectReg\Crosses;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Core\Database;

/**
 * SQL for seed_crosses. Returns SeedCross objects; contains no rules.
 */
final class SeedCrossRepository
{
    /** The seed cross plus the names of its maker (if a member), who added it and who last changed it. */
    private const SELECT = 'SELECT sc.*, mu.display_name AS made_by_user_name,
            cu.display_name AS created_by_name, uu.display_name AS updated_by_name
        FROM seed_crosses sc
        LEFT JOIN users mu ON mu.id = sc.made_by_user_id
        JOIN users cu ON cu.id = sc.created_by
        LEFT JOIN users uu ON uu.id = sc.updated_by';

    public function __construct(private readonly Database $db)
    {
    }

    public function find(int $id): ?SeedCross
    {
        $row = $this->db->fetchOne(self::SELECT . ' WHERE sc.id = ?', [$id]);

        return $row === null ? null : SeedCross::fromRow($row);
    }

    /**
     * The seed crosses of one Directional Cross, oldest cross date first.
     *
     * @param int|null $limit at most this many, or null for all of them (countForDirectionalCross() counts them)
     * @return list<SeedCross>
     */
    public function forDirectionalCross(int $directionalCrossId, ?int $limit = null): array
    {
        $rows = $this->db->fetchAll(
            self::SELECT . ' WHERE sc.directional_cross_id = ? ORDER BY sc.cross_date, sc.id'
                . ($limit === null ? '' : ' LIMIT ?'),
            [$directionalCrossId, ...(array) $limit]
        );

        return array_map([SeedCross::class, 'fromRow'], $rows);
    }

    public function countForDirectionalCross(int $directionalCrossId): int
    {
        return (int) $this->db->fetchValue('SELECT COUNT(*) FROM seed_crosses WHERE directional_cross_id = ?', [$directionalCrossId]);
    }

    /** @param array<string, mixed> $columns */
    public function create(array $columns, int $userId): int
    {
        return $this->db->insert('seed_crosses', $columns + [
            'created_by' => $userId,
            'created_at' => Clock::now(),
        ]);
    }

    /** @param array<string, mixed> $changes column => new value */
    public function update(int $id, array $changes, int $userId): void
    {
        $this->db->updateById('seed_crosses', $id, $changes + [
            'updated_by' => $userId,
            'updated_at' => Clock::now(),
        ]);
    }
}
