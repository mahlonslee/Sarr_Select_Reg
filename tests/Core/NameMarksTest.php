<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Core;

use SarrSelectReg\Core\NameMarks;
use SarrSelectReg\Tests\TestCase;

/**
 * The stripping rule for quotation marks in names (D166; NAME_MARKS_PLAN.md
 * section 4), with every tricky name of the owner's sheet that the plan lists.
 */
final class NameMarksTest extends TestCase
{
    public function testTheTrickyNamesOfTheSheetComeOutAsThePlanSays(): void
    {
        $cases = [
            "Flava 'Kimber's Sister'"                                  => "Flava Kimber's Sister",
            "xMoorei 'Wilkerson's Red\""                               => "xMoorei Wilkerson's Red",
            "xMoorei 'Wilkerson's White Knight\" BG"                   => "xMoorei Wilkerson's White Knight BG",
            "x'Dragon Queen'"                                          => 'x Dragon Queen',
            'xMoorei (Leucophylla “Covington” x”Elvis Wilkerson”)'     => 'xMoorei (Leucophylla Covington x Elvis Wilkerson)',
            'x(Oreophila “Centre, AL” X Flava ‘Waccamaw")'             => 'x(Oreophila Centre, AL X Flava Waccamaw)',
            'xSoperii (Alata ‘Night’ X Flava " Waccamaw")'             => 'xSoperii (Alata Night X Flava Waccamaw)',
            'xExcellens (Prometheus” x Leuco HCW F)'                   => 'xExcellens (Prometheus x Leuco HCW F)',
            '(Alata "Night" x Alata "Black Orgel\'s Orchids") FTK'     => "(Alata Night x Alata Black Orgel's Orchids) FTK",
            "Flava 'Bulloch Co BV' X Flava 'Pastel' - Red selections"  => 'Flava Bulloch Co BV X Flava Pastel - Red selections',
            'Flava ‘Goldie’ x Flava Ornata BV “Bulloch Co”'            => 'Flava Goldie x Flava Ornata BV Bulloch Co',
            'Leucophylla "Vigorous,White, Shapely"'                    => 'Leucophylla Vigorous,White, Shapely',
            'x((Doreen’s Colossus x purpurea heterophylla) x Grendel’s Sister) JA' => 'x((Doreen’s Colossus x purpurea heterophylla) x Grendel’s Sister) JA',
        ];
        foreach ($cases as $typed => $plain) {
            $this->assertSame($plain, NameMarks::strip($typed), $typed);
        }
    }

    public function testAnApostropheInsideAWordStays(): void
    {
        $this->assertSame("Kimber's", NameMarks::strip("Kimber's"));
        $this->assertSame('Doreen’s', NameMarks::strip('Doreen’s'));
        // Only a lone hybrid sign starting a word turns it into a mark: Max's keeps its apostrophe.
        $this->assertSame("Max's Red", NameMarks::strip("Max's Red"));
        $this->assertSame('x Big', NameMarks::strip('x’Big’'));
        // × is not a letter, so a mark after it is simply removed (rule 3).
        $this->assertSame('×Big', NameMarks::strip('×’Big’'));
        $this->assertSame("O'Brien 2", NameMarks::strip("O'Brien 2"));
    }

    public function testAMarkBetweenTwoWordsKeepsThemApart(): void
    {
        $this->assertSame('Big Red', NameMarks::strip('Big"Red'));
        $this->assertSame('Big Red', NameMarks::strip('Big‘Red'));
    }

    public function testUnmatchedMarksAndSpacesAreTidied(): void
    {
        $this->assertSame('Hot Lips', NameMarks::strip('  " Hot   Lips  '));
        $this->assertSame('', NameMarks::strip('"\'“”„‘’'));
        $this->assertSame('', NameMarks::strip(''));
        // A possessive at the end of a word cannot be told from a closing mark (section 4).
        $this->assertSame('Jones Red', NameMarks::strip("Jones' Red"));
    }

    public function testStrippingTwiceChangesNothingMore(): void
    {
        foreach (["Flava 'Kimber's Sister'", "x'Dragon Queen'", 'x”Elvis', 'Doreen’s'] as $typed) {
            $once = NameMarks::strip($typed);
            $this->assertSame($once, NameMarks::strip($once), $typed);
        }
    }

    public function testHasSaysWhetherAnyMarkWouldBeTakenOut(): void
    {
        $this->assertTrue(NameMarks::has('Flava "Pastel"'));
        $this->assertTrue(NameMarks::has("x'Dragon Queen'"));
        $this->assertFalse(NameMarks::has("Flava Kimber's  Sister"), 'An apostrophe and spaces are not marks.');
        $this->assertFalse(NameMarks::has(''));
    }
}
