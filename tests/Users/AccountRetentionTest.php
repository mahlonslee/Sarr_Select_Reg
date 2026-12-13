<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Users;

use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;
use SarrSelectReg\Users\AccountRetention;
use SarrSelectReg\Users\Approval;
use SarrSelectReg\Users\Role;
use SarrSelectReg\Users\User;
use SarrSelectReg\Users\UserRepository;

/**
 * How long accounts never let in are kept (D186): a declined account for
 * AccountRetention::DECLINED_KEPT after the decline, a waiting one for
 * WAITING_KEPT after registering. Then, when an Admin opens Admin > Users,
 * its name, address and password are deleted and the address is free again.
 */
final class AccountRetentionTest extends ControllerTestCase
{
    private UserRepository $users;

    public function setUp(): void
    {
        parent::setUp();
        $this->users = new UserRepository($this->db);
    }

    public function testADeclinedAccountIsClearedAfterItsTimeAndItsAddressIsFreeAgain(): void
    {
        $old = $this->account('Old Declined', 'old@example.org', Approval::Declined, decidedDaysAgo: 200);
        $this->db->run(
            "INSERT INTO change_log (user_id, action, entity_type, entity_id, field, old_value, new_value, created_at)
             VALUES (?, 'edit', 'user', ?, 'email', 'older@example.org', 'old@example.org', '2026-01-01 00:00:00')",
            [$old->id, $old->id]
        );

        $page = $this->send('GET', '/admin/users', $this->admin)->body();

        $cleared = $this->users->findById($old->id);
        $this->assertTrue($cleared->isErased());
        $this->assertSame(AccountRetention::CLEARED_NAME, $cleared->displayName);
        $this->assertSame(Approval::Declined, $cleared->approval);
        $this->assertSame(null, $this->users->findByEmail('old@example.org'), 'The address is free to register again.');
        $this->assertFalse(str_contains($page, 'old@example.org'), 'Not listed any more.');
        $this->assertFalse(password_verify('x', (string) $this->users->passwordHash($old->id)), 'The password is gone.');

        // One entry with no one as its actor; the log's copies of the address are emptied.
        $this->assertSame(1, (int) $this->db->fetchValue(
            "SELECT COUNT(*) FROM change_log WHERE action = ? AND entity_id = ? AND user_id IS NULL",
            [AccountRetention::CLEAR_ACTION, $old->id]
        ));
        $this->assertSame(0, (int) $this->db->fetchValue(
            "SELECT COUNT(*) FROM change_log WHERE entity_id = ? AND (old_value LIKE '%@example.org' OR new_value LIKE '%@example.org')",
            [$old->id]
        ));
    }

    public function testARecentDeclineIsKeptAndShowsWhenItWillBeCleared(): void
    {
        $recent = $this->account('Recent Declined', 'recent@example.org', Approval::Declined, decidedDaysAgo: 30);

        $page = $this->send('GET', '/admin/users', $this->admin)->body();

        $this->assertFalse($this->users->findById($recent->id)->isErased());
        $this->assertTrue(str_contains($page, 'recent@example.org'));
        $this->assertTrue(str_contains($page, 'Cleared on'));
    }

    public function testAWaitingAccountIsClearedAfterSixtyDaysWithNoDecision(): void
    {
        $stale = $this->account('Stale Waiting', 'stale@example.org', Approval::Waiting, registeredDaysAgo: 61);
        $fresh = $this->account('Fresh Waiting', 'fresh@example.org', Approval::Waiting, registeredDaysAgo: 59);

        $this->assertSame(1, $this->app()->accountRetention()->clearExpired());

        $this->assertTrue($this->users->findById($stale->id)->isErased());
        $this->assertSame(Approval::Declined, $this->users->findById($stale->id)->approval);
        $this->assertFalse($this->users->findById($fresh->id)->isErased());
        $this->assertSame(1, $this->users->countWaiting());
        $this->assertSame(0, $this->app()->accountRetention()->clearExpired(), 'Nothing is cleared twice.');
    }

    public function testAnApprovedAccountIsNeverCleared(): void
    {
        $member = $this->account('Long Member', 'long@example.org', Approval::Approved, registeredDaysAgo: 2000, decidedDaysAgo: 2000);

        $this->app()->accountRetention()->clearExpired();

        $this->assertFalse($this->users->findById($member->id)->isErased());
    }

    public function testADeclineStartsTheClockAndAClearedAccountCannotBeApproved(): void
    {
        $waiting = $this->account('Will Wait', 'will@example.org', Approval::Waiting, registeredDaysAgo: 1);

        $declined = $this->app()->userAdminService()->decline($this->admin, $waiting->id);
        $this->assertTrue($declined->approvalChangedAt !== null);
        $this->assertSame(
            substr((string) $declined->approvalChangedAt, 0, 10),
            substr((string) $this->dateAdd((string) AccountRetention::clearsOn($declined), '-' . AccountRetention::DECLINED_KEPT), 0, 10)
        );

        $this->db->run("UPDATE users SET approval_changed_at = '2000-01-01 00:00:00' WHERE id = ?", [$waiting->id]);
        $this->app()->accountRetention()->clearExpired();

        $this->assertThrows(ValidationException::class, fn () => $this->app()->userAdminService()->approve($this->admin, $waiting->id));
    }

    /** An account with the given standing, registered and decided that many days ago. */
    private function account(
        string $name,
        string $email,
        Approval $approval,
        int $registeredDaysAgo = 300,
        ?int $decidedDaysAgo = null
    ): User {
        $id = $this->users->create($name, $email, self::unusedPasswordHash(), Role::Grower, $approval);
        $this->db->run(
            'UPDATE users SET created_at = ?, approval_changed_at = ? WHERE id = ?',
            [self::daysAgo($registeredDaysAgo), $decidedDaysAgo === null ? null : self::daysAgo($decidedDaysAgo), $id]
        );

        return $this->users->findById($id);
    }

    private static function daysAgo(int $days): string
    {
        return gmdate('Y-m-d H:i:s', time() - $days * 86400);
    }

    private function dateAdd(string $time, string $modifier): string
    {
        return (new \DateTimeImmutable($time, new \DateTimeZone('UTC')))->modify($modifier)->format('Y-m-d H:i:s');
    }
}
