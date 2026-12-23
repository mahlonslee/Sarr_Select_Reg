<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Growers;

use SarrSelectReg\Growers\GrowerListing;
use SarrSelectReg\Growers\GrowerListOrder;
use SarrSelectReg\Growers\GrowerReader;
use SarrSelectReg\Users\User;

/**
 * Sorting the Growers list by its column headings (D178, as the Plants list,
 * D175): the order is applied in SQL to every listed member before the page
 * is cut; ties are broken by the columns clicked before, then by name; a
 * location or zone the member keeps private sorts as if it were not there;
 * the headings are links with an arrow and aria-sort; the order stays in the
 * page links and the search form.
 *
 * Three listed members (a plant "Shared" picked out by Gus, held by the other two):
 *
 *   Gus Grower   zone USDA 10a, Alabama, shown         joined 2023   4 records, holds Shared
 *   Bea Bog      zone USDA 8a, Georgia, shown          joined 2024   holds Shared, 1 photo
 *   cal Pitcher  zone USDA 0b, "Aaa Secret", hidden    joined 2025   holds Shared, 2 reports
 *
 * cal's hidden zone and location would come first if they were sorted by.
 */
final class GrowersListSortTest extends GrowersTestCase
{
    private User $bea;

    private User $cal;

    public function setUp(): void
    {
        parent::setUp();
        $shared = $this->plant('Shared');
        $this->bea = $this->member('Bea Bog');
        $this->cal = $this->member('cal Pitcher');
        $this->copyOf($shared, $this->bea);
        $this->copyOf($shared, $this->cal);
        $this->report($this->cal);
        $this->report($this->cal);
        $this->photo($this->bea, 'growout', $this->growout->id);

        $profile = 'UPDATE users SET growing_zone = ?, location = ?, show_location = ?, created_at = ? WHERE id = ?';
        $this->db->run($profile, ['USDA 10a', 'Alabama', 1, '2023-05-01 10:00:00', $this->grower->id]);
        $this->db->run($profile, ['USDA 8a', 'Georgia', 1, '2024-05-01 10:00:00', $this->bea->id]);
        $this->db->run($profile, ['USDA 0b', 'Aaa Secret', 0, '2025-05-01 10:00:00', $this->cal->id]);
    }

    public function testWithoutASortTheListIsByName(): void
    {
        $this->assertSame(['Bea Bog', 'cal Pitcher', 'Gus Grower'], $this->listed(''));
    }

    public function testEachColumnSortsTheWholeList(): void
    {
        $this->assertSame(['Gus Grower', 'cal Pitcher', 'Bea Bog'], $this->listed('-name'));
        // As text, "USDA 10a" before "USDA 8a"; cal shows no zone, so is last either way.
        $this->assertSame(['Gus Grower', 'Bea Bog', 'cal Pitcher'], $this->listed('zone'));
        $this->assertSame(['Bea Bog', 'Gus Grower', 'cal Pitcher'], $this->listed('-zone'));
        $this->assertSame(['Gus Grower', 'Bea Bog', 'cal Pitcher'], $this->listed('location'));
        $this->assertSame(['Bea Bog', 'Gus Grower', 'cal Pitcher'], $this->listed('-location'));
        $this->assertSame(['cal Pitcher', 'Bea Bog', 'Gus Grower'], $this->listed('-joined'));
        $this->assertSame(['Gus Grower', 'Bea Bog', 'cal Pitcher'], $this->listed('joined'));
        // A tie is broken by name.
        $this->assertSame(['Gus Grower', 'Bea Bog', 'cal Pitcher'], $this->listed('-records'));
        $this->assertSame(['Bea Bog', 'cal Pitcher', 'Gus Grower'], $this->listed('-holdings'));
        $this->assertSame(['cal Pitcher', 'Bea Bog', 'Gus Grower'], $this->listed('-reports'));
        $this->assertSame(['Bea Bog', 'cal Pitcher', 'Gus Grower'], $this->listed('-photos'));
        $this->assertSame(['Gus Grower', 'cal Pitcher', 'Bea Bog'], $this->listed('photos,-name'));
    }

    public function testAHiddenLocationIsNotGivenAwayByTheOrder(): void
    {
        // Shown, cal's "Aaa Secret" and "USDA 0b" come first.
        $this->db->run('UPDATE users SET show_location = 1 WHERE id = ?', [$this->cal->id]);

        $this->assertSame(['cal Pitcher', 'Gus Grower', 'Bea Bog'], $this->listed('location'));
        $this->assertSame(['cal Pitcher', 'Gus Grower', 'Bea Bog'], $this->listed('zone'));
    }

    public function testEarlierClicksBreakTies(): void
    {
        $this->assertSame(['Gus Grower', 'cal Pitcher', 'Bea Bog'], $this->listed('-holdings,-name'));
        $this->assertSame(['cal Pitcher', 'Bea Bog', 'Gus Grower'], $this->listed('-holdings,-joined'));
    }

    public function testTheOrderIsAppliedBeforeThePageIsCut(): void
    {
        $shared = $this->plant('Shared again');
        foreach (range(1, GrowerReader::PER_PAGE) as $number) {
            $this->copyOf($shared, $this->member(sprintf('Member %03d', $number)));
        }
        $reader = $this->app()->growerReader();

        // 53 listed: by name, Z to A, the three of setUp() are the last.
        $this->assertSame(['Gus Grower', 'cal Pitcher', 'Bea Bog'], $this->names($reader->listed('', 2, GrowerListOrder::from('-name'))['rows']));
        // By a number, counted for every member, not only for those on the first page by name.
        $this->assertSame('cal Pitcher', $reader->listed('', 1, GrowerListOrder::from('-reports'))['rows'][0]->displayName);
        $this->assertSame(['cal Pitcher', 'Bea Bog', 'Gus Grower'], $this->names($reader->listed('', 2, GrowerListOrder::from('records,-name'))['rows']));
    }

    public function testANumberAtTheEndOfANameSortsAsANumber(): void
    {
        // W3-11: "Load User 2" before "Load User 10", as a person counts, not as text.
        $shared = $this->plant('Numbered');
        foreach (['Load User 10', 'load user 2', 'Load User 1', 'Load User 100', 'Load User 007', 'Load User', 'Load Usher 3'] as $name) {
            $this->copyOf($shared, $this->member($name));
        }
        $numbered = ['Load User', 'Load User 1', 'load user 2', 'Load User 007', 'Load User 10', 'Load User 100', 'Load Usher 3'];

        $this->assertSame($numbered, $this->listed('', 'Load'));
        $this->assertSame(array_reverse($numbered), $this->listed('-name', 'Load'));
        // Name breaks a tie under another column in the same order.
        $this->assertSame($numbered, $this->listed('-holdings', 'Load'));
    }

    public function testSortingWorksWithTheSearch(): void
    {
        $this->assertSame(['Bea Bog', 'Gus Grower'], $this->listed('', 'o'));
        $this->assertSame(['Gus Grower', 'Bea Bog'], $this->listed('joined', 'o'));
    }

    public function testTheHeadingsAreLinksThatSortAndShowTheOrder(): void
    {
        $body = $this->page([]);
        // By name: the Name column is the main sort, ascending.
        $this->assertTrue((bool) preg_match('#<th scope="col" class="table__sortable table__wrap-heading" aria-sort="ascending">\s*<a class="sort-link" href="/growers\?sort=-name">Name<span class="sort-link__arrow" aria-hidden="true">▲</span>#u', $body));
        $this->assertTrue(str_contains($body, 'href="/growers?sort=-holdings%2Cname">Plants held</a>'));
        $this->assertTrue(str_contains($body, 'href="/growers?sort=zone%2Cname">Growing zone</a>'));
        // Every column is sortable, and its heading may wrap, so the list fits 768 px (D201).
        $this->assertSame(8, substr_count($body, '<th scope="col" class="table__sortable table__wrap-heading"'), 'Every column is sortable.');
        $this->assertTrue((bool) preg_match('#By name\.\s*<span class="sort-line__hint">Click a column heading to sort by it, and again to reverse it\.</span>#', $body));

        $body = $this->page(['sort' => '-reports,joined']);
        $this->assertTrue(str_contains($body, 'aria-sort="descending"'));
        $this->assertTrue(str_contains($body, 'Joined<span class="sort-link__arrow sort-link__arrow--tie" aria-hidden="true">▲</span>'));
        $this->assertSame(1, substr_count($body, 'aria-sort='));
        $this->assertTrue(str_contains($body, 'Sorted by Reports (most first), then Joined (oldest first).'));
        $this->assertTrue(str_contains($body, '<a href="/growers">By name</a>'));
    }

    public function testAPhoneSortsWithASortByDropdown(): void
    {
        // D187, as the Plants list (D180): the headings are hidden on a phone (.table--sort-select), the dropdown sorts.
        $body = $this->page(['q' => 'b', 'sort' => '-joined']);
        $form = substr($body, (int) strpos($body, '<form method="get" action="/growers" class="sort-select">'));
        $form = substr($form, 0, (int) strpos($form, '</form>'));

        $this->assertTrue(str_contains($form, '<input type="hidden" name="q" value="b">'), 'It keeps the search.');
        $this->assertTrue(str_contains($form, '<label for="growers-sort">Sort by</label>'));
        $this->assertSame(16, substr_count($form, '<option '), 'Eight columns, each way round.');
        $this->assertTrue(str_contains($form, '<option value="-joined" selected>Joined (newest first)</option>'));
        $this->assertSame(1, substr_count($form, ' selected>'));
        // The list's own order selects Name (A to Z).
        $this->assertTrue(str_contains($this->page([]), '<option value="name" selected>Name (A to Z)</option>'));
    }

    public function testTheSortStaysWithTheSearchTheFormAndThePages(): void
    {
        $body = $this->page(['sort' => '-joined', 'q' => 'b']);
        $this->assertTrue(str_contains($body, 'href="/growers?q=b&amp;sort=joined">Joined'));
        $this->assertTrue(str_contains($body, '<input type="hidden" name="sort" value="-joined">'));
        $this->assertTrue(str_contains($body, '<a href="/growers?sort=-joined">Show all</a>'));
        $this->assertTrue(str_contains($body, '<a href="/growers?q=b">By name</a>'));
        $this->assertFalse(str_contains($this->page([]), '<input type="hidden" name="sort"'), 'The default order adds nothing to the forms.');

        $shared = $this->plant('Shared again');
        foreach (range(1, GrowerReader::PER_PAGE) as $number) {
            $this->copyOf($shared, $this->member(sprintf('Member %03d', $number)));
        }
        $this->assertTrue(str_contains($this->page(['sort' => '-joined']), 'href="/growers?sort=-joined&amp;page=2"'));
    }

    public function testAnOddSortInTheAddressIsIgnored(): void
    {
        $this->assertTrue(str_contains($this->page(['sort' => 'name; DROP TABLE users']), 'By name.'));
        $this->assertSame(['Bea Bog', 'cal Pitcher', 'Gus Grower'], $this->listed('email,--id,password_hash'));
    }

    // ---- Helpers --------------------------------------------------------------

    /**
     * The names listed on the first page, in order, for a sort value and a search.
     *
     * @return list<string>
     */
    private function listed(string $sort, string $search = ''): array
    {
        return $this->names($this->app()->growerReader()->listed($search, 1, GrowerListOrder::from($sort))['rows']);
    }

    /**
     * @param list<GrowerListing> $rows
     * @return list<string>
     */
    private function names(array $rows): array
    {
        return array_map(static fn (GrowerListing $row): string => $row->displayName, $rows);
    }

    /** @param array<string, string> $values */
    private function page(array $values): string
    {
        $response = $this->send('GET', '/growers', null, [], $values);
        $this->assertSame(200, $response->status());

        return $response->body();
    }
}
