<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Core;

use SarrSelectReg\Core\Text;
use SarrSelectReg\Tests\TestCase;

/**
 * Core\Text: tidying typed text, and writing a count as people read it (D180).
 */
final class TextTest extends TestCase
{
    public function testOneLineJoinsEveryRunOfSpaceIntoOne(): void
    {
        $this->assertSame('Red Tube Flava', Text::oneLine("  Red \t Tube\r\nFlava  "));
    }

    public function testManyLinesKeepsLineBreaksAsNewLines(): void
    {
        $this->assertSame("First line\nSecond line", Text::manyLines("  First line\r\nSecond line \r"));
    }

    public function testNumberPutsACommaBetweenEachGroupOfThreeDigits(): void
    {
        $this->assertSame('0', Text::number(0));
        $this->assertSame('999', Text::number(999));
        $this->assertSame('1,000', Text::number(1000));
        $this->assertSame('10,000', Text::number(10000));
        $this->assertSame('13,500', Text::number(13500));
        $this->assertSame('1,234,567', Text::number(1234567));
        $this->assertSame('-1,234', Text::number(-1234));
    }
}
