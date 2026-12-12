<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Crosses;

use SarrSelectReg\Core\Clock;

/**
 * The Losses section of a Growout's page shows its first 10 entries, earliest
 * first, and a "Show more" link (D156 and D161 point 5, amending D149 choice
 * 12; in the way of D128).
 *
 * GO-000001 (added by $grower) is given 23 loss entries, written straight to
 * the table: "Loss entry 01" on 1 January 2026 up to "Loss entry 23" on the
 * 23rd, one seedling each. Entry 22 is struck out. It is also given 12 public
 * reports, so that a second section has a "Show more" of its own.
 */
final class GrowoutLossesSectionTest extends ControllerTestCase
{
    private const PAGE = '/growouts/GO-000001';

    public function setUp(): void
    {
        parent::setUp();
        $this->db->run('UPDATE growouts SET germinated = 100 WHERE id = ?', [$this->growout->id]);
        foreach (range(1, 23) as $day) {
            $this->loss(sprintf('2026-01-%02d', $day), sprintf('Loss entry %02d', $day));
        }
        $this->db->run(
            "UPDATE growout_losses SET struck_by = ?, struck_at = ?, struck_reason = 'Counted twice' WHERE note = 'Loss entry 22'",
            [$this->moderator->id, Clock::now()]
        );

        foreach (range(2001, 2012) as $year) {
            $this->db->insert('reports', [
                'growout_id' => $this->growout->id, 'kind' => 'note', 'report_date' => (string) $year, 'body' => "Batch report of $year.",
                'created_by' => $this->grower->id, 'created_at' => Clock::now(),
            ]);
        }
    }

    public function testTheFirstViewShowsTheEarliestTenWithTheCountBesideTheLink(): void
    {
        $page = $this->send('GET', self::PAGE)->body();

        $this->assertSame(10, substr_count($page, '<tr class="loss-row'), 'One batch.');
        $this->assertTrue(str_contains($page, 'Loss entry 01') && str_contains($page, 'Loss entry 10'), 'The earliest ten.');
        $this->assertFalse(str_contains($page, 'Loss entry 11'), 'The eleventh waits for "Show more".');
        $this->assertTrue(str_contains($page, '<section class="card" id="losses">'), 'The link comes back to the section.');
        $this->assertTrue(str_contains($page, 'href="/growouts/GO-000001?losses=2#losses">Show 10 more</a>'));
        $this->assertTrue(str_contains($page, 'Showing 10 of 23.'), 'A struck-out entry is listed, so it is counted.');
    }

    public function testTheTotalLostStillCountsEveryEntryThatIsNotStruckOut(): void
    {
        // 23 entries of one seedling, one of them struck out: the sum does not depend on how many rows are listed.
        $this->assertSame(22, $this->app()->growoutRepository()->find($this->growout->id)->totalLost);
        $this->assertTrue(preg_match('~<dt>Lost</dt>\s*<dd>22</dd>~', $this->send('GET', self::PAGE)->body()) === 1);
    }

    public function testShowMoreAddsTheNextBatchUntilTheListEnds(): void
    {
        $second = $this->send('GET', self::PAGE, null, [], ['losses' => '2'])->body();
        $this->assertSame(20, substr_count($second, '<tr class="loss-row'));
        $this->assertTrue(str_contains($second, 'Loss entry 20') && !str_contains($second, 'Loss entry 21'));
        $this->assertTrue(str_contains($second, 'href="/growouts/GO-000001?losses=3#losses">Show 3 more</a>'), 'What is left, not a full batch.');
        $this->assertTrue(str_contains($second, 'Showing 20 of 23.'));

        // A number past the end shows everything, as on every other section.
        foreach (['3', '99'] as $batches) {
            $all = $this->send('GET', self::PAGE, null, [], ['losses' => $batches])->body();
            $this->assertSame(23, substr_count($all, '<tr class="loss-row'));
            $this->assertFalse(str_contains($all, '#losses">Show'), 'Nothing more to show.');
        }
    }

    public function testEntriesAreListedEarliestFirstAndOfOneDateTheFirstAddedFirst(): void
    {
        $this->loss('2026-01-23', 'Loss entry 24, same day');
        $page = $this->send('GET', self::PAGE, null, [], ['losses' => '3'])->body();

        $places = array_map(
            static fn (string $note): int => (int) strpos($page, $note),
            ['Loss entry 01', 'Loss entry 02', 'Loss entry 22', 'Loss entry 23', 'Loss entry 24, same day']
        );
        $sorted = $places;
        sort($sorted);
        $this->assertSame($sorted, $places);
        $this->assertTrue($places[0] > 0, 'All five are on the page.');
        // Entry 24 shares entry 23's date: the order of adding decides.
    }

    public function testEachSectionKeepsTheOtherAsItIs(): void
    {
        $page = $this->send('GET', self::PAGE, null, [], ['losses' => '2'])->body();
        $this->assertTrue(str_contains($page, '?reports=2&amp;losses=2#reports'), 'More reports keeps the losses open.');
        $this->assertSame(10, substr_count($page, '<article class="report'), 'More losses does not open the reports.');

        $page = $this->send('GET', self::PAGE, null, [], ['reports' => '2'])->body();
        $this->assertTrue(str_contains($page, '?losses=2&amp;reports=2#losses'), 'More losses keeps the reports open.');
        $this->assertSame(10, substr_count($page, '<tr class="loss-row'));
    }

    public function testEveryViewerIsGivenTheSameEntries(): void
    {
        // A loss entry has no public or private setting: the list and its count are the same for all.
        foreach ([null, $this->otherGrower, $this->grower, $this->moderator] as $viewer) {
            $page = $this->send('GET', self::PAGE, $viewer, [], ['losses' => '2'])->body();
            $this->assertSame(20, substr_count($page, '<tr class="loss-row'));
            $this->assertTrue(str_contains($page, 'Showing 20 of 23.'));
        }

        // Only a Moderator is given the form that strikes an entry out, and only on the rows shown that are not struck out yet.
        $strikeForm = 'action="/growouts/GO-000001/losses/';
        $this->assertSame(10, substr_count($this->send('GET', self::PAGE, $this->moderator)->body(), $strikeForm));
        $this->assertSame(22, substr_count($this->send('GET', self::PAGE, $this->moderator, [], ['losses' => '3'])->body(), $strikeForm));
        $this->assertSame(0, substr_count($this->send('GET', self::PAGE, $this->grower)->body(), $strikeForm));
    }

    public function testAGrowoutWithNoLossesSaysSoAndHasNoLink(): void
    {
        $this->db->run('DELETE FROM growout_losses');
        $page = $this->send('GET', self::PAGE)->body();

        $this->assertTrue(str_contains($page, 'None recorded.'));
        $this->assertFalse(str_contains($page, '#losses">Show'));
    }

    private function loss(string $date, string $note): void
    {
        $this->db->insert('growout_losses', [
            'growout_id' => $this->growout->id, 'loss_date' => $date, 'lost' => 1, 'note' => $note,
            'created_by' => $this->grower->id, 'created_at' => Clock::now(),
        ]);
    }
}
