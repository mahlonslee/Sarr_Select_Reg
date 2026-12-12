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
