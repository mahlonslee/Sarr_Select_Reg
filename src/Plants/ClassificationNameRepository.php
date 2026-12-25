<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Core\Database;

/**
 * SQL for the other names of species, varieties and hybrids
 * (classification_names, 0055). Contains no rules.
 */
final class ClassificationNameRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @return list<array<string, mixed>> every row, in the order they were added */
    public function all(): array
    {
        return $this->db->fetchAll('SELECT id, name, item_id, with_item_id, source, note FROM classification_names ORDER BY id');
    }

    /** True when another row says the same: this name of this item, or pair, from this source. */
    public function isTaken(string $nameKey, int $itemId, ?int $withItemId, string $source, ?int $exceptId): bool
    {
        return $this->db->fetchValue(
            'SELECT 1 FROM classification_names
              WHERE name_key = ? AND item_id = ? AND with_item_id IS ? AND source = ? AND id IS NOT ?',
            [$nameKey, $itemId, $withItemId, $source, $exceptId]
        ) !== null;
    }

    /** @param array<string, string|int|null> $columns */
    public function create(array $columns, int $userId): int
    {
        return $this->db->insert('classification_names', $columns + ['created_by' => $userId, 'created_at' => Clock::now()]);
    }

    /** @param array<string, string|int|null> $columns */
    public function update(int $id, array $columns): void
    {
        $this->db->updateById('classification_names', $id, $columns);
    }

    public function delete(int $id): void
    {
        $this->db->run('DELETE FROM classification_names WHERE id = ?', [$id]);
    }
}
