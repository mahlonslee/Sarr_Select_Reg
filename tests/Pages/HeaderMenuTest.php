<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Pages;

use SarrSelectReg\Pages\Navigation;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * The header's two menus (D185): the main menu under the site's name, and the
 * member's own pages (My collection, My requests, My suggestions) under their
 * name, so the main menu of a Moderator or Admin stays on one line.
 */
final class HeaderMenuTest extends ControllerTestCase
{
    private const MENU = [
        ['path' => '/',      'label' => 'Home',  'show' => 'everyone'],
        ['path' => '/my/a',  'label' => 'My A',  'show' => 'signed_in', 'menu' => 'account'],
        ['path' => '/my/b',  'label' => 'My B',  'show' => 'signed_in', 'menu' => 'account', 'count' => 'b'],
        ['path' => '/about', 'label' => 'About', 'show' => 'everyone', 'count' => 'about'],
    ];

    public function testEachItemSaysWhichMenuItIsIn(): void
    {
        $counts = ['b' => fn (): int => 2, 'about' => fn (): int => 1];
        $visible = Navigation::visibleItems(self::MENU, $this->grower, $counts);

        $this->assertSame(['/', '/about'], array_keys(Navigation::itemsOf($visible, Navigation::MAIN)));
        $this->assertSame(['/my/a', '/my/b'], array_keys(Navigation::itemsOf($visible, Navigation::ACCOUNT)));
        $this->assertSame('My B (2)', $visible['/my/b']['label']);
        $this->assertSame('My A', $visible['/my/a']['label']);
        // The name shows only what waits in the member's own menu.
        $this->assertSame(2, Navigation::waitingIn($visible, Navigation::ACCOUNT));

        $this->assertSame([], Navigation::itemsOf(Navigation::visibleItems(self::MENU, null, $counts), Navigation::ACCOUNT));
    }

    public function testAnUnknownMenuIsAMistakeInTheConfig(): void
    {
        $this->assertThrows(\InvalidArgumentException::class, fn () => Navigation::visibleItems(
            [['path' => '/', 'label' => 'Home', 'show' => 'everyone', 'menu' => 'side']],
            null
        ));
    }

    public function testCrossesIsTheCurrentItemOnEveryCrossLevel(): void
    {
        foreach (['/crosses', '/crosses/DC-000001', '/seed-crosses/SC-000001', '/growouts/GO-000001'] as $path) {
            $mainMenu = self::between($this->send('GET', $path)->body(), '<nav id="main-nav"', '</nav>');
            $this->assertSame(1, substr_count($mainMenu, 'aria-current="page"'), $path);
            $this->assertSame(1, preg_match('/aria-current="page"\s*>Crosses</', $mainMenu), $path);
        }
    }

    public function testTheMembersPagesAreUnderTheirNameNotInTheMainMenu(): void
    {
        $page = $this->send('GET', '/about', $this->moderator)->body();
        $mainMenu = self::between($page, '<nav id="main-nav"', '</nav>');
        $ownMenu = self::between($page, '<details class="account-menu"', '</details>');

        foreach (['/my/collection', '/my/requests', '/my/suggestions'] as $path) {
            $this->assertFalse(str_contains($mainMenu, 'href="' . $path . '"'), "$path is not in the main menu.");
            $this->assertTrue(str_contains($ownMenu, 'href="' . $path . '"'), "$path is under the name.");
        }
        $this->assertTrue(str_contains($ownMenu, '>Mo Moderator'), 'The name opens the menu.');
        $this->assertTrue(str_contains($ownMenu, 'href="/account"'), 'My account heads it.');
        $this->assertTrue(str_contains($mainMenu, 'href="/reviews"'), 'Reviews stays in the main menu.');
    }

    public function testTheCurrentPageIsMarkedInTheMembersMenu(): void
    {
        $ownMenu = self::between($this->send('GET', '/my/collection', $this->grower)->body(), '<details class="account-menu"', '</details>');

        $this->assertTrue(str_contains($ownMenu, 'class="account-menu__link is-current"'));
        $this->assertSame(1, substr_count($ownMenu, 'aria-current="page"'));
    }

    public function testAVisitorHasNoMenuOfTheirOwn(): void
    {
        $page = $this->send('GET', '/about')->body();

        $this->assertFalse(str_contains($page, 'account-menu'));
        $this->assertTrue(str_contains($page, 'href="/sign-in"'));
    }

    public function testTheMenusAreWiredToTheirScripts(): void
    {
        $page = $this->send('GET', '/about', $this->grower)->body();

        $this->assertTrue(str_contains($page, 'data-account-menu'), 'menu.js finds the member\'s menu.');
        $script = (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/js/menu.js');
        $this->assertTrue(str_contains($script, '[data-account-menu]'));
    }

    public function testAFirstVisitFollowsTheDevicesLightOrDarkSetting(): void
    {
        $script = (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/js/theme.js');

        $this->assertTrue(str_contains($script, "matchMedia('(prefers-color-scheme: dark)')"));
        // The visitor's own choice still wins: it is read first.
        $this->assertTrue(str_contains($script, 'savedTheme() || deviceTheme()'));
    }

    /** The part of $html from $start up to the first $end after it. */
    private static function between(string $html, string $start, string $end): string
    {
        $from = strpos($html, $start);
        if ($from === false) {
            return '';
        }

        return substr($html, $from, (int) strpos($html, $end, $from) - $from);
    }
}
