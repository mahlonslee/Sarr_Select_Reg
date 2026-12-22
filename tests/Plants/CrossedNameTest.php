<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Plants;

use SarrSelectReg\Plants\CrossedName;
use SarrSelectReg\Tests\TestCase;

/** How a plant's name is read as a cross, and how much of the plant a word in it speaks for (D205). */
final class CrossedNameTest extends TestCase
{
    public function testAWordSpeaksForItsPlaceInTheCross(): void
    {
        $this->assertSame(100.0, $this->spokenFor('Flava Ornata', 'Ornata'));
        $this->assertSame(50.0, $this->spokenFor('Flava Goldie x Flava Ornata', 'Ornata'));
        $this->assertSame(50.0, $this->spokenFor('Flava Goldie × Flava Ornata', 'Ornata'));
        $this->assertSame(25.0, $this->spokenFor('(Flava Ornata x Leucophylla) x Leucophylla', 'Ornata'));
        $this->assertSame(12.5, $this->spokenFor('((A x Ornata) x C) x D', 'Ornata'));
        $this->assertSame(0.0, $this->spokenFor('Flava x Purpurea', 'Ornata'));
    }

    public function testTheSidesThatHoldItAreAddedUp(): void
    {
        $this->assertSame(100.0, $this->spokenFor('Ornata Red x Ornata Gold', 'Ornata'));
        $this->assertSame(75.0, $this->spokenFor('(Ornata x Leucophylla) x Ornata', 'Ornata'));
        $this->assertSame(100.0, $this->spokenFor('Ornata Red x Self', 'Ornata'));
    }

    public function testAWordOutsideTheBracketsSpeaksForTheWholePlant(): void
    {
        $this->assertSame(100.0, $this->spokenFor('Flava Ornata (Goldie x Kimber)', 'Ornata'));
        $this->assertSame(50.0, $this->spokenFor('Flava (Ornata x Kimber) PF', 'Ornata'));
        $this->assertSame(100.0, $this->spokenFor('Flava (Ornata)', 'Ornata'));
    }

    public function testSeveralSignsOnOneLevelAreReadLeftToRight(): void
    {
        $this->assertSame(25.0, $this->spokenFor('Ornata x B x C', 'Ornata'));
        $this->assertSame(50.0, $this->spokenFor('A x B x Ornata', 'Ornata'));
    }

    public function testASignWithNothingBesideItIsNoCross(): void
    {
        foreach (['xMoorei Ornata', '×Moorei Ornata', 'x Moorei Ornata', 'S. x moorei Ornata', 'Sarracenia × moorei Ornata', 'Flava Ornata x', 'x (Ornata)'] as $name) {
            $this->assertFalse(CrossedName::of($name)->hasCross(), $name);
            $this->assertSame(100.0, $this->spokenFor($name, 'Ornata'), $name);
        }
        $this->assertTrue(CrossedName::of('x((A x B) x C)')->hasCross());
        // An unknown parent is still a parent.
        $this->assertSame(50.0, $this->spokenFor('Flava Ornata x ?', 'Ornata'));
    }

    public function testAMissingOrStrayBracketIsForgiven(): void
    {
        $this->assertSame(50.0, $this->spokenFor('(Flava Ornata x Kimber', 'Ornata'));
        $this->assertSame(50.0, $this->spokenFor('Flava Ornata x Kimber) PF', 'Ornata'));
        $this->assertSame(100.0, $this->spokenFor(') Ornata (', 'Ornata'));
        $this->assertFalse(CrossedName::of('')->hasCross());
    }

    /** What every place of the word in the name speaks for, together. */
    private function spokenFor(string $name, string $word): float
    {
        preg_match_all('/' . $word . '/', $name, $found, PREG_OFFSET_CAPTURE);

        return CrossedName::of($name)->percentSpokenFor(array_column($found[0], 1));
    }
}
