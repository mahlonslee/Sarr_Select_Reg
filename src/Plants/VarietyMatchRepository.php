<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Fields\OptionList;

/**
 * SQL for Admin > Varieties from names (D195): the plants that have a
 * species share without a variety, and the proposals an Admin has struck
 * (variety_match_strikes, 0052). Contains no rules.
 *
 * The shares themselves are read and changed through PlantMakeupService.
 */
final class VarietyMatchRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /**
     * The plants (not removed) with a share recorded without a variety, of a
     * species that has a variety in use, in ID order.
     *
     * @param int|null $plantId only this plant (null: all)
     * @return list<array{id: int, name: string, variety: string|null, created_by: int}>
     */
    public function plantsWithOpenShares(?int $plantId = null): array
    {
        $rows = $this->db->fetchAll(
            'SELECT p.id, p.name, p.variety, p.created_by
               FROM plants p
              WHERE p.deleted_at IS NULL
                AND (? IS NULL OR p.id = ?)
                AND EXISTS (
                    SELECT 1 FROM plant_species_shares s
                     WHERE s.plant_id = p.id
                       AND s.variety_item_id IS NULL
                       AND s.species_item_id IN (
                           SELECT v.parent_item_id
                             FROM option_items v
                             JOIN option_lists l ON l.id = v.list_id
                            WHERE l.system_key = ? AND v.is_active = 1
                       )
                )
              ORDER BY p.id',
            [$plantId, $plantId, OptionList::VARIETIES]
        );

        return array_map(static fn (array $row): array => [
            'id'         => (int) $row['id'],
            'name'       => (string) ($row['name'] ?? ''),
            'variety'    => $row['variety'] === null ? null : (string) $row['variety'],
            'created_by' => (int) $row['created_by'],
        ], $rows);
    }

    /**
     * Every struck proposal, newest first, with the plant's name and who struck it.
     *
     * @return list<array{plant_id: int, plant_name: string, species_item_id: int, variety_item_id: int, struck_by_name: string, struck_at: string}>
     */
    public function strikes(): array
    {
        $rows = $this->db->fetchAll(
            'SELECT s.plant_id, p.name AS plant_name, s.species_item_id, s.variety_item_id, u.display_name AS struck_by_name, s.struck_at
               FROM variety_match_strikes s
               JOIN plants p ON p.id = s.plant_id
               JOIN users u ON u.id = s.struck_by
              ORDER BY s.struck_at DESC, s.id DESC'
        );

        return array_map(static fn (array $row): array => [
            'plant_id'        => (int) $row['plant_id'],
            'plant_name'      => (string) ($row['plant_name'] ?? ''),
            'species_item_id' => (int) $row['species_item_id'],
            'variety_item_id' => (int) $row['variety_item_id'],
            'struck_by_name'  => (string) $row['struck_by_name'],
            'struck_at'       => (string) $row['struck_at'],
        ], $rows);
    }

    /**
     * The struck proposals as keys, for a quick look-up.
     *
     * @return array<string, true> VarietyMatchRow::keyOf() => true
     */
    public function struckKeys(): array
    {
        $keys = [];
        foreach ($this->db->fetchAll('SELECT plant_id, species_item_id, variety_item_id FROM variety_match_strikes') as $row) {
            $keys[VarietyMatchRow::keyOf((int) $row['plant_id'], (int) $row['species_item_id'], (int) $row['variety_item_id'])] = true;
        }

        return $keys;
    }

    /** Keep a proposal from being made again. Striking it twice changes nothing. */
    public function strike(int $plantId, int $speciesId, int $varietyId, int $userId): void
    {
        $this->db->run(
            'INSERT OR IGNORE INTO variety_match_strikes (plant_id, species_item_id, variety_item_id, struck_by, struck_at)
             VALUES (?, ?, ?, ?, ?)',
            [$plantId, $speciesId, $varietyId, $userId, Clock::now()]
        );
    }

    /** @return bool true when there was such a strike */
    public function unstrike(int $plantId, int $speciesId, int $varietyId): bool
    {
        return $this->db->run(
            'DELETE FROM variety_match_strikes WHERE plant_id = ? AND species_item_id = ? AND variety_item_id = ?',
            [$plantId, $speciesId, $varietyId]
        )->rowCount() > 0;
    }
}
