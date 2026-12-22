<?php

declare(strict_types=1);

namespace SarrSelectReg\Cultivars;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Core\Database;

/**
 * SQL for the cultivars table. Returns Cultivar objects; contains no rules.
 *
 * Which plant belongs to which cultivar is on the plants (cultivar_id,
 * cultivar_link), so those columns are written by Plants\PlantRepository.
 */
final class CultivarRepository
{
    private const SELECT = 'SELECT c.*, cu.display_name AS created_by_name, uu.display_name AS updated_by_name
        FROM cultivars c
        JOIN users cu ON cu.id = c.created_by
        LEFT JOIN users uu ON uu.id = c.updated_by';

    public function __construct(private readonly Database $db)
    {
    }

    public function find(int $id): ?Cultivar
    {
        return $this->one('c.id = ?', $id);
    }

    /** The cultivar with this name (pass a Plants\PlantName::key()). */
    public function named(string $nameKey): ?Cultivar
    {
        return $this->one('c.name_key = ?', $nameKey);
    }

    /** The plant that is confirmed as the cultivar, by its number; removed plants do not count. */
    public function confirmedPlantId(int $cultivarId): ?int
    {
        $id = $this->db->fetchValue(
            "SELECT id FROM plants WHERE cultivar_id = ? AND cultivar_link = 'confirmed' AND deleted_at IS NULL",
            [$cultivarId]
        );

        return $id === null ? null : (int) $id;
    }

    /** @param array<string, mixed> $columns */
    public function create(array $columns, int $userId): int
    {
        return $this->db->insert('cultivars', $columns + ['created_by' => $userId, 'created_at' => Clock::now()]);
    }

    /** @param array<string, mixed> $columns */
    public function update(int $id, array $columns, int $userId): void
    {
        $this->db->updateById('cultivars', $id, $columns + ['updated_by' => $userId, 'updated_at' => Clock::now()]);
    }

    private function one(string $condition, int|string $value): ?Cultivar
    {
        $row = $this->db->fetchOne(self::SELECT . " WHERE $condition", [$value]);

        return $row === null ? null : Cultivar::fromRow($row);
    }
}
