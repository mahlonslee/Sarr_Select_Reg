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

    /**
     * D200: up to 767 px (a phone held sideways too) the Plants list and the
     * lists in blocks are blocks, and the "Sort by" dropdown stands in for
     * the headings; from 768 px they are tables again. The rules sit in one
     * block of their own, after the phone block that makes wide tables
     * scroll (which the lists in blocks undo).
     */
    public function testTheListsAreBlocksUpTo767Px(): void
    {
        $css = self::css();
        $start = strpos($css, '@media (max-width: 767px) {');
        $this->assertTrue($start !== false, 'A block for up to 767 px.');
        $block = explode("\n}\n", substr($css, (int) $start), 2)[0];

        foreach (['.table.table--sort-select thead {', '.sort-select {', '.plant-list tr {', '.list-blocks tbody tr {', '.table.home-growouts thead {'] as $rule) {
            $this->assertTrue(str_contains($block, $rule), $rule);
        }

        $phone = (int) strpos($css, '@media (max-width: 700px) {' . "\n    /* The header");
        $this->assertTrue($phone > 0 && $phone < $start, 'The wide-table rule comes first, so the blocks undo it.');
    }

    private static function css(): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/css/site.css');
    }
}
