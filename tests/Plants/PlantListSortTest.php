<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Plants;

use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Plants\PlantSearch;
use SarrSelectReg\Plants\Stage;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * Sorting the Plants list by its column headings (D175, walk-through item P1):
 * the order is applied in SQL to the whole list, not to one page; ties are
 * broken by the columns clicked before and then by the ID; a missing value
 * goes last; the headings are links with an arrow and aria-sort; the order
 * stays in the page links and the filter form.
 *
 * Five plants, entered in this order (so SARR-000001 is the oldest):
 *
 *   Bravo    Candidate               from the sample Growout (S. flava × S. purpurea)
 *   alpha    Individual Plant Record direct entry, no parents
 *   (none)   Select                  direct entry, no parents
 *   Charlie  Candidate               direct entry, no parents
 *   Alpha    Individual Plant Record direct entry, no parents
 */
final class PlantListSortTest extends ControllerTestCase
{
    /** @var array<string, Plant> by the label used in these tests */
    private array $plants = [];

    public function setUp(): void
    {
        parent::setUp();
        $this->plants['Bravo'] = $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Bravo'], []);
        $this->plants['alpha'] = $this->direct('alpha');
        $this->plants['none'] = $this->direct(null);
        $this->plants['Charlie'] = $this->direct('Charlie');
        $this->plants['Alpha'] = $this->direct('Alpha');
        $this->setStage('Bravo', Stage::Candidate);
        $this->setStage('none', Stage::Select);
        $this->setStage('Charlie', Stage::Candidate);
    }

    public function testWithoutASortTheListIsNewestFirst(): void
    {
        $this->assertSame(['Alpha', 'Charlie', 'none', 'alpha', 'Bravo'], $this->listed(''));
    }

    public function testEachSortableColumnSortsTheWholeList(): void
    {
        $this->assertSame(['Bravo', 'alpha', 'none', 'Charlie', 'Alpha'], $this->listed('id'));
        // Case does not matter, the newer of two equal names comes first, and no name goes last.
        $this->assertSame(['Alpha', 'alpha', 'Bravo', 'Charlie', 'none'], $this->listed('name'));
        $this->assertSame(['Charlie', 'Bravo', 'Alpha', 'alpha', 'none'], $this->listed('-name'), 'No name is last either way.');
        $this->assertSame(['none', 'Charlie', 'Bravo', 'Alpha', 'alpha'], $this->listed('-stage'));
        $this->assertSame(['Alpha', 'alpha', 'Charlie', 'Bravo', 'none'], $this->listed('stage'));
        // The one plant from a Growout and a recorded cross first; the rest, with none, after it.
        $this->assertSame('Bravo', $this->listed('from')[0]);
        $this->assertSame('Bravo', $this->listed('-from')[0]);
        $this->assertSame('Bravo', $this->listed('parents')[0]);
        $this->assertSame(['Alpha', 'Charlie', 'none', 'alpha', 'Bravo'], $this->listed('-added'));
        $this->assertSame(5, count($this->listed('added_by')));
    }

    public function testEarlierClicksBreakTiesAndTheIdBreaksTheRest(): void
    {
        // By stage, and by name inside each stage.
        $this->assertSame(['Alpha', 'alpha', 'Bravo', 'Charlie', 'none'], $this->listed('stage,name'));
        $this->assertSame(['Alpha', 'alpha', 'Charlie', 'Bravo', 'none'], $this->listed('stage,-name'));
        // With no tie-breaker named, the newest of a tie comes first.
        $this->assertSame(['Alpha', 'alpha'], array_slice($this->listed('stage'), 0, 2));
    }

    public function testTheOrderRunsAcrossPagesNotWithinOne(): void
    {
        $search = $this->app()->plantSearch();
        $filter = $search->filterFrom(['sort' => 'name']);

        $first = $search->plantsListed($filter, 1, 2)['rows'];
        $second = $search->plantsListed($filter, 2, 2)['rows'];
        $this->assertSame(['Alpha', 'alpha', 'Bravo', 'Charlie'], array_map(
            static fn (Plant $plant): ?string => $plant->name,
            [...$first, ...$second]
        ));
    }

    public function testSortingWorksWithTheFilters(): void
    {
        $this->assertSame(['Bravo', 'Charlie'], $this->listed('name', ['stage' => 'candidate']));
        $this->assertSame(['Charlie', 'Bravo'], $this->listed('-name', ['stage' => 'candidate']));
        $this->assertSame(['alpha', 'Alpha'], $this->listed('id', ['q' => 'alpha']));
    }

    public function testAChosenSortIsKeptAfterAnIdSearchButTheDefaultPutsTheExactPlantFirst(): void
    {
        // Charlie becomes SARR-000012, so "2" finds SARR-000002 (alpha) and SARR-000012.
        $this->db->run('UPDATE plants SET id = 12 WHERE id = ?', [$this->plants['Charlie']->id]);

        $this->assertSame(['alpha', 'Charlie'], $this->listed('', ['q' => '2']), 'SARR-000002 first, as D171 has it.');
        $this->assertSame(['Charlie', 'alpha'], $this->listed('-name', ['q' => '2']), 'A sort the visitor chose wins.');
    }

    public function testTheHeadingsAreLinksThatSortAndShowTheOrder(): void
    {
        $body = $this->page([]);
        // Newest first: the ID column is the main sort, descending.
        $this->assertTrue(str_contains($body, '<th scope="col" class="table__sortable" aria-sort="descending">'));
        $this->assertTrue((bool) preg_match('#href="/plants\?sort=id">ID<span class="sort-link__arrow" aria-hidden="true">▼</span></a>#u', $body));
        $this->assertTrue(str_contains($body, 'href="/plants?sort=name%2C-id">Name</a>'));
        $this->assertTrue(str_contains($body, 'href="/plants?sort=-stage%2C-id">Stage</a>'));
        // Photo is not sortable, nor is Makeup, which these plants leave out: none has shares (D187).
        $this->assertTrue(str_contains($body, '<th scope="col" class="table__thumb"><span class="visually-hidden">Photo</span></th>'));
        $this->assertFalse(str_contains($body, '<th scope="col">Makeup</th>'));
        // The hint about the headings is in a span of its own: a phone, which sorts with a dropdown instead, hides it (D180).
        $this->assertTrue((bool) preg_match('#Newest first\.\s*<span class="sort-line__hint">Click a column heading to sort by it, and again to reverse it\.</span>#u', $body));

        $body = $this->page(['sort' => '-stage,name']);
        $this->assertTrue((bool) preg_match('#<th scope="col" class="table__sortable" aria-sort="descending">\s*<a class="sort-link" href="/plants\?sort=stage%2Cname">Stage<span class="sort-link__arrow" aria-hidden="true">▼</span>#u', $body));
        // A tie-breaker shows a fainter arrow and no aria-sort; only the main column has that.
        $this->assertTrue(str_contains($body, 'Name<span class="sort-link__arrow sort-link__arrow--tie" aria-hidden="true">▲</span>'));
        $this->assertSame(1, substr_count($body, 'aria-sort='));
        $this->assertTrue(str_contains($body, 'Sorted by Stage (highest first), then Name (A to Z).'));
        $this->assertTrue(str_contains($body, '<a href="/plants">Newest first</a>'));
    }

    public function testTheSortStaysWithTheFiltersPagesAndForm(): void
    {
        $body = $this->page(['sort' => 'name', 'stage' => 'candidate']);
        // A heading keeps the filters and goes back to page 1.
        $this->assertTrue(str_contains($body, 'href="/plants?stage=candidate&amp;sort=-name">Name'));
        // The form keeps the sort for a new search; "Show all" clears the filters but not the sort.
        $this->assertTrue(str_contains($body, '<input type="hidden" name="sort" value="name">'));
        $this->assertTrue(str_contains($body, '<a href="/plants?sort=name">Show all</a>'));
        // "Newest first" clears the sort but keeps the filters.
        $this->assertTrue(str_contains($body, '<a href="/plants?stage=candidate">Newest first</a>'));
        // The sort narrows nothing: no "plants match" line for it alone.
        $this->assertFalse(str_contains($this->page(['sort' => 'name']), 'match:'));
        $this->assertFalse(str_contains($this->page([]), '<input type="hidden" name="sort"'), 'The default order adds nothing to the form.');
    }

    public function testTheSortGoesIntoThePageLinks(): void
    {
        // One more page's worth, so the list has a second page.
        for ($i = 0; $i < PlantSearch::PER_PAGE; $i++) {
            $this->direct('Extra ' . $i);
        }
        $body = $this->page(['sort' => '-stage']);
        $this->assertTrue(str_contains($body, 'href="/plants?sort=-stage&amp;page=2"'));
    }

    public function testAnOddSortInTheAddressIsIgnored(): void
    {
        $body = $this->page(['sort' => "name; DROP TABLE plants"]);
        $this->assertTrue(str_contains($body, 'Newest first.'));
        $this->assertSame(['Alpha', 'Charlie', 'none', 'alpha', 'Bravo'], $this->listed('nonsense,--id'));
    }

    // ---- Helpers --------------------------------------------------------------

    private function direct(?string $name): Plant
    {
        return $this->app()->plantService()->createDirect($this->grower, ['no_cross' => true, 'name' => $name ?? ''], []);
    }

    private function setStage(string $label, Stage $stage): void
    {
        $this->db->run('UPDATE plants SET stage = ? WHERE id = ?', [$stage->value, $this->plants[$label]->id]);
    }

    /**
     * The test labels of the plants listed, in order, for a sort value and other address values.
     *
     * @param array<string, string> $values
     * @return list<string>
     */
    private function listed(string $sort, array $values = []): array
    {
        $search = $this->app()->plantSearch();
        $rows = $search->plantsListed($search->filterFrom($values + ['sort' => $sort]))['rows'];
        $labels = [];
        foreach ($rows as $row) {
            $labels[] = $row->name ?? 'none';
        }

        return $labels;
    }

    /** @param array<string, string> $values */
    private function page(array $values): string
    {
        $response = $this->send('GET', '/plants', null, [], $values);
        $this->assertSame(200, $response->status());

        return $response->body();
    }
}
