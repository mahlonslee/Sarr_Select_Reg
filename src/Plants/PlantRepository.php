<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Core\Database;

/**
 * SQL for plants. Returns Plant objects; contains no rules.
 *
 * A removed plant (deleted_at set, DECISIONS D27) is still found by find(),
 * so its address can say what happened to it. Every list and count leaves
 * removed plants out.
 *
 * The Plants list (/plants), filtered and in pages, is PlantListRepository,
 * which shares SELECT and FROM.
 */
final class PlantRepository
{
    /**
     * The plant, joined up its chain (Growout > Seed Cross > Directional Cross)
     * when it has one, and to its cultivar. A plant from a Growout takes its
     * parents from the cross.
     */
    public const FROM = ' FROM plants p
        LEFT JOIN growouts g ON g.id = p.growout_id
        LEFT JOIN seed_crosses sc ON sc.id = g.seed_cross_id
        LEFT JOIN directional_crosses dc ON dc.id = sc.directional_cross_id
        LEFT JOIN cultivars cv ON cv.id = p.cultivar_id';

    /** True in SQL for the plant that is its cultivar. Only that one has the cultivar's ICPS designation (D246). */
    public const IS_CONFIRMED = "p.cultivar_link = 'confirmed'";

    /**
     * Adds the ids up the chain, the cross's parents, their links to plant
     * records and its generation, its cultivar's name and ICPS designation, and who added, last changed and removed the plant.
     */
    public const SELECT = 'SELECT p.*, sc.id AS seed_cross_id, dc.id AS directional_cross_id,
            dc.pod_parent AS cross_pod_parent, dc.pollen_parent AS cross_pollen_parent,
            dc.pod_parent_plant_id AS cross_pod_parent_plant_id,
            dc.pollen_parent_plant_id AS cross_pollen_parent_plant_id, dc.is_self AS cross_is_self,
            dc.generation AS cross_generation, dc.backcross_to AS cross_backcross_to, cv.name AS cultivar_name,
            CASE WHEN ' . self::IS_CONFIRMED . ' THEN cv.icps_registered ELSE 0 END AS icps_registered,
            CASE WHEN ' . self::IS_CONFIRMED . ' THEN cv.icps_name END AS icps_name,
            CASE WHEN ' . self::IS_CONFIRMED . ' THEN cv.icps_note END AS icps_note,
            cu.display_name AS created_by_name, uu.display_name AS updated_by_name,
            du.display_name AS deleted_by_name'
        . self::FROM . '
        JOIN users cu ON cu.id = p.created_by
        LEFT JOIN users uu ON uu.id = p.updated_by
        LEFT JOIN users du ON du.id = p.deleted_by';

    /**
     * The ids of a plant's offspring (D136), to go inside "p.id IN (...)":
     * the plants entered directly that have it linked as a parent on their own
     * record, and the plants picked out of a Growout of a Directional Cross
     * that has it linked as a parent.
     *
     * UNION lists a plant once however many ways it is linked: as both
     * parents, or through a self-pollinated cross, whose pollen link is a copy
     * of its pod link (D98). Each part starts from an index on the link
     * column, so no part reads the whole plants table.
     *
     * Takes the parent's id four times. Removed plants are not left out here:
     * the caller says whether it wants them.
     */
    private const OFFSPRING_IDS = '
        SELECT id FROM plants WHERE pod_parent_plant_id = ?
        UNION
        SELECT id FROM plants WHERE pollen_parent_plant_id = ?
        UNION
        SELECT op.id
          FROM directional_crosses odc
          JOIN seed_crosses osc ON osc.directional_cross_id = odc.id
          JOIN growouts og ON og.seed_cross_id = osc.id
          JOIN plants op ON op.growout_id = og.id
         WHERE odc.pod_parent_plant_id = ? OR odc.pollen_parent_plant_id = ?';

    public function __construct(private readonly Database $db)
    {
    }

    public function find(int $id): ?Plant
    {
        $row = $this->db->fetchOne(self::SELECT . ' WHERE p.id = ?', [$id]);

        return $row === null ? null : Plant::fromRow($row);
    }

    /**
     * The plants picked out of one Growout, in the order they were added.
     *
     * @param int|null $limit at most this many, or null for all of them (countForGrowout() counts them)
     * @return list<Plant>
     */
    public function forGrowout(int $growoutId, ?int $limit = null): array
    {
        $rows = $this->db->fetchAll(
            self::SELECT . ' WHERE p.growout_id = ? AND p.deleted_at IS NULL ORDER BY p.id' . self::limited($limit),
            [$growoutId, ...(array) $limit]
        );

        return array_map([Plant::class, 'fromRow'], $rows);
    }

    /**
     * The plants that come from one Seed Cross through its Growouts, oldest first.
     *
     * @param int|null $limit at most this many, or null for all of them (countForSeedCross() counts them)
     * @return list<Plant>
     */
    public function forSeedCross(int $seedCrossId, ?int $limit = null): array
    {
        $rows = $this->db->fetchAll(
            self::SELECT . ' WHERE sc.id = ? AND p.deleted_at IS NULL ORDER BY p.id' . self::limited($limit),
            [$seedCrossId, ...(array) $limit]
        );

        return array_map([Plant::class, 'fromRow'], $rows);
    }

    public function countForSeedCross(int $seedCrossId): int
    {
        return (int) $this->db->fetchValue(
            'SELECT COUNT(*) FROM plants p JOIN growouts g ON g.id = p.growout_id
              WHERE g.seed_cross_id = ? AND p.deleted_at IS NULL',
            [$seedCrossId]
        );
    }

    /**
     * The plants that come from one Directional Cross, through its Seed
     * Crosses and their Growouts, oldest first.
     *
     * @param int|null $limit at most this many, or null for all of them (countForDirectionalCross() counts them)
     * @return list<Plant>
     */
    public function forDirectionalCross(int $directionalCrossId, ?int $limit = null): array
    {
        $rows = $this->db->fetchAll(
            self::SELECT . ' WHERE dc.id = ? AND p.deleted_at IS NULL ORDER BY p.id' . self::limited($limit),
            [$directionalCrossId, ...(array) $limit]
        );

        return array_map([Plant::class, 'fromRow'], $rows);
    }

    public function countForDirectionalCross(int $directionalCrossId): int
    {
        return (int) $this->db->fetchValue(
            'SELECT COUNT(*) FROM plants p
               JOIN growouts g ON g.id = p.growout_id
               JOIN seed_crosses sc ON sc.id = g.seed_cross_id
              WHERE sc.directional_cross_id = ? AND p.deleted_at IS NULL',
            [$directionalCrossId]
        );
    }

    /**
     * Only the ids of the plants picked out of one Growout, oldest first: for
     * a caller that needs to know which plants, not what they are.
     *
     * @return list<int>
     */
    public function idsForGrowout(int $growoutId): array
    {
        return array_map('intval', $this->db->fetchColumn(
            'SELECT id FROM plants WHERE growout_id = ? AND deleted_at IS NULL ORDER BY id',
            [$growoutId]
        ));
    }

    /**
     * Only the ids of the plants offspringOf() lists, oldest first.
     *
     * @return list<int>
     */
    public function offspringIdsOf(int $plantId): array
    {
        return array_map('intval', $this->db->fetchColumn(
            'SELECT p.id FROM plants p WHERE p.id IN (' . self::OFFSPRING_IDS . ') AND p.deleted_at IS NULL ORDER BY p.id',
            array_fill(0, 4, $plantId)
        ));
    }

    /**
     * Several plants at once, removed ones included as with find().
     *
     * @param list<int> $ids
     * @return array<int, Plant> plant id => plant; an unknown id is left out
     */
    public function findAll(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $marks = implode(', ', array_fill(0, count($ids), '?'));
        $plants = [];
        foreach ($this->db->fetchAll(self::SELECT . " WHERE p.id IN ($marks)", $ids) as $row) {
            $plants[(int) $row['id']] = Plant::fromRow($row);
        }

        return $plants;
    }

    public function countForGrowout(int $growoutId): int
    {
        return (int) $this->db->fetchValue('SELECT COUNT(*) FROM plants WHERE growout_id = ? AND deleted_at IS NULL', [$growoutId]);
    }

    /**
     * Other plants with the same name (pass a ParentName::key()), oldest first.
     *
     * @return list<Plant>
     */
    public function named(string $nameKey, int $exceptId): array
    {
        $rows = $this->db->fetchAll(
            self::SELECT . ' WHERE p.name_key = ? AND p.id <> ? AND p.deleted_at IS NULL ORDER BY p.id',
            [$nameKey, $exceptId]
        );

        return array_map([Plant::class, 'fromRow'], $rows);
    }

    /**
     * The offspring of a plant, oldest first (D136): the plants that have it
     * linked as a parent on their own record, and the plants that come from a
     * cross that has it linked as a parent. Each plant once (OFFSPRING_IDS).
     *
     * @param int|null $limit at most this many, or null for all of them (countOffspringOf() counts them)
     * @return list<Plant>
     */
    public function offspringOf(int $plantId, ?int $limit = null): array
    {
        $rows = $this->db->fetchAll(
            self::SELECT . ' WHERE p.id IN (' . self::OFFSPRING_IDS . ') AND p.deleted_at IS NULL ORDER BY p.id' . self::limited($limit),
            [...array_fill(0, 4, $plantId), ...(array) $limit]
        );

        return array_map([Plant::class, 'fromRow'], $rows);
    }

    /** How many plants offspringOf() lists in all. */
    public function countOffspringOf(int $plantId): int
    {
        return (int) $this->db->fetchValue(
            'SELECT COUNT(*) FROM plants p WHERE p.id IN (' . self::OFFSPRING_IDS . ') AND p.deleted_at IS NULL',
            array_fill(0, 4, $plantId)
        );
    }

    /**
     * The plants whose own record has this plant linked as a parent, oldest
     * first, removed ones included. For a merge, which moves those links to
     * the record that is kept: a removed plant's link must move too, or a
     * later Restore would bring back a link to the merged record.
     *
     * Not the list of a plant's offspring: that is offspringOf(), which also
     * finds the plants of a cross. (A cross's own links are moved through
     * Crosses\DirectionalCrossRepository::withParentPlant().)
     *
     * @return list<Plant>
     */
    public function withOwnParentLink(int $plantId): array
    {
        $rows = $this->db->fetchAll(
            self::SELECT . ' WHERE p.pod_parent_plant_id = ? OR p.pollen_parent_plant_id = ? ORDER BY p.id',
            [$plantId, $plantId]
        );

        return array_map([Plant::class, 'fromRow'], $rows);
    }

    /** @param array<string, mixed> $columns */
    public function create(array $columns, int $userId): int
    {
        return $this->db->insert('plants', $columns + [
            'created_by' => $userId,
            'created_at' => Clock::now(),
        ]);
    }

    /**
     * What plants on record have in "Species or hybrid" and in "Variety", for
     * the plant form to suggest (D159): each word once whatever its case
     * ("Flava" and "flava" are one suggestion, D160 item 19), in the spelling
     * used most (on a tie, the one that sorts first, capitals before small
     * letters), the most used word first. Removed plants are left out.
     *
     * @return array{species_or_hybrid: list<string>, variety: list<string>}
     */
    public function namePartsInUse(int $limit = 200): array
    {
        $inUse = [];
        // The column names are fixed here, never taken from a request.
        foreach (['species_or_hybrid', 'variety'] as $column) {
            // Each spelling and how often it is used; then, for each word whatever its
            // case, its most used spelling and the word's total.
            $inUse[$column] = array_map('strval', array_column($this->db->fetchAll(
                "SELECT part FROM (
                     SELECT part, word,
                            SUM(uses) OVER (PARTITION BY word) AS total,
                            ROW_NUMBER() OVER (PARTITION BY word ORDER BY uses DESC, part) AS choice
                     FROM (
                         SELECT $column AS part, lower($column) AS word, COUNT(*) AS uses
                         FROM plants
                         WHERE $column IS NOT NULL AND deleted_at IS NULL
                         GROUP BY $column
                     )
                 )
                 WHERE choice = 1
                 ORDER BY total DESC, word LIMIT ?",
                [$limit]
            ), 'part'));
        }

        return $inUse;
    }

    /** @param array<string, mixed> $changes column => new value */
    public function update(int $id, array $changes, int $userId): void
    {
        $this->db->updateById('plants', $id, $changes + [
            'updated_by' => $userId,
            'updated_at' => Clock::now(),
        ]);
    }

    /**
     * Mark a plant as removed. $mergedIntoId is the record that was kept, when
     * this one was a second record of the same plant.
     */
    public function markRemoved(int $id, int $userId, string $reason, ?int $mergedIntoId = null): void
    {
        $this->db->updateById('plants', $id, [
            'deleted_at'     => Clock::now(),
            'deleted_by'     => $userId,
            'delete_reason'  => $reason,
            'merged_into_id' => $mergedIntoId,
        ]);
    }

    /** Bring a removed plant back. */
    public function restore(int $id): void
    {
        $this->db->updateById('plants', $id, [
            'deleted_at' => null, 'deleted_by' => null, 'delete_reason' => null, 'merged_into_id' => null,
        ]);
    }

    /** " LIMIT ?" when a list is cut short; its value follows the query's other values. */
    private static function limited(?int $limit): string
    {
        return $limit === null ? '' : ' LIMIT ?';
    }
}
