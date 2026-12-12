<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Core;

use SarrSelectReg\Core\PartialDate;
use SarrSelectReg\Tests\TestCase;

final class PartialDateTest extends TestCase
{
    public function testEmptyInputIsNoDate(): void
    {
        $this->assertSame(null, PartialDate::fromInput('', '', '', true));
    }

    public function testYearMonthAndFullDatesAreStoredAndShown(): void
    {
        $year = PartialDate::fromInput('2024', '', '', false);
        $month = PartialDate::fromInput('2024', '4', '', true);
        $full = PartialDate::fromInput('2024', '4', '5', false);

        $this->assertSame('2024', $year->toStored());
        $this->assertSame('2024', $year->format());
        $this->assertSame('2024-04', $month->toStored());
        $this->assertSame('c. Apr 2024', $month->format());
        $this->assertSame('2024-04-05', $full->toStored());
        $this->assertSame('Apr 5, 2024', $full->format());
    }

    public function testStoredTextRoundTrips(): void
    {
        $date = PartialDate::fromStored('2019-11', true);

        $this->assertSame(2019, $date->year);
        $this->assertSame(11, $date->month);
        $this->assertSame(null, $date->day);
        $this->assertSame('2019-11', $date->toStored());
        $this->assertTrue($date->approximate);
    }

    public function testInvalidDatesAreRefused(): void
    {
        $this->assertThrows(\InvalidArgumentException::class, fn () => PartialDate::fromInput('24', '', '', false));
        $this->assertThrows(\InvalidArgumentException::class, fn () => PartialDate::fromInput('1700', '', '', false));
        $this->assertThrows(\InvalidArgumentException::class, fn () => PartialDate::fromInput('2024', '', '5', false));
        $this->assertThrows(\InvalidArgumentException::class, fn () => PartialDate::fromInput('2024', '13', '', false));
        $this->assertThrows(\InvalidArgumentException::class, fn () => PartialDate::fromInput('2023', '2', '29', false));
        $this->assertThrows(\InvalidArgumentException::class, fn () => PartialDate::fromStored('April 2024', false));
    }

    public function testFromFormArrayReadsTheDateBoxes(): void
    {
        $date = PartialDate::fromFormArray(['year' => '2024', 'month' => '4', 'day' => '', 'approx' => '1']);

        $this->assertSame('c. Apr 2024', $date->format());
        $this->assertSame(null, PartialDate::fromFormArray([]));
        $this->assertSame(null, PartialDate::fromFormArray('not an array'));
        $this->assertThrows(\InvalidArgumentException::class, fn () => PartialDate::fromFormArray(['year' => '24']));
    }

    public function testIsSurelyBeforeComparesOnlyThePartsBothDatesHave(): void
    {
        $year = PartialDate::fromStored('2025', false);
        $april = PartialDate::fromStored('2025-04', false);
        $march = PartialDate::fromStored('2025-03', false);

        $this->assertFalse($year->isSurelyBefore($april));
        $this->assertFalse($april->isSurelyBefore($year));
        $this->assertTrue($march->isSurelyBefore($april));
        $this->assertFalse($april->isSurelyBefore($march));
        $this->assertTrue(PartialDate::fromStored('2024', false)->isSurelyBefore($april));
        $this->assertFalse($april->isSurelyBefore($april));
    }

    public function testToFormArrayGivesTheFormShape(): void
    {
        $this->assertSame(
            ['year' => '2024', 'month' => '4', 'day' => '5', 'approx' => '1'],
            PartialDate::fromInput('2024', '4', '5', true)->toFormArray()
        );
        $this->assertSame(
            ['year' => '2024', 'month' => '', 'day' => '', 'approx' => ''],
            PartialDate::fromInput('2024', '', '', false)->toFormArray()
        );
    }

    public function testLeapDayIsAccepted(): void
    {
        $this->assertSame('2024-02-29', PartialDate::fromInput('2024', '2', '29', false)->toStored());
    }
}
