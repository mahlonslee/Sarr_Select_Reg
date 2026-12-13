<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Users;

use SarrSelectReg\Core\Response;
use SarrSelectReg\Core\Session;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;
use SarrSelectReg\Users\Role;
use SarrSelectReg\Users\User;
use SarrSelectReg\Users\UserRepository;

/**
 * A member changes their own password: on My account, or on "Choose a new
 * password" after an Admin issued a temporary one (D146). Either way every
 * other browser signed in to the account is signed out, and the member's own
 * browser stays signed in.
 */
final class PasswordChangeTest extends ControllerTestCase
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
            $this->users->create('Pat Password', 'pat@example.org', password_hash(self::OLD_PASSWORD, PASSWORD_DEFAULT), Role::Grower)
        );
    }

    public function testChangingThePasswordSignsOutEveryOtherBrowser(): void
    {
        $here = $this->signedIn(self::OLD_PASSWORD);
        $elsewhere = $this->signedIn(self::OLD_PASSWORD);

        $this->assertRedirect($this->sendWith($here, 'POST', '/account/password', [
            'current_password'     => self::OLD_PASSWORD,
            'new_password'         => self::NEW_PASSWORD,
            'new_password_confirm' => self::NEW_PASSWORD,
        ]), '/account');

        $this->assertSame(200, $this->sendWith($here, 'GET', '/account')->status(), 'the browser that changed it stays signed in');
        $this->assertRedirect(
            $this->sendWith($elsewhere, 'GET', '/account'),
            '/sign-in?' . http_build_query(['next' => '/account'])
        );
        // Other members stay signed in.
        $this->assertSame(200, $this->send('GET', '/account', $this->grower)->status());
    }

    public function testAFailedChangeSignsNobodyOut(): void
    {
        $here = $this->signedIn(self::OLD_PASSWORD);
        $elsewhere = $this->signedIn(self::OLD_PASSWORD);

        $answer = $this->sendWith($here, 'POST', '/account/password', [
            'current_password'     => 'not-the-password',
            'new_password'         => self::NEW_PASSWORD,
            'new_password_confirm' => self::NEW_PASSWORD,
        ]);

        $this->assertSame(422, $answer->status());
        $this->assertSame(200, $this->sendWith($elsewhere, 'GET', '/account')->status());
    }

    public function testChoosingANewPasswordAfterATemporaryOneSignsOutEveryOtherBrowser(): void
    {
        $temporary = $this->app()->userAdminService()->issueTemporaryPassword($this->admin, $this->member->id);
        $here = $this->signedIn($temporary);
        $elsewhere = $this->signedIn($temporary);

        $this->assertRedirect($this->sendWith($here, 'POST', '/account/new-password', [
            'new_password'         => self::NEW_PASSWORD,
            'new_password_confirm' => self::NEW_PASSWORD,
        ]), '/');

        $this->assertSame(200, $this->sendWith($here, 'GET', '/account')->status());
        $this->assertRedirect(
            $this->sendWith($elsewhere, 'GET', '/account'),
            '/sign-in?' . http_build_query(['next' => '/account'])
        );
    }

    /** A browser's session, signed in to the member's account with $password. */
    private function signedIn(string $password): Session
    {
        $session = Session::inMemory();
        $answer = $this->sendWith($session, 'POST', '/sign-in', ['email' => 'pat@example.org', 'password' => $password]);
        $this->assertTrue($answer instanceof Response && in_array($answer->status(), [302, 303], true), 'signed in');

        return $session;
    }
}
