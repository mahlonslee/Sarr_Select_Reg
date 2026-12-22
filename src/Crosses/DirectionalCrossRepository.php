<?php

declare(strict_types=1);

namespace SarrSelectReg\Crosses;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\RecordIdSearch;
use SarrSelectReg\Core\SortDirection;
use SarrSelectReg\Core\SortOrder;

/**
 * SQL for directional_crosses. Returns DirectionalCross objects; contains no rules.
 */
final class DirectionalCrossRepository
{
    /** The columns every query returns: the cross plus the names of who added and last changed it. */
    private const SELECT = 'SELECT dc.*, cu.display_name AS created_by_name, uu.display_name AS updated_by_name
        FROM directional_crosses dc
        JOIN users cu ON cu.id = dc.created_by
        LEFT JOIN users uu ON uu.id = dc.updated_by';

    /**
     * The pollen side of a cross as it is searched: the pollen parent's key, or
     * "self" for a self, so "flava x self" finds what the page shows as "S. flava × Self".
     * Also used by Plants\PlantListRepository for the plants of a cross.
     */
    public const POLLEN_SEARCH_KEY = "(CASE WHEN dc.is_self = 1 THEN 'self' ELSE dc.pollen_parent_key END)";

    public function __construct(private readonly Database $db)
    {
    }

    public function find(int $id): ?DirectionalCross
    {
        $row = $this->db->fetchOne(self::SELECT . ' WHERE dc.id = ?', [$id]);

        return $row === null ? null : DirectionalCross::fromRow($row);
    }

    /**
     * The ordinary cross with exactly these parent keys (pod first), if recorded.
     * Never a self: the self of "A" is a different cross from an "A × A" typed by hand (D98).
     */
    public function findByKeys(string $podKey, string $pollenKey): ?DirectionalCross
    {
        $row = $this->db->fetchOne(
            self::SELECT . ' WHERE dc.is_self = 0 AND dc.pod_parent_key = ? AND dc.pollen_parent_key = ?',
            [$podKey, $pollenKey]
        );

        return $row === null ? null : DirectionalCross::fromRow($row);
    }

    /**
     * The self of this pod parent, if recorded: of the plant record it is
     * linked to, or with null the one whose pod parent has no record linked.
     * Two plant records that share a name each have their own self (D134).
     */
    public function findSelf(string $podKey, ?int $podParentPlantId): ?DirectionalCross
    {
        $row = $this->db->fetchOne(
            self::SELECT . ' WHERE dc.is_self = 1 AND dc.pod_parent_key = ? AND dc.pod_parent_plant_id IS ?',
            [$podKey, $podParentPlantId]
        );

        return $row === null ? null : DirectionalCross::fromRow($row);
    }

    /**
     * Every cross, newest first.
     *
     * @return list<DirectionalCross>
     */
    public function all(): array
    {
        return array_map([DirectionalCross::class, 'fromRow'], $this->db->fetchAll(self::SELECT . ' ORDER BY dc.id DESC'));
    }

    /**
     * The crosses with these ids, keyed by id; an id with no cross is left out.
     * One query for a whole list (the Seed Crosses and Growouts a search finds).
     *
     * @param list<int> $ids
     * @return array<int, DirectionalCross>
     */
    public function findMany(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $marks = implode(', ', array_fill(0, count($ids), '?'));
        $crosses = [];
        foreach ($this->db->fetchAll(self::SELECT . " WHERE dc.id IN ($marks)", array_values($ids)) as $row) {
            $cross = DirectionalCross::fromRow($row);
            $crosses[$cross->id] = $cross;
        }

        return $crosses;
    }

    /**
     * One page of crosses for the /crosses overview, each with how many Seed Crosses
     * and Growouts it has, in the order $sort gives (overviewOrderBy(); newest first
     * when null). With a search text, only crosses whose
     * "pod × pollen" key contains it (pass a ParentName::key(), so case, spaces and
     * "x"/"×" do not matter). With a pod and pollen part as well, a cross also matches
     * when its pod parent contains the first and its pollen parent the second
     * ("flava" and "purpurea"). The pollen side of a self is searched as "self".
     * With an ID search, a cross whose code contains its digits matches too, and in
     * the default order the cross whose number they are comes first (D171).
     *
     * @param array{0: string, 1: string}|null $podAndPollen keys to find in each parent
     * @param int $limit  how many crosses to return
     * @param int $offset how many to skip first (see Core\Pagination::offset())
     * @param SortOrder|null $sort the order (CrossListOrder::from()); null for newest first
     * @return list<array{cross: DirectionalCross, seed_crosses: int, growouts: int}>
     */
    public function overview(
        ?string $nameKeyContains,
        ?array $podAndPollen,
        int $limit,
        int $offset,
        ?RecordIdSearch $idSearch = null,
        ?SortOrder $sort = null
    ): array {
        [$where, $params] = self::overviewFilter($nameKeyContains, $podAndPollen, $idSearch);
        [$orderBy, $orderParams] = self::overviewOrderBy($sort ?? CrossListOrder::from(''), $idSearch);
        $sql = 'SELECT dc.*, cu.display_name AS created_by_name, uu.display_name AS updated_by_name,
                (SELECT COUNT(*) FROM seed_crosses sc WHERE sc.directional_cross_id = dc.id) AS seed_cross_count,
                (SELECT COUNT(*) FROM growouts g JOIN seed_crosses sc ON sc.id = g.seed_cross_id
                 WHERE sc.directional_cross_id = dc.id) AS growout_count
            FROM directional_crosses dc
            JOIN users cu ON cu.id = dc.created_by
            LEFT JOIN users uu ON uu.id = dc.updated_by'
            . $where . $orderBy . ' LIMIT ? OFFSET ?';

        return array_map(
            static fn (array $row): array => [
                'cross'        => DirectionalCross::fromRow($row),
                'seed_crosses' => (int) $row['seed_cross_count'],
                'growouts'     => (int) $row['growout_count'],
            ],
            $this->db->fetchAll($sql, [...$params, ...$orderParams, $limit, $offset])
        );
    }

    /**
     * How many crosses overview() would list in all, for the same search.
     *
     * @param array{0: string, 1: string}|null $podAndPollen
     */
    public function overviewCount(?string $nameKeyContains, ?array $podAndPollen, ?RecordIdSearch $idSearch = null): int
    {
        [$where, $params] = self::overviewFilter($nameKeyContains, $podAndPollen, $idSearch);

        return (int) $this->db->fetchValue('SELECT COUNT(*) FROM directional_crosses dc' . $where, $params);
    }

    /**
     * The WHERE part shared by overview() and overviewCount(), so the count
     * always matches the list. Each kind of match is one condition, joined by OR.
     *
     * @param array{0: string, 1: string}|null $podAndPollen
     * @return array{0: string, 1: list<string>} SQL ('' when not searching) and its values
     */
    private static function overviewFilter(?string $nameKeyContains, ?array $podAndPollen, ?RecordIdSearch $idSearch): array
    {
        $matches = [];
        $params = [];
        if ($nameKeyContains !== null && $nameKeyContains !== '') {
            $pollen = self::POLLEN_SEARCH_KEY;
            // Backslash escapes LIKE's own wildcards, so "%" or "_" in the text match only themselves.
            $matches[] = "(dc.pod_parent_key || ' × ' || $pollen) LIKE ? ESCAPE '\\'";
            $params[] = self::containsPattern($nameKeyContains);
            if ($podAndPollen !== null) {
                $matches[] = "(dc.pod_parent_key LIKE ? ESCAPE '\\' AND $pollen LIKE ? ESCAPE '\\')";
                $params[] = self::containsPattern($podAndPollen[0]);
                $params[] = self::containsPattern($podAndPollen[1]);
            }
        }
        if ($idSearch !== null && $idSearch->covers(DirectionalCross::CODE_PREFIX)) {
            $matches[] = RecordIdSearch::sqlMatch('dc.id');
            $params[] = $idSearch->likePattern();
        }

        return $matches === [] ? ['', []] : [' WHERE ' . implode(' OR ', $matches), $params];
    }

    /**
     * The ORDER BY part of overview(), built from the sort order (D178, as the
     * Plants list's, D175). Each column the list can be sorted by
     * (CrossListOrder::from()) has its expression here, so only these fixed
     * texts reach the SQL, never a value from the address. The cross's ID
     * comes last, newest first, so crosses that tie keep one order from page
     * to page.
     *
     *   id            the cross's number.
     *   parents       pod parent, then pollen parent, in compared form
     *                 (ParentName::key()); the pollen side of a self is "self".
     *   seed_crosses  how many Seed Crosses it has.
     *   growouts      how many Growouts its Seed Crosses have.
     *   added_by      the name of who added it, case not mattering.
     *   added         when it was added.
     *
     * In the default order (newest first), after an ID search the cross whose
     * number it names comes first (D171). A sort the visitor chose is kept as
     * chosen.
     *
     * @return array{0: string, 1: list<int>} SQL and its values
     */
    private static function overviewOrderBy(SortOrder $sort, ?RecordIdSearch $idSearch): array
    {
        $terms = [];
        $params = [];

        $exactId = $sort->isDefault() && $idSearch !== null && $idSearch->covers(DirectionalCross::CODE_PREFIX)
            ? $idSearch->exactId()
            : null;
        if ($exactId !== null) {
            $terms[] = 'dc.id = ? DESC';
            $params[] = $exactId;
        }

        foreach ($sort->columns() as $name => $direction) {
            foreach (self::overviewSortExpressions($name) as $expression) {
                $terms[] = $expression . ' ' . $direction->sql();
            }
        }
        if ($sort->directionOf('id') === null) {
            $terms[] = 'dc.id ' . SortDirection::Descending->sql();
        }

        return [' ORDER BY ' . implode(', ', $terms), $params];
    }

    /**
     * The SQL a sort column of the overview sorts by (see overviewOrderBy()).
     * The two counts are the overview's own result columns.
     *
     * @return list<string>
     */
    private static function overviewSortExpressions(string $name): array
    {
        return match ($name) {
            'id'           => ['dc.id'],
            'parents'      => ['dc.pod_parent_key', self::POLLEN_SEARCH_KEY],
            'seed_crosses' => ['seed_cross_count'],
            'growouts'     => ['growout_count'],
            'added_by'     => ['cu.display_name COLLATE NOCASE'],
            'added'        => ['dc.created_at'],
        };
    }

    /** A LIKE pattern for "contains this text", with LIKE's own wildcards escaped. */
    private static function containsPattern(string $text): string
    {
        return '%' . addcslashes($text, '\\%_') . '%';
    }

    /**
     * @param array{pod_parent: string, pollen_parent: string, pod_parent_key: string, pollen_parent_key: string, is_self: int} $columns
     */
    public function create(array $columns, int $userId): int
    {
        return $this->db->insert('directional_crosses', $columns + [
            'created_by' => $userId,
            'created_at' => Clock::now(),
        ]);
    }

    /**
     * The crosses that have this plant record linked as a parent, oldest first.
     *
     * @param int|null $limit at most this many, or null for all of them
     * @return list<DirectionalCross>
     */
    public function withParentPlant(int $plantId, ?int $limit = null): array
    {
        $rows = $this->db->fetchAll(
            self::SELECT . ' WHERE dc.pod_parent_plant_id = ? OR dc.pollen_parent_plant_id = ? ORDER BY dc.id'
                . ($limit === null ? '' : ' LIMIT ?'),
            [$plantId, $plantId, ...(array) $limit]
        );

        return array_map([DirectionalCross::class, 'fromRow'], $rows);
    }

    /** How many crosses withParentPlant() lists in all. */
    public function countWithParentPlant(int $plantId): int
    {
        return (int) $this->db->fetchValue(
            'SELECT COUNT(*) FROM directional_crosses dc WHERE dc.pod_parent_plant_id = ? OR dc.pollen_parent_plant_id = ?',
            [$plantId, $plantId]
        );
    }

    /** @param array<string, mixed> $changes column => new value */
    public function update(int $id, array $changes, int $userId): void
    {
        $this->db->updateById('directional_crosses', $id, $changes + [
            'updated_by' => $userId,
            'updated_at' => Clock::now(),
        ]);
    }

    /**
     * Point one cross at its reciprocal (or at nothing). Callers set both sides.
     *
     * @param bool $byHand whether a Moderator made the link by hand (always false when unlinking)
     */
    public function setReciprocal(int $id, ?int $reciprocalId, bool $byHand = false): void
    {
        $this->db->run(
            'UPDATE directional_crosses SET reciprocal_id = ?, reciprocal_by_hand = ? WHERE id = ?',
            [$reciprocalId, (int) ($reciprocalId !== null && $byHand), $id]
        );
    }
}
