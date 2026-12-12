<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Core;

use SarrSelectReg\Core\LocalTime;
use SarrSelectReg\Core\View;
use SarrSelectReg\Tests\TestCase;

/**
 * Showing stored UTC times in a person's time zone (DECISIONS D13).
 */
final class LocalTimeTest extends TestCase
{
    public function testUtcTimesAreShownInTheChosenZone(): void
    {
        // 03:30 UTC on 6 December is still the evening of 5 December in Los Angeles (UTC-8).
        $losAngeles = new LocalTime('America/Los_Angeles');
        $this->assertSame('2026-12-05', $losAngeles->date('2026-12-06 03:30:00'));
        $this->assertSame('2026-12-05 19:30 PST', $losAngeles->dateTime('2026-12-06 03:30:00'));

        // Summer time is applied too (PDT is UTC-7).
        $this->assertSame('2026-07-01 05:00 PDT', $losAngeles->dateTime('2026-07-01 12:00:00'));

        $tokyo = new LocalTime('Asia/Tokyo');
        $this->assertSame('2026-12-06', $tokyo->date('2026-12-05 20:00:00'));
    }

    public function testALocalDayBeginsAtItsOwnMidnight(): void
    {
        $losAngeles = new LocalTime('America/Los_Angeles');
        $this->assertSame('2026-12-05 08:00:00', $losAngeles->startOfDayUtc('2026-12-05'));
        $this->assertSame('2026-12-06 08:00:00', $losAngeles->startOfDayUtc('2026-12-05', 1));
        // Summer time: midnight is seven hours behind UTC.
        $this->assertSame('2026-07-01 07:00:00', $losAngeles->startOfDayUtc('2026-07-01'));
        $this->assertSame('2026-12-04 15:00:00', (new LocalTime('Asia/Tokyo'))->startOfDayUtc('2026-12-05'));

        // Only a real date written YYYY-MM-DD is read.
        foreach (['', '2026-02-31', '5 Dec 2026', '2026-12-5', '2026-12-05 10:00'] as $text) {
            $this->assertSame(null, $losAngeles->startOfDayUtc($text), "'$text'");
        }
    }

    public function testOnlyKnownZonesAreAccepted(): void
    {
        $this->assertTrue(LocalTime::isKnownZone('Europe/London'));
        $this->assertTrue(LocalTime::isKnownZone('UTC'));
        $this->assertFalse(LocalTime::isKnownZone('Mars/Olympus_Mons'));
        $this->assertFalse(LocalTime::isKnownZone(''));
        $this->assertThrows(\InvalidArgumentException::class, fn () => new LocalTime('Mars/Olympus_Mons'));
        $this->assertThrows(\InvalidArgumentException::class, fn () => (new LocalTime('UTC'))->date('5 Dec 2026'));
    }

    public function testZonesAreGroupedByRegion(): void
    {
        $groups = LocalTime::zonesByRegion();

        $this->assertTrue(in_array('America/Los_Angeles', $groups['America'], true));
        $this->assertSame(['UTC'], $groups['UTC']);
    }

    public function testViewHelpersUseTheViewersZoneAndHandleNull(): void
    {
        $view = new View(__DIR__, __DIR__, '', new LocalTime('America/Los_Angeles'));
        $this->assertSame('2026-12-05', $view->localDate('2026-12-06 03:30:00'));
        $this->assertSame('—', $view->localDate(null));
        $this->assertSame('—', $view->localDateTime(null));

        // Without a zone the View shows UTC.
        $utcView = new View(__DIR__, __DIR__, '');
        $this->assertSame('2026-12-06', $utcView->localDate('2026-12-06 03:30:00'));
    }
}
