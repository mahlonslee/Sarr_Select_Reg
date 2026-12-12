<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Users;

use SarrSelectReg\Audit\ChangeLog;
use SarrSelectReg\Corrections\CorrectionCloser;
use SarrSelectReg\Corrections\CorrectionRepository;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Stages\RequestCloser;
use SarrSelectReg\Stages\StageRequestRepository;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Tests\TestCase;
use SarrSelectReg\Users\Role;
use SarrSelectReg\Users\User;
use SarrSelectReg\Users\UserAdminService;
use SarrSelectReg\Users\UserRepository;

final class UserAdminServiceTest extends TestCase
{
    private Database $db;
    private UserRepository $users;
    private UserAdminService $service;
    private User $admin;
    private User $grower;

    public function setUp(): void
    {
        $this->db = $this->freshDatabase();
        $this->users = new UserRepository($this->db);
        $this->service = new UserAdminService($this->db, $this->users, new RequestCloser(new StageRequestRepository($this->db), $log = new ChangeLog($this->db), new CorrectionCloser(new CorrectionRepository($this->db), $log)), $log);
        $this->admin = $this->makeUser('Dan Admin', Role::Admin);
        $this->grower = $this->makeUser('Ben Grower', Role::Grower);
    }

    public function testAdminCanChangeAnotherUsersRoleAndItIsLogged(): void
    {
        $updated = $this->service->changeRole($this->admin, $this->grower->id, Role::Moderator);

        $this->assertSame(Role::Moderator, $updated->role);
        $row = $this->db->fetchOne("SELECT user_id, old_value, new_value FROM change_log WHERE action = 'role'");
        $this->assertSame(['user_id' => $this->admin->id, 'old_value' => 'grower', 'new_value' => 'moderator'], $row);
    }

    public function testNonAdminsAreRefused(): void
    {
        $moderator = $this->makeUser('Cara Mod', Role::Moderator);

        $error = $this->assertThrows(HttpException::class, fn () => $this->service->changeRole($moderator, $this->grower->id, Role::Admin));
        $this->assertSame(403, $error->status());
    }

    public function testAdminCannotChangeOwnRoleOrBlockSelf(): void
    {
        $this->assertThrows(ValidationException::class, fn () => $this->service->changeRole($this->admin, $this->admin->id, Role::Grower));
        $this->assertThrows(ValidationException::class, fn () => $this->service->block($this->admin, $this->admin->id, 'test'));
    }

    public function testBlockingNeedsAReasonAndIsReversible(): void
    {
        $this->assertThrows(ValidationException::class, fn () => $this->service->block($this->admin, $this->grower->id, '  '));

        $blocked = $this->service->block($this->admin, $this->grower->id, 'Spam listings');
        $this->assertTrue($blocked->isBlocked);
        $this->assertSame('Spam listings', $blocked->blockedReason);

        $unblocked = $this->service->unblock($this->admin, $this->grower->id);
        $this->assertFalse($unblocked->isBlocked);
        $this->assertSame(null, $unblocked->blockedReason);
    }

    public function testAnotherAdminCannotBeBlocked(): void
    {
        $otherAdmin = $this->makeUser('Eve Admin', Role::Admin);

        $this->assertThrows(ValidationException::class, fn () => $this->service->block($this->admin, $otherAdmin->id, 'reason'));
    }

    public function testUnknownUserIs404(): void
    {
        $error = $this->assertThrows(HttpException::class, fn () => $this->service->unblock($this->admin, 999));
        $this->assertSame(404, $error->status());
    }

    private function makeUser(string $name, Role $role): User
    {
        $email = strtolower(str_replace(' ', '.', $name)) . '@example.org';
        $id = $this->users->create($name, $email, self::unusedPasswordHash(), $role);

        return $this->users->findById($id);
    }
}
