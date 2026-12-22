<?php

declare(strict_types=1);

namespace SarrSelectReg\Collections;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Core\Database;

/**
 * SQL for grower copies and the clones listed inside them. Returns GrowerCopy
 * and GrowerCopyClone objects; contains no rules.
 *
 * find() and findFor() also return the copy of a removed plant, so the
 * services can refuse a change with the reason. The lists and the count leave
 * such copies out: they are hidden with their plant record (D27).
 */
final class GrowerCopyRepository
{
    /** A copy with its plant's name and stage, the holder, the giver, and its number of growing clones. */
    private const SELECT = 'SELECT c.*, p.name AS plant_name, p.stage AS plant_stage, p.deleted_at AS plant_deleted_at,
            hu.display_name AS holder_name, fu.display_name AS from_user_name,
            (SELECT COUNT(*) FROM grower_copy_clones k
              WHERE k.grower_copy_id = c.id AND k.ended_date IS NULL) AS growing_clones
        FROM grower_copies c
        JOIN plants p ON p.id = c.plant_id
        JOIN users hu ON hu.id = c.user_id
        LEFT JOIN users fu ON fu.id = c.from_user_id';

    /** Counts copies; a WHERE part follows it. */
    private const COUNT = 'SELECT COUNT(*) FROM grower_copies c JOIN plants p ON p.id = c.plant_id';

    /** The growing copies of one plant that is not removed: what "Held in N collections" counts. */
    private const GROWING_OF_PLANT = ' WHERE c.plant_id = ? AND c.ended_date IS NULL AND p.deleted_at IS NULL';

    /**
     * What makes a copy (c) of a plant (p) one that every visitor may see
     * under its holder's name: the name is shown (D40), the plant is still
     * held, and its record is not removed. Public so that
     * Growers\GrowerRepository counts by this rule and not a copy of it.
     */
    public const HELD_UNDER_NAME = 'c.show_holder = 1 AND c.ended_date IS NULL AND p.deleted_at IS NULL';

    public function __construct(private readonly Database $db)
    {
    }

    public function find(int $id): ?GrowerCopy
    {
        $row = $this->db->fetchOne(self::SELECT . ' WHERE c.id = ?', [$id]);

        return $row === null ? null : GrowerCopy::fromRow($row);
    }

    /** The one copy this member has of this plant, growing or ended, or null. */
    public function findFor(int $plantId, int $userId): ?GrowerCopy
    {
        $row = $this->db->fetchOne(self::SELECT . ' WHERE c.plant_id = ? AND c.user_id = ?', [$plantId, $userId]);

        return $row === null ? null : GrowerCopy::fromRow($row);
    }

    /**
     * Every copy of one plant, growing or ended, for a merge (GrowerCopyMerger).
     *
     * @return list<GrowerCopy>
     */
    public function allForPlant(int $plantId): array
    {
        $rows = $this->db->fetchAll(self::SELECT . ' WHERE c.plant_id = ? ORDER BY c.id', [$plantId]);

        return array_map([GrowerCopy::class, 'fromRow'], $rows);
    }

    /** How many copies of one plant are still growing: the N of "Held in N collections". */
    public function countGrowingForPlant(int $plantId): int
    {
        return (int) $this->db->fetchValue(self::COUNT . self::GROWING_OF_PLANT, [$plantId]);
    }

    /** How many of those are held by someone other than this member (the plant's adder): its backups (D81). */
    public function countGrowingNotHeldBy(int $plantId, int $userId): int
    {
        return (int) $this->db->fetchValue(self::COUNT . self::GROWING_OF_PLANT . ' AND c.user_id <> ?', [$plantId, $userId]);
    }

    /**
     * The first growing copies of one plant whose holder may be named: the
     * viewer's own copy first, so it is never behind "more holders" (D160,
     * item 6), then the rest oldest first.
     *
     * @param bool $includeHidden also the copies whose holder does not show their name (D40)
     * @param int  $viewerId      the member looking, whose own copy is always theirs to see; 0 for a visitor
     * @return list<GrowerCopy>
     */
    public function namedGrowingForPlant(int $plantId, bool $includeHidden, int $limit, int $viewerId = 0): array
    {
        $where = $includeHidden ? [$plantId] : [$plantId, $viewerId];
        $rows = $this->db->fetchAll(
            self::SELECT . self::growingNamed($includeHidden) . ' ORDER BY (c.user_id = ?) DESC, c.id LIMIT ?',
            [...$where, $viewerId, $limit]
        );

        return array_map([GrowerCopy::class, 'fromRow'], $rows);
    }

    /** How many copies namedGrowingForPlant() would return with no limit. */
    public function countNamedGrowingForPlant(int $plantId, bool $includeHidden, int $viewerId = 0): int
    {
        return (int) $this->db->fetchValue(
            self::COUNT . self::growingNamed($includeHidden),
            $includeHidden ? [$plantId] : [$plantId, $viewerId]
        );
    }

    /**
     * The different growing zones of the members who grow a plant now, as
     * they typed them on My account, compared without regard to capitals or
     * outer spaces. Members with no zone recorded are left out.
     *
     * @return list<string>
     */
    public function growingZonesOfPlant(int $plantId): array
    {
        $rows = $this->db->fetchAll(
            "SELECT DISTINCT LOWER(TRIM(u.growing_zone)) AS zone
               FROM grower_copies c
               JOIN plants p ON p.id = c.plant_id
               JOIN users u ON u.id = c.user_id
              WHERE c.plant_id = ? AND c.ended_date IS NULL AND p.deleted_at IS NULL
                AND TRIM(COALESCE(u.growing_zone, '')) <> ''
              ORDER BY zone",
            [$plantId]
        );

        return array_map(static fn (array $row): string => (string) $row['zone'], $rows);
    }

    /**
     * One page of a member's collection: growing copies first, then those no
     * longer held, each by plant ID. Copies of removed plants are left out.
     *
     * @param int $limit  how many copies to return
     * @param int $offset how many to skip first (see Core\Pagination::offset())
     * @return list<GrowerCopy>
     */
    public function forUser(int $userId, int $limit, int $offset): array
    {
        $rows = $this->db->fetchAll(
            self::SELECT . ' WHERE c.user_id = ? AND p.deleted_at IS NULL
                ORDER BY (c.ended_date IS NOT NULL), c.plant_id LIMIT ? OFFSET ?',
            [$userId, $limit, $offset]
        );

        return array_map([GrowerCopy::class, 'fromRow'], $rows);
    }

    /** How many copies forUser() lists in all. */
    public function countForUser(int $userId): int
    {
        return (int) $this->db->fetchValue(self::COUNT . ' WHERE c.user_id = ? AND p.deleted_at IS NULL', [$userId]);
    }

    /**
     * The plants a member holds now with their name shown (HELD_UNDER_NAME),
     * by plant ID: what the member's Growers page lists.
     *
     * @return list<GrowerCopy>
     */
    public function heldUnderNameOf(int $userId, int $limit): array
    {
        $rows = $this->db->fetchAll(
            self::SELECT . ' WHERE c.user_id = ? AND ' . self::HELD_UNDER_NAME . ' ORDER BY c.plant_id LIMIT ?',
            [$userId, $limit]
        );

        return array_map([GrowerCopy::class, 'fromRow'], $rows);
    }

    /** @param array<string, mixed> $columns */
    public function create(array $columns): int
    {
        return $this->db->insert('grower_copies', $columns + ['created_at' => Clock::now()]);
    }

    /** @param array<string, mixed> $changes column => new value */
    public function update(int $id, array $changes): void
    {
        $this->db->updateById('grower_copies', $id, $changes + ['updated_at' => Clock::now()]);
    }

    /** The WHERE part shared by namedGrowingForPlant() and its count, so the count always matches the list. */
    private static function growingNamed(bool $includeHidden): string
    {
        return self::GROWING_OF_PLANT . ($includeHidden ? '' : ' AND (c.show_holder = 1 OR c.user_id = ?)');
    }

    // ---- Clones -----------------------------------------------------------

    /**
     * The clones listed in one copy, in the order they were added.
     *
     * @return list<GrowerCopyClone>
     */
    public function clones(int $copyId): array
    {
        $rows = $this->db->fetchAll('SELECT * FROM grower_copy_clones WHERE grower_copy_id = ? ORDER BY id', [$copyId]);

        return array_map([GrowerCopyClone::class, 'fromRow'], $rows);
    }

    public function findClone(int $cloneId): ?GrowerCopyClone
    {
        $row = $this->db->fetchOne('SELECT * FROM grower_copy_clones WHERE id = ?', [$cloneId]);

        return $row === null ? null : GrowerCopyClone::fromRow($row);
    }

    public function createClone(int $copyId, string $label): int
    {
        return $this->db->insert('grower_copy_clones', [
            'grower_copy_id' => $copyId,
            'label'          => $label,
            'created_at'     => Clock::now(),
        ]);
    }

    /** @param array<string, mixed> $changes column => new value */
    public function updateClone(int $cloneId, array $changes): void
    {
        $this->db->updateById('grower_copy_clones', $cloneId, $changes + ['updated_at' => Clock::now()]);
    }

    /** Move every clone listed in one copy to another (GrowerCopyMerger). */
    public function moveClones(int $fromCopyId, int $toCopyId): void
    {
        $this->db->run('UPDATE grower_copy_clones SET grower_copy_id = ? WHERE grower_copy_id = ?', [$toCopyId, $fromCopyId]);
    }
}
