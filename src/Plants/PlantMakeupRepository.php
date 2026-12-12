<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

use SarrSelectReg\Core\Database;
use SarrSelectReg\Fields\OptionList;

/**
 * SQL for a plant's makeup: plants.hybrid_class, plant_species_shares, and
 * the species list the shares are recorded in. Contains no rules.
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

    /** The stored hybrid class of a plant (a value of HybridClass), or null. */
    public function classOf(int $plantId): ?string
    {
        $class = $this->db->fetchValue('SELECT hybrid_class FROM plants WHERE id = ?', [$plantId]);

        return $class === null ? null : (string) $class;
    }

    /** @return array<int, float> species id => percent */
    public function sharesOf(int $plantId): array
    {
        $rows = $this->db->fetchAll('SELECT species_item_id, percent FROM plant_species_shares WHERE plant_id = ?', [$plantId]);

        return array_map('floatval', array_column($rows, 'percent', 'species_item_id'));
    }

    /**
     * The classes and shares of several plants at once, for a list: two
     * queries, whatever the number of plants.
     *
     * @param list<int> $plantIds
     * @return array{classes: array<int, string>, shares: array<int, array<int, float>>}
     *         plant id => its stored class (a plant without one is left out);
     *         plant id => (species id => percent) (a plant without shares is left out)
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
        $rows = $this->db->fetchAll("SELECT plant_id, species_item_id, percent FROM plant_species_shares WHERE plant_id IN ($marks)", $plantIds);
        foreach ($rows as $row) {
            $shares[(int) $row['plant_id']][(int) $row['species_item_id']] = (float) $row['percent'];
        }

        return ['classes' => $classes, 'shares' => $shares];
    }

    public function saveClass(int $plantId, ?string $class): void
    {
        $this->db->run('UPDATE plants SET hybrid_class = ? WHERE id = ?', [$class, $plantId]);
    }

    /** Set a plant's share of one species, whether or not it had one. */
    public function saveShare(int $plantId, int $speciesId, float $percent): void
    {
        $this->db->run(
            'INSERT INTO plant_species_shares (plant_id, species_item_id, percent) VALUES (?, ?, ?)
             ON CONFLICT (plant_id, species_item_id) DO UPDATE SET percent = excluded.percent',
            [$plantId, $speciesId, $percent]
        );
    }

    public function deleteShare(int $plantId, int $speciesId): void
    {
        $this->db->run('DELETE FROM plant_species_shares WHERE plant_id = ? AND species_item_id = ?', [$plantId, $speciesId]);
    }
}
