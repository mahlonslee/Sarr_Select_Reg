<?php

declare(strict_types=1);

namespace SarrSelectReg\Reports;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Core\Database;

/**
 * SQL for notes and grow reports. Returns Report objects; contains no rules.
 *
 * The lists return every report of their subject, private and struck-out ones
 * included: ReportReader::visibleTo() decides what a viewer sees. The
 * "latest" lists and their counts are the exception: they take the viewer and
 * leave out in SQL what that viewer may not read, so a long list can be cut
 * with LIMIT and its count gives nothing away.
 */
final class ReportRepository
{
    /** A report with its author, who struck it out, and (for a copy report) the copy's holder and plant. */
    private const SELECT = 'SELECT r.*, au.display_name AS author_name, su.display_name AS struck_by_name,
            c.plant_id AS plant_id, c.user_id AS holder_id, c.show_holder AS holder_shown,
            p.deleted_at AS plant_deleted_at
        FROM reports r
        JOIN users au ON au.id = r.created_by
        LEFT JOIN users su ON su.id = r.struck_by
        LEFT JOIN grower_copies c ON c.id = r.grower_copy_id
        LEFT JOIN plants p ON p.id = c.plant_id';

    /** Newest date described first; entries of the same date, newest added first. */
    private const ORDER = ' ORDER BY r.report_date DESC, r.id DESC';

    public function __construct(private readonly Database $db)
    {
    }

    public function find(int $id): ?Report
    {
        $row = $this->db->fetchOne(self::SELECT . ' WHERE r.id = ?', [$id]);

        return $row === null ? null : Report::fromRow($row);
    }

    /** @return list<Report> */
    public function forCopy(int $copyId): array
    {
        return $this->all(' WHERE r.grower_copy_id = ?', [$copyId]);
    }

    /** @return list<Report> */
    public function forGrowout(int $growoutId): array
    {
        return $this->all(' WHERE r.growout_id = ?', [$growoutId]);
    }

    /**
     * The reports of every grower copy of one plant, growing or ended.
     *
     * @return list<Report>
     */
    public function forPlant(int $plantId): array
    {
        return $this->all(' WHERE c.plant_id = ?', [$plantId]);
    }

    /**
     * The newest reports about one plant (those of its grower copies) that
     * this viewer may read.
     *
     * @param int|null $viewerId  the signed-in member, or null for a visitor
     * @param bool     $moderates whether that member is a Moderator or Admin
     * @return list<Report>
     */
    public function latestForPlant(int $plantId, ?int $viewerId, bool $moderates, int $limit): array
    {
        return $this->latest('c.plant_id = ?', $plantId, $viewerId, $moderates, $limit);
    }

    /** How many reports latestForPlant() would return with no limit. */
    public function countForPlant(int $plantId, ?int $viewerId, bool $moderates): int
    {
        return $this->countSeen('c.plant_id = ?', $plantId, $viewerId, $moderates);
    }

    /**
     * The newest reports about one Growout that this viewer may read.
     *
     * @return list<Report>
     */
    public function latestForGrowout(int $growoutId, ?int $viewerId, bool $moderates, int $limit): array
    {
        return $this->latest('r.growout_id = ?', $growoutId, $viewerId, $moderates, $limit);
    }

    /** How many reports latestForGrowout() would return with no limit. */
    public function countForGrowout(int $growoutId, ?int $viewerId, bool $moderates): int
    {
        return $this->countSeen('r.growout_id = ?', $growoutId, $viewerId, $moderates);
    }

    /**
     * The newest reports about one grower copy that this viewer may read.
     *
     * @return list<Report>
     */
    public function latestForCopy(int $copyId, ?int $viewerId, bool $moderates, int $limit): array
    {
        return $this->latest('r.grower_copy_id = ?', $copyId, $viewerId, $moderates, $limit);
    }

    /** How many reports latestForCopy() would return with no limit. */
    public function countForCopy(int $copyId, ?int $viewerId, bool $moderates): int
    {
        return $this->countSeen('r.grower_copy_id = ?', $copyId, $viewerId, $moderates);
    }

    /**
     * The newest reports by one member that every visitor may read under the
     * member's name (UNDER_AUTHORS_NAME): what the member's Growers page lists.
     * The same for every viewer, so it takes none.
     *
     * @return list<Report>
     */
    public function latestUnderNameOf(int $authorId, int $limit): array
    {
        $rows = $this->db->fetchAll(
            self::SELECT . ' WHERE r.created_by = ? AND ' . self::UNDER_AUTHORS_NAME . self::ORDER . ' LIMIT ?',
            [$authorId, $limit]
        );

        return array_map([Report::class, 'fromRow'], $rows);
    }

    /**
     * How many public grow reports a plant has, and from how many different
     * growers: what the evidence summary counts (D85).
     *
     * @return array{reports: int, growers: int}
     */
    public function publicGrowReportsOfPlant(int $plantId): array
    {
        [$seen, $params] = self::seenBy(null, false);
        $row = $this->db->fetchOne(
            'SELECT COUNT(*) AS reports, COUNT(DISTINCT r.created_by) AS growers
               FROM reports r
               JOIN grower_copies c ON c.id = r.grower_copy_id
              WHERE c.plant_id = ? AND r.kind = ? AND ' . $seen,
            [$plantId, ReportKind::GrowReport->value, ...$params]
        );

        return ['reports' => (int) ($row['reports'] ?? 0), 'growers' => (int) ($row['growers'] ?? 0)];
    }

    /** @param array<string, mixed> $columns */
    public function create(array $columns, int $userId): int
    {
        return $this->db->insert('reports', $columns + ['created_by' => $userId, 'created_at' => Clock::now()]);
    }

    /** @param array<string, mixed> $changes column => new value */
    public function update(int $id, array $changes): void
    {
        $this->db->updateById('reports', $id, $changes + ['updated_at' => Clock::now()]);
    }

    /** Mark a report as struck out. It stays in the table. */
    public function strike(int $id, int $userId, string $reason): void
    {
        $this->db->updateById('reports', $id, [
            'struck_at'     => Clock::now(),
            'struck_by'     => $userId,
            'struck_reason' => $reason,
        ]);
    }

    /**
     * What makes a report (r) one that every visitor may read: public, not a
     * draft, not struck out. The first part of seenBy(); public so that
     * Growers\GrowerRepository counts by this rule and not a copy of it.
     */
    public const SEEN_BY_ALL = '(r.is_public = 1 AND r.is_draft = 0 AND r.struck_at IS NULL)';

    /**
     * What makes a report one that every visitor may read with its author's
     * name on it: SEEN_BY_ALL, its plant (p) not removed, and not about a
     * holding (c) that hides its name, which is shown as by "a member" (D40).
     * A report about a Growout has no holding and always carries the name.
     * The Growers pages count and list by this one rule (D151), so a holding
     * that hides its name is never given away there.
     */
    public const UNDER_AUTHORS_NAME = self::SEEN_BY_ALL . ' AND p.deleted_at IS NULL AND (c.id IS NULL OR c.show_holder = 1)';

    /**
     * The SQL form of ReportReader::canSee(): a public report that is not
     * struck out is for everyone; any other is for its author, and, unless it
     * is a draft, for Moderators and Admins. Keep the two in step;
     * tests/Reports/ReportListingTest.php compares them case by case.
     *
     * @return array{0: string, 1: list<int>} a condition on r, and its values
     */
    private static function seenBy(?int $viewerId, bool $moderates): array
    {
        $public = self::SEEN_BY_ALL;
        if ($viewerId === null) {
            return [$public, []];
        }

        return ["($public OR r.created_by = ?" . ($moderates ? ' OR r.is_draft = 0' : '') . ')', [$viewerId]];
    }

    /**
     * @param string $subject a condition with one placeholder that picks the plant, grower copy or Growout
     * @return list<Report>
     */
    private function latest(string $subject, int $subjectId, ?int $viewerId, bool $moderates, int $limit): array
    {
        [$seen, $params] = self::seenBy($viewerId, $moderates);
        $rows = $this->db->fetchAll(
            self::SELECT . " WHERE $subject AND $seen" . self::ORDER . ' LIMIT ?',
            [$subjectId, ...$params, $limit]
        );

        return array_map([Report::class, 'fromRow'], $rows);
    }

    private function countSeen(string $subject, int $subjectId, ?int $viewerId, bool $moderates): int
    {
        [$seen, $params] = self::seenBy($viewerId, $moderates);

        return (int) $this->db->fetchValue(
            "SELECT COUNT(*) FROM reports r LEFT JOIN grower_copies c ON c.id = r.grower_copy_id WHERE $subject AND $seen",
            [$subjectId, ...$params]
        );
    }

    /** Move every note and grow report of one grower copy to another, drafts and struck-out ones too (Collections\GrowerCopyMerger). */
    public function moveToCopy(int $fromCopyId, int $toCopyId): void
    {
        $this->db->run('UPDATE reports SET grower_copy_id = ? WHERE grower_copy_id = ?', [$toCopyId, $fromCopyId]);
    }

    /**
     * @param list<mixed> $params
     * @return list<Report>
     */
    private function all(string $where, array $params): array
    {
        return array_map([Report::class, 'fromRow'], $this->db->fetchAll(self::SELECT . $where . self::ORDER, $params));
    }
}
