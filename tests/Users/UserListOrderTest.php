<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Users;

use SarrSelectReg\Tests\Crosses\ControllerTestCase;
use SarrSelectReg\Users\Role;
use SarrSelectReg\Users\UserRepository;

/**
 * Admin > Users lists names in natural order, "User 2" before "User 10" (D185,
 * W3-11), and shows its dates in the style people read; the change log keeps
 * the YYYY-MM-DD style (D185, W3-4).
 */
final class UserListOrderTest extends ControllerTestCase
{
    private UserRepository $users;

    public function setUp(): void
    {
        parent::setUp();
        $this->users = new UserRepository($this->db);
        foreach (['Load User 10', 'Load User 2', 'load user 1', 'Load User 100'] as $n => $name) {
            $this->users->create($name, "load$n@example.org", self::unusedPasswordHash(), Role::Grower);
        }
        $this->users->create('Load User 3', 'load-mod@example.org', self::unusedPasswordHash(), Role::Moderator);
    }

    public function testNamesAreInNaturalOrderWithinEachRole(): void
    {
        $names = array_map(fn ($user): string => $user->displayName, $this->users->approved('load', 10, 0));

        // The Moderator first, as before; then the Growers by number, case ignored.
        $this->assertSame(['Load User 3', 'load user 1', 'Load User 2', 'Load User 10', 'Load User 100'], $names);
    }

    public function testAPageIsCutFromTheWholeOrder(): void
    {
        $names = array_map(fn ($user): string => $user->displayName, $this->users->approved('load', 2, 2));

        $this->assertSame(['Load User 2', 'Load User 10'], $names);
        $this->assertSame([], $this->users->approved('load', 10, 50), 'Past the end: nothing.');
    }

    public function testEveryAccountIsInTheSameOrder(): void
    {
        $growers = array_values(array_filter(
            array_map(fn ($user): string => $user->displayName, $this->users->all()),
            fn (string $name): bool => stripos($name, 'load user 1') === 0 || $name === 'Load User 2'
        ));

        $this->assertSame(['load user 1', 'Load User 2', 'Load User 10', 'Load User 100'], $growers);
        $this->assertSame('Ada Admin', $this->users->all()[0]->displayName, 'Admins first.');
    }

    public function testThePageShowsTheSameOrder(): void
    {
        $page = $this->send('GET', '/admin/users', $this->admin, [], ['q' => 'load'])->body();

        $at = fn (string $name): int => (int) strpos($page, ' of ' . $name . '</span>');
        $this->assertTrue($at('load user 1') > 0, 'The names are on the page.');
        $this->assertTrue($at('load user 1') < $at('Load User 2') && $at('Load User 2') < $at('Load User 10') && $at('Load User 10') < $at('Load User 100'));
    }

    /** Both lists sort with Core\NaturalOrder, numbers inside a name too. */
    public function testTheGrowersListHasTheSameOrder(): void
    {
        $this->users->create('Load User 2 Acre 10', 'acre10@example.org', self::unusedPasswordHash(), Role::Grower);
        $this->users->create('Load User 2 Acre 9', 'acre9@example.org', self::unusedPasswordHash(), Role::Grower);
        $expected = ['load user 1', 'Load User 2', 'Load User 2 Acre 9', 'Load User 2 Acre 10', 'Load User 10', 'Load User 100'];

        $admin = array_map(fn ($user): string => $user->displayName, $this->users->approved('load', 20, 1));
        $this->assertSame($expected, $admin, 'Admin > Users, after its Moderator.');

        // Growers lists only members with something under their name, so each gets a cross.
        foreach ($this->users->approved('load', 20, 1) as $member) {
            $this->app()->directionalCrossService()->create($member, ['pod_parent' => "S. flava {$member->id}", 'pollen_parent' => 'S. minor'], []);
        }
        $page = $this->send('GET', '/growers')->body();
        preg_match_all('#href="/growers/\d+"[^>]*>\s*(load user[^<]*?)\s*</a>#i', $page, $links);
        $this->assertSame($expected, $links[1], 'Growers.');
    }

    public function testDatesAreForPeopleOnTheListAndYearFirstInTheChangeLog(): void
    {
        $readable = '/\b[A-Z][a-z]{2} \d{1,2}, \d{4}\b/';
        $yearFirst = '/\b\d{4}-\d{2}-\d{2} \d{2}:\d{2}\b/';

        $list = $this->send('GET', '/admin/users', $this->admin)->body();
        $this->assertSame(1, preg_match($readable, $list), 'Joined, as "Dec 12, 2026".');
        $this->assertSame(0, preg_match('/\b\d{4}-\d{2}-\d{2}\b/', $list), 'No YYYY-MM-DD date on the list.');

        $log = $this->send('GET', '/admin/change-log', $this->admin)->body();
        $this->assertSame(1, preg_match($yearFirst, $log), 'The change log keeps YYYY-MM-DD HH:MM.');
    }
}
