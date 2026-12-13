<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Users;

use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;
use SarrSelectReg\Users\Role;
use SarrSelectReg\Users\UserAdminService;
use SarrSelectReg\Users\UserRepository;

/**
 * Closing an account at its member's request (D186): an Admin does it on
 * Admin > Users; the name, address, password, location and zone are deleted,
 * the account is blocked for good, and its records stay under "Former member".
 */
final class CloseAccountTest extends ControllerTestCase
{
    private UserRepository $users;

    public function setUp(): void
    {
        parent::setUp();
        $this->users = new UserRepository($this->db);
    }

    public function testNothingHappensWithoutTheBoxTicked(): void
    {
        $this->send('POST', '/admin/users/' . $this->grower->id . '/close', $this->admin);

        $this->assertFalse($this->users->findById($this->grower->id)->isErased());
    }

    public function testClosingDeletesTheDetailsAndKeepsTheRecordsUnderFormerMember(): void
    {
        $this->db->run("UPDATE users SET location = 'North Georgia', show_location = 1, growing_zone = 'USDA 8a' WHERE id = ?", [$this->grower->id]);
        $email = $this->grower->email;
        $this->app($this->grower)->accountService()->updateProfile(
            $this->users->findById($this->grower->id), 'Renamed Grower', $email, 'North Georgia', true, 'USDA 8a', ''
        );

        $this->send('POST', '/admin/users/' . $this->grower->id . '/close', $this->admin, ['confirm' => '1']);

        $closed = $this->users->findById($this->grower->id);
        $this->assertTrue($closed->isErased());
        $this->assertTrue($closed->isBlocked);
        $this->assertFalse($closed->canSignIn());
        $this->assertSame(UserAdminService::CLOSED_NAME, $closed->displayName);
        $this->assertSame(null, $closed->location);
        $this->assertSame(null, $closed->growingZone);
        $this->assertSame(null, $this->users->findByEmail($email));
        $this->assertSame(0, (int) $this->db->fetchValue(
            "SELECT COUNT(*) FROM change_log WHERE entity_type = 'user' AND entity_id = ? AND (old_value LIKE '%Grower%' OR new_value LIKE '%Grower%')",
            [$this->grower->id]
        ), 'The log no longer holds the old names.');
        $this->assertSame(1, (int) $this->db->fetchValue(
            "SELECT COUNT(*) FROM change_log WHERE action = 'close' AND entity_id = ? AND user_id = ?",
            [$this->grower->id, $this->admin->id]
        ));

        // The cross the member recorded is still there, under the new name.
        $page = $this->send('GET', '/crosses/' . $this->cross->code())->body();
        $this->assertTrue(str_contains($page, UserAdminService::CLOSED_NAME));
    }

    public function testAClosedAccountCannotBeOpenedAgainOrChanged(): void
    {
        $service = $this->app()->userAdminService();
        $service->close($this->admin, $this->grower->id);

        $this->assertThrows(ValidationException::class, fn () => $service->unblock($this->admin, $this->grower->id));
        $this->assertThrows(ValidationException::class, fn () => $service->changeRole($this->admin, $this->grower->id, Role::Moderator));
        $this->assertThrows(ValidationException::class, fn () => $service->issueTemporaryPassword($this->admin, $this->grower->id));
        $this->assertThrows(ValidationException::class, fn () => $service->close($this->admin, $this->grower->id));
    }

    public function testAnAdminOrOneselfCannotBeClosed(): void
    {
        $service = $this->app()->userAdminService();
        $otherAdmin = $this->users->findById($this->users->create('Ada Admin', 'second-admin@example.org', self::unusedPasswordHash(), Role::Admin));

        $this->assertThrows(ValidationException::class, fn () => $service->close($this->admin, $otherAdmin->id));
        $this->assertThrows(ValidationException::class, fn () => $service->close($this->admin, $this->admin->id));
    }

    public function testTheUsersPageOffersIt(): void
    {
        $page = $this->send('GET', '/admin/users', $this->admin)->body();

        $this->assertTrue(str_contains($page, 'Close account…'));
        $this->assertTrue(str_contains($page, '/admin/users/' . $this->grower->id . '/close'));
    }
}
