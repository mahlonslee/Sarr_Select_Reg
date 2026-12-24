<?php

declare(strict_types=1);

namespace SarrSelectReg\Users;

use SarrSelectReg\Audit\ChangeLog;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\RateLimiter;
use SarrSelectReg\Core\Text;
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
    // bcrypt only uses the first 72 bytes. Apply this to newly chosen passwords
    // so existing members can still sign in and change a longer password.
    // Members read "about 70 characters": an accented letter takes two bytes or more.
    private const MAX_PASSWORD_BYTES = 72;
    public const PASSWORD_HELP = 'At least ' . self::MIN_PASSWORD_LENGTH
        . ' characters. Very long passwords, over about 70 characters, are refused.';

    /** Limits that slow down password guessing and spam sign-ups. */
    private const SIGN_IN_FAILURES_PER_EMAIL = 5;
    private const SIGN_IN_FAILURES_PER_VISITOR = 20;
    private const SIGN_IN_WINDOW_SECONDS = 900;      // 15 minutes
    private const TOO_MANY_FAILURES = 'Too many unsuccessful attempts. Please wait 15 minutes and try again.';
    private const REGISTRATIONS_PER_VISITOR = 5;
    private const REGISTRATION_TRIES_PER_VISITOR = 20;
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
        private readonly Database $db,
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
     * The form says when an email address already has an account (D202 (5)), so
     * every try is counted, whatever is wrong with it. Otherwise it could be
     * asked about one address after another (D210).
     *
     * @param string $visitorKey identifies the visitor for rate limits (Request::visitorKey())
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
        if ($this->rateLimiter->tooMany('register_try', $visitorKey, self::REGISTRATION_TRIES_PER_VISITOR, self::REGISTRATION_WINDOW_SECONDS)) {
            throw new ValidationException(['form' => 'Too many tries from this connection today. Please try again tomorrow.']);
        }
        $this->rateLimiter->hit('register_try', $visitorKey);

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
        $displayName = Text::oneLine($displayName);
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
     *
     * @param string $visitorKey identifies the visitor for rate limits (Request::visitorKey())
     */
    public function signIn(string $email, string $password, string $visitorKey): User
    {
        $email = mb_strtolower(trim($email));

        if (
            $this->rateLimiter->tooMany('sign_in_failed', 'email|' . $email, self::SIGN_IN_FAILURES_PER_EMAIL, self::SIGN_IN_WINDOW_SECONDS)
            || $this->rateLimiter->tooMany('sign_in_failed', 'visitor|' . $visitorKey, self::SIGN_IN_FAILURES_PER_VISITOR, self::SIGN_IN_WINDOW_SECONDS)
        ) {
            throw new ValidationException(['form' => self::TOO_MANY_FAILURES]);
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
            'display_name'  => Text::oneLine($displayName),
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

        if ($values['email'] !== $user->email) {
            $errors += $this->checkCurrentPassword($user, $currentPassword, 'Enter your current password to change your email address.');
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

    public function changePassword(User $user, string $currentPassword, string $newPassword, string $confirm): User
    {
        $errors = $this->checkNewPassword($newPassword, $confirm, 'new_password')
            + $this->checkCurrentPassword($user, $currentPassword, 'Your current password is not correct.');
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
     * has seen.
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

    /** D203: only the browser making this change receives the new session epoch. */
    private function savePassword(User $user, string $password): User
    {
        $hash = password_hash($password, PASSWORD_DEFAULT);

        return $this->db->transaction(function () use ($user, $hash): User {
            // A reset or another change may have completed while we hashed.
            $current = $this->users->findById($user->id);
            if ($current === null || !$current->canSignIn() || $current->sessionEpoch !== $user->sessionEpoch) {
                throw new ValidationException(['new_password' => 'Your account changed. Please sign in again.']);
            }

            $this->users->update($user->id, [
                'password_hash'        => $hash,
                'must_change_password' => 0,
                'session_epoch'        => $current->sessionEpoch + 1,
            ]);
            $this->changeLog->record($user->id, 'edit', 'user', $user->id, 'password');

            return $this->users->findById($user->id);
        });
    }

    /**
     * Check the current password typed on My account (D204). Wrong answers count
     * with the failed sign-ins for the member's email, so someone at a
     * signed-in browser gets no more guesses here than on the sign-in page.
     * An empty box is refused but not counted: it is a slip, not a guess.
     *
     * @return array<string, string>
     */
    private function checkCurrentPassword(User $user, string $password, string $wrongMessage): array
    {
        $key = 'email|' . $user->email;
        if ($this->rateLimiter->tooMany('sign_in_failed', $key, self::SIGN_IN_FAILURES_PER_EMAIL, self::SIGN_IN_WINDOW_SECONDS)) {
            return ['current_password' => self::TOO_MANY_FAILURES];
        }
        if ($password === '') {
            return ['current_password' => $wrongMessage];
        }
        if (!$this->passwordMatches($user, $password)) {
            $this->rateLimiter->hit('sign_in_failed', $key);

            return ['current_password' => $wrongMessage];
        }
        $this->rateLimiter->clear('sign_in_failed', $key);

        return [];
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
        // Someone could otherwise look exactly like another member (D210).
        if (Text::hasInvisible($name)) {
            return ['display_name' => 'The name holds a character that cannot be seen. Type the name again instead of pasting it.'];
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
        if (strlen($password) > self::MAX_PASSWORD_BYTES) {
            return [$field => 'That password is too long. Use one of at most about 70 characters, or fewer with accented letters.'];
        }
        if (mb_strlen($password) < self::MIN_PASSWORD_LENGTH) {
            return [$field => 'Use a password of at least ' . self::MIN_PASSWORD_LENGTH . ' characters.'];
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
