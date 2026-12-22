<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Crosses;

use SarrSelectReg\Crosses\CrossListOrder;
use SarrSelectReg\Crosses\CrossSearch;
use SarrSelectReg\Crosses\DirectionalCross;
use SarrSelectReg\Crosses\SeedCrossService;

/**
 * Sorting the Crosses list by its column headings (D178, as the Plants list,
 * D175): the order is applied in SQL to the whole list, not to one page; ties
 * are broken by the columns clicked before and then by the ID, newest first;
 * the headings are links with an arrow and aria-sort; the order stays in the
 * page links and the search form.
 *
 * Three crosses (ControllerTestCase gives DC-1 with its Seed Cross and Growout):
 *
 *   DC-1  S. flava × S. purpurea   by Gus Grower   1 Seed Cross, 1 Growout   added 2026-03-01
 *   DC-2  S. alata × S. minor      by Olive Other  2 Seed Crosses            added 2026-01-01
 *   DC-3  S. alata × S. flava      by Gus Grower   none                      added 2026-02-01
 */
final class CrossListSortTest extends ControllerTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $crosses = $this->app()->directionalCrossService();
        $second = $crosses->create($this->otherGrower, ['pod_parent' => 'S. alata', 'pollen_parent' => 'S. minor'], []);
        $crosses->create($this->grower, ['pod_parent' => 'S. alata', 'pollen_parent' => 'S. flava'], []);
        foreach ([1, 2] as $ignored) {
            $this->app()->seedCrossService()->create($this->otherGrower, $second, [
                'made_by' => SeedCrossService::MADE_BY_MEMBER, 'cross_date' => ['year' => '2025'],
            ], []);
        }
        foreach ([1 => '2026-03-01', 2 => '2026-01-01', 3 => '2026-02-01'] as $id => $added) {
            $this->db->run('UPDATE directional_crosses SET created_at = ? WHERE id = ?', [$added . ' 12:00:00', $id]);
        }
    }

    public function testWithoutASortTheListIsNewestFirst(): void
    {
        $this->assertSame([3, 2, 1], $this->listed(''));
    }

    public function testEachSortableColumnSortsTheWholeList(): void
    {
        $this->assertSame([1, 2, 3], $this->listed('id'));
        // Pod parent, then pollen parent.
        $this->assertSame([3, 2, 1], $this->listed('parents'));
        $this->assertSame([1, 2, 3], $this->listed('-parents'));
        $this->assertSame([2, 1, 3], $this->listed('-seed_crosses'));
        // A tie (DC-2 and DC-3 have no Growout) keeps newest first.
        $this->assertSame([1, 3, 2], $this->listed('-growouts'));
        $this->assertSame([3, 2, 1], $this->listed('growouts'));
        $this->assertSame([3, 1, 2], $this->listed('added_by'));
        $this->assertSame([1, 3, 2], $this->listed('-added'));
        $this->assertSame([2, 3, 1], $this->listed('added'));
    }

    public function testEarlierClicksBreakTies(): void
    {
        $this->assertSame([1, 2, 3], $this->listed('-growouts,-added_by'));
        $this->assertSame([1, 3, 2], $this->listed('-growouts,added_by'));
    }

    public function testTheOrderRunsAcrossPagesNotWithinOne(): void
    {
        $search = $this->app()->crossSearch();
        $sort = CrossListOrder::from('-parents');

        $this->assertSame([1, 2], $this->ids($search->crossesNamed('', 1, 2, $sort)['rows']));
        $this->assertSame([3], $this->ids($search->crossesNamed('', 2, 2, $sort)['rows']));
    }

    public function testSortingWorksWithTheSearch(): void
    {
        $this->assertSame([3, 2], $this->listed('', 'alata'));
        $this->assertSame([2, 3], $this->listed('-parents', 'alata'));
    }

    public function testAChosenSortIsKeptAfterAnIdSearchButTheDefaultPutsTheExactCrossFirst(): void
    {
        // DC-3 becomes DC-12, so "2" finds DC-2 and DC-12.
        $this->db->run('UPDATE directional_crosses SET id = 12 WHERE id = 3');

        $this->assertSame([2, 12], $this->listed('', '2'), 'DC-2 first, as D171 has it.');
        $this->assertSame([12, 2], $this->listed('parents', '2'), 'A sort the visitor chose wins.');
    }

    public function testTheHeadingsAreLinksThatSortAndShowTheOrder(): void
    {
        $body = $this->page([]);
        // Newest first: the ID column is the main sort, descending.
        $this->assertTrue(str_contains($body, '<th scope="col" class="table__sortable" aria-sort="descending">'));
        $this->assertTrue(str_contains($body, 'href="/crosses?sort=id">ID<span class="sort-link__arrow" aria-hidden="true">▼</span></a>'));
        $this->assertTrue(str_contains($body, 'href="/crosses?sort=parents%2C-id">Pod parent × pollen parent</a>'));
        $this->assertTrue(str_contains($body, 'href="/crosses?sort=-growouts%2C-id">Growouts</a>'));
        // The photo and Reciprocal columns are not sortable.
        $this->assertTrue(str_contains($body, '<th scope="col">Reciprocal</th>'));
        $this->assertTrue((bool) preg_match('#Newest first\.\s*<span class="sort-line__hint">Click a column heading to sort by it, and again to reverse it\.</span>#', $body));

        $body = $this->page(['sort' => '-seed_crosses,added_by']);
        $this->assertTrue((bool) preg_match('#<th scope="col" class="table__sortable" aria-sort="descending">\s*<a class="sort-link" href="/crosses\?sort=seed_crosses%2Cadded_by">Seed Crosses<span class="sort-link__arrow" aria-hidden="true">▼</span>#u', $body));
        $this->assertTrue(str_contains($body, 'Added by<span class="sort-link__arrow sort-link__arrow--tie" aria-hidden="true">▲</span>'));
        $this->assertSame(1, substr_count($body, 'aria-sort='));
        $this->assertTrue(str_contains($body, 'Sorted by Seed Crosses (most first), then Added by (A to Z).'));
        $this->assertTrue(str_contains($body, '<a href="/crosses">Newest first</a>'));
    }

    public function testTheSortStaysWithTheSearchAndTheForm(): void
    {
        $body = $this->page(['sort' => 'parents', 'q' => 'alata']);
        // A heading keeps the search and goes back to page 1.
        $this->assertTrue(str_contains($body, 'href="/crosses?q=alata&amp;sort=-parents">Pod parent × pollen parent'));
        // The form keeps the sort for a new search; "Show all" clears the search but not the sort.
        $this->assertTrue(str_contains($body, '<input type="hidden" name="sort" value="parents">'));
        $this->assertTrue(str_contains($body, '<a href="/crosses?sort=parents">Show all</a>'));
        // "Newest first" clears the sort but keeps the search.
        $this->assertTrue(str_contains($body, '<a href="/crosses?q=alata">Newest first</a>'));
        $this->assertFalse(str_contains($this->page([]), '<input type="hidden" name="sort"'), 'The default order adds nothing to the forms.');
    }

    public function testTheSortGoesIntoThePageLinks(): void
    {
        // One more than a page of crosses that the search finds, so it has a second page too.
        $crosses = $this->app()->directionalCrossService();
        for ($i = 0; $i <= CrossSearch::PER_PAGE; $i++) {
            $crosses->create($this->grower, ['pod_parent' => 'S. rubra ' . $i, 'pollen_parent' => 'S. minor'], []);
        }

        $this->assertTrue(str_contains($this->page(['sort' => 'parents']), 'href="/crosses?sort=parents&amp;page=2"'));
        $this->assertTrue(str_contains($this->page(['sort' => 'parents', 'q' => 'rubra']), 'href="/crosses?q=rubra&amp;sort=parents&amp;page=2"'));
    }

    public function testAnOddSortInTheAddressIsIgnored(): void
    {
        $this->assertTrue(str_contains($this->page(['sort' => 'id; DROP TABLE directional_crosses']), 'Newest first.'));
        $this->assertSame([3, 2, 1], $this->listed('nonsense,--id,reciprocal'));
    }

    // ---- Helpers --------------------------------------------------------------

    /**
     * The numbers of the crosses listed, in order, for a sort value and a search.
     *
     * @return list<int>
     */
    private function listed(string $sort, string $query = ''): array
    {
        return $this->ids($this->app()->crossSearch()->crossesNamed($query, sort: CrossListOrder::from($sort))['rows']);
    }

    /**
     * @param list<array{cross: DirectionalCross, seed_crosses: int, growouts: int}> $rows
     * @return list<int>
     */
    private function ids(array $rows): array
    {
        return array_map(static fn (array $row): int => $row['cross']->id, $rows);
    }

    /** @param array<string, string> $values */
    private function page(array $values): string
    {
        $response = $this->send('GET', '/crosses', null, [], $values);
        $this->assertSame(200, $response->status());

        return $response->body();
    }
}
