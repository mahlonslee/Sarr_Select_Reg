<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Users;

use SarrSelectReg\Core\App;
use SarrSelectReg\Core\Csrf;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\Request;
use SarrSelectReg\Core\Response;
use SarrSelectReg\Core\Session;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;
use SarrSelectReg\Users\Role;
use SarrSelectReg\Users\User;
use SarrSelectReg\Users\UserRepository;

/**
 * An Admin issues a temporary password from Admin > Users (D146): who may,
 * that it is shown once and kept nowhere readable, that the old password and
 * the member's signed-in browsers stop working, and that the member must
 * choose a new password before doing anything else.
 */
final class TemporaryPasswordTest extends ControllerTestCase
{
    private const OLD_PASSWORD = 'the-old-password-1';
    private const NEW_PASSWORD = 'my-own-new-password';

    private UserRepository $users;

    /** A Grower who knows their password (the shared test users have none that works). */
    private User $member;

    public function setUp(): void
    {
        parent::setUp();
        $this->users = new UserRepository($this->db);
        $this->member = $this->users->findById(
            $this->users->create('Fay Forgetful', 'fay@example.org', password_hash(self::OLD_PASSWORD, PASSWORD_DEFAULT), Role::Grower)
        );
    }

    // ---- Who

    public function testOnlyAnAdminMayIssueOne(): void
    {
        $path = $this->pathFor($this->member);
        $before = $this->users->passwordHash($this->member->id);

        $this->assertRedirect($this->send('POST', $path), '/sign-in?' . http_build_query(['next' => '/']));
        foreach ([$this->grower, $this->moderator] as $user) {
            $this->assertSame(403, $this->send('POST', $path, $user)->status(), $user->role->value);
            $this->assertThrows(
                HttpException::class,
                fn () => $this->app()->userAdminService()->issueTemporaryPassword($user, $this->member->id)
            );
        }
        $this->assertSame(400, $this->send('POST', $path, $this->admin, [], [], false)->status(), 'without the form token');

        $this->assertSame($before, $this->users->passwordHash($this->member->id));
        $this->assertSame([], $this->logged());

        $this->assertSame(200, $this->send('POST', $path, $this->admin)->status());
    }

    public function testNotForTheAdminsOwnAccountNorABlockedOne(): void
    {
        $before = $this->users->passwordHash($this->admin->id);
        $this->assertRedirect($this->send('POST', $this->pathFor($this->admin), $this->admin), '/admin/users');
        $this->assertSame($before, $this->users->passwordHash($this->admin->id));

        $service = $this->app()->userAdminService();
        $this->assertThrows(ValidationException::class, fn () => $service->issueTemporaryPassword($this->admin, $this->admin->id));

        $service->block($this->admin, $this->member->id, 'Spam');
        $this->assertThrows(ValidationException::class, fn () => $service->issueTemporaryPassword($this->admin, $this->member->id));
        $this->assertSame(404, $this->send('POST', '/admin/users/99999/temporary-password', $this->admin)->status());
        $this->assertSame(['block'], array_column($this->logged(), 'action'));
    }

    public function testAnAdminMayIssueOneForAnotherAdmin(): void
    {
        $other = $this->users->findById($this->users->create('Second Admin', 'second-admin@example.org', self::unusedPasswordHash(), Role::Admin));

        $this->assertSame(200, $this->send('POST', $this->pathFor($other), $this->admin)->status());
        $this->assertTrue($this->users->findById($other->id)->mustChangePassword);
    }

    public function testTheUsersPageOffersItForEveryoneButYourself(): void
    {
        $body = $this->send('GET', '/admin/users', $this->admin)->body();

        $this->assertTrue(str_contains($body, 'action="' . $this->pathFor($this->member) . '"'));
        $this->assertFalse(str_contains($body, 'action="' . $this->pathFor($this->admin) . '"'));
        $this->assertFalse(str_contains($body, 'Has a temporary password'));

        $this->issue();
        $this->assertTrue(str_contains($this->send('GET', '/admin/users', $this->admin)->body(), 'Has a temporary password'));
    }

    // ---- Shown once, kept nowhere

    public function testThePasswordIsShownOnceAndKeptNowhereReadable(): void
    {
        $errorLog = (string) ini_get('error_log');
        $logSizeBefore = $errorLog !== '' && is_file($errorLog) ? filesize($errorLog) : 0;

        $session = Session::inMemory(['user_id' => $this->admin->id]);
        $response = $this->sendWith($session, 'POST', $this->pathFor($this->member));
        $password = $this->passwordShownIn($response);

        $this->assertSame(200, $response->status());
        $this->assertSame('no-store', $response->header('Cache-Control'));
        $this->assertSame(16, strlen($password));
        $this->assertSame(1, substr_count($response->body(), $password));
        $this->assertTrue(str_contains($response->body(), 'Fay Forgetful'));

        // The next page does not have it, nor anything the site keeps.
        $this->assertFalse(str_contains($this->sendWith($session, 'GET', '/admin/users')->body(), $password));
        $this->assertFalse(str_contains(serialize($session), $password), 'the session');
        $this->assertFalse(str_contains(json_encode($this->db->fetchAll('SELECT * FROM change_log')), $password), 'the change log');
        $this->assertFalse(str_contains(json_encode($this->db->fetchAll('SELECT * FROM users')), $password), 'the users table');
        if ($errorLog !== '' && is_file($errorLog)) {
            clearstatcache();
            $added = (string) file_get_contents($errorLog, false, null, $logSizeBefore);
            $this->assertFalse(str_contains($added, $password), 'the error log');
        }

        // Only its hash is stored.
        $this->assertTrue(password_verify($password, (string) $this->users->passwordHash($this->member->id)));
    }

    public function testOneChangeLogEntrySaysWhoAndForWhom(): void
    {
        $this->issue();

        $this->assertSame([[
            'user_id' => $this->admin->id, 'action' => 'temporary_password', 'entity_type' => 'user',
            'entity_id' => $this->member->id, 'field' => 'password', 'old_value' => null, 'new_value' => null, 'note' => null,
        ]], $this->logged());
    }

    // ---- What it does to the member

    public function testTheOldPasswordStopsWorkingAndTheTemporaryOneWorks(): void
    {
        $accounts = $this->app()->accountService();
        $this->assertSame($this->member->id, $accounts->signIn('fay@example.org', self::OLD_PASSWORD, 'v1')->id);

        $password = $this->issue();

        $this->assertThrows(ValidationException::class, static fn () => $accounts->signIn('fay@example.org', self::OLD_PASSWORD, 'v1'));
        $signedIn = $accounts->signIn('fay@example.org', $password, 'v1');
        $this->assertSame($this->member->id, $signedIn->id);
        $this->assertTrue($signedIn->mustChangePassword);

        // A second one replaces the first.
        $second = $this->issue();
        $this->assertThrows(ValidationException::class, static fn () => $accounts->signIn('fay@example.org', $password, 'v1'));
        $this->assertSame($this->member->id, $accounts->signIn('fay@example.org', $second, 'v1')->id);
    }

    public function testBrowsersSignedInAtThatMomentAreSignedOut(): void
    {
        $session = Session::inMemory();
        $this->assertRedirect($this->signIn($session, self::OLD_PASSWORD), '/');
        $this->assertSame(200, $this->sendWith($session, 'GET', '/account')->status());

        $this->issue();

        $this->assertRedirect($this->sendWith($session, 'GET', '/account'), '/sign-in?' . http_build_query(['next' => '/account']));

        // Other members stay signed in.
        $this->assertSame(200, $this->send('GET', '/account', $this->grower)->status());
    }

    public function testChangingYourPasswordKeepsOnlyThisBrowserSignedIn(): void
    {
        $here = Session::inMemory();
        $other = Session::inMemory();
        $this->assertRedirect($this->signIn($here, self::OLD_PASSWORD), '/');
        $this->assertRedirect($this->signIn($other, self::OLD_PASSWORD), '/');
        $fields = ['new_password' => self::NEW_PASSWORD, 'new_password_confirm' => self::NEW_PASSWORD];
        $failed = $this->sendWith($here, 'POST', '/account/password', $fields + ['current_password' => 'incorrect']);
        $this->assertSame(422, $failed->status());
        $this->assertSame(200, $this->sendWith($other, 'GET', '/account')->status());

        $long = str_repeat('é', 36) . 'a';
        $tooLong = $this->sendWith($here, 'POST', '/account/password', [
            'current_password' => self::OLD_PASSWORD, 'new_password' => $long, 'new_password_confirm' => $long,
        ]);
        $this->assertSame(422, $tooLong->status());
        $this->assertTrue(str_contains($tooLong->body(), 'That password is too long.'));

        $changed = $this->sendWith($here, 'POST', '/account/password', $fields + ['current_password' => self::OLD_PASSWORD]);
        $this->assertRedirect($changed, '/account');
        $this->assertSame(200, $this->sendWith($here, 'GET', '/account')->status());
        $this->assertRedirect($this->sendWith($other, 'GET', '/account'), '/sign-in?' . http_build_query(['next' => '/account']));
    }

    public function testTheMemberMustChooseANewPasswordBeforeAnythingElse(): void
    {
        $password = $this->issue();
        $session = Session::inMemory();

        $this->assertRedirect($this->signIn($session, $password), '/account/new-password');

        $other = Session::inMemory();
        $this->assertRedirect($this->signIn($other, $password), '/account/new-password');

        // Every other page and form sends them back to it; signing out stays possible.
        foreach ([['GET', '/'], ['GET', '/plants'], ['GET', '/account'], ['POST', '/account/time-zone']] as [$method, $path]) {
            $this->assertRedirect($this->sendWith($session, $method, $path, ['time_zone' => 'Europe/Paris']), '/account/new-password', "$method $path");
        }
        $this->assertSame(null, $this->users->findById($this->member->id)->timeZone);

        $form = $this->sendWith($session, 'GET', '/account/new-password');
        $this->assertSame(200, $form->status());
        $this->assertTrue(str_contains($form->body(), 'Choose a new password'));

        // The usual checks, and not the temporary password again.
        $refused = [
            ['short', 'short'],
            [str_repeat('a', 73), str_repeat('a', 73)],
            [self::NEW_PASSWORD, self::NEW_PASSWORD . 'x'],
            [$password, $password],
        ];
        foreach ($refused as [$new, $confirm]) {
            $answer = $this->sendWith($session, 'POST', '/account/new-password', ['new_password' => $new, 'new_password_confirm' => $confirm]);
            $this->assertSame(422, $answer->status());
            $this->assertFalse(str_contains($answer->body(), $password), 'the form never shows a password back');
        }
        $this->assertTrue($this->users->findById($this->member->id)->mustChangePassword);

        $this->assertRedirect(
            $this->sendWith($session, 'POST', '/account/new-password', ['new_password' => self::NEW_PASSWORD, 'new_password_confirm' => self::NEW_PASSWORD]),
            '/'
        );

        $this->assertRedirect($this->sendWith($other, 'GET', '/account'), '/sign-in?' . http_build_query(['next' => '/account']));

        // Free to use the site, still signed in; the temporary password is over.
        $this->assertFalse($this->users->findById($this->member->id)->mustChangePassword);
        $this->assertSame(200, $this->sendWith($session, 'GET', '/account')->status());
        $this->assertRedirect($this->sendWith($session, 'GET', '/account/new-password'), '/account');

        $accounts = $this->app()->accountService();
        $this->assertThrows(ValidationException::class, static fn () => $accounts->signIn('fay@example.org', $password, 'v2'));
        $this->assertSame($this->member->id, $accounts->signIn('fay@example.org', self::NEW_PASSWORD, 'v2')->id);

        // Logged as the member's own password change, without the password.
        $last = $this->logged();
        $this->assertSame(
            ['user_id' => $this->member->id, 'action' => 'edit', 'field' => 'password', 'new_value' => null],
            array_intersect_key(end($last), ['user_id' => 1, 'action' => 1, 'field' => 1, 'new_value' => 1])
        );
    }

    public function testAMemberWithoutATemporaryPasswordIsNotAskedAndCannotUseTheForm(): void
    {
        $this->assertSame(200, $this->send('GET', '/plants', $this->member)->status());
        $this->assertRedirect($this->send('GET', '/account/new-password', $this->member), '/account');
        $this->assertRedirect(
            $this->send('POST', '/account/new-password', $this->member, ['new_password' => self::NEW_PASSWORD, 'new_password_confirm' => self::NEW_PASSWORD]),
            '/account'
        );
        $this->assertTrue(password_verify(self::OLD_PASSWORD, (string) $this->users->passwordHash($this->member->id)));
        $this->assertRedirect($this->send('GET', '/account/new-password'), '/sign-in?' . http_build_query(['next' => '/account/new-password']));
    }

    public function testTheSignInPageSaysWhomToAsk(): void
    {
        $this->assertTrue(str_contains($this->send('GET', '/sign-in')->body(), 'Ask a site Admin for a temporary one'));
    }

    // ---- Helpers

    private function pathFor(User $user): string
    {
        return '/admin/users/' . $user->id . '/temporary-password';
    }

    /** Issue a temporary password for the member through the page; returns it as the Admin sees it. */
    private function issue(): string
    {
        return $this->passwordShownIn($this->send('POST', $this->pathFor($this->member), $this->admin));
    }

    private function passwordShownIn(Response $response): string
    {
        $this->assertSame(1, preg_match('~<code class="temporary-password">([^<]+)</code>~', $response->body(), $found), 'The page shows a password.');

        return $found[1];
    }

    public function testSigningInGivesANewFormToken(): void
    {
        // D161 point 11: a form token seen before sign-in is useless after it.
        $session = Session::inMemory();
        $before = (new App($this->app()->config(), $this->db, $session))->csrf()->token();

        $this->assertRedirect($this->signIn($session, self::OLD_PASSWORD), '/');

        $after = new App($this->app()->config(), $this->db, $session);
        $this->assertFalse($after->csrf()->isValid($before));
        $this->assertTrue($after->csrf()->token() !== $before);
    }

    private function signIn(Session $session, string $password): Response
    {
        return $this->sendWith($session, 'POST', '/sign-in', ['email' => 'fay@example.org', 'password' => $password]);
    }

    /**
     * Send a request in a session that lasts from one request to the next, as
     * a browser's does (send() starts a new one each time).
     *
     * @param array<string, mixed> $post
     */
    private function sendWith(Session $session, string $method, string $path, array $post = []): Response
    {
        $app = new App($this->app()->config(), $this->db, $session);
        if ($method === 'POST') {
            $post[Csrf::FIELD_NAME] = $app->csrf()->token();
        } else {
            $post = [];
        }

        return $app->handle(new Request($method, $path, [], $post, [], '', false, ['User-Agent' => self::BROWSER]));
    }

    /** @return list<array<string, mixed>> the change log's entries about accounts made by these tests' actions */
    private function logged(): array
    {
        return $this->db->fetchAll(
            "SELECT user_id, action, entity_type, entity_id, field, old_value, new_value, note
               FROM change_log WHERE entity_type = 'user' AND action <> 'create' ORDER BY id"
        );
    }
}
