<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Core\Database;

/**
 * SQL for the other names of plants (plant_other_names, 0054). Contains no
 * rules; those are PlantOtherNameService's.
 */
final class PlantOtherNameRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @return list<PlantOtherName> in the order they were added */
    public function of(int $plantId): array
    {
        return array_map(
            [PlantOtherName::class, 'fromRow'],
            $this->db->fetchAll('SELECT name, kind, note FROM plant_other_names WHERE plant_id = ? ORDER BY id', [$plantId])
        );
    }

    /**
     * The other names of several plants at once, in the order they were added.
     *
     * @param list<int> $plantIds
     * @return array<int, list<PlantOtherName>> plant id => names; a plant without one is left out
     */
    public function ofPlants(array $plantIds): array
    {
        if ($plantIds === []) {
            return [];
        }

        $names = [];
        $sql = 'SELECT plant_id, name, kind, note FROM plant_other_names WHERE plant_id IN (' . self::marks($plantIds) . ') ORDER BY id';
        foreach ($this->db->fetchAll($sql, $plantIds) as $row) {
            $names[(int) $row['plant_id']][] = PlantOtherName::fromRow($row);
        }

        return $names;
    }

    /**
     * The other names of these plants that contain the text, compared as the
     * Plants list compares names (PlantListRepository::filter()).
     *
     * @param list<int> $plantIds
     * @return array<int, list<string>> plant id => names; a plant without one is left out
     */
    public function containing(array $plantIds, string $searchKey): array
    {
        if ($plantIds === []) {
            return [];
        }
        $rows = $this->db->fetchAll(
            'SELECT plant_id, name FROM plant_other_names
              WHERE plant_id IN (' . self::marks($plantIds) . ") AND name_key LIKE ? ESCAPE '\\' ORDER BY id",
            [...$plantIds, '%' . addcslashes($searchKey, '\\%_') . '%']
        );

        $names = [];
        foreach ($rows as $row) {
            $names[(int) $row['plant_id']][] = (string) $row['name'];
        }

        return $names;
    }

    /**
     * The other plants (not removed) that have one of these names, as their
     * name or as an other name, by plant.
     *
     * @param list<string> $nameKeys PlantName::key() of each name
     * @return list<array{plant_id: int, name_key: string, is_other_name: bool}>
     */
    public function plantsWithNames(array $nameKeys, int $exceptPlantId): array
    {
        if ($nameKeys === []) {
            return [];
        }
        $marks = self::marks($nameKeys);
        $rows = $this->db->fetchAll(
            "SELECT p.id AS plant_id, p.name_key AS name_key, 0 AS is_other_name
               FROM plants p
              WHERE p.name_key IN ($marks) AND p.id <> ? AND p.deleted_at IS NULL
             UNION ALL
             SELECT n.plant_id, n.name_key, 1
               FROM plant_other_names n
               JOIN plants p ON p.id = n.plant_id
              WHERE n.name_key IN ($marks) AND p.id <> ? AND p.deleted_at IS NULL
              ORDER BY plant_id, is_other_name",
            [...$nameKeys, $exceptPlantId, ...$nameKeys, $exceptPlantId]
        );

        return array_map(static fn (array $row): array => [
            'plant_id'      => (int) $row['plant_id'],
            'name_key'      => (string) $row['name_key'],
            'is_other_name' => (bool) $row['is_other_name'],
        ], $rows);
    }

    public function create(int $plantId, PlantOtherName $name, int $userId): void
    {
        $this->db->insert('plant_other_names', [
            'plant_id'   => $plantId,
            'name'       => $name->name,
            'name_key'   => $name->key(),
            'kind'       => $name->kind->value,
            'note'       => $name->note,
            'created_by' => $userId,
            'created_at' => Clock::now(),
        ]);
    }

    /** Change how a name is written (never its key), its kind and its note. */
    public function update(int $plantId, PlantOtherName $name): void
    {
        $this->db->run(
            'UPDATE plant_other_names SET name = ?, kind = ?, note = ? WHERE plant_id = ? AND name_key = ?',
            [$name->name, $name->kind->value, $name->note, $plantId, $name->key()]
        );
    }

    public function delete(int $plantId, string $nameKey): void
    {
        $this->db->run('DELETE FROM plant_other_names WHERE plant_id = ? AND name_key = ?', [$plantId, $nameKey]);
    }

    /**
     * "?, ?, ?" for a list of values.
     *
     * @param list<int|string> $values
     */
    private static function marks(array $values): string
    {
        return implode(', ', array_fill(0, count($values), '?'));
    }
}
