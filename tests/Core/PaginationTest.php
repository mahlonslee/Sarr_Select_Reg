<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Core;

use SarrSelectReg\Core\Pagination;
use SarrSelectReg\Core\View;
use SarrSelectReg\Tests\TestCase;

final class PaginationTest extends TestCase
{
    public function testAMiddlePageKnowsItsSliceAndNeighbours(): void
    {
        $pagination = new Pagination(2, 50, 120);

        $this->assertSame(3, $pagination->pageCount);
        $this->assertSame(50, $pagination->offset());
        $this->assertSame(51, $pagination->firstItem());
        $this->assertSame(100, $pagination->lastItem());
        $this->assertTrue($pagination->hasPrevious());
        $this->assertTrue($pagination->hasNext());
    }

    public function testTheLastPageMayBeShort(): void
    {
        $pagination = new Pagination(3, 50, 120);

        $this->assertSame(101, $pagination->firstItem());
        $this->assertSame(120, $pagination->lastItem());
        $this->assertFalse($pagination->hasNext());
    }

    public function testAPageNumberOutsideTheListIsBroughtInside(): void
    {
        $this->assertSame(3, (new Pagination(99, 50, 120))->page);
        $this->assertSame(1, (new Pagination(0, 50, 120))->page);
        $this->assertSame(1, (new Pagination(-4, 50, 120))->page);
    }

    public function testAnEmptyListIsOnePageWithNothingOnIt(): void
    {
        $pagination = new Pagination(1, 50, 0);

        $this->assertSame(1, $pagination->pageCount);
        $this->assertSame(0, $pagination->firstItem());
        $this->assertSame(0, $pagination->lastItem());
        $this->assertFalse($pagination->hasPrevious());
        $this->assertFalse($pagination->hasNext());
    }

    public function testAnExactlyFullLastPageAddsNoEmptyPage(): void
    {
        $this->assertSame(2, (new Pagination(1, 50, 100))->pageCount);
    }

    public function testOnlyAPlainNumberInTheAddressIsAPageNumber(): void
    {
        $this->assertSame(3, Pagination::pageFrom('3'));
        foreach (['', '0', '-2', '2.5', 'abc', '3 OR 1=1', '99999999999999999999', '03', "3\n"] as $text) {
            $this->assertSame(1, Pagination::pageFrom($text), "'$text'");
        }
    }

    public function testLargeNumbersAreWrittenWithCommas(): void
    {
        $view = new View(dirname(__DIR__, 2) . '/templates', '', '');
        $html = $view->partial('partials/pagination', [
            'pagination' => new Pagination(21, 50, 12345), 'path' => '/plants', 'query' => [], 'label' => 'Pages of plants',
        ]);

        $this->assertTrue(str_contains($html, '1,001') && str_contains($html, '1,050') && str_contains($html, '12,345'), $html);
    }
}
