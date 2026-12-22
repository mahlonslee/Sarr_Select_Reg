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

        $this->assertTrue(str_contains($body, '<table class="table table--sort-select list-blocks list-blocks--thumb cross-list">'), 'One table, desktop and phone alike.');
        $this->assertSame(1, substr_count($body, '<thead>'), 'The headings are still there to be read out.');
        $this->assertTrue(str_contains($body, '<td class="nowrap list-blocks__title"><a href="/crosses/DC-000001">DC-000001</a></td>'));
        $this->assertTrue(str_contains($body, '<td class="list-blocks__count" data-label="Seed Crosses">1</td>'));
        $this->assertTrue(str_contains($body, '<td class="list-blocks__count" data-label="Growouts">1</td>'));
        // DC-1 has no reciprocal: its dash is left out of the block.
        $this->assertTrue(str_contains($body, '<td class="nowrap list-blocks__empty" data-label="Reciprocal">'));
        // Who added it and when: on its own page, not in a phone's block.
        $this->assertSame(2, substr_count($body, '<th scope="col" class="table__sortable list-blocks__lesser"'));
        $this->assertSame(2, substr_count($body, '<td class="nowrap list-blocks__lesser">'));
    }

    public function testTheListFitsA1024PxWindowAsThePlantsListDoes(): void
    {
        // The parents' heading may wrap and "Added" shows only the month, so the
        // eight columns fit the 934 px a 1024 px window leaves (D187, review 3).
        $this->db->run("UPDATE directional_crosses SET created_at = '2026-12-05 20:00:00' WHERE id = 1");
        $body = $this->send('GET', '/crosses')->body();

        $this->assertTrue((bool) preg_match('#<th scope="col" class="table__sortable table__wrap-heading">\s*<a class="sort-link" href="[^"]*">Pod parent × pollen parent</a>#u', $body));
        $this->assertTrue(str_contains($body, '<td class="nowrap list-blocks__lesser">Dec 2026</td>'), 'Added: the month only.');
        $this->assertFalse(str_contains($body, 'Dec 5, 2026'), 'Not the full date: that is on the cross\'s own page.');
    }

    public function testAPhoneSortsWithASortByDropdown(): void
    {
        // D187, as the Plants list (D180): the headings are hidden on a phone (.table--sort-select), the dropdown sorts.
        $body = $this->send('GET', '/crosses', null, [], ['q' => 'flava', 'sort' => 'growouts,parents'])->body();
        $form = substr($body, (int) strpos($body, '<form method="get" action="/crosses" class="sort-select">'));
        $form = substr($form, 0, (int) strpos($form, '</form>'));

        $this->assertTrue(str_contains($form, '<input type="hidden" name="q" value="flava">'), 'It keeps the search.');
        $this->assertTrue(str_contains($form, '<label for="crosses-sort">Sort by</label>'));
        $this->assertSame(12, substr_count($form, '<option '), 'Six columns, each way round.');
        $this->assertTrue(str_contains($form, '<option value="growouts" selected>Growouts (fewest first)</option>'), 'The main column of the order in use.');
        $this->assertSame(1, substr_count($form, ' selected>'));
        $this->assertTrue(str_contains($form, '>Added by (A to Z)</option>'), 'Columns a phone leaves out can still sort it.');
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
            '.list-blocks--thumb:has(.table__thumb .list-thumb) tbody tr {',
            '.list-blocks--thumb td.table__thumb {',
        ] as $rule) {
            $this->assertTrue(str_contains($phone, $rule), $rule);
        }
        $this->assertSame(0, preg_match('/\.list-blocks[ ,{.:\[-]/', str_replace($phone, '', $css)), 'Desktop is unchanged: no rule for these lists outside the phone block.');
    }
}
