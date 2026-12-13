<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

use SarrSelectReg\Core\Database;
use SarrSelectReg\Fields\OptionList;

/**
 * SQL for a plant's makeup: plants.hybrid_class, plant_species_shares, and
 * the species and variety lists the shares are recorded in. Contains no
 * rules.
 *
 * A share is one row per plant, species and variety (variety_item_id NULL
 * for none, 0051); a stored share is given back as a StoredShare.
 */
final class PlantMakeupRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /**
     * Every species of the list, retired ones included, in the list's order.
     *
     * @return list<Species>
     */
    public function species(): array
    {
        $rows = $this->db->fetchAll(
            'SELECT i.id, i.label, i.is_active, i.system_key
             FROM option_items i
             JOIN option_lists l ON l.id = i.list_id
             WHERE l.system_key = ?
             ORDER BY i.sort_order, i.id',
            [OptionList::SPECIES]
        );

        $species = [];
        foreach ($rows as $row) {
            $key = $row['system_key'] === null ? null : (string) $row['system_key'];
            $species[] = new Species((int) $row['id'], (string) $row['label'], (bool) $row['is_active'], $key);
        }

        return $species;
    }

    /**
     * Every variety of the list, retired ones included, in the list's order.
     *
     * @return list<Variety>
     */
    public function varieties(): array
    {
        $rows = $this->db->fetchAll(
            'SELECT i.id, i.parent_item_id, i.label, i.is_active, i.system_key
             FROM option_items i
             JOIN option_lists l ON l.id = i.list_id
             WHERE l.system_key = ? AND i.parent_item_id IS NOT NULL
             ORDER BY i.sort_order, i.id',
            [OptionList::VARIETIES]
        );

        return array_map(
            static fn (array $row): Variety => new Variety(
                (int) $row['id'],
                (int) $row['parent_item_id'],
                (string) $row['label'],
                (bool) $row['is_active'],
                $row['system_key'] === null ? null : (string) $row['system_key']
            ),
            $rows
        );
    }

    /** The stored hybrid class of a plant (a value of HybridClass), or null. */
    public function classOf(int $plantId): ?string
    {
        $class = $this->db->fetchValue('SELECT hybrid_class FROM plants WHERE id = ?', [$plantId]);

        return $class === null ? null : (string) $class;
    }

    /** @return list<StoredShare> */
    public function sharesOf(int $plantId): array
    {
        return array_map(
            [self::class, 'storedShare'],
            $this->db->fetchAll('SELECT species_item_id, variety_item_id, percent FROM plant_species_shares WHERE plant_id = ?', [$plantId])
        );
    }

    /**
     * The classes and shares of several plants at once, for a list: two
     * queries, whatever the number of plants.
     *
     * @param list<int> $plantIds
     * @return array{classes: array<int, string>, shares: array<int, list<StoredShare>>}
     *         plant id => its stored class (a plant without one is left out);
     *         plant id => its shares (a plant without shares is left out)
     */
    public function ofPlants(array $plantIds): array
    {
        if ($plantIds === []) {
            return ['classes' => [], 'shares' => []];
        }
        $marks = implode(', ', array_fill(0, count($plantIds), '?'));

        $classes = [];
        $rows = $this->db->fetchAll("SELECT id, hybrid_class FROM plants WHERE id IN ($marks) AND hybrid_class IS NOT NULL", $plantIds);
        foreach ($rows as $row) {
            $classes[(int) $row['id']] = (string) $row['hybrid_class'];
        }

        $shares = [];
        $rows = $this->db->fetchAll("SELECT plant_id, species_item_id, variety_item_id, percent FROM plant_species_shares WHERE plant_id IN ($marks)", $plantIds);
        foreach ($rows as $row) {
            $shares[(int) $row['plant_id']][] = self::storedShare($row);
        }

        return ['classes' => $classes, 'shares' => $shares];
    }

    public function saveClass(int $plantId, ?string $class): void
    {
        $this->db->run('UPDATE plants SET hybrid_class = ? WHERE id = ?', [$class, $plantId]);
    }

    /** Set a plant's share of one species and variety (null: none), whether or not it had one. */
    public function saveShare(int $plantId, int $speciesId, ?int $varietyId, float $percent): void
    {
        $updated = $this->db->run(
            'UPDATE plant_species_shares SET percent = ? WHERE plant_id = ? AND species_item_id = ? AND variety_item_id IS ?',
            [$percent, $plantId, $speciesId, $varietyId]
        )->rowCount();
        if ($updated === 0) {
            $this->db->run(
                'INSERT INTO plant_species_shares (plant_id, species_item_id, variety_item_id, percent) VALUES (?, ?, ?, ?)',
                [$plantId, $speciesId, $varietyId, $percent]
            );
        }
    }

    public function deleteShare(int $plantId, int $speciesId, ?int $varietyId): void
    {
        $this->db->run(
            'DELETE FROM plant_species_shares WHERE plant_id = ? AND species_item_id = ? AND variety_item_id IS ?',
            [$plantId, $speciesId, $varietyId]
        );
    }

    /** @param array<string, mixed> $row */
    private static function storedShare(array $row): StoredShare
    {
        return new StoredShare(
            (int) $row['species_item_id'],
            $row['variety_item_id'] === null ? null : (int) $row['variety_item_id'],
            (float) $row['percent']
        );
    }
}
