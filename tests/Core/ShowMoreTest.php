<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Core;

use SarrSelectReg\Core\ShowMore;
use SarrSelectReg\Tests\TestCase;

final class ShowMoreTest extends TestCase
{
    public function testTheFirstViewShowsOneBatch(): void
    {
        $more = new ShowMore('photos', 24, 1, 60);

        $this->assertSame(24, $more->limit());
        $this->assertSame(24, $more->shown());
        $this->assertTrue($more->hasMore());
        $this->assertSame(24, $more->nextSize());
    }

    public function testEachFurtherBatchAddsToWhatIsShown(): void
    {
        $more = new ShowMore('photos', 24, 2, 60);

        $this->assertSame(48, $more->limit());
        $this->assertSame(48, $more->shown());
        $this->assertSame(12, $more->nextSize(), 'The last batch is what is left.');

        $all = new ShowMore('photos', 24, 3, 60);
        $this->assertSame(60, $all->shown());
        $this->assertFalse($all->hasMore());
    }

    public function testANumberPastTheEndMeansAllOfIt(): void
    {
        $more = new ShowMore('reports', 10, 999999, 25);

        $this->assertSame(3, $more->batches);
        $this->assertSame(30, $more->limit(), 'Never a limit far beyond what the section holds.');
        $this->assertFalse($more->hasMore());
    }

    public function testAShortOrEmptySectionHasNothingMore(): void
    {
        foreach ([0, 1, 10] as $total) {
            $more = new ShowMore('reports', 10, 1, $total);
            $this->assertSame($total, $more->shown());
            $this->assertFalse($more->hasMore(), "$total rows fit in the first batch.");
        }
    }

    public function testTheNumberInTheAddressIsReadLikeAPageNumber(): void
    {
        $this->assertSame(3, ShowMore::batchesFrom('3'));
        foreach (['', '0', '-2', 'all', '2.5', '1 OR 1=1'] as $text) {
            $this->assertSame(1, ShowMore::batchesFrom($text), "\"$text\" gives the first batch.");
        }
    }

    public function testTheLinksKeepOnlyTheSectionsThatHaveGrown(): void
    {
        $query = ShowMore::query(new ShowMore('photos', 24, 3, 100), new ShowMore('reports', 10, 1, 100), new ShowMore('holders', 20, 2, 100));

        $this->assertSame(['photos' => 3, 'holders' => 2], $query);
    }

    public function testASectionNeedsAPlainNameAndARealBatch(): void
    {
        $this->assertThrows(\InvalidArgumentException::class, static fn () => new ShowMore('photos&x', 24, 1, 10));
        $this->assertThrows(\InvalidArgumentException::class, static fn () => new ShowMore('photos', 0, 1, 10));
        $this->assertThrows(\InvalidArgumentException::class, static fn () => new ShowMore('photos', 24, 1, -1));
    }
}
