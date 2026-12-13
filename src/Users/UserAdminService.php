<?php

declare(strict_types=1);

namespace SarrSelectReg\Users;

use SarrSelectReg\Audit\ChangeLog;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Stages\RequestCloser;

/**
 * What an Admin can do to other people's accounts: change their role, block
 * and unblock them, issue a temporary password for a member who has
 * forgotten theirs, approve or decline a new account that waits (D148), and
 * close an account at its member's request (D186). Every action is recorded
 * in the change log.
 *
 * Rules:
 * - Only Admins may use these actions.
 * - An Admin cannot change their own role or block themselves, so the site
 *   can never be left without an Admin by accident. Nor can they issue a
 *   temporary password for their own account.
 * - An Admin cannot be blocked; make them a Moderator or Grower first.
 * - Blocking needs a reason, which is kept in the change log.
 * - An account that waits for approval or was declined cannot be given a
 *   role or blocked; it is approved first (D148).
 * - Blocking closes the member's open requests for a higher stage, in the
 *   same transaction; anyone else may ask again (DECISIONS D109).
 * - Someone who stops being a reviewer (a Moderator or Admin made a Grower,
 *   or a Moderator blocked) loses what only a reviewer may have open: their
 *   suggestions about an ICPS designation are closed, and a first approval
 *   they gave on a request still waiting for its second lapses (D123). A
 *   Moderator made an Admin, or an Admin made a Moderator, keeps both.
 * - Closing an account (D186) deletes its personal details and blocks it for
 *   good, with what blocking closes; it cannot be undone, and a closed
 *   account cannot be unblocked or given a role. Not for an Admin (make them
 *   a Moderator or Grower first) nor for an account never let in, which is
 *   declined instead and cleared in time (AccountRetention).
 */
final class UserAdminService
{
    /** The note the site puts on a request it closes because its requester was blocked. */
    public const REQUEST_CLOSED_NOTE = "The requester's account was blocked";

    /** The note the site puts on a suggested correction it closes because its suggester was blocked (D162 (8)). */
    public const CORRECTION_CLOSED_NOTE = "The suggester's account was blocked";

    /** The note on an ICPS suggestion closed because whoever made it is no longer a Moderator. */
    public const SUGGESTION_CLOSED_NOTE = 'The member who suggested this is no longer a Moderator';

    /** The change log's notes for a first approval that lapsed (D123). */
    public const APPROVAL_LAPSED_ROLE_NOTE = 'The first approver is no longer a Moderator';
    public const APPROVAL_LAPSED_BLOCK_NOTE = "The first approver's account was blocked";

    /** The note on what blocking closes when the account was closed instead (D186). */
    public const CLOSED_NOTE = "The member's account was closed";

    /** The name a closed account is shown under on its records (D186). */
    public const CLOSED_NAME = 'Former member';

    /** The reason kept for a closed account, shown on Admin > Users. */
    public const CLOSED_REASON = "Account closed at the member's request";

    /** The change log's action for a temporary password issued by an Admin (D146). */
    public const TEMPORARY_PASSWORD_ACTION = 'temporary_password';

    public function __construct(
        private readonly Database $db,
        private readonly UserRepository $users,
        private readonly RequestCloser $requestCloser,
        private readonly ChangeLog $changeLog
    ) {
    }

    public function changeRole(User $actor, int $targetId, Role $newRole): User
    {
        $target = $this->target($actor, $targetId);
        $this->requireApproved($target);
        $this->requireNotErased($target);

        if ($target->role !== $newRole) {
            $this->db->transaction(function () use ($actor, $target, $newRole): void {
                $this->users->update($target->id, ['role' => $newRole->value]);
                $this->changeLog->record($actor->id, 'role', 'user', $target->id, 'role', $target->role->value, $newRole->value);

                // No longer a reviewer (D123).
                if ($target->role->atLeast(Role::Moderator) && !$newRole->atLeast(Role::Moderator)) {
                    $this->requestCloser->suggestionsOf($target->id, $actor->id, self::SUGGESTION_CLOSED_NOTE);
                    $this->requestCloser->firstApprovalsOf($target->id, $actor->id, self::APPROVAL_LAPSED_ROLE_NOTE);
                }
            });
        }

        return $this->users->findById($target->id);
    }

    public function block(User $actor, int $targetId, string $reason): User
    {
        $target = $this->target($actor, $targetId);
        $this->requireApproved($target);
        $this->requireNotErased($target);
        $reason = trim($reason);

        if ($target->isAdmin()) {
            throw new ValidationException(['form' => 'An Admin cannot be blocked. Change their role first.']);
        }
        if ($reason === '' || mb_strlen($reason) > 500) {
            throw new ValidationException(['reason' => 'Give a reason for blocking (up to 500 characters).']);
        }

        $this->db->transaction(function () use ($actor, $target, $reason): void {
            $this->users->update($target->id, ['is_blocked' => 1, 'blocked_reason' => $reason]);
            $this->changeLog->record($actor->id, 'block', 'user', $target->id, 'is_blocked', '0', '1', $reason);
            $this->requestCloser->forRequester($target->id, $actor->id, self::REQUEST_CLOSED_NOTE);
            $this->requestCloser->correctionsBy($target->id, $actor->id, self::CORRECTION_CLOSED_NOTE);
            $this->requestCloser->firstApprovalsOf($target->id, $actor->id, self::APPROVAL_LAPSED_BLOCK_NOTE);
        });

        return $this->users->findById($target->id);
    }

    public function unblock(User $actor, int $targetId): User
    {
        $target = $this->target($actor, $targetId);
        $this->requireNotErased($target);

        $this->users->update($target->id, ['is_blocked' => 0, 'blocked_reason' => null]);
        $this->changeLog->record($actor->id, 'unblock', 'user', $target->id, 'is_blocked', '1', '0');

        return $this->users->findById($target->id);
    }

    /**
     * Let in a new account that waits for approval, or one that was declined
     * before (D148). From this moment it can sign in. Nothing is emailed: the
     * new member finds out by trying to sign in.
     */
    public function approve(User $actor, int $targetId): User
    {
        $target = $this->target($actor, $targetId, 'Your own account is approved already.');
        $this->requireNotErased($target);

        if ($target->isApproved()) {
            throw new ValidationException(['form' => $target->displayName . "'s account is approved already."]);
        }

        return $this->setApproval($actor, $target, Approval::Approved, 'approve');
    }

    /**
     * Turn down a new account that waits for approval (D148). The account is
     * kept, as declined: it cannot sign in, and its email address cannot
     * register again. approve() still lets it in later.
     *
     * Only for a waiting account. A member who has been let in and should be
     * kept out is blocked (block()), which asks for a reason.
     */
    public function decline(User $actor, int $targetId): User
    {
        $target = $this->target($actor, $targetId, 'You cannot decline your own account.');

        if ($target->approval !== Approval::Waiting) {
            throw new ValidationException(['form' => $target->displayName . "'s account is not waiting for approval."]);
        }

        return $this->setApproval($actor, $target, Approval::Declined, 'decline');
    }

    /** Save where an account stands with the Admins, with one change-log entry. */
    private function setApproval(User $actor, User $target, Approval $approval, string $action): User
    {
        $this->db->transaction(function () use ($actor, $target, $approval, $action): void {
            $this->users->setApproval($target->id, $approval);
            $this->changeLog->record($actor->id, $action, 'user', $target->id, 'approval', $target->approval->value, $approval->value);
        });

        return $this->users->findById($target->id);
    }

    /**
     * Close an account at its member's request (D186). The member asks an
     * Admin, who does it here; it cannot be undone. In one transaction:
     * - the account's personal details are deleted (UserRepository::erase()):
     *   its name becomes CLOSED_NAME on every record it added, its email
     *   address and password go, and every sign-in it has ends;
     * - the change log's copies of its earlier names, addresses, location
     *   and zone are emptied (ChangeLog::forgetAccountDetails());
     * - it is blocked, with CLOSED_REASON, and what blocking closes is closed
     *   with CLOSED_NOTE: its open requests and corrections, and a first
     *   approval it gave (D109, D123, D162 (8)).
     *
     * What the member added stays, as every record does (other growers'
     * records depend on it): crosses, plants, holdings, reports and photos.
     * A name drawn onto a photo stays in the picture; the photo can be taken
     * down if the member asks.
     */
    public function close(User $actor, int $targetId): User
    {
        $target = $this->target($actor, $targetId, 'You cannot close your own account here. Ask another Admin.');
        $this->requireNotErased($target);

        if ($target->isAdmin()) {
            throw new ValidationException(['form' => 'An Admin account cannot be closed. Change their role first.']);
        }
        if (!$target->isApproved()) {
            throw new ValidationException(['form' => 'This account was never let in. Decline it instead: its details are deleted after ' . AccountRetention::DECLINED_KEPT . '.']);
        }

        $this->db->transaction(function () use ($actor, $target): void {
            $this->users->erase($target->id, self::CLOSED_NAME);
            $this->users->update($target->id, ['is_blocked' => 1, 'blocked_reason' => self::CLOSED_REASON]);
            $this->changeLog->forgetAccountDetails($target->id);
            $this->changeLog->record($actor->id, 'close', 'user', $target->id);
            $this->requestCloser->forRequester($target->id, $actor->id, self::CLOSED_NOTE);
            $this->requestCloser->correctionsBy($target->id, $actor->id, self::CLOSED_NOTE);
            $this->requestCloser->firstApprovalsOf($target->id, $actor->id, self::CLOSED_NOTE);
        });

        return $this->users->findById($target->id);
    }

    /**
     * Give a member who has forgotten their password a temporary one (D146).
     *
     * The site makes the password; nobody types it. It is returned once, for
     * the Admin to pass on, and is kept nowhere readable: the database holds
     * only its hash, and the change log only that one was issued, by whom and
     * for whom. From this moment:
     * - the member's old password no longer works;
     * - every browser the member was signed in on is signed out (the
     *   account's session epoch goes up; see Auth);
     * - the member must choose a new password at the next sign-in before
     *   doing anything else (AccountService::chooseNewPassword()).
     *
     * Not for the Admin's own account (they change theirs on My account), and
     * not for a blocked account, which could not sign in with it: unblock it
     * first. Nor for an account that waits for approval or was declined: it
     * could not sign in either, so approve it first (D148). Another Admin's
     * account is allowed. A temporary password has no time limit; issuing
     * another replaces it.
     *
     * @return string the temporary password, to be shown once and not kept
     */
    public function issueTemporaryPassword(User $actor, int $targetId): string
    {
        $target = $this->target($actor, $targetId, 'You cannot issue a temporary password for your own account. Change your password on the My account page.');

        $this->requireNotErased($target);
        if ($target->isBlocked) {
            throw new ValidationException(['form' => 'A blocked account cannot sign in. Unblock it first, then issue the temporary password.']);
        }
        if (!$target->isApproved()) {
            throw new ValidationException(['form' => 'This account has not been approved, so it cannot sign in. Approve it first, then issue the temporary password.']);
        }

        $password = TemporaryPassword::generate();

        $this->db->transaction(function () use ($actor, $target, $password): void {
            $this->users->update($target->id, [
                'password_hash'        => password_hash($password, PASSWORD_DEFAULT),
                'must_change_password' => 1,
                'session_epoch'        => $target->sessionEpoch + 1,
            ]);
            // Who and for whom; never the password.
            $this->changeLog->record($actor->id, self::TEMPORARY_PASSWORD_ACTION, 'user', $target->id, 'password');
        });

        return $password;
    }

    /**
     * Refuse to change the role of, or block, an account that waits for
     * approval or was declined. It cannot sign in, so neither is needed, and
     * an account given a higher role while it waits would be let in as a
     * Moderator or Admin by a later approve(). Approve it first.
     */
    private function requireApproved(User $target): void
    {
        if (!$target->isApproved()) {
            throw new ValidationException(['form' => $target->displayName . "'s account has not been approved. Approve it first, or decline it."]);
        }
    }

    /** Refuse any change to an account whose details were deleted (D186): it is closed for good. */
    private function requireNotErased(User $target): void
    {
        if ($target->isErased()) {
            throw new ValidationException(['form' => 'This account was closed and its details deleted. It cannot be changed or opened again.']);
        }
    }

    /**
     * Load the account being changed, after checking the actor may change it.
     *
     * @param string $ownAccountMessage what to say when it is the actor's own account
     */
    private function target(
        User $actor,
        int $targetId,
        string $ownAccountMessage = 'You cannot change your own role or block yourself.'
    ): User {
        if (!$actor->isAdmin()) {
            throw HttpException::forbidden('Only Admins can manage user accounts.');
        }

        $target = $this->users->findById($targetId);
        if ($target === null) {
            throw HttpException::notFound('That user does not exist.');
        }
        if ($target->id === $actor->id) {
            throw new ValidationException(['form' => $ownAccountMessage]);
        }

        return $target;
    }
}
