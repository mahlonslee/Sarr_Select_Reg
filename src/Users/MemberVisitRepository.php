<?php

declare(strict_types=1);

namespace SarrSelectReg\Users;

use SarrSelectReg\Core\Database;

/**
 * SQL for the member_visits table (migration 0049): when each member was
 * last on the site. Contains no rules; Users\MemberVisits decides when a
 * visit begins and what is written.
 */
final class MemberVisitRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /**
     * The member's row, or null when they have never been seen.
     *
     * @return array{last_seen_at: string, previous_visit_at: ?string}|null
     */
    public function find(int $userId): ?array
    {
        $row = $this->db->fetchOne('SELECT last_seen_at, previous_visit_at FROM member_visits WHERE user_id = ?', [$userId]);

        return $row === null ? null : [
            'last_seen_at'      => (string) $row['last_seen_at'],
            'previous_visit_at' => $row['previous_visit_at'] !== null ? (string) $row['previous_visit_at'] : null,
        ];
    }

    /**
     * The first time a member is seen. Two pages opened at the same moment
     * may both try; the second does nothing.
     */
    public function create(int $userId, string $now): void
    {
        $this->db->run(
            'INSERT INTO member_visits (user_id, last_seen_at) VALUES (?, ?) ON CONFLICT (user_id) DO NOTHING',
            [$userId, $now]
        );
    }

    /** The member is still on the site: move last_seen_at on. */
    public function touch(int $userId, string $now): void
    {
        $this->db->run('UPDATE member_visits SET last_seen_at = ? WHERE user_id = ?', [$now, $userId]);
    }

    /** A new visit begins: the last one ended at $previousEnd. */
    public function startVisit(int $userId, string $now, string $previousEnd): void
    {
        $this->db->run(
            'UPDATE member_visits SET last_seen_at = ?, previous_visit_at = ? WHERE user_id = ?',
            [$now, $previousEnd, $userId]
        );
    }
}
