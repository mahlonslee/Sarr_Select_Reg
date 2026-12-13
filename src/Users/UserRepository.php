<?php

declare(strict_types=1);

namespace SarrSelectReg\Users;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Core\Database;

/**
 * SQL for the users table. Returns User objects; contains no rules.
 */
final class UserRepository
{
    /** Where each role comes in the Admin's lists (inListOrder()); Growers after these. */
    private const ROLE_ORDER = ['admin' => 1, 'moderator' => 2];
    private const OTHER_ROLES = 3;

    public function __construct(private readonly Database $db)
    {
    }

    public function findById(int $id): ?User
    {
        $row = $this->db->fetchOne('SELECT * FROM users WHERE id = ?', [$id]);

        return $row === null ? null : User::fromRow($row);
    }

    /** Email addresses are compared lower-case (they are stored lower-case). */
    public function findByEmail(string $email): ?User
    {
        $row = $this->db->fetchOne('SELECT * FROM users WHERE email = ?', [mb_strtolower(trim($email))]);

        return $row === null ? null : User::fromRow($row);
    }

    /** The stored password hash, kept out of the User object on purpose. */
    public function passwordHash(int $id): ?string
    {
        $hash = $this->db->fetchValue('SELECT password_hash FROM users WHERE id = ?', [$id]);

        return $hash === null ? null : (string) $hash;
    }

    /**
     * All users, in the order of the Admin's lists (inListOrder()).
     *
     * @return list<User>
     */
    public function all(): array
    {
        return array_map([User::class, 'fromRow'], self::inListOrder($this->db->fetchAll('SELECT * FROM users')));
    }

    /**
     * How many accounts have been let in (approved), and match the search when
     * there is one: part of a display name or of an email address.
     */
    public function countApproved(string $search): int
    {
        [$matching, $params] = self::matching($search);

        return (int) $this->db->fetchValue(
            'SELECT COUNT(*) FROM users WHERE approval = ?' . $matching,
            array_merge([Approval::Approved->value], $params)
        );
    }

    /**
     * One page of the accounts that have been let in, in the order of all().
     *
     * The order is worked out in PHP, since SQLite cannot sort numbers inside
     * names: the matching accounts' names are read (three short columns, cheap
     * for thousands of accounts), sorted, and only the page's rows read whole.
     *
     * @param string $search part of a display name or email address; '' for every account
     * @return list<User>
     */
    public function approved(string $search, int $limit, int $offset): array
    {
        [$matching, $params] = self::matching($search);
        $keys = $this->db->fetchAll(
            "SELECT id, role, display_name FROM users WHERE approval = ?{$matching}",
            array_merge([Approval::Approved->value], $params)
        );
        $ids = array_map('intval', array_column(array_slice(self::inListOrder($keys), $offset, $limit), 'id'));
        if ($ids === []) {
            return [];
        }

        $rows = $this->db->fetchAll(
            'SELECT * FROM users WHERE id IN (' . implode(', ', array_fill(0, count($ids), '?')) . ')',
            $ids
        );
        $byId = array_column($rows, null, 'id');

        return array_map(static fn (int $id): User => User::fromRow($byId[$id]), $ids);
    }

    /**
     * Rows in the order of the Admin's lists: Admins first, then Moderators,
     * then Growers; within each by name in natural order, case ignored, so
     * "User 2" comes before "User 10" (D185); the account's number breaks a tie.
     *
     * @param list<array{id: int|string, role: string, display_name: string}> $rows
     * @return list<array{id: int|string, role: string, display_name: string}>
     */
    private static function inListOrder(array $rows): array
    {
        usort($rows, static fn (array $one, array $other): int =>
            (self::ROLE_ORDER[$one['role']] ?? self::OTHER_ROLES) <=> (self::ROLE_ORDER[$other['role']] ?? self::OTHER_ROLES)
            ?: strnatcasecmp($one['display_name'], $other['display_name'])
            ?: (int) $one['id'] <=> (int) $other['id']);

        return $rows;
    }

    /**
     * The condition for a search by name or email, to add to a WHERE, and its
     * values. The signs LIKE gives a meaning to (% and _) are searched for as
     * themselves.
     *
     * @return array{0: string, 1: list<string>}
     */
    private static function matching(string $search): array
    {
        $search = trim($search);
        if ($search === '') {
            return ['', []];
        }
        $like = '%' . addcslashes($search, '\\%_') . '%';

        return [" AND (display_name LIKE ? ESCAPE '\\' OR email LIKE ? ESCAPE '\\')", [$like, $like]];
    }

    /**
     * The accounts that stand one way with the Admins (waiting, declined),
     * the one that registered first at the top.
     *
     * @return list<User>
     */
    public function withApproval(Approval $approval): array
    {
        $rows = $this->db->fetchAll('SELECT * FROM users WHERE approval = ? ORDER BY created_at, id', [$approval->value]);

        return array_map([User::class, 'fromRow'], $rows);
    }

    /** How many accounts wait for an Admin to approve or decline them. */
    public function countWaiting(): int
    {
        return (int) $this->db->fetchValue('SELECT COUNT(*) FROM users WHERE approval = ?', [Approval::Waiting->value]);
    }

    public function create(
        string $displayName,
        string $email,
        string $passwordHash,
        Role $role,
        Approval $approval = Approval::Approved
    ): int {
        return $this->db->insert('users', [
            'display_name'  => $displayName,
            'email'         => mb_strtolower(trim($email)),
            'password_hash' => $passwordHash,
            'role'          => $role->value,
            'approval'      => $approval->value,
            'created_at'    => Clock::now(),
        ]);
    }

    /**
     * Save changed columns for one user and stamp updated_at.
     *
     * @param array<string, mixed> $changes column => new value
     */
    public function update(int $id, array $changes): void
    {
        $changes['updated_at'] = Clock::now();
        $this->db->updateById('users', $id, $changes);
    }

    public function recordSignIn(int $id): void
    {
        $this->db->updateById('users', $id, ['last_sign_in_at' => Clock::now()]);
    }
}
