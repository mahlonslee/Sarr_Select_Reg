<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Collections;

use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * My collection is shown 50 copies a page (D128), paged like the plant list.
 *
 * $grower holds 52 plants, all growing but SARR-000001, which they no longer
 * hold; $otherGrower holds one.
 */
final class CollectionPagingTest extends ControllerTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $plants = $this->app()->plantService();
        foreach (range(1, 52) as $number) {
            $plants->createDirect($this->grower, ['no_cross' => true, 'name' => sprintf('Clone %02d', $number), 'grows_it' => true], []);
        }
        $this->db->run("UPDATE grower_copies SET ended_date = '2026-05-01' WHERE plant_id = 1");
        $this->app()->growerCopyService()->add($this->otherGrower, 2);
    }

    public function testTheFirstPageHoldsFiftyCopiesAndLinksToTheNext(): void
    {
        $page = $this->send('GET', '/my/collection', $this->grower)->body();

        $this->assertSame(50, substr_count($page, '>My record</a>'));
        $this->assertTrue(str_contains($page, 'Clone 02') && str_contains($page, 'Clone 51') && !str_contains($page, 'Clone 52'));
        $this->assertTrue(str_contains($page, 'Page 1 of 2') && str_contains($page, '(1–50 of 52)'));
        $this->assertTrue(str_contains($page, 'href="/my/collection?page=2">Next'));
    }

    public function testTheLastPageHoldsTheRestWithCopiesNoLongerHeldAtTheEnd(): void
    {
        $page = $this->send('GET', '/my/collection', $this->grower, [], ['page' => '2'])->body();

        $this->assertSame(2, substr_count($page, '>My record</a>'));
        $this->assertTrue(strpos($page, 'Clone 52') < strpos($page, 'Clone 01'), 'Growing copies first, across the pages.');
        $this->assertTrue(str_contains($page, 'No longer held') && str_contains($page, 'href="/my/collection">← Previous'));

        $past = $this->send('GET', '/my/collection', $this->grower, [], ['page' => '9'])->body();
        $this->assertTrue(str_contains($past, 'Page 2 of 2'), 'A page past the end shows the last one.');
    }

    public function testAShortCollectionHasNoPageLinksAndHoldsOnlyItsOwnCopies(): void
    {
        $page = $this->send('GET', '/my/collection', $this->otherGrower)->body();

        $this->assertSame(1, substr_count($page, '>My record</a>'));
        $this->assertFalse(str_contains($page, 'class="pagination"'));
    }

    public function testTheServiceCountsTheWholeCollection(): void
    {
        $found = $this->app()->growerCopyReader()->collectionOf($this->grower, 2);

        $this->assertSame(52, $found['pagination']->total);
        $this->assertSame(2, count($found['rows']));
    }
}
