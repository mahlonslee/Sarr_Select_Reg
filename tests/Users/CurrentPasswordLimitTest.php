<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Users;

use SarrSelectReg\Core\Response;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;
use SarrSelectReg\Users\Role;
use SarrSelectReg\Users\User;
use SarrSelectReg\Users\UserRepository;

/**
 * The My account page after too many wrong current passwords (D204): the
 * message is shown on the form that was sent and nothing is saved. How the
 * tries are counted is in AccountServiceTest.
 */
final class CurrentPasswordLimitTest extends ControllerTestCase
{
    private const PASSWORD = 'the-right-password';
    private const TOO_MANY = 'Too many unsuccessful attempts. Please wait 15 minutes and try again.';

    private User $member;

    public function setUp(): void
    {
        parent::setUp();
        $users = new UserRepository($this->db);
        $this->member = $users->findById(
            $users->create('Fay Grower', 'fay@example.org', password_hash(self::PASSWORD, PASSWORD_DEFAULT), Role::Grower)
        );
    }

    public function testBothFormsSayToWaitAndSaveNothing(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $response = $this->sendPasswordForm('wrong');
            $this->assertSame(422, $response->status());
            $this->assertFalse(str_contains($response->body(), self::TOO_MANY), 'Try ' . ($i + 1) . ' is only wrong.');
        }
        $before = $this->savedAccount();

        $forms = ['password form' => $this->sendPasswordForm(self::PASSWORD), 'profile form' => $this->sendProfileForm(self::PASSWORD)];
        foreach ($forms as $form => $response) {
            $this->assertSame(422, $response->status(), $form);
            $this->assertSame(1, substr_count($response->body(), self::TOO_MANY), "$form: said once, on the form that was sent.");
        }
        $this->assertSame($before, $this->savedAccount());
    }

    private function sendPasswordForm(string $currentPassword): Response
    {
        return $this->send('POST', '/account/password', $this->member, [
            'current_password' => $currentPassword,
            'new_password' => 'my-own-new-password', 'new_password_confirm' => 'my-own-new-password',
        ]);
    }

    private function sendProfileForm(string $currentPassword): Response
    {
        return $this->send('POST', '/account/profile', $this->member, [
            'display_name' => 'Fay Grower', 'email' => 'fay.new@example.org', 'current_password' => $currentPassword,
        ]);
    }

    /** @return array<string, mixed>|null */
    private function savedAccount(): ?array
    {
        return $this->db->fetchOne('SELECT email, password_hash, session_epoch FROM users WHERE id = ?', [$this->member->id]);
    }
}
