<?php

declare(strict_types=1);

namespace SarrSelectReg\Cultivars;

use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\RecordIdSearch;

/**
 * SQL for the lists around cultivars: the Cultivars page and its search, and
 * the plants of one cultivar. Returns rows and ids; contains no rules
 * (CultivarReader).
 */
final class CultivarListRepository
{
    /** The cultivar's confirmed plant; a removed one does not count. */
    private const CONFIRMED = "LEFT JOIN plants p ON p.cultivar_id = c.id AND p.cultivar_link = 'confirmed' AND p.deleted_at IS NULL";

    /** The plants labelled as a cultivar. */
    private const LABELLED = "cultivar_link = 'labelled' AND deleted_at IS NULL";

    public function __construct(private readonly Database $db)
    {
    }

    /**
     * One page of the cultivars whose name, ICPS name or confirmed plant's
     * other names hold the text (every cultivar when it is empty), by name.
     *
     * @param string              $nameKey  the text as Crosses\CrossSearch::searchKey() gives it
     * @param RecordIdSearch|null $idSearch set when the text may be part of an ID
     * @return list<array{id: int, plant_id: int|null, labelled: int}>
     */
    public function page(string $nameKey, ?RecordIdSearch $idSearch, int $limit, int $offset): array
    {
        [$where, $params] = self::matching($nameKey, $idSearch);
        $rows = $this->db->fetchAll(
            'SELECT c.id, p.id AS plant_id, (SELECT COUNT(*) FROM plants WHERE cultivar_id = c.id AND ' . self::LABELLED . ') AS labelled
               FROM cultivars c ' . self::CONFIRMED . "$where ORDER BY c.name_key, c.id LIMIT ? OFFSET ?",
            [...$params, $limit, $offset]
        );

        return array_map(static fn (array $row): array => [
            'id'       => (int) $row['id'],
            'plant_id' => $row['plant_id'] === null ? null : (int) $row['plant_id'],
            'labelled' => (int) $row['labelled'],
        ], $rows);
    }

    public function count(string $nameKey, ?RecordIdSearch $idSearch): int
    {
        [$where, $params] = self::matching($nameKey, $idSearch);

        return (int) $this->db->fetchValue('SELECT COUNT(*) FROM cultivars c ' . self::CONFIRMED . $where, $params);
    }

    /** @return list<string> every cultivar's name, by name, for the suggestions of a form */
    public function names(int $limit): array
    {
        return array_map(strval(...), $this->db->fetchColumn('SELECT name FROM cultivars ORDER BY name_key LIMIT ?', [$limit]));
    }

    public function countLabelled(int $cultivarId): int
    {
        return (int) $this->db->fetchValue('SELECT COUNT(*) FROM plants WHERE cultivar_id = ? AND ' . self::LABELLED, [$cultivarId]);
    }

    /** @return list<int> the ids of the plants labelled as the cultivar, oldest record first */
    public function labelledIds(int $cultivarId, int $limit): array
    {
        return $this->ids('SELECT id FROM plants WHERE cultivar_id = ? AND ' . self::LABELLED . ' ORDER BY id LIMIT ?', [$cultivarId, $limit]);
    }

    /**
     * The ids of the plants that belong to the cultivar and may have been its
     * confirmed plant before: a removed record that still says so, and a
     * labelled plant that was at Cultivar or above once. A merged record is
     * left out; its address forwards to the one that was kept.
     *
     * @return list<int>
     */
    public function onceConfirmedIds(int $cultivarId): array
    {
        return $this->ids(
            "SELECT p.id FROM plants p
              WHERE p.cultivar_id = ? AND p.merged_into_id IS NULL
                AND ((p.deleted_at IS NOT NULL AND p.cultivar_link = 'confirmed')
                     OR (p.deleted_at IS NULL AND p.cultivar_link = 'labelled'
                         AND EXISTS (SELECT 1 FROM plant_stage_history h WHERE h.plant_id = p.id
                                        AND h.to_stage IN ('cultivar', 'registered_cultivar'))))
              ORDER BY p.id",
            [$cultivarId]
        );
    }

    /**
     * @param list<int> $params
     * @return list<int>
     */
    private function ids(string $sql, array $params): array
    {
        return array_map(intval(...), $this->db->fetchColumn($sql, $params));
    }

    /** @return array{0: string, 1: list<string>} the WHERE of a search ('' for every cultivar), and its values */
    private static function matching(string $nameKey, ?RecordIdSearch $idSearch): array
    {
        if ($nameKey === '') {
            return ['', []];
        }
        $matches = [
            "c.name_key LIKE ? ESCAPE '\\'",
            "c.icps_name_key LIKE ? ESCAPE '\\'",
            // The other names of a cultivar are those of its confirmed plant (D249).
            "p.id IN (SELECT plant_id FROM plant_other_names WHERE name_key LIKE ? ESCAPE '\\')",
        ];
        // Backslash escapes LIKE's own wildcards, so "%" or "_" in the text match only themselves.
        $params = array_fill(0, count($matches), '%' . addcslashes($nameKey, '\\%_') . '%');
        if ($idSearch !== null && $idSearch->covers(Cultivar::CODE_PREFIX)) {
            $matches[] = RecordIdSearch::sqlMatch('c.id');
            $params[] = $idSearch->likePattern();
        }

        return [' WHERE (' . implode(' OR ', $matches) . ')', $params];
    }
}
