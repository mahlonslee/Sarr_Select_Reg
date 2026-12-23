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
use SarrSelectReg\Settings\Setting;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;
use SarrSelectReg\Users\Approval;
use SarrSelectReg\Users\Role;
use SarrSelectReg\Users\User;
use SarrSelectReg\Users\UserRepository;

/**
 * Admin approval of new accounts (Phase 8 step 5b; D141, D147, D148, D202):
 * the setting is on by default; switched off, nothing changes; on, a new
 * account waits, cannot sign in and is told why; an Admin approves or
 * declines it on Admin > Users; every decision is logged.
 */
final class AccountApprovalTest extends ControllerTestCase
{
    private const PASSWORD = 'a-good-long-password';

    /** The part of the configuration that switches the setting on, as config.local.php would. */
    private const ON = ['accounts' => ['approve_new' => true]];

    /** The part of the configuration that switches the setting off. */
    private const OFF = ['accounts' => ['approve_new' => false]];

    private UserRepository $users;

    public function setUp(): void
    {
        parent::setUp();
        $this->users = new UserRepository($this->db);
    }

    // ---- The Register page

    public function testTheRegisterFormLinksToPrivacyAboveItsButton(): void
    {
        // R3-7, D198: before anything is sent, not only from the footer.
        $body = $this->request(Session::inMemory(), 'GET', '/register')->body();
        $form = substr($body, (int) strpos($body, 'action="/register"'), (int) strpos($body, '</form>') - (int) strpos($body, 'action="/register"'));
        $line = (int) strpos($form, 'What the site keeps about you, and who sees it:');
        $this->assertTrue($line > 0);
        $this->assertTrue(str_contains(substr($form, $line), '<a href="/privacy">Privacy</a>.'));
        $this->assertTrue($line < (int) strpos($form, 'Create account</button>'), 'Above the button.');
    }

    public function testGuestsCanFindApprovalAndRecoveryInstructions(): void
    {
        $session = Session::inMemory();
        $register = $this->request($session, 'GET', '/register', [], self::ON)->body();
        $this->assertTrue(str_contains($register, 'No email is sent'));
        $this->assertTrue(str_contains($register, 'Please try to'));
        $this->assertFalse(str_contains($register, '[TBD]'), 'No blank left to fill in.');
        $this->assertTrue(str_contains($register, 'href="/privacy#admin-contact"'));
        $this->assertFalse(str_contains($this->request($session, 'GET', '/register', [], self::OFF)->body(), 'Please try to'));
        $this->assertTrue(str_contains($this->request($session, 'GET', '/sign-in')->body(), 'href="/privacy#admin-contact"'));
        $this->assertTrue(str_contains($this->request($session, 'GET', '/privacy')->body(), 'id="admin-contact"'));
    }

    public function testTheSettingIsOnByDefault(): void
    {
        // D202, after the security review; D147 had it off.
        $this->assertTrue($this->app()->settings()->bool(Setting::ApproveNewAccounts));
        $this->assertTrue(str_contains($this->request(Session::inMemory(), 'GET', '/register')->body(), 'A site Admin looks at each new account'));
    }

    // ---- The setting off: as before

    public function testSwitchedOffANewMemberIsSignedInAtOnce(): void
    {
        $this->assertFalse($this->app(null, self::OFF)->settings()->bool(Setting::ApproveNewAccounts));

        $session = Session::inMemory();
        $this->assertFalse(str_contains($this->request($session, 'GET', '/register', [], self::OFF)->body(), 'A site Admin looks at each new account'));
        $this->assertRedirect($this->register($session, 'Nora New', 'nora@example.org', self::OFF), '/account');

        $nora = $this->users->findByEmail('nora@example.org');
        $this->assertSame(Approval::Approved, $nora->approval);
        $this->assertSame(200, $this->request($session, 'GET', '/account')->status(), 'Signed in already.');
        $this->assertSame($nora->id, $this->app()->accountService()->signIn('nora@example.org', self::PASSWORD, 'v1')->id);
        $this->assertSame(null, $this->db->fetchValue("SELECT note FROM change_log WHERE entity_type = 'user' AND entity_id = ?", [$nora->id]));

        // Nothing about approval is shown to the Admin while nothing waits.
        $page = $this->adminPage('/admin/users', self::OFF);
        $this->assertFalse(str_contains($page, 'Waiting for approval'));
        $this->assertTrue(str_contains($page, 'nora@example.org'));
        $this->assertSame(0, $this->users->countWaiting());
    }

    // ---- The setting on

    public function testSwitchedOnANewAccountWaitsAndCannotSignInUntilApproved(): void
    {
        $session = Session::inMemory();
        $this->assertTrue(str_contains($this->request($session, 'GET', '/register', [], self::ON)->body(), 'A site Admin looks at each new account'));

        // Registering does not sign in; the next page says to come back later.
        $this->assertRedirect($this->register($session, 'Wanda Waiting', 'wanda@example.org', self::ON), '/register/received');
        $received = $this->request($session, 'GET', '/register/received', [], self::ON);
        $this->assertSame(200, $received->status());
        $this->assertTrue(str_contains($received->body(), 'No email is sent'));
        $this->assertTrue(str_contains($received->body(), 'Please try to'));
        $this->assertRedirect($this->request($session, 'GET', '/account', [], self::ON), '/sign-in?' . http_build_query(['next' => '/account']));

        $wanda = $this->users->findByEmail('wanda@example.org');
        $this->assertSame(Approval::Waiting, $wanda->approval);
        $this->assertSame(Role::Grower, $wanda->role);
        $this->assertFalse($wanda->canSignIn());

        // The sign-in page says why, to someone who knows the password only.
        $refused = $this->signIn($session, 'wanda@example.org', self::PASSWORD);
        $this->assertSame(422, $refused->status());
        $this->assertTrue(str_contains($refused->body(), 'waiting for a site Admin to approve it'));
        $wrong = $this->signIn($session, 'wanda@example.org', 'not-the-password');
        $this->assertFalse(str_contains($wrong->body(), 'waiting'), 'A stranger learns nothing about the account.');
        $this->assertTrue(str_contains($wrong->body(), 'That email and password do not match an account.'));
        $this->assertSame(null, $this->users->findById($wanda->id)->lastSignInAt);

        // The same email address cannot register a second time.
        $this->assertSame(422, $this->register(Session::inMemory(), 'Wanda Again', 'wanda@example.org', self::ON)->status());

        // An Admin approves; she signs in.
        $this->assertRedirect($this->send('POST', $this->path($wanda, 'approve'), $this->admin), '/admin/users');
        $this->assertSame(Approval::Approved, $this->users->findById($wanda->id)->approval);
        $this->assertRedirect($this->signIn($session, 'wanda@example.org', self::PASSWORD), '/');
        $this->assertSame(200, $this->request($session, 'GET', '/account')->status());
    }

    public function testADeclinedAccountCannotSignInOrRegisterAgainAndCanBeApprovedLater(): void
    {
        $dan = $this->waiting('Dan Declined', 'dan@example.org');

        $this->assertRedirect($this->send('POST', $this->path($dan, 'decline'), $this->admin), '/admin/users');
        $this->assertSame(Approval::Declined, $this->users->findById($dan->id)->approval);

        $session = Session::inMemory();
        $refused = $this->signIn($session, 'dan@example.org', self::PASSWORD);
        $this->assertSame(422, $refused->status());
        $this->assertTrue(str_contains($refused->body(), 'The request for this account was declined'));
        $this->assertSame(422, $this->register(Session::inMemory(), 'Dan Again', 'dan@example.org')->status(), 'Also with the setting off.');

        // Declining is only for a waiting account; approving it later is allowed.
        $service = $this->app()->userAdminService();
        $this->assertThrows(ValidationException::class, fn () => $service->decline($this->admin, $dan->id));
        $this->assertThrows(ValidationException::class, fn () => $service->decline($this->admin, $this->grower->id));
        $this->assertSame(Approval::Approved, $this->users->findById($this->grower->id)->approval);

        $this->assertTrue(str_contains($this->send('GET', '/admin/users', $this->admin)->body(), 'Approve after all'));
        $service->approve($this->admin, $dan->id);
        $this->assertRedirect($this->signIn($session, 'dan@example.org', self::PASSWORD), '/');
        $this->assertThrows(ValidationException::class, fn () => $service->approve($this->admin, $dan->id));
    }

    /** A browser that was somehow signed in to an account that is not approved counts as signed out. */
    public function testAnAccountThatIsNotApprovedCountsAsSignedOut(): void
    {
        $waiting = $this->waiting('Wes Waiting', 'wes@example.org');

        $this->assertRedirect($this->send('GET', '/account', $waiting), '/sign-in?' . http_build_query(['next' => '/account']));
        $this->assertSame(null, $this->app($waiting)->auth()->user());
    }

    // ---- Who may decide

    public function testOnlyAnAdminMayApproveOrDecline(): void
    {
        $waiting = $this->waiting('Wes Waiting', 'wes@example.org');
        $service = $this->app()->userAdminService();

        foreach (['approve', 'decline'] as $action) {
            $path = $this->path($waiting, $action);

            $this->assertRedirect($this->send('POST', $path), '/sign-in?' . http_build_query(['next' => '/']), "visitor, $action");
            foreach ([$this->grower, $this->moderator] as $user) {
                $this->assertSame(403, $this->send('POST', $path, $user)->status(), "{$user->role->value}, $action");
                $this->assertThrows(HttpException::class, fn () => $service->$action($user, $waiting->id));
            }
            $this->assertSame(400, $this->send('POST', $path, $this->admin, [], [], false)->status(), 'without the form token');
            $this->assertSame(404, $this->send('POST', '/admin/users/99999/' . $action, $this->admin)->status());
        }

        $this->assertSame(Approval::Waiting, $this->users->findById($waiting->id)->approval);
        $this->assertSame([], $this->logged());
        $this->assertSame(403, $this->send('GET', '/admin/users', $this->moderator)->status());
    }

    public function testAnAccountThatIsNotApprovedCannotBeGivenARoleOrBlocked(): void
    {
        // The Users page does not offer either for such an account; a
        // hand-made request must be refused too. Otherwise an account could
        // be made a Moderator or Admin while it waits and be let in as one.
        $waiting  = $this->waiting('Wes Waiting', 'wes@example.org');
        $declined = $this->waiting('Dee Declined', 'dee@example.org');
        $service  = $this->app()->userAdminService();
        $service->decline($this->admin, $declined->id);
        $loggedBefore = count($this->logged());

        foreach ([$waiting, $declined] as $account) {
            $this->assertThrows(ValidationException::class, fn () => $service->changeRole($this->admin, $account->id, Role::Admin));
            $this->assertThrows(ValidationException::class, fn () => $service->block($this->admin, $account->id, 'Spam'));

            $after = $this->users->findById($account->id);
            $this->assertSame(Role::Grower, $after->role);
            $this->assertFalse($after->isBlocked);
        }
        $this->assertSame($loggedBefore, count($this->logged()), 'Nothing more was logged.');

        // Once approved, the account is managed like any other.
        $service->approve($this->admin, $waiting->id);
        $this->assertSame(Role::Moderator, $service->changeRole($this->admin, $waiting->id, Role::Moderator)->role);
    }

    // ---- Accounts that never wait

    public function testAccountsThatExistAndAccountsMadeWithTheToolAreApproved(): void
    {
        // The shared test accounts stand for the accounts that existed before the migration.
        foreach ([$this->grower, $this->moderator, $this->admin] as $user) {
            $this->assertSame(Approval::Approved, $this->users->findById($user->id)->approval);
        }
        $this->assertSame(
            "'approved'",
            $this->db->fetchValue("SELECT dflt_value FROM pragma_table_info('users') WHERE name = 'approval'"),
            'A row written without the column is approved: that is what the migration gives every existing account.'
        );

        // tools\create-user.php calls createAccount(); it never waits, whatever the setting.
        $made = $this->app(null, self::ON)->accountService()->createAccount('Tool Made', 'tool@example.org', self::PASSWORD, self::PASSWORD, Role::Moderator, null);
        $this->assertSame(Approval::Approved, $made->approval);
        $this->assertSame($made->id, $this->app(null, self::ON)->accountService()->signIn('tool@example.org', self::PASSWORD, 'v1')->id);
    }

    // ---- The Users page, the count and the log

    public function testTheUsersPageListsWaitingAccountsFirstAndTheAdminPagesShowTheCount(): void
    {
        $first = $this->waiting('Wes Waiting', 'wes@example.org');
        $this->waiting('Xena Waiting', 'xena@example.org');

        $page = $this->adminPage('/admin/users', self::OFF);
        $this->assertTrue(str_contains($page, 'Waiting for approval'));
        $this->assertTrue(strpos($page, 'wes@example.org') < strpos($page, 'xena@example.org'), 'The one that registered first is at the top.');
        $this->assertTrue(strpos($page, 'xena@example.org') < strpos($page, $this->admin->email), 'Waiting accounts come before the others.');
        $this->assertTrue(str_contains($page, 'action="' . $this->path($first, 'approve') . '"'));
        $this->assertTrue(str_contains($page, 'action="' . $this->path($first, 'decline') . '"'));
        // A waiting account is not offered a role, a block or a temporary password.
        $this->assertFalse(str_contains($page, 'action="/admin/users/' . $first->id . '/temporary-password"'));
        $this->assertFalse(str_contains($page, 'action="/admin/users/' . $first->id . '/role"'));
        $this->assertThrows(ValidationException::class, fn () => $this->app()->userAdminService()->issueTemporaryPassword($this->admin, $first->id));
        // The setting is off in this test: the page says the accounts still wait.
        $this->assertTrue(str_contains($page, 'still wait for your decision'));

        $this->assertSame(2, $this->users->countWaiting());
        $this->assertTrue(str_contains($this->send('GET', '/admin', $this->admin)->body(), '2 new accounts wait for your approval'));
        $this->assertSame(1, preg_match('~>Users\s+<span>\(2<span~', $this->send('GET', '/admin/settings', $this->admin)->body()), 'The admin menu shows the count.');

        $this->app()->userAdminService()->approve($this->admin, $first->id);
        $this->assertTrue(str_contains($this->send('GET', '/admin', $this->admin)->body(), '1 new account waits for your approval'));
    }

    public function testWithTheSettingOnAndNothingWaitingThePageSaysSo(): void
    {
        $app = $this->app($this->admin, self::ON);
        $page = $app->handle(new Request('GET', '/admin/users', [], [], [], '', false, ['User-Agent' => self::BROWSER]))->body();

        $this->assertTrue(str_contains($page, 'No new account is waiting'));
        $this->assertFalse(str_contains($this->send('GET', '/admin', $this->admin)->body(), 'for your approval'));
    }

    public function testEachDecisionIsLoggedAndSoIsTheWait(): void
    {
        $wes = $this->waiting('Wes Waiting', 'wes@example.org');
        $this->assertSame(
            "Waiting for an Admin's approval",
            $this->db->fetchValue("SELECT note FROM change_log WHERE entity_type = 'user' AND action = 'create' AND entity_id = ?", [$wes->id])
        );

        $this->send('POST', $this->path($wes, 'decline'), $this->admin);
        $this->send('POST', $this->path($wes, 'approve'), $this->admin);

        $admin = $this->admin->id;
        $this->assertSame([
            ['user_id' => $admin, 'action' => 'decline', 'entity_type' => 'user', 'entity_id' => $wes->id, 'field' => 'approval', 'old_value' => 'waiting', 'new_value' => 'declined', 'note' => null],
            ['user_id' => $admin, 'action' => 'approve', 'entity_type' => 'user', 'entity_id' => $wes->id, 'field' => 'approval', 'old_value' => 'declined', 'new_value' => 'approved', 'note' => null],
        ], $this->logged());
    }

    /** The setting saved on Admin > Settings reaches the registration form (not only a config file). */
    public function testTheSettingSwitchedOnAtAdminSettingsMakesNewAccountsWait(): void
    {
        $this->assertRedirect(
            $this->send('POST', '/admin/settings', $this->admin, ['settings' => [Setting::ApproveNewAccounts->value => '1']]),
            '/admin/settings'
        );
        $this->assertTrue($this->app()->settings()->bool(Setting::ApproveNewAccounts));

        $this->assertRedirect($this->register(Session::inMemory(), 'Wanda Waiting', 'wanda@example.org'), '/register/received');
        $this->assertSame(Approval::Waiting, $this->users->findByEmail('wanda@example.org')->approval);
    }

    // ---- Helpers

    /** An account that registered while the setting was on. */
    private function waiting(string $name, string $email): User
    {
        $this->register(Session::inMemory(), $name, $email, self::ON);

        return $this->users->findByEmail($email);
    }

    /** @param array<string, mixed> $settings self::ON or self::OFF */
    private function adminPage(string $path, array $settings): string
    {
        return $this->app($this->admin, $settings)->handle(new Request('GET', $path, [], [], [], '', false, ['User-Agent' => self::BROWSER]))->body();
    }

    private function path(User $user, string $action): string
    {
        return '/admin/users/' . $user->id . '/' . $action;
    }

    /** @param array<string, mixed> $settings self::ON or self::OFF, or nothing for the default */
    private function register(Session $session, string $name, string $email, array $settings = []): Response
    {
        return $this->request($session, 'POST', '/register', [
            'display_name' => $name, 'email' => $email, 'password' => self::PASSWORD, 'password_confirm' => self::PASSWORD,
        ], $settings);
    }

    private function signIn(Session $session, string $email, string $password): Response
    {
        return $this->request($session, 'POST', '/sign-in', ['email' => $email, 'password' => $password]);
    }

    /**
     * Send a request in a session that lasts from one request to the next, as
     * a browser's does (send() starts a new one each time).
     *
     * @param array<string, mixed> $post
     * @param array<string, mixed> $settings parts of the configuration to lay over the test's own
     */
    private function request(Session $session, string $method, string $path, array $post = [], array $settings = []): Response
    {
        $app = new App($this->app(null, $settings)->config(), $this->db, $session);
        if ($method === 'POST') {
            $post[Csrf::FIELD_NAME] = $app->csrf()->token();
        }

        return $app->handle(new Request($method, $path, [], $method === 'POST' ? $post : [], [], '', false, ['User-Agent' => self::BROWSER]));
    }

    /** @return list<array<string, mixed>> the change log's entries about accounts, registrations left out */
    private function logged(): array
    {
        return $this->db->fetchAll(
            "SELECT user_id, action, entity_type, entity_id, field, old_value, new_value, note
               FROM change_log WHERE entity_type = 'user' AND action <> 'create' ORDER BY id"
        );
    }
}
