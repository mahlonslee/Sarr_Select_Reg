<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Users;

use SarrSelectReg\Tests\Crosses\ControllerTestCase;
use SarrSelectReg\Users\Approval;
use SarrSelectReg\Users\Role;
use SarrSelectReg\Users\UserAdminController;
use SarrSelectReg\Users\UserRepository;

/**
 * Admin > Users a page at a time, with a search by name or email (D161
 * point 6, from D158 point 3: the list had 306 accounts on one page).
 */
final class UserListPagingTest extends ControllerTestCase
{
    private UserRepository $users;

    public function setUp(): void
    {
        parent::setUp();
        $this->users = new UserRepository($this->db);
        // 60 Growers beside the test's own accounts, so the list runs to a second page.
        for ($i = 1; $i <= 60; $i++) {
            $number = sprintf('%02d', $i);
            $this->users->create("Member $number", "member$number@example.org", self::unusedPasswordHash(), Role::Grower);
        }
    }

    public function testTheListShowsFiftyAccountsAPage(): void
    {
        $approved = $this->users->countApproved('');
        $this->assertTrue($approved > UserAdminController::PER_PAGE, 'The test has more accounts than one page holds.');

        $first = $this->send('GET', '/admin/users', $this->admin)->body();
        $this->assertSame(UserAdminController::PER_PAGE, substr_count($first, '/role"') + 1, 'Fifty rows: every one but the Admin\'s own has a role form.');
        $this->assertTrue(str_contains($first, 'Page 1 of 2'));
        $this->assertTrue(str_contains($first, 'href="/admin/users?page=2"'));

        $second = $this->send('GET', '/admin/users', $this->admin, [], ['page' => '2'])->body();
        $this->assertSame($approved - UserAdminController::PER_PAGE, substr_count($second, '/role?page=2"'), 'The rest, each form keeping the page.');
        $this->assertTrue(str_contains($second, 'Member 60'), 'The last name is on the last page.');
        $this->assertFalse(str_contains($first, 'Member 60'));

        // A page past the end shows the last page.
        $this->assertTrue(str_contains($this->send('GET', '/admin/users', $this->admin, [], ['page' => '9'])->body(), 'Page 2 of 2'));
    }

    public function testTheSearchFindsANameOrAnEmailAndOnlyApprovedAccounts(): void
    {
        $this->users->create('Member Waiting', 'wait@example.org', self::unusedPasswordHash(), Role::Grower, Approval::Waiting);

        $byName = $this->send('GET', '/admin/users', $this->admin, [], ['q' => 'member 1'])->body();
        // Member 10 to 19: ten accounts, on one page.
        $this->assertTrue(str_contains($byName, '10 accounts match “member 1”.'));
        $this->assertFalse(str_contains($byName, 'Member 09'));
        $this->assertFalse(str_contains($byName, 'Page 1 of'), 'One page needs no Previous / Next.');

        $byEmail = $this->send('GET', '/admin/users', $this->admin, [], ['q' => 'member42@'])->body();
        $this->assertTrue(str_contains($byEmail, '1 account matches'));
        $this->assertTrue(str_contains($byEmail, 'Member 42'));

        // The waiting account is in its own list above, not among the search's matches.
        $this->assertSame(0, $this->users->countApproved('Member Waiting'));
        $this->assertSame(1, count($this->users->withApproval(Approval::Waiting)));

        // % and _ are searched for as themselves, not as patterns.
        $this->assertTrue(str_contains($this->send('GET', '/admin/users', $this->admin, [], ['q' => '%'])->body(), 'No account has a name or email matching “%”.'));
        $this->assertSame(0, $this->users->countApproved('member_1'));
    }

    public function testAnActionComesBackToTheSameSearchAndPage(): void
    {
        $member = $this->users->findByEmail('member55@example.org');

        $response = $this->send('POST', '/admin/users/' . $member->id . '/role', $this->admin, ['role' => 'moderator'], ['q' => 'member', 'page' => '2']);
        $this->assertRedirect($response, '/admin/users?q=member&page=2');
        $this->assertSame(Role::Moderator, $this->users->findById($member->id)->role);

        // From page 1 with no search, the plain address, as before.
        $this->assertRedirect($this->send('POST', '/admin/users/' . $member->id . '/role', $this->admin, ['role' => 'grower']), '/admin/users');

        // The search box keeps what was typed, and its links keep the search.
        $page = $this->send('GET', '/admin/users', $this->admin, [], ['q' => 'member'])->body();
        $this->assertTrue(str_contains($page, 'value="member"'));
        $this->assertTrue(str_contains($page, 'href="/admin/users?q=member&amp;page=2"'));
    }

    public function testOnlyAdminsMayOpenTheList(): void
    {
        $this->assertSame(403, $this->send('GET', '/admin/users', $this->moderator, [], ['q' => 'member'])->status());
    }
}
