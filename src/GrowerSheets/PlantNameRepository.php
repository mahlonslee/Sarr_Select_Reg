<?php

declare(strict_types=1);

namespace SarrSelectReg\GrowerSheets;

use SarrSelectReg\Core\Database;
use SarrSelectReg\Plants\PlantRepository;

/**
 * SQL for finding possible duplicates: every name every plant goes by.
 * PlantMatcher compares them.
 */
final class PlantNameRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /**
     * Every plant that has not been removed (D27), by its number.
     *
     * @return list<array{id: int, names: list<string>, other_names: list<string>, is_held: bool}> names: what the plant is called;
     *         other_names: what else it is found by (D227); is_held: the member has a collection record of it, ended ones included
     */
    public function all(int $memberId): array
    {
        $otherNames = [];
        foreach ($this->db->fetchAll('SELECT plant_id, name FROM plant_other_names ORDER BY id') as $row) {
            $otherNames[(int) $row['plant_id']][] = (string) $row['name'];
        }

        $rows = $this->db->fetchAll(
            'SELECT p.id, p.name, cv.icps_name, p.clone_name, gc.id AS copy_id
               FROM plants p
               LEFT JOIN cultivars cv ON cv.id = p.cultivar_id AND ' . PlantRepository::IS_CONFIRMED . '
               LEFT JOIN grower_copies gc ON gc.plant_id = p.id AND gc.user_id = ?
              WHERE p.deleted_at IS NULL AND (p.name IS NOT NULL OR cv.icps_name IS NOT NULL
                    OR EXISTS (SELECT 1 FROM plant_other_names n WHERE n.plant_id = p.id))
              ORDER BY p.id',
            [$memberId]
        );

        return array_map(static fn (array $row): array => [
            'id'          => (int) $row['id'],
            // The full name first: it is the one shown.
            'names'       => array_values(array_filter([$row['name'], $row['icps_name'], $row['clone_name']], is_string(...))),
            'other_names' => $otherNames[(int) $row['id']] ?? [],
            'is_held'     => $row['copy_id'] !== null,
        ], $rows);
    }
}
