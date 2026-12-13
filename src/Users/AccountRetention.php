<?php

declare(strict_types=1);

namespace SarrSelectReg\Users;

use DateTimeImmutable;
use DateTimeZone;
use SarrSelectReg\Audit\ChangeLog;
use SarrSelectReg\Core\Database;

/**
 * How long the site keeps an account it never let in (D186; Dan's answer to
 * REMAINING_WORK_ESTIMATES.md item 5b, 2026-12-12):
 *
 * - a **declined** account is kept for DECLINED_KEPT after the decline, so
 *   the same address cannot simply register again the next day;
 * - a **waiting** account no Admin has decided on is kept for WAITING_KEPT
 *   after it registered.
 *
 * Then its personal details are deleted (UserRepository::erase()): the name
 * becomes CLEARED_NAME, the email address and password go, and the address
 * may register again. The row stays, as declined, because the change log
 * points at it; nothing else points at it, since such an account never
 * signed in. Each clearing is one change-log entry with no one as its actor.
 *
 * clearExpired() runs each time an Admin opens Admin > Users
 * (UserAdminController::index()), before the lists are read, so the lists
 * never show an account whose time is up. No scheduled job is needed: an
 * account waits a little longer only if no Admin looks at the page, and
 * then nobody else sees it either.
 *
 * Both times are constants: change them here; the privacy page
 * (templates/pages/privacy.php) and Admin > Users quote these constants.
 */
final class AccountRetention
{
    /** How long a declined account is kept after the decline (a PHP date modifier). */
    public const DECLINED_KEPT = '6 months';

    /** How long an account that waits, undecided, is kept after it registered. */
    public const WAITING_KEPT = '60 days';

    /** The name a cleared account is given; Admins see it in the change log. */
    public const CLEARED_NAME = 'Removed account request';

    /** The change log's action for a clearing. */
    public const CLEAR_ACTION = 'clear';

    public function __construct(
        private readonly Database $db,
        private readonly UserRepository $users,
        private readonly ChangeLog $changeLog
    ) {
    }

    /**
     * Clear every declined or waiting account whose time is up.
     *
     * @return int how many were cleared
     */
    public function clearExpired(): int
    {
        $ids = $this->users->idsPastRetention(self::ago(self::DECLINED_KEPT), self::ago(self::WAITING_KEPT));

        foreach ($ids as $id) {
            $this->db->transaction(function () use ($id): void {
                $user = $this->users->findById($id);
                $note = $user?->approval === Approval::Waiting
                    ? 'Waited ' . self::WAITING_KEPT . ' with no decision; its details were deleted'
                    : 'Declined ' . self::DECLINED_KEPT . ' ago; its details were deleted';

                $this->users->erase($id, self::CLEARED_NAME);
                $this->users->update($id, ['approval' => Approval::Declined->value]);
                $this->changeLog->forgetAccountDetails($id);
                $this->changeLog->record(null, self::CLEAR_ACTION, 'user', $id, null, null, null, $note);
            });
        }

        return count($ids);
    }

    /**
     * When a declined or waiting account will be cleared (UTC), for the
     * Admin's lists; null for any other account.
     */
    public static function clearsOn(User $user): ?string
    {
        return match (true) {
            $user->isErased()                     => null,
            $user->approval === Approval::Waiting => self::after($user->createdAt, self::WAITING_KEPT),
            $user->approval === Approval::Declined && $user->approvalChangedAt !== null
                                                  => self::after($user->approvalChangedAt, self::DECLINED_KEPT),
            default                               => null,
        };
    }

    /** The UTC time $period before now, in the database's format. */
    private static function ago(string $period): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('-' . $period)->format('Y-m-d H:i:s');
    }

    /** The UTC time $period after $time, in the database's format. */
    private static function after(string $time, string $period): string
    {
        return (new DateTimeImmutable($time, new DateTimeZone('UTC')))->modify('+' . $period)->format('Y-m-d H:i:s');
    }
}
