<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Users;

use SarrSelectReg\Audit\ChangeLog;
use SarrSelectReg\Core\Clock;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\RateLimiter;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Tests\TestCase;
use SarrSelectReg\Users\AccountPreferenceService;
use SarrSelectReg\Users\AccountService;
use SarrSelectReg\Users\Role;
use SarrSelectReg\Users\User;
use SarrSelectReg\Users\UserRepository;

final class AccountServiceTest extends TestCase
{
    private const PASSWORD = 'correct horse battery';

    private Database $db;
    private AccountService $accounts;

    public function setUp(): void
    {
        $this->db = $this->freshDatabase();
        $this->accounts = new AccountService(
            $this->db,
            new UserRepository($this->db),
            new ChangeLog($this->db),
            new RateLimiter($this->db, self::TEST_SECRET)
        );
    }

    public function testRegisterCreatesAGrowerWithLowerCaseEmailAndHashedPassword(): void
    {
        $user = $this->accounts->register('Ann Grower', ' Ann@Example.ORG ', self::PASSWORD, self::PASSWORD, '1.2.3.4');

        $this->assertSame(Role::Grower, $user->role);
        $this->assertSame('ann@example.org', $user->email);
        $storedHash = (string) $this->db->fetchValue('SELECT password_hash FROM users WHERE id = ?', [$user->id]);
        $this->assertTrue($storedHash !== self::PASSWORD && password_verify(self::PASSWORD, $storedHash));
    }

    public function testRegisterIsLoggedAsTheNewPersonsOwnAction(): void
    {
        $user = $this->accounts->register('Ann', 'ann@example.org', self::PASSWORD, self::PASSWORD, 'v');

        $row = $this->db->fetchOne("SELECT user_id, action FROM change_log WHERE entity_type = 'user'");
        $this->assertSame(['user_id' => $user->id, 'action' => 'create'], $row);
    }

    public function testRegisterRejectsBadInputWithAMessagePerField(): void
    {
        $error = $this->assertThrows(
            ValidationException::class,
            fn () => $this->accounts->register('A', 'not-an-email', 'short', 'short', 'v')
        );

        $errors = $error->errors();
        $this->assertTrue(isset($errors['display_name'], $errors['email'], $errors['password']));
    }

    public function testADisplayNameIsOneLineOfCharactersThatCanBeSeen(): void
    {
        $user = $this->accounts->register(" Ann\n  Grower\u{00A0}", 'ann@example.org', self::PASSWORD, self::PASSWORD, 'v');
        $this->assertSame('Ann Grower', $user->displayName);

        $hidden = "Ann\u{200B} Grower";
        $errors = $this->assertThrows(ValidationException::class, fn () => $this->accounts->register($hidden, 'b@example.org', self::PASSWORD, self::PASSWORD, 'v'))->errors();
        $this->assertSame(['display_name'], array_keys($errors));
        $errors = $this->assertThrows(ValidationException::class, fn () => $this->accounts->updateProfile($user, $hidden, 'ann@example.org', '', false, '', ''))->errors();
        $this->assertSame(['display_name'], array_keys($errors));
    }

    public function testRegisterRejectsMismatchedPasswords(): void
    {
        $error = $this->assertThrows(
            ValidationException::class,
            fn () => $this->accounts->register('Ann', 'ann@example.org', self::PASSWORD, self::PASSWORD . 'x', 'v')
        );

        $this->assertTrue(isset($error->errors()['password_confirm']));
    }

    public function testEmailMustBeUniqueIgnoringCase(): void
    {
        $this->accounts->register('Ann', 'ann@example.org', self::PASSWORD, self::PASSWORD, 'v');

        $error = $this->assertThrows(
            ValidationException::class,
            fn () => $this->accounts->register('Ann Two', 'ANN@example.org', self::PASSWORD, self::PASSWORD, 'v')
        );
        $this->assertTrue(isset($error->errors()['email']));
    }

    public function testRegistrationsAreLimitedPerVisitor(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->accounts->register("Person $i", "p$i@example.org", self::PASSWORD, self::PASSWORD, 'same-visitor');
        }

        $error = $this->assertThrows(
            ValidationException::class,
            fn () => $this->accounts->register('Person 6', 'p6@example.org', self::PASSWORD, self::PASSWORD, 'same-visitor')
        );
        $this->assertTrue(isset($error->errors()['form']));
    }

    public function testEveryTryToRegisterIsCountedSoTheFormCannotBeAskedAboutManyAddresses(): void
    {
        $this->accounts->register('Ann', 'ann@example.org', self::PASSWORD, self::PASSWORD, 'someone else');
        $try = fn (string $email, string $password): array => $this->assertThrows(
            ValidationException::class,
            fn () => $this->accounts->register('Eve', $email, $password, $password, 'eve')
        )->errors();

        // A password that is too short still brings the answer about the address, so that try counts too.
        for ($i = 1; $i <= 10; $i++) {
            $this->assertTrue(isset($try('ann@example.org', self::PASSWORD)['email']));
            $this->assertFalse(isset($try("free$i@example.org", 'short')['email']));
        }
        $this->assertSame(['form'], array_keys($try('ann@example.org', self::PASSWORD)));

        // Another visitor is not held up.
        $this->assertSame('Bob', $this->accounts->register('Bob', 'bob@example.org', self::PASSWORD, self::PASSWORD, 'bob')->displayName);
    }

    public function testSignInSucceedsWithTheRightPasswordAndAnyEmailCase(): void
    {
        $this->accounts->register('Ann', 'ann@example.org', self::PASSWORD, self::PASSWORD, 'v');

        $user = $this->accounts->signIn('ANN@example.org', self::PASSWORD, 'v');

        $this->assertSame('Ann', $user->displayName);
        $this->assertTrue($this->db->fetchValue('SELECT last_sign_in_at FROM users') !== null);
    }

    public function testWrongPasswordAndUnknownEmailGiveTheSameMessage(): void
    {
        $this->accounts->register('Ann', 'ann@example.org', self::PASSWORD, self::PASSWORD, 'v');

        $wrongPassword = $this->assertThrows(ValidationException::class, fn () => $this->accounts->signIn('ann@example.org', 'nope', 'v'));
        $unknownEmail = $this->assertThrows(ValidationException::class, fn () => $this->accounts->signIn('who@example.org', 'nope', 'v'));

        $this->assertSame($wrongPassword->errors(), $unknownEmail->errors());
    }

    public function testSignInIsRefusedAfterFiveFailuresForOneEmail(): void
    {
        $this->accounts->register('Ann', 'ann@example.org', self::PASSWORD, self::PASSWORD, 'v');
        for ($i = 0; $i < 5; $i++) {
            try {
                $this->accounts->signIn('ann@example.org', 'wrong', "visitor-$i");
            } catch (ValidationException) {
                // Expected: each attempt fails.
            }
        }

        // Even the right password is refused until the 15 minutes have passed.
        $error = $this->assertThrows(ValidationException::class, fn () => $this->accounts->signIn('ann@example.org', self::PASSWORD, 'v'));
        $this->assertTrue(str_contains($error->errors()['form'], 'Too many'));
    }

    public function testBlockedUsersCannotSignIn(): void
    {
        $user = $this->accounts->register('Ann', 'ann@example.org', self::PASSWORD, self::PASSWORD, 'v');
        $this->db->updateById('users', $user->id, ['is_blocked' => true]);

        $error = $this->assertThrows(ValidationException::class, fn () => $this->accounts->signIn('ann@example.org', self::PASSWORD, 'v'));
        $this->assertTrue(str_contains($error->errors()['form'], 'blocked'));
    }

    public function testChangingEmailNeedsTheCurrentPassword(): void
    {
        $user = $this->accounts->register('Ann', 'ann@example.org', self::PASSWORD, self::PASSWORD, 'v');

        $error = $this->assertThrows(
            ValidationException::class,
            fn () => $this->accounts->updateProfile($user, 'Ann', 'new@example.org', '', false, '', 'wrong')
        );
        $this->assertTrue(isset($error->errors()['current_password']));

        $updated = $this->accounts->updateProfile($user, 'Ann', 'new@example.org', '', false, '', self::PASSWORD);
        $this->assertSame('new@example.org', $updated->email);
    }

    public function testWrongCurrentPasswordsAreLimitedAcrossBothFormsAndSignIn(): void
    {
        $user = $this->accounts->register('Ann', 'ann@example.org', self::PASSWORD, self::PASSWORD, 'v');
        for ($i = 0; $i < 2; $i++) {
            $this->assertCurrentPasswordRefused('Enter your current', fn () => $this->changeEmail($user, 'wrong'));
            $this->assertCurrentPasswordRefused('not correct', fn () => $this->changePassword($user, 'wrong'));
        }
        $this->assertThrows(ValidationException::class, fn () => $this->accounts->signIn('ann@example.org', 'wrong', 'v'));

        // Five in all: even the right password is refused, on every form that asks for it.
        $this->assertCurrentPasswordRefused('Too many', fn () => $this->changeEmail($user, self::PASSWORD));
        $this->assertCurrentPasswordRefused('Too many', fn () => $this->changePassword($user, self::PASSWORD));
        $error = $this->assertThrows(ValidationException::class, fn () => $this->accounts->signIn('ann@example.org', self::PASSWORD, 'v'));
        $this->assertTrue(str_contains($error->errors()['form'], 'Too many'));

        // Changes that do not need the password are still saved.
        $this->assertSame('Ann B', $this->accounts->updateProfile($user, 'Ann B', 'ann@example.org', '', false, '', '')->displayName);

        // After the 15 minutes it works again.
        $this->db->run('UPDATE rate_limits SET created_at = ?', [Clock::secondsAgo(901)]);
        $this->assertSame('new@example.org', $this->changeEmail($user, self::PASSWORD)->email);
    }

    public function testAWrongCurrentPasswordCountsEvenWhenTheNewPasswordIsRefusedToo(): void
    {
        $user = $this->accounts->register('Ann', 'ann@example.org', self::PASSWORD, self::PASSWORD, 'v');
        for ($i = 0; $i < 5; $i++) {
            $this->assertCurrentPasswordRefused('not correct', fn () => $this->accounts->changePassword($user, 'wrong', 'short', 'short'));
        }

        $this->assertCurrentPasswordRefused('Too many', fn () => $this->changePassword($user, self::PASSWORD));
    }

    public function testTheRightCurrentPasswordForgetsEarlierSlipsAndAnEmptyOneIsNotCounted(): void
    {
        $user = $this->accounts->register('Ann', 'ann@example.org', self::PASSWORD, self::PASSWORD, 'v');
        for ($i = 0; $i < 6; $i++) {
            $this->assertCurrentPasswordRefused('Enter your current', fn () => $this->changeEmail($user, ''));
        }
        for ($i = 0; $i < 4; $i++) {
            $this->assertCurrentPasswordRefused('not correct', fn () => $this->changePassword($user, 'wrong'));
        }

        $this->changePassword($user, self::PASSWORD);

        $this->assertSame('0', (string) $this->db->fetchValue("SELECT COUNT(*) FROM rate_limits WHERE action = 'sign_in_failed'"));
    }

    public function testOneMembersWrongPasswordsDoNotLimitAnother(): void
    {
        $ann = $this->accounts->register('Ann', 'ann@example.org', self::PASSWORD, self::PASSWORD, 'v');
        $bob = $this->accounts->register('Bob', 'bob@example.org', self::PASSWORD, self::PASSWORD, 'v');
        for ($i = 0; $i < 5; $i++) {
            $this->assertCurrentPasswordRefused('not correct', fn () => $this->changePassword($ann, 'wrong'));
        }

        $this->assertSame('new@example.org', $this->changeEmail($bob, self::PASSWORD)->email);
    }

    public function testProfileChangesAreLoggedFieldByField(): void
    {
        $user = $this->accounts->register('Ann', 'ann@example.org', self::PASSWORD, self::PASSWORD, 'v');

        $updated = $this->accounts->updateProfile($user, 'Ann', 'ann@example.org', 'North Georgia, USA', true, 'USDA 8a', '');

        $this->assertSame('North Georgia, USA', $updated->publicLocation());
        $fields = $this->db->fetchColumn("SELECT field FROM change_log WHERE action = 'edit' ORDER BY field");
        $this->assertSame(['growing_zone', 'location', 'show_location'], $fields);
    }

    public function testTimeZoneCanBeChosenAndReset(): void
    {
        $user = $this->accounts->register('Ann', 'ann@example.org', self::PASSWORD, self::PASSWORD, 'v');
        $users = new UserRepository($this->db);
        $preferences = new AccountPreferenceService($users, new ChangeLog($this->db));
        $this->assertSame(null, $user->timeZone, 'New accounts use the site default.');

        $this->assertTrue($preferences->setTimeZone($user, ' America/New_York '));
        $user = $users->findById($user->id);
        $this->assertSame('America/New_York', $user->timeZone);
        $this->assertFalse($preferences->setTimeZone($user, 'America/New_York'), 'Same zone again is no change.');

        $error = $this->assertThrows(ValidationException::class, fn () => $preferences->setTimeZone($user, 'Mars/Olympus_Mons'));
        $this->assertSame(['time_zone'], array_keys($error->errors()));

        // An empty choice goes back to the site default.
        $this->assertTrue($preferences->setTimeZone($user, ''));
        $this->assertSame(null, $users->findById($user->id)->timeZone);

        $log = $this->db->fetchAll("SELECT old_value, new_value FROM change_log WHERE field = 'time_zone' ORDER BY id");
        $this->assertSame([
            ['old_value' => null, 'new_value' => 'America/New_York'],
            ['old_value' => 'America/New_York', 'new_value' => null],
        ], $log);
    }

    public function testNewPasswordsCountCharactersForTheMinimumAndBytesForTheMaximum(): void
    {
        foreach ([str_repeat('a', 73), str_repeat('é', 36) . 'a', str_repeat('a', 201)] as $long) {
            $error = $this->assertThrows(ValidationException::class,
                fn () => $this->accounts->register('Ann', 'ann@example.org', $long, $long, 'v'));
            $this->assertTrue(str_contains($error->errors()['password'], 'That password is too long.'));
        }
        $short = str_repeat('é', 9);
        $error = $this->assertThrows(ValidationException::class,
            fn () => $this->accounts->register('Ann', 'ann@example.org', $short, $short, 'v'));
        $this->assertTrue(str_contains($error->errors()['password'], 'at least 10 characters'));

        foreach ([str_repeat('é', 10), str_repeat('a', 71), str_repeat('a', 72), str_repeat('é', 36)] as $i => $valid) {
            $email = "member$i@example.org";
            $user = $this->accounts->register('Ann', $email, $valid, $valid, "visitor$i");
            $this->assertSame($user->id, $this->accounts->signIn($email, $valid, "visitor$i")->id);
        }
    }

    public function testChangePassword(): void
    {
        $user = $this->accounts->register('Ann', 'ann@example.org', self::PASSWORD, self::PASSWORD, 'v');

        $this->assertThrows(ValidationException::class, fn () => $this->accounts->changePassword($user, 'wrong', 'a new password!', 'a new password!'));

        $this->accounts->changePassword($user, self::PASSWORD, 'a new password!', 'a new password!');
        $this->assertSame('Ann', $this->accounts->signIn('ann@example.org', 'a new password!', 'v')->displayName);
    }

    /** My account's profile form with a new email address. */
    private function changeEmail(User $user, string $currentPassword): User
    {
        return $this->accounts->updateProfile($user, $user->displayName, 'new@example.org', '', false, '', $currentPassword);
    }

    /** My account's password form with an acceptable new password. */
    private function changePassword(User $user, string $currentPassword): User
    {
        return $this->accounts->changePassword($user, $currentPassword, 'a new password!', 'a new password!');
    }

    /** $change must be refused with a message on the current password that contains $message. */
    private function assertCurrentPasswordRefused(string $message, callable $change): void
    {
        $error = $this->assertThrows(ValidationException::class, $change);
        $given = $error->errors()['current_password'] ?? '';
        $this->assertTrue(str_contains($given, $message), "Expected '$message', got '$given'.");
    }
}
