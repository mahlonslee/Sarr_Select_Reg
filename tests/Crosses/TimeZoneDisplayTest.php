<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Crosses;

use SarrSelectReg\Users\UserRepository;

/**
 * Whole requests: pages show stored UTC times in the viewer's time zone (D13),
 * and the time zone can be chosen on My account.
 *
 * The test site default is America/Los_Angeles (see ControllerTestCase::app()).
 */
final class TimeZoneDisplayTest extends ControllerTestCase
{
    /** 03:30 UTC on 6 December: still 5 December in Los Angeles, already 6 December in London. */
    private const ADDED_AT_UTC = '2026-12-06 03:30:00';

    public function setUp(): void
    {
        parent::setUp();
        $this->db->updateById('directional_crosses', $this->cross->id, ['created_at' => self::ADDED_AT_UTC]);
    }

    public function testVisitorsAndMembersWithoutAChoiceSeeTheSiteDefault(): void
    {
        $this->assertTrue(str_contains($this->send('GET', $this->cross->path())->body(), 'Dec 5, 2026'), 'visitor');
        $this->assertTrue(str_contains($this->send('GET', $this->cross->path(), $this->grower)->body(), 'Dec 5, 2026'), 'member');
    }

    public function testAMembersOwnChoiceIsUsed(): void
    {
        $response = $this->send('POST', '/account/time-zone', $this->grower, ['time_zone' => 'Europe/London']);
        $this->assertRedirect($response, '/account');

        $grower = (new UserRepository($this->db))->findById($this->grower->id);
        $this->assertSame('Europe/London', $grower->timeZone);

        $body = $this->send('GET', $this->cross->path(), $grower)->body();
        $this->assertTrue(str_contains($body, 'Dec 6, 2026'), 'shown in London time');
        $this->assertFalse(str_contains($body, 'Dec 5, 2026'), 'not in the site default');
    }

    public function testAnUnknownZoneIsRefusedOnTheForm(): void
    {
        $response = $this->send('POST', '/account/time-zone', $this->grower, ['time_zone' => 'Mars/Olympus_Mons']);

        $this->assertSame(422, $response->status());
        $this->assertTrue(str_contains($response->body(), 'Choose a time zone from the list.'));
    }

    public function testAccountPageListsZonesWithTheSiteDefaultFirst(): void
    {
        $body = $this->send('GET', '/account', $this->grower)->body();

        $this->assertTrue(str_contains($body, 'Site default (America/Los_Angeles)'));
        $this->assertTrue(str_contains($body, '<option value="Europe/London"'));
    }

    public function testAStoredZonePhpNoLongerKnowsFallsBackToTheDefault(): void
    {
        $this->db->updateById('users', $this->grower->id, ['time_zone' => 'Old/Renamed_Zone']);
        $grower = (new UserRepository($this->db))->findById($this->grower->id);

        $response = $this->send('GET', $this->cross->path(), $grower);
        $this->assertSame(200, $response->status());
        $this->assertTrue(str_contains($response->body(), 'Dec 5, 2026'));
    }
}
