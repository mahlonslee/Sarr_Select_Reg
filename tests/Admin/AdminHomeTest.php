<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Admin;

use SarrSelectReg\Settings\Setting;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * Admin home and the Admin menu (wave 6, batch Y3): the reminder that the
 * Privacy page does not yet say how to reach an Admin (R3-6), and
 * "Varieties" in the Admin menu (R3-9).
 */
final class AdminHomeTest extends ControllerTestCase
{
    private const REMINDER = 'The Privacy page does not yet say how to reach an Admin.';

    public function testAdminHomeRemindsWhileHowToReachAnAdminHasItsDefault(): void
    {
        $page = $this->send('GET', '/admin', $this->admin)->body();

        $this->assertTrue(str_contains($page, self::REMINDER));
        $this->assertTrue(str_contains($page, 'href="/admin/settings#setting-' . Setting::AdminContact->number() . '"'), 'It links to the setting itself.');
    }

    public function testTheReminderGoesOnceTheSettingIsWritten(): void
    {
        $this->app()->settingsAdminService()->save($this->admin, [Setting::AdminContact->value => 'Write to the Admins through the forum.']);

        $this->assertFalse(str_contains($this->send('GET', '/admin', $this->admin)->body(), self::REMINDER));
    }

    public function testTheAdminMenuHasVarietiesAfterDropdownListsMarkedOnItsPage(): void
    {
        $page = $this->send('GET', '/admin/variety-matches', $this->admin)->body();

        $this->assertTrue((bool) preg_match('#>Dropdown lists</a>\s*<a href="/admin/variety-matches" class="sub-nav__link is-current"\s*aria-current="page">Varieties</a>#', $page), 'After Dropdown lists, and marked.');
        $home = $this->send('GET', '/admin', $this->admin)->body();
        $this->assertTrue(str_contains($home, '<a href="/admin/variety-matches" class="sub-nav__link"'), 'Not marked on another page.');
    }
}
