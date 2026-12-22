<?php

declare(strict_types=1);

namespace SarrSelectReg\Users;

/**
 * One user account, as read from the users table.
 *
 * This object is read-only. Changes go through AccountService or
 * UserAdminService, which save them and record them in the change log.
 */
final class User
{
    public function __construct(
        public readonly int $id,
        public readonly string $displayName,
        public readonly string $email,
        public readonly Role $role,
        public readonly ?string $location,
        public readonly bool $showLocation,
        public readonly ?string $growingZone,
        public readonly bool $isBlocked,
        public readonly ?string $blockedReason,
        public readonly string $createdAt,
        public readonly ?string $lastSignInAt,
        /** The time zone the site shows times in for this person, or null for the site default (D13). */
        public readonly ?string $timeZone = null,
        /** True when the "watermark" box on the photo upload forms starts ticked for this person (D46). */
        public readonly bool $watermarkPhotos = false,
        /** True while the password is a temporary one an Admin issued: the member must choose a new one first (D146). */
        public readonly bool $mustChangePassword = false,
        /** Goes up when the password changes, a temporary one is issued or the account is closed; a sign-in made under an older number has ended (see Auth). */
        public readonly int $sessionEpoch = 0,
        /** Whether an Admin has let the account in; only an approved account can sign in (D147, D148). */
        public readonly Approval $approval = Approval::Approved,
        /** False when the member has switched off "List me on the Growers page" (D149 choice 5); the page has further rules (Growers\GrowerRepository). */
        public readonly bool $listOnGrowers = true,
        /** When the site deleted the account's personal details (D186), or null; see isErased(). */
        public readonly ?string $erasedAt = null,
        /** When an Admin last approved or declined the account, or null; a declined account's time runs from it (D186). */
        public readonly ?string $approvalChangedAt = null
    ) {
    }

    /** @param array<string, mixed> $row a row from the users table */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['id'],
            (string) $row['display_name'],
            (string) $row['email'],
            Role::from((string) $row['role']),
            $row['location'] !== null ? (string) $row['location'] : null,
            (bool) $row['show_location'],
            $row['growing_zone'] !== null ? (string) $row['growing_zone'] : null,
            (bool) $row['is_blocked'],
            $row['blocked_reason'] !== null ? (string) $row['blocked_reason'] : null,
            (string) $row['created_at'],
            $row['last_sign_in_at'] !== null ? (string) $row['last_sign_in_at'] : null,
            isset($row['time_zone']) ? (string) $row['time_zone'] : null,
            (bool) ($row['watermark_photos'] ?? false),
            (bool) ($row['must_change_password'] ?? false),
            (int) ($row['session_epoch'] ?? 0),
            Approval::from((string) ($row['approval'] ?? Approval::Approved->value)),
            (bool) ($row['list_on_growers'] ?? true),
            isset($row['erased_at']) ? (string) $row['erased_at'] : null,
            isset($row['approval_changed_at']) ? (string) $row['approval_changed_at'] : null
        );
    }

    public function isAdmin(): bool
    {
        return $this->role === Role::Admin;
    }

    public function isApproved(): bool
    {
        return $this->approval === Approval::Approved;
    }

    /**
     * True when the site has deleted the account's personal details (D186):
     * a declined or waiting account cleared after its time (AccountRetention),
     * or an account closed at its member's request (UserAdminService::close()).
     * Such an account can never sign in again.
     */
    public function isErased(): bool
    {
        return $this->erasedAt !== null;
    }

    /**
     * True when the account can be used at all: approved and not blocked.
     * Auth treats any other account as signed out.
     */
    public function canSignIn(): bool
    {
        return !$this->isBlocked && $this->isApproved();
    }

    /** Moderators and Admins may maintain shared records and review requests. */
    public function canModerate(): bool
    {
        return $this->role->atLeast(Role::Moderator);
    }

    /** The location others may see, or null when the grower keeps it private. */
    public function publicLocation(): ?string
    {
        return $this->showLocation && $this->location !== null && $this->location !== '' ? $this->location : null;
    }
}
