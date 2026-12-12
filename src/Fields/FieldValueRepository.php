<?php

declare(strict_types=1);

namespace SarrSelectReg\Fields;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Core\Database;

/**
 * SQL for field_values and field_value_options. Contains no rules.
 */
final class FieldValueRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /**
     * Stored values of the given fields for one record.
     *
     * @param list<int> $fieldIds
     * @return array<int, array<string, mixed>> field id => row, with 'option_ids' (list<int>) added
     */
    public function forRecord(array $fieldIds, int $recordId): array
    {
        if ($fieldIds === []) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($fieldIds), '?'));
        $rows = $this->db->fetchAll(
            "SELECT * FROM field_values WHERE record_id = ? AND field_id IN ($placeholders)",
            [$recordId, ...$fieldIds]
        );

        $byField = [];
        foreach ($rows as $row) {
            $row['option_ids'] = array_map('intval', $this->db->fetchColumn(
                'SELECT option_item_id FROM field_value_options WHERE field_value_id = ? ORDER BY option_item_id',
                [(int) $row['id']]
            ));
            $byField[(int) $row['field_id']] = $row;
        }

        return $byField;
    }

    /**
     * Insert or replace the value of one field for one record.
     *
     * @param array{value_text: ?string, value_number: int|float|null, value_option_id: ?int, value_approx: bool} $columns
     * @param list<int> $optionIds choices for a tick-box (multi-select) field
     */
    public function save(int $fieldId, int $recordId, array $columns, array $optionIds, int $userId): void
    {
        $this->db->run(
            'INSERT INTO field_values (field_id, record_id, value_text, value_number, value_option_id, value_approx, updated_by, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)
             ON CONFLICT (field_id, record_id) DO UPDATE SET
                value_text = excluded.value_text,
                value_number = excluded.value_number,
                value_option_id = excluded.value_option_id,
                value_approx = excluded.value_approx,
                updated_by = excluded.updated_by,
                updated_at = excluded.updated_at',
            [
                $fieldId, $recordId,
                $columns['value_text'], $columns['value_number'], $columns['value_option_id'], $columns['value_approx'],
                $userId, Clock::now(),
            ]
        );

        $valueId = (int) $this->db->fetchValue('SELECT id FROM field_values WHERE field_id = ? AND record_id = ?', [$fieldId, $recordId]);
        $this->db->run('DELETE FROM field_value_options WHERE field_value_id = ?', [$valueId]);
        foreach ($optionIds as $optionId) {
            $this->db->insert('field_value_options', ['field_value_id' => $valueId, 'option_item_id' => $optionId]);
        }
    }

    public function delete(int $fieldId, int $recordId): void
    {
        // field_value_options rows go with it (ON DELETE CASCADE).
        $this->db->run('DELETE FROM field_values WHERE field_id = ? AND record_id = ?', [$fieldId, $recordId]);
    }
}
