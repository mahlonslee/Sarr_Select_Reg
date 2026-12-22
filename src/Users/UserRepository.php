<?php

declare(strict_types=1);

namespace SarrSelectReg\Users;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\NaturalOrder;

/**
 * SQL for the users table. Returns User objects; contains no rules.
 */
final class UserRepository
{
    /**
     * The order of the Admin's lists: Admins first, then Moderators, then
     * Growers; within each by name, "User 2" before "User 10" and capitals
     * ignored (D185), as on the Growers list; the account's number breaks a tie.
     */
    private const LIST_ORDER = " ORDER BY CASE role WHEN 'admin' THEN 1 WHEN 'moderator' THEN 2 ELSE 3 END,"
        . ' display_name COLLATE ' . NaturalOrder::NAME . ', id';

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
     * All users, in the order of the Admin's lists (LIST_ORDER).
     *
     * @return list<User>
     */
    public function all(): array
    {
        return array_map([User::class, 'fromRow'], $this->db->fetchAll('SELECT * FROM users' . self::LIST_ORDER));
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
     * @param string $search part of a display name or email address; '' for every account
     * @return list<User>
     */
    public function approved(string $search, int $limit, int $offset): array
    {
        [$matching, $params] = self::matching($search);
        $rows = $this->db->fetchAll(
            'SELECT * FROM users WHERE approval = ?' . $matching . self::LIST_ORDER . ' LIMIT ? OFFSET ?',
            [Approval::Approved->value, ...$params, $limit, $offset]
        );

        return array_map([User::class, 'fromRow'], $rows);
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
     * the one that registered first at the top. An account whose details
     * have been cleared (D186) is left out: there is nothing left to decide.
     *
     * @return list<User>
     */
    public function withApproval(Approval $approval): array
    {
        $rows = $this->db->fetchAll(
            'SELECT * FROM users WHERE approval = ? AND erased_at IS NULL ORDER BY created_at, id',
            [$approval->value]
        );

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

    /**
     * Save where an account stands with the Admins, and when that was decided
     * (approval_changed_at, from which a declined account's time runs, D186).
     */
    public function setApproval(int $id, Approval $approval): void
    {
        $this->update($id, ['approval' => $approval->value, 'approval_changed_at' => Clock::now()]);
    }

    /**
     * The ids of the accounts never let in whose time is up (D186): declined
     * before $declinedBefore, or still waiting after registering before
     * $waitingBefore. Accounts already cleared are left out.
     *
     * @param string $declinedBefore a UTC time in the database's format
     * @param string $waitingBefore  the same
     * @return list<int>
     */
    public function idsPastRetention(string $declinedBefore, string $waitingBefore): array
    {
        return array_map('intval', $this->db->fetchColumn(
            'SELECT id FROM users
              WHERE erased_at IS NULL
                AND ((approval = ? AND approval_changed_at < ?) OR (approval = ? AND created_at < ?))
              ORDER BY id',
            [Approval::Declined->value, $declinedBefore, Approval::Waiting->value, $waitingBefore]
        ));
    }

    /**
     * Delete an account's personal details, keeping its row (D186): the
     * change log and the member's records point at it by its number.
     *
     * The name becomes $name; the email address becomes one that cannot
     * receive mail (".invalid" is reserved for that, RFC 2606), so the real
     * address may register again; the password becomes the hash of random
     * bytes nobody knows; where they grow, their zone and time zone are
     * emptied; the account is taken off the Growers list; and every
     * sign-in it has ends (session_epoch). The time is kept in erased_at.
     * When the member last visited, and a spreadsheet they were importing, are deleted too.
     *
     * The caller decides what else changes (approval, blocked) and logs it.
     */
    public function erase(int $id, string $name): void
    {
        $this->db->run(
            'UPDATE users
                SET display_name = ?, email = ?, password_hash = ?,
                    location = NULL, show_location = 0, growing_zone = NULL, time_zone = NULL,
                    list_on_growers = 0, must_change_password = 0, session_epoch = session_epoch + 1,
                    erased_at = ?, updated_at = ?
              WHERE id = ?',
            [
                $name,
                'erased-' . $id . '@erased.invalid',
                password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),
                Clock::now(),
                Clock::now(),
                $id,
            ]
        );
        $this->db->run('DELETE FROM member_visits WHERE user_id = ?', [$id]);
        $this->db->run('DELETE FROM sheet_drafts WHERE user_id = ?', [$id]);
    }

    public function recordSignIn(int $id): void
    {
        $this->db->updateById('users', $id, ['last_sign_in_at' => Clock::now()]);
    }
}
