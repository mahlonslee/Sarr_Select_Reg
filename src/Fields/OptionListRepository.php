<?php

declare(strict_types=1);

namespace SarrSelectReg\Fields;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Core\Database;

/**
 * SQL for option_lists and option_items. Contains no rules.
 */
final class OptionListRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    // ---- Lists ----------------------------------------------------------------

    public function findList(int $id): ?OptionList
    {
        $row = $this->db->fetchOne('SELECT * FROM option_lists WHERE id = ?', [$id]);

        return $row === null ? null : OptionList::fromRow($row);
    }

    /** @return list<OptionList> all lists, by name */
    public function allLists(): array
    {
        return array_map(
            [OptionList::class, 'fromRow'],
            $this->db->fetchAll('SELECT * FROM option_lists ORDER BY name COLLATE NOCASE')
        );
    }

    /** @return array<int, int> list id => number of active items */
    public function activeItemCounts(): array
    {
        $rows = $this->db->fetchAll('SELECT list_id, COUNT(*) AS total FROM option_items WHERE is_active = 1 GROUP BY list_id');

        return array_map('intval', array_column($rows, 'total', 'list_id'));
    }

    /** True when another list already has this name (case ignored). */
    public function listNameTaken(string $name, ?int $exceptId): bool
    {
        return $this->db->fetchValue(
            'SELECT 1 FROM option_lists WHERE name = ? COLLATE NOCASE AND id <> ?',
            [$name, $exceptId ?? 0]
        ) !== null;
    }

    /** @param array<string, mixed> $columns */
    public function createList(array $columns): int
    {
        $columns['created_at'] = Clock::now();

        return $this->db->insert('option_lists', $columns);
    }

    /** @param array<string, mixed> $changes */
    public function updateList(int $id, array $changes): void
    {
        $changes['updated_at'] = Clock::now();
        $this->db->updateById('option_lists', $id, $changes);
    }

    public function deleteList(int $id): void
    {
        $this->db->run('DELETE FROM option_lists WHERE id = ?', [$id]);
    }

    /** @return list<OptionList> lists that depend on this one */
    public function childLists(int $listId): array
    {
        return array_map(
            [OptionList::class, 'fromRow'],
            $this->db->fetchAll('SELECT * FROM option_lists WHERE parent_list_id = ?', [$listId])
        );
    }

    // ---- Items ----------------------------------------------------------------

    public function findItem(int $id): ?OptionItem
    {
        $row = $this->db->fetchOne('SELECT * FROM option_items WHERE id = ?', [$id]);

        return $row === null ? null : OptionItem::fromRow($row);
    }

    /** @return list<OptionItem> items of one list, in display order */
    public function items(int $listId, bool $activeOnly): array
    {
        $sql = 'SELECT * FROM option_items WHERE list_id = ?'
            . ($activeOnly ? ' AND is_active = 1' : '')
            . ' ORDER BY sort_order, id';

        return array_map([OptionItem::class, 'fromRow'], $this->db->fetchAll($sql, [$listId]));
    }

    /**
     * Items by id, from any list (used to show stored choices), in list order.
     *
     * @param list<int> $ids
     * @return array<int, OptionItem>
     */
    public function itemsByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $placeholders = implode(', ', array_fill(0, count($ids), '?'));
        $items = [];
        $sql = "SELECT * FROM option_items WHERE id IN ($placeholders) ORDER BY sort_order, id";
        foreach ($this->db->fetchAll($sql, $ids) as $row) {
            $items[(int) $row['id']] = OptionItem::fromRow($row);
        }

        return $items;
    }

    /**
     * Every choice of a system list, retired ones included, in display order;
     * empty when no list has that key.
     *
     * @return list<OptionItem>
     */
    public function itemsOfSystemList(string $listKey): array
    {
        return array_map([OptionItem::class, 'fromRow'], $this->db->fetchAll(
            'SELECT i.* FROM option_items i
             JOIN option_lists l ON l.id = i.list_id
             WHERE l.system_key = ?
             ORDER BY i.sort_order, i.id',
            [$listKey]
        ));
    }

    /** True when an item of the list already has this key. */
    public function itemKeyTaken(int $listId, string $key): bool
    {
        return $this->db->fetchValue('SELECT 1 FROM option_items WHERE list_id = ? AND system_key = ?', [$listId, $key]) !== null;
    }

    /** True when the list already has this label under the same parent item (case ignored). */
    public function itemLabelTaken(int $listId, string $label, ?int $parentItemId, ?int $exceptId): bool
    {
        return $this->db->fetchValue(
            'SELECT 1 FROM option_items
             WHERE list_id = ? AND label = ? COLLATE NOCASE AND IFNULL(parent_item_id, 0) = ? AND id <> ?',
            [$listId, $label, $parentItemId ?? 0, $exceptId ?? 0]
        ) !== null;
    }

    public function nextItemSortOrder(int $listId): int
    {
        return (int) $this->db->fetchValue('SELECT MAX(sort_order) FROM option_items WHERE list_id = ?', [$listId]) + 10;
    }

    /** @param array<string, mixed> $columns */
    public function createItem(array $columns): int
    {
        $columns['created_at'] = Clock::now();

        return $this->db->insert('option_items', $columns);
    }

    /** @param array<string, mixed> $changes */
    public function updateItem(int $id, array $changes): void
    {
        $changes['updated_at'] = Clock::now();
        $this->db->updateById('option_items', $id, $changes);
    }

    public function deleteItem(int $id): void
    {
        $this->db->run('DELETE FROM option_items WHERE id = ?', [$id]);
    }

    /**
     * How many stored values use this item: custom field values (single or
     * multi choice), and for the site's own lists the plants' species shares
     * (as species or variety) and traits.
     */
    public function itemUsageCount(int $itemId): int
    {
        return (int) $this->db->fetchValue('SELECT COUNT(*) FROM field_values WHERE value_option_id = ?', [$itemId])
            + (int) $this->db->fetchValue('SELECT COUNT(*) FROM field_value_options WHERE option_item_id = ?', [$itemId])
            + (int) $this->db->fetchValue('SELECT COUNT(*) FROM plant_species_shares WHERE species_item_id = ? OR variety_item_id = ?', [$itemId, $itemId])
            + (int) $this->db->fetchValue('SELECT COUNT(*) FROM plant_traits WHERE trait_item_id = ?', [$itemId]);
    }

    /**
     * The species each trait occurs in (trait_species, 0051): trait id =>
     * species ids. A trait with none applies to every species and is left out.
     *
     * @return array<int, list<int>>
     */
    public function traitSpecies(): array
    {
        $species = [];
        foreach ($this->db->fetchAll('SELECT trait_item_id, species_item_id FROM trait_species ORDER BY species_item_id') as $row) {
            $species[(int) $row['trait_item_id']][] = (int) $row['species_item_id'];
        }

        return $species;
    }

    /**
     * Set the species a trait occurs in, replacing what it had.
     *
     * @param list<int> $speciesIds empty: every species
     */
    public function replaceTraitSpecies(int $traitId, array $speciesIds): void
    {
        $this->db->run('DELETE FROM trait_species WHERE trait_item_id = ?', [$traitId]);
        foreach ($speciesIds as $speciesId) {
            $this->db->run('INSERT INTO trait_species (trait_item_id, species_item_id) VALUES (?, ?)', [$traitId, $speciesId]);
        }
    }

    /** How many items (in a dependent list) name this item as their parent. */
    public function childItemCount(int $itemId): int
    {
        return (int) $this->db->fetchValue('SELECT COUNT(*) FROM option_items WHERE parent_item_id = ?', [$itemId]);
    }
}
