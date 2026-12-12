<?php

declare(strict_types=1);

namespace SarrSelectReg\Fields;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Core\Database;

/**
 * SQL for field_definitions. Returns FieldDefinition objects; contains no rules.
 */
final class FieldRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    public function find(int $id): ?FieldDefinition
    {
        $row = $this->db->fetchOne('SELECT * FROM field_definitions WHERE id = ?', [$id]);

        return $row === null ? null : FieldDefinition::fromRow($row);
    }

    /**
     * Fields of one record type in display order.
     *
     * @return list<FieldDefinition>
     */
    public function forRecordType(RecordType $type, bool $activeOnly): array
    {
        $sql = 'SELECT * FROM field_definitions WHERE record_type = ?'
            . ($activeOnly ? ' AND is_active = 1' : '')
            . ' ORDER BY sort_order, id';

        return array_map([FieldDefinition::class, 'fromRow'], $this->db->fetchAll($sql, [$type->value]));
    }

    /** @return array<string, int> record_type => number of active fields */
    public function activeCountsByRecordType(): array
    {
        $rows = $this->db->fetchAll(
            'SELECT record_type, COUNT(*) AS total FROM field_definitions WHERE is_active = 1 GROUP BY record_type'
        );

        return array_column($rows, 'total', 'record_type');
    }

    public function keyExists(RecordType $type, string $key): bool
    {
        return $this->db->fetchValue(
            'SELECT 1 FROM field_definitions WHERE record_type = ? AND field_key = ?',
            [$type->value, $key]
        ) !== null;
    }

    public function nextSortOrder(RecordType $type): int
    {
        $max = $this->db->fetchValue('SELECT MAX(sort_order) FROM field_definitions WHERE record_type = ?', [$type->value]);

        return (int) $max + 10;
    }

    /** @param array<string, mixed> $columns */
    public function create(array $columns): int
    {
        $columns['created_at'] = Clock::now();

        return $this->db->insert('field_definitions', $columns);
    }

    /** @param array<string, mixed> $changes */
    public function update(int $id, array $changes): void
    {
        $changes['updated_at'] = Clock::now();
        $this->db->updateById('field_definitions', $id, $changes);
    }

    public function delete(int $id): void
    {
        $this->db->run('DELETE FROM field_definitions WHERE id = ?', [$id]);
    }

    /** How many records have a stored value for this field. */
    public function valueCount(int $fieldId): int
    {
        return (int) $this->db->fetchValue('SELECT COUNT(*) FROM field_values WHERE field_id = ?', [$fieldId]);
    }

    /**
     * Fields whose dropdown depends on this field.
     *
     * @return list<FieldDefinition>
     */
    public function dependents(int $fieldId): array
    {
        $rows = $this->db->fetchAll('SELECT * FROM field_definitions WHERE depends_on_field_id = ?', [$fieldId]);

        return array_map([FieldDefinition::class, 'fromRow'], $rows);
    }

    /**
     * Fields that use an option list.
     *
     * @return list<FieldDefinition>
     */
    public function usingList(int $listId): array
    {
        $rows = $this->db->fetchAll('SELECT * FROM field_definitions WHERE option_list_id = ? ORDER BY record_type, sort_order', [$listId]);

        return array_map([FieldDefinition::class, 'fromRow'], $rows);
    }
}
