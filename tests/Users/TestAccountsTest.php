<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Users;

use SarrSelectReg\Audit\ChangeLog;
use SarrSelectReg\Corrections\CorrectionCloser;
use SarrSelectReg\Corrections\CorrectionRepository;
use SarrSelectReg\Core\RateLimiter;
use SarrSelectReg\Stages\RequestCloser;
use SarrSelectReg\Stages\StageRequestRepository;
use SarrSelectReg\Tests\TestCase;
use SarrSelectReg\Users\AccountService;
use SarrSelectReg\Users\Role;
use SarrSelectReg\Users\TestAccounts;
use SarrSelectReg\Users\UserAdminService;
use SarrSelectReg\Users\UserRepository;

/**
 * The test accounts that tools/test-env.php makes in the test copy.
 */
final class TestAccountsTest extends TestCase
{
    public function testCreatesOneOfEachRoleAndABlockedGrower(): void
    {
        $db = $this->freshDatabase();
        $users = new UserRepository($db);
        $changeLog = new ChangeLog($db);
        $testAccounts = new TestAccounts(
            new AccountService($db, $users, $changeLog, new RateLimiter($db, self::TEST_SECRET)),
            new UserAdminService($db, $users, new RequestCloser(new StageRequestRepository($db), $changeLog, new CorrectionCloser(new CorrectionRepository($db), $changeLog)), $changeLog)
        );

        $created = $testAccounts->create();

        $this->assertSame(5, count($created));
        $this->assertSame(Role::Admin, $users->findByEmail('test-admin@example.test')?->role);
        $this->assertSame(Role::Moderator, $users->findByEmail('test-moderator@example.test')?->role);
        $this->assertSame(Role::Grower, $users->findByEmail('test-grower-a@example.test')?->role);
        $this->assertSame(Role::Grower, $users->findByEmail('test-grower-b@example.test')?->role);
        $this->assertTrue($users->findByEmail('test-blocked@example.test')?->isBlocked ?? false, 'Blocked account is blocked.');
        $this->assertFalse($users->findByEmail('test-grower-a@example.test')?->isBlocked ?? true, 'Grower A is not blocked.');

        // Each password is different and actually signs in (checked against the stored hash).
        $passwords = array_column($created, 'password');
        $this->assertSame(5, count(array_unique($passwords)));
        $hash = $users->passwordHash($users->findByEmail('test-admin@example.test')->id);
        $this->assertTrue(password_verify($created[0]['password'], (string) $hash), 'Admin password matches.');
    }

    public function testTextListShowsEveryAccountAndMarksTheBlockedOne(): void
    {
        $text = TestAccounts::toText([
            ['name' => 'Test Admin', 'email' => 'a@example.test', 'role' => 'Admin', 'blocked' => false, 'password' => 'pw1'],
            ['name' => 'Test Blocked', 'email' => 'b@example.test', 'role' => 'Grower', 'blocked' => true, 'password' => 'pw2'],
        ]);

        $this->assertTrue(str_contains($text, 'TEST COPY'), 'Says it is for the test copy.');
        $this->assertTrue(str_contains($text, 'a@example.test') && str_contains($text, 'pw1'), 'Lists the Admin.');
        $this->assertTrue(str_contains($text, 'pw2   (blocked)'), 'Marks the blocked account.');
    }
}
