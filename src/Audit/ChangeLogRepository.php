<?php

declare(strict_types=1);

namespace SarrSelectReg\Audit;

use SarrSelectReg\Core\Database;

/**
 * Reads the table change_log. (Audit\ChangeLog writes it.)
 *
 * Every list is newest first. Entries are numbered in the order they were
 * written, so "newest first" is "highest id first", which the database can
 * read straight off the table without sorting.
 */
final class ChangeLogRepository
{
    /**
     * One entry, with the name of whoever made the change and, for the kinds
     * of record that have a name of their own and no public ID, that name. It
     * is null when the record has been deleted (an unused field, list or choice).
     *
     * draft_author_id is set only while the entry is about a draft report, or
     * a photo on one: the one member who may read what it says (D58).
     */
    private const SELECT = "SELECT c.*, u.display_name AS user_name,
               CASE c.entity_type
                   WHEN 'user' THEN (SELECT display_name FROM users WHERE id = c.entity_id)
                   WHEN 'field_definition' THEN (SELECT label FROM field_definitions WHERE id = c.entity_id)
                   WHEN 'option_list' THEN (SELECT name FROM option_lists WHERE id = c.entity_id)
                   WHEN 'option_item' THEN (SELECT label FROM option_items WHERE id = c.entity_id)
               END AS record_name,
               CASE c.entity_type
                   WHEN 'report' THEN (SELECT created_by FROM reports WHERE id = c.entity_id AND is_draft = 1)
                   WHEN 'photo' THEN (SELECT r.created_by FROM photos ph
                                      JOIN reports r ON r.id = ph.entity_id AND r.is_draft = 1
                                      WHERE ph.id = c.entity_id AND ph.entity_type = 'report')
               END AS draft_author_id
        FROM change_log c
        LEFT JOIN users u ON u.id = c.user_id";

    public function __construct(private readonly Database $db)
    {
    }

    /**
     * The entries that match, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function find(ChangeLogFilter $filter, int $limit, int $offset = 0): array
    {
        [$where, $values] = self::where($filter);

        return $this->db->fetchAll(
            self::SELECT . $where . ' ORDER BY c.id DESC LIMIT ? OFFSET ?',
            [...$values, $limit, $offset]
        );
    }

    /** How many entries match. */
    public function count(ChangeLogFilter $filter): int
    {
        [$where, $values] = self::where($filter);

        return (int) $this->db->fetchValue('SELECT COUNT(*) FROM change_log c' . $where, $values);
    }

    /**
     * Every action that has been logged at least once, in alphabetical order.
     *
     * @return list<string>
     */
    public function actions(): array
    {
        return array_map(
            strval(...),
            $this->db->fetchColumn('SELECT DISTINCT action FROM change_log ORDER BY action')
        );
    }

    /**
     * The WHERE part for a filter, and the values for its placeholders.
     *
     * @return array{0: string, 1: list<int|string>}
     */
    private static function where(ChangeLogFilter $filter): array
    {
        $conditions = [];
        $values = [];
        $equals = [
            'c.user_id'     => $filter->userId,
            'c.entity_type' => $filter->kind?->value,
            'c.entity_id'   => $filter->entityId,
            'c.action'      => $filter->action,
        ];
        foreach ($equals as $column => $value) {
            if ($value !== null) {
                $conditions[] = $column . ' = ?';
                $values[] = $value;
            }
        }
        if ($filter->byTool) {
            $conditions[] = 'c.user_id IS NULL';
        }
        if ($filter->sinceUtc !== null) {
            $conditions[] = 'c.created_at >= ?';
            $values[] = $filter->sinceUtc;
        }
        if ($filter->beforeUtc !== null) {
            $conditions[] = 'c.created_at < ?';
            $values[] = $filter->beforeUtc;
        }

        return [$conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions), $values];
    }
}
