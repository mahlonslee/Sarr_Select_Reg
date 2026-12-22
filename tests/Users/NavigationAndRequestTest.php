<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Users;

use SarrSelectReg\Core\Request;
use SarrSelectReg\Pages\Navigation;
use SarrSelectReg\Tests\TestCase;
use SarrSelectReg\Users\Role;
use SarrSelectReg\Users\User;

/**
 * Who sees which menu items, and the "next page after sign-in" safety check.
 */
final class NavigationAndRequestTest extends TestCase
{
    private const MENU = [
        ['path' => '/',         'label' => 'Home',    'show' => 'everyone'],
        ['path' => '/mine',     'label' => 'Mine',    'show' => 'signed_in'],
        ['path' => '/reviews',  'label' => 'Reviews', 'show' => 'moderator'],
        ['path' => '/admin',    'label' => 'Admin',   'show' => 'admin'],
    ];

    public function testVisitorsSeeOnlyPublicItems(): void
    {
        $this->assertSame(['/'], array_keys(Navigation::visibleItems(self::MENU, null)));
    }

    public function testEachRoleSeesItsItems(): void
    {
        $this->assertSame(['/', '/mine'], array_keys(Navigation::visibleItems(self::MENU, self::user(Role::Grower))));
        $this->assertSame(['/', '/mine', '/reviews'], array_keys(Navigation::visibleItems(self::MENU, self::user(Role::Moderator))));
        $this->assertSame(['/', '/mine', '/reviews', '/admin'], array_keys(Navigation::visibleItems(self::MENU, self::user(Role::Admin))));
    }

    public function testACountWithWordsSaysWhatEachNumberIs(): void
    {
        // "Suggestions" holds two kinds of thing waiting; each number says which (D190).
        $menu = [['path' => '/s', 'label' => 'Suggestions', 'show' => 'signed_in', 'count' => ['open' => 'to decide', 'done' => 'decided']]];
        $label = static fn (int $open, int $done): string => Navigation::visibleItems(
            $menu,
            self::user(Role::Grower),
            ['open' => fn (): int => $open, 'done' => fn (): int => $done]
        )['/s']['label'];

        $this->assertSame('Suggestions (1 to decide)', $label(1, 0));
        $this->assertSame('Suggestions (2 decided)', $label(0, 2));
        $this->assertSame('Suggestions (1 to decide, 2 decided)', $label(1, 2));
        $this->assertSame('Suggestions', $label(0, 0), 'Nothing waiting: the plain label.');

        $both = Navigation::visibleItems($menu, self::user(Role::Grower), ['open' => fn (): int => 1, 'done' => fn (): int => 2]);
        $this->assertSame(3, $both['/s']['waiting'], 'The member\'s name shows them added up.');
    }

    public function testTheAddressKeepsWhatFollowsTheQuestionMark(): void
    {
        $this->assertSame('/account', (new Request('GET', '/account'))->address());
        $address = (new Request('GET', '/corrections/new', ['kind' => 'plant', 'q' => 'big red & co']))->address();
        $this->assertSame('/corrections/new?kind=plant&q=big+red+%26+co', $address);
        $this->assertSame($address, (new Request('GET', '/sign-in', ['next' => $address]))->safeNextPath('/'));
    }

    public function testNextPathMustStayInsideTheSite(): void
    {
        $next = static fn (string $value): string => (new Request('GET', '/sign-in', ['next' => $value]))->safeNextPath('/');

        $this->assertSame('/account', $next('/account'));
        $this->assertSame('/', $next('https://evil.example.com/'));
        $this->assertSame('/', $next('//evil.example.com/'));
        $this->assertSame('/', $next('/\\evil.example.com'));
        // Browsers drop tabs and line breaks, which would turn these into "//evil.example.com".
        $this->assertSame('/', $next("/\t/evil.example.com"));
        $this->assertSame('/', $next("/\r\n/evil.example.com"));
        $this->assertSame('/', $next('/ /evil.example.com'));
        $this->assertSame('/', $next("/account\x7F"));
        $this->assertSame('/crosses?q=flava', $next('/crosses?q=flava'));
    }

    private static function user(Role $role): User
    {
        return new User(1, 'Test', 't@example.org', $role, null, false, null, false, null, '2026-01-01 00:00:00', null);
    }
}
