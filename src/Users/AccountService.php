<?php

declare(strict_types=1);

namespace SarrSelectReg\Users;

use SarrSelectReg\Audit\ChangeLog;
use SarrSelectReg\Core\RateLimiter;
use SarrSelectReg\Core\ValidationException;

/**
 * Rules for a person's own account: registering, signing in, editing the
 * profile and changing the password. The settings a member chooses on the My
 * account page (time zone, photo watermark, Growers page) are in
 * AccountPreferenceService.
 *
 * Every method either succeeds or throws ValidationException with a message
 * for each problem field. The key 'form' holds a message about the whole form.
 */
final class AccountService
{
    public const MIN_PASSWORD_LENGTH = 10;
    /**
     * The longest password, in bytes (UTF-8). PHP's password_hash() uses bcrypt,
     * which reads only the first 72 bytes and ignores the rest without a word,
     * so a longer password would be accepted and then only partly checked.
     */
    public const MAX_PASSWORD_BYTES = 72;

    /** Limits that slow down password guessing and spam sign-ups. */
    private const SIGN_IN_FAILURES_PER_EMAIL = 5;
    private const SIGN_IN_FAILURES_PER_VISITOR = 20;
    private const SIGN_IN_WINDOW_SECONDS = 900;      // 15 minutes
    private const REGISTRATIONS_PER_VISITOR = 5;
    private const REGISTRATION_WINDOW_SECONDS = 86400; // 1 day

    /**
     * A real hash of a throwaway text that belongs to no account. Checking a
     * password against it makes "unknown email" take as long as "wrong password".
     */
    private const TIMING_DUMMY_HASH = '$2y$12$We1BpOqimo.ASBMLO4uQ9.XrK8GYePRPwa5lznQVTlPWrlL7GHQIm';

    /** The change log's note on an account that registered while new accounts wait for approval (D148). */
    public const WAITING_NOTE = "Waiting for an Admin's approval";

    /**
     * @param bool $newAccountsWait the setting "New accounts wait for an Admin's approval"
     *                              (Settings\Setting::ApproveNewAccounts), as App reads it
     */
    public function __construct(
        private readonly UserRepository $users,
        private readonly ChangeLog $changeLog,
        private readonly RateLimiter $rateLimiter,
        private readonly bool $newAccountsWait = false
    ) {
    }

    /** True when an account registered now will wait for an Admin's approval. */
    public function newAccountsWait(): bool
    {
        return $this->newAccountsWait;
    }

    /**
     * Create a Grower account from the public registration form.
     *
     * While the setting "New accounts wait for an Admin's approval" is on, the
     * account is made waiting (Approval::Waiting): it cannot sign in until an
     * Admin approves it (UserAdminService::approve()). The caller must look at
     * the returned account's approval before signing it in.
     *
     * @param string $visitorKey identifies the visitor for rate limits (their IP address)
     */
    public function register(
        string $displayName,
        string $email,
        string $password,
        string $passwordConfirm,
        string $visitorKey
    ): User {
        if ($this->rateLimiter->tooMany('register', $visitorKey, self::REGISTRATIONS_PER_VISITOR, self::REGISTRATION_WINDOW_SECONDS)) {
            throw new ValidationException(['form' => 'Too many new accounts from this connection today. Please try again tomorrow.']);
        }

        $approval = $this->newAccountsWait ? Approval::Waiting : Approval::Approved;
        $id = $this->insertAccount($displayName, $email, $password, $passwordConfirm, Role::Grower, $approval);
        // The new person is recorded as having created their own account.
        $this->changeLog->record($id, 'create', 'user', $id, 'role', null, Role::Grower->value, $this->newAccountsWait ? self::WAITING_NOTE : null);
        $this->rateLimiter->hit('register', $visitorKey);

        return $this->users->findById($id);
    }

    /**
     * Create an account with any role on someone else's behalf. Used by the
     * command-line tool tools/create-user.php. Such an account is approved
     * from the start, whatever the setting: whoever runs the tool has decided.
     *
     * @param int|null $createdBy the Admin creating it, or null for a command-line tool
     */
    public function createAccount(
        string $displayName,
        string $email,
        string $password,
        string $passwordConfirm,
        Role $role,
        ?int $createdBy
    ): User {
        $id = $this->insertAccount($displayName, $email, $password, $passwordConfirm, $role);
        $this->changeLog->record($createdBy, 'create', 'user', $id, 'role', null, $role->value);

        return $this->users->findById($id);
    }

    /** Validate and save a new account; returns its id. Logging is left to the caller. */
    private function insertAccount(
        string $displayName,
        string $email,
        string $password,
        string $passwordConfirm,
        Role $role,
        Approval $approval = Approval::Approved
    ): int {
        $displayName = trim($displayName);
        $email = mb_strtolower(trim($email));

        $errors = array_merge(
            $this->checkDisplayName($displayName),
            $this->checkEmail($email, null),
            $this->checkNewPassword($password, $passwordConfirm, 'password')
        );
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return $this->users->create($displayName, $email, password_hash($password, PASSWORD_DEFAULT), $role, $approval);
    }

    /**
     * Check an email and password. Returns the user when they match.
     *
     * The same message is given for an unknown email and a wrong password, so
     * the form cannot be used to find out who has an account. That an account
     * is blocked, waiting for approval or declined is said only to someone
     * who typed its password, so those messages tell a stranger nothing either.
     */
    public function signIn(string $email, string $password, string $visitorKey): User
    {
        $email = mb_strtolower(trim($email));

        if (
            $this->rateLimiter->tooMany('sign_in_failed', 'email|' . $email, self::SIGN_IN_FAILURES_PER_EMAIL, self::SIGN_IN_WINDOW_SECONDS)
            || $this->rateLimiter->tooMany('sign_in_failed', 'visitor|' . $visitorKey, self::SIGN_IN_FAILURES_PER_VISITOR, self::SIGN_IN_WINDOW_SECONDS)
        ) {
            throw new ValidationException(['form' => 'Too many unsuccessful attempts. Please wait 15 minutes and try again.']);
        }

        $user = $email === '' ? null : $this->users->findByEmail($email);
        $hash = $user !== null ? $this->users->passwordHash($user->id) : null;

        // Always run password_verify, even for an unknown email, so both cases
        // take the same time and cannot be told apart.
        $matches = password_verify($password, $hash ?? self::TIMING_DUMMY_HASH);

        if ($user === null || !$matches) {
            $this->rateLimiter->hit('sign_in_failed', 'email|' . $email);
            $this->rateLimiter->hit('sign_in_failed', 'visitor|' . $visitorKey);
            throw new ValidationException(['form' => 'That email and password do not match an account.']);
        }

        if ($user->isBlocked) {
            throw new ValidationException(['form' => 'This account has been blocked. Contact the site Admin if you think this is a mistake.']);
        }
        // Not let in by an Admin yet, or declined (D148).
        if ($user->approval === Approval::Waiting) {
            throw new ValidationException(['form' => 'This account is waiting for a site Admin to approve it. Nothing is emailed: please try signing in again later.']);
        }
        if ($user->approval === Approval::Declined) {
            throw new ValidationException(['form' => 'The request for this account was declined. Contact the site Admin if you think this is a mistake.']);
        }

        $this->rateLimiter->clear('sign_in_failed', 'email|' . $email);

        // Upgrade the stored hash if PHP's recommended algorithm has changed.
        if (password_needs_rehash((string) $hash, PASSWORD_DEFAULT)) {
            $this->users->update($user->id, ['password_hash' => password_hash($password, PASSWORD_DEFAULT)]);
        }
        $this->users->recordSignIn($user->id);

        return $user;
    }

    /**
     * Save the grower's profile. Changing the email address needs the current
     * password, so someone at an unattended computer cannot take over the account.
     */
    public function updateProfile(
        User $user,
        string $displayName,
        string $email,
        string $location,
        bool $showLocation,
        string $growingZone,
        string $currentPassword
    ): User {
        $values = [
            'display_name'  => trim($displayName),
            'email'         => mb_strtolower(trim($email)),
            'location'      => self::nullIfEmpty($location),
            'show_location' => $showLocation ? 1 : 0,
            'growing_zone'  => self::nullIfEmpty($growingZone),
        ];

        $errors = array_merge(
            $this->checkDisplayName($values['display_name']),
            $this->checkEmail($values['email'], $user->id),
            self::checkLength($values['location'] ?? '', 100, 'location', 'Location'),
            self::checkLength($values['growing_zone'] ?? '', 40, 'growing_zone', 'Growing zone')
        );

        if ($values['email'] !== $user->email && !$this->passwordMatches($user, $currentPassword)) {
            $errors['current_password'] = 'Enter your current password to change your email address.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $before = [
            'display_name'  => $user->displayName,
            'email'         => $user->email,
            'location'      => $user->location,
            'show_location' => $user->showLocation ? 1 : 0,
            'growing_zone'  => $user->growingZone,
        ];
        $changes = array_filter(
            $values,
            static fn ($value, string $column): bool => (string) $value !== (string) $before[$column],
            ARRAY_FILTER_USE_BOTH
        );

        if ($changes !== []) {
            $this->users->update($user->id, $changes);
            foreach ($changes as $column => $value) {
                $this->changeLog->record($user->id, 'edit', 'user', $user->id, $column, (string) $before[$column], (string) $value);
            }
        }

        return $this->users->findById($user->id);
    }

    /**
     * Change a member's password on My account. Every other browser signed in
     * to the account is signed out (savePassword()); the caller signs this
     * browser in again with the account returned.
     */
    public function changePassword(User $user, string $currentPassword, string $newPassword, string $confirm): User
    {
        $errors = $this->checkNewPassword($newPassword, $confirm, 'new_password');
        if (!$this->passwordMatches($user, $currentPassword)) {
            $errors['current_password'] = 'Your current password is not correct.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return $this->savePassword($user, $newPassword);
    }

    /**
     * Replace a temporary password an Admin issued with one the member chooses
     * (D146). The current password is not asked for again: the member has just
     * signed in with it, and issuing it ended every earlier sign-in.
     *
     * The new password must differ from the temporary one, which someone else
     * has seen. As with changePassword(), every other browser signed in to
     * the account is signed out, and the caller signs this one in again with
     * the account returned.
     */
    public function chooseNewPassword(User $user, string $newPassword, string $confirm): User
    {
        if (!$user->mustChangePassword) {
            throw new ValidationException(['form' => 'Your password is not a temporary one. Change it on the My account page.']);
        }

        $errors = $this->checkNewPassword($newPassword, $confirm, 'new_password');
        if ($errors === [] && $this->passwordMatches($user, $newPassword)) {
            $errors['new_password'] = 'Choose a password that is different from the temporary one.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return $this->savePassword($user, $newPassword);
    }

    /**
     * Save a password the member chose themself; a temporary password is over with it.
     *
     * The account's session epoch moves on, which ends every sign-in made
     * before it (Users\Auth), as an Admin's temporary password does (D146):
     * someone who knew the old password, or a browser left signed in
     * elsewhere, is signed out. Returns the account as saved, with the new
     * epoch, for the caller to sign the member's own browser in again.
     */
    private function savePassword(User $user, string $password): User
    {
        $this->users->update($user->id, [
            'password_hash'        => password_hash($password, PASSWORD_DEFAULT),
            'must_change_password' => 0,
            'session_epoch'        => $user->sessionEpoch + 1,
        ]);
        // The password itself is never logged, only that it changed.
        $this->changeLog->record($user->id, 'edit', 'user', $user->id, 'password');

        return $this->users->findById($user->id);
    }

    private function passwordMatches(User $user, string $password): bool
    {
        return password_verify($password, (string) $this->users->passwordHash($user->id));
    }

    /** @return array<string, string> */
    private function checkDisplayName(string $name): array
    {
        $length = mb_strlen($name);
        if ($length < 2 || $length > 60) {
            return ['display_name' => 'Enter a name between 2 and 60 characters.'];
        }

        return [];
    }

    /**
     * @param int|null $ownId the user's own id when editing, so their current address is allowed
     * @return array<string, string>
     */
    private function checkEmail(string $email, ?int $ownId): array
    {
        if (mb_strlen($email) > 190 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return ['email' => 'Enter a valid email address.'];
        }

        $existing = $this->users->findByEmail($email);
        if ($existing !== null && $existing->id !== $ownId) {
            return ['email' => 'That email address is already registered.'];
        }

        return [];
    }

    /** @return array<string, string> */
    private function checkNewPassword(string $password, string $confirm, string $field): array
    {
        if (mb_strlen($password) < self::MIN_PASSWORD_LENGTH) {
            return [$field => 'Use a password of at least ' . self::MIN_PASSWORD_LENGTH . ' characters.'];
        }
        if (strlen($password) > self::MAX_PASSWORD_BYTES) {
            return [$field => 'Use a password of at most ' . self::MAX_PASSWORD_BYTES
                . ' characters (fewer when it has accented letters, emoji or other signs beyond A to Z).'];
        }
        if ($password !== $confirm) {
            return [$field . '_confirm' => 'The two passwords do not match.'];
        }

        return [];
    }

    /** @return array<string, string> */
    private static function checkLength(string $value, int $max, string $field, string $label): array
    {
        return mb_strlen($value) > $max ? [$field => "$label can be at most $max characters."] : [];
    }

    private static function nullIfEmpty(string $value): ?string
    {
        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
