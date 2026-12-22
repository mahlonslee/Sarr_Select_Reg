<?php

declare(strict_types=1);

namespace SarrSelectReg\GrowerSheets;

use SarrSelectReg\Core\Database;

/**
 * SQL for finding possible duplicates: every name every plant goes by.
 * PlantMatcher compares them. A new kind of name a plant can have is one more
 * column here.
 */
final class PlantNameRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /**
     * Every plant that has not been removed (D27), by its number.
     *
     * @return list<array{id: int, names: list<string>, is_held: bool}> is_held: the member has a collection record of it, ended ones included
     */
    public function all(int $memberId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT p.id, p.name, p.icps_name, p.clone_name, gc.id AS copy_id
               FROM plants p
               LEFT JOIN grower_copies gc ON gc.plant_id = p.id AND gc.user_id = ?
              WHERE p.deleted_at IS NULL AND (p.name IS NOT NULL OR p.icps_name IS NOT NULL)
              ORDER BY p.id',
            [$memberId]
        );

        return array_map(static fn (array $row): array => [
            'id'      => (int) $row['id'],
            // The full name first: it is the one shown.
            'names'   => array_values(array_filter([$row['name'], $row['icps_name'], $row['clone_name']], is_string(...))),
            'is_held' => $row['copy_id'] !== null,
        ], $rows);
    }
}
