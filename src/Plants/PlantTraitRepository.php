<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

use SarrSelectReg\Core\Database;
use SarrSelectReg\Fields\OptionList;

/**
 * SQL for a plant's traits: plant_traits, the trait list the rows refer to,
 * and which species each trait occurs in (trait_species, 0051). Contains no
 * rules.
 */
final class PlantTraitRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /**
     * Every trait of the list, retired ones included, in the list's order,
     * each with the species it occurs in. Two queries.
     *
     * @return list<PlantTrait>
     */
    public function traits(): array
    {
        $rows = $this->db->fetchAll(
            'SELECT i.id, i.label, i.is_active, i.inheritance, i.system_key, i.description
             FROM option_items i
             JOIN option_lists l ON l.id = i.list_id
             WHERE l.system_key = ?
             ORDER BY i.sort_order, i.id',
            [OptionList::TRAITS]
        );
        $species = [];
        foreach ($this->db->fetchAll('SELECT trait_item_id, species_item_id FROM trait_species ORDER BY species_item_id') as $row) {
            $species[(int) $row['trait_item_id']][] = (int) $row['species_item_id'];
        }

        return array_map(
            static fn (array $row): PlantTrait => new PlantTrait(
                (int) $row['id'],
                (string) $row['label'],
                (bool) $row['is_active'],
                TraitInheritance::tryFrom((string) $row['inheritance']),
                $species[(int) $row['id']] ?? [],
                $row['system_key'] === null ? null : (string) $row['system_key'],
                $row['description'] === null || $row['description'] === '' ? null : (string) $row['description']
            ),
            $rows
        );
    }

    /** @return array<int, string> trait id => stored state (a value of TraitState) */
    public function statesOf(int $plantId): array
    {
        $rows = $this->db->fetchAll('SELECT trait_item_id, state FROM plant_traits WHERE plant_id = ?', [$plantId]);

        return array_map('strval', array_column($rows, 'state', 'trait_item_id'));
    }

    /**
     * What is recorded for several plants at once, for a list: one query,
     * whatever the number of plants.
     *
     * @param list<int> $plantIds
     * @return array<int, array<int, string>> plant id => (trait id => stored state); a plant with none is left out
     */
    public function statesOfPlants(array $plantIds): array
    {
        if ($plantIds === []) {
            return [];
        }
        $marks = implode(', ', array_fill(0, count($plantIds), '?'));
        $states = [];
        foreach ($this->db->fetchAll("SELECT plant_id, trait_item_id, state FROM plant_traits WHERE plant_id IN ($marks)", $plantIds) as $row) {
            $states[(int) $row['plant_id']][(int) $row['trait_item_id']] = (string) $row['state'];
        }

        return $states;
    }

    /** Set what is recorded for one trait of a plant, whether or not it had a state. */
    public function saveState(int $plantId, int $traitId, string $state): void
    {
        $this->db->run(
            'INSERT INTO plant_traits (plant_id, trait_item_id, state) VALUES (?, ?, ?)
             ON CONFLICT (plant_id, trait_item_id) DO UPDATE SET state = excluded.state',
            [$plantId, $traitId, $state]
        );
    }

    public function deleteState(int $plantId, int $traitId): void
    {
        $this->db->run('DELETE FROM plant_traits WHERE plant_id = ? AND trait_item_id = ?', [$plantId, $traitId]);
    }
}
