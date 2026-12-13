<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Crosses;

/**
 * The Crosses and Growers lists on a phone (D181, W3-10): one table at every
 * width, which the phone rules of site.css (.list-blocks) show as one block
 * per row, as the Plants list does. Each cell that needs it carries its
 * column's name (data-label), a dash-only cell and the "Added" columns are
 * marked to be left out, and the search box of the Crosses list holds a
 * short example with the full hint under it (W3-12).
 *
 * The Growers list's own rows are checked in tests/Growers/GrowersListTest.php.
 */
final class CrossListBlocksTest extends ControllerTestCase
{
    public function testEachCrossIsMarkedUpForItsPhoneBlock(): void
    {
        $body = $this->send('GET', '/crosses')->body();

        $this->assertTrue(str_contains($body, '<table class="table list-blocks list-blocks--thumb">'), 'One table, desktop and phone alike.');
        $this->assertSame(1, substr_count($body, '<thead>'), 'The headings are still there to be read out.');
        $this->assertTrue(str_contains($body, '<td class="nowrap list-blocks__title"><a href="/crosses/DC-000001">DC-000001</a></td>'));
        $this->assertTrue(str_contains($body, '<td class="list-blocks__count" data-label="Seed Crosses">1</td>'));
        $this->assertTrue(str_contains($body, '<td class="list-blocks__count" data-label="Growouts">1</td>'));
        // DC-1 has no reciprocal: its dash is left out of the block.
        $this->assertTrue(str_contains($body, '<td class="nowrap list-blocks__empty" data-label="Reciprocal">'));
        // Who added it and when: on its own page, not in a phone's block.
        $this->assertSame(2, substr_count($body, '<th class="table__sortable list-blocks__lesser"'));
        $this->assertSame(2, substr_count($body, '<td class="nowrap list-blocks__lesser">'));
    }

    public function testTheSearchBoxHoldsAShortExampleAndTheFullHintIsUnderIt(): void
    {
        $body = $this->send('GET', '/crosses')->body();

        $this->assertTrue(str_contains($body, 'placeholder="ID or parent" aria-describedby="crosses-search-hint"'));
        $this->assertTrue((bool) preg_match(
            '#<p class="muted small search-hint" id="crosses-search-hint">\s*A record\'s ID \(DC-4, SC-4, GO-4 or SARR-4\) or part of a parent\'s name\.#',
            $body
        ));
    }

    public function testTheBlocksAreForPhonesOnly(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/css/site.css');
        $phone = explode('@media (max-width: 500px)', explode('@media (max-width: 700px)', $css, 2)[1], 2)[0];

        foreach ([
            '.table-scroll .table.list-blocks:not(.table--stack) {',
            '.list-blocks tbody tr {',
            '.list-blocks td[data-label]::before {',
            '.list-blocks .list-blocks__empty,',
            '.list-blocks--thumb tbody tr {',
            '.list-blocks--thumb td.table__thumb {',
        ] as $rule) {
            $this->assertTrue(str_contains($phone, $rule), $rule);
        }
        $this->assertSame(0, preg_match('/\.list-blocks[ ,{.:\[-]/', str_replace($phone, '', $css)), 'Desktop is unchanged: no rule for these lists outside the phone block.');
    }
}
