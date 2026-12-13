<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Pages;

use SarrSelectReg\Tests\TestCase;

/**
 * Two layout rules of site.css from the third browser review (wave 6,
 * batch Y3), checked in the file because no browser runs in the tests.
 */
final class WideListsTest extends TestCase
{
    /**
     * R3-17: a report's row of photos is a positioned box, so the hidden
     * "Edit photo N" words (position: absolute) stay inside its sideways
     * scroll instead of making a plant's page wider than a phone.
     */
    public function testAReportsPhotoRowHoldsItsHiddenWords(): void
    {
        $this->assertTrue((bool) preg_match('/\n\.photo-strip--row \{[^}]*position: relative;/', self::css()));
    }

    /**
     * R3-19: on a tablet held upright (701 to 980 px) the Plants and Crosses
     * lists leave out the columns a record's own page has, and the stage
     * pill's cell takes a little less room.
     */
    public function testATabletLeavesOutTheLesserColumnsOfThePlantsAndCrossesLists(): void
    {
        $this->assertTrue((bool) preg_match(
            '/@media \(min-width: 701px\) and \(max-width: 980px\) \{\s*\.plant-list \.table__lesser,\s*\.cross-list \.list-blocks__lesser \{\s*display: none;\s*\}\s*'
            . '\.plant-list \.plant-list__stage \{\s*min-width: 7\.5em;\s*\}\s*\}/',
            self::css()
        ));
    }

    private static function css(): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/css/site.css');
    }
}
