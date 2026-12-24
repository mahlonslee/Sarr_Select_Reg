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
    public function testInvisibleCharactersAreFoundAndOrdinaryNamesAreNot(): void
    {
        foreach (["Gus\u{200B} Grower", "Gus\u{202E}Grower", "Gus\u{00AD}", "\u{3164}\u{3164}", "\u{2800}x", "Gus\x07"] as $text) {
            $this->assertTrue(Text::hasInvisible($text), bin2hex($text));
        }
        foreach (['Gus Grower', "Zoë O’Brien-Núñez", '山田 太郎', 'Ольга', 'محمد', 'Bog 🌱'] as $text) {
            $this->assertFalse(Text::hasInvisible($text), $text);
        }
    }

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
