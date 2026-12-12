<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Collections;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * The two long sections of a grower copy's page show their first rows and a
 * "Show more" link (D149 choice 14, in the way of D128): the latest 10 notes
 * and grow reports, and 24 photos of the copy itself.
 *
 * /copies/1 is $grower's copy of SARR-000001. It is given 12 public reports
 * (2001 to 2012), a private one (2020) and a draft (2021), and photos 1 to 26
 * (public) and 27 (private, the most seen, so it would lead the list). All
 * are written straight to the tables.
 *
 * What a viewer may not see must be left out of every batch and of the count
 * beside the link, not only of the first batch.
 */
final class CopyPageSectionsTest extends ControllerTestCase
{
    private const PAGE = '/copies/1';

    public function setUp(): void
    {
        parent::setUp();
        $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Big Red'], []);

        foreach (range(2001, 2012) as $year) {
            $this->report((string) $year, "Season report of $year.");
        }
        $this->report('2020', 'Private thoughts.', ['is_public' => 0]);
        $this->report('2021', 'Not finished yet.', ['is_draft' => 1]);

        foreach (range(1, 27) as $number) {
            $this->db->insert('photos', [
                'entity_type' => 'grower_copy', 'entity_id' => 1,
                'file_name' => md5("photo $number"), 'width' => 800, 'height' => 600,
                'is_public' => $number === 27 ? 0 : 1, 'view_count' => $number, 'uploaded_by' => $this->grower->id,
                'created_at' => '2020-01-01 00:00:00',
            ]);
        }
    }

    public function testTheFirstViewShowsOneBatchOfEachSection(): void
    {
        $page = $this->send('GET', self::PAGE)->body();

        $this->assertSame(10, substr_count($page, '<article class="report'), 'The latest 10 reports.');
        $this->assertTrue(str_contains($page, 'Season report of 2012.') && str_contains($page, 'Season report of 2003.'));
        $this->assertFalse(str_contains($page, 'Season report of 2002.'));
        $this->assertTrue(str_contains($page, 'href="/copies/1?reports=2#reports">Show 2 more</a>'));
        $this->assertTrue(str_contains($page, 'Showing 10 of 12.'));

        $this->assertSame(24, substr_count($page, 'class="photo-strip__item"'), 'The first 24 photos.');
        $this->assertTrue(str_contains($page, 'id="photo-26"') && str_contains($page, 'id="photo-3"'));
        $this->assertFalse(str_contains($page, 'id="photo-2"'), 'The least seen wait for "Show more".');
        $this->assertTrue(str_contains($page, 'href="/copies/1?photos=2#photos">Show 2 more</a>'));
        $this->assertTrue(str_contains($page, 'Showing 24 of 26.'));

        $this->assertTrue(str_contains($page, 'id="reports"') && str_contains($page, 'id="photos"'), 'Each link comes back to its section.');
    }

    public function testShowMoreAddsTheNextBatchOfThatSectionOnly(): void
    {
        $page = $this->send('GET', self::PAGE, null, [], ['reports' => '2'])->body();
        $this->assertSame(12, substr_count($page, '<article class="report'));
        $this->assertFalse(str_contains($page, 'reports=3'), 'The reports are all shown.');
        $this->assertSame(24, substr_count($page, 'class="photo-strip__item"'), 'The photos stay as they were.');
        $this->assertTrue(str_contains($page, '?photos=2&amp;reports=2#photos'), 'The other link keeps the reports open.');

        // A number past the end shows everything, as on every other section.
        foreach (['2', '99'] as $batches) {
            $all = $this->send('GET', self::PAGE, null, [], ['reports' => $batches, 'photos' => $batches])->body();
            $this->assertSame(12, substr_count($all, '<article class="report'));
            $this->assertSame(26, substr_count($all, 'class="photo-strip__item"'));
            $this->assertFalse(str_contains($all, 'class="show-more"'), 'Both sections show everything.');
        }
    }

    public function testTheOrderIsTheSameAsBeforeTheListsWereCut(): void
    {
        $page = $this->send('GET', self::PAGE, null, [], ['reports' => '2', 'photos' => '2'])->body();

        // Reports: newest date first. Photos: none has a vote or is new, so the most seen first (D73).
        foreach ([['Season report of 2012.', 'Season report of 2011.', 'Season report of 2001.'], ['id="photo-26"', 'id="photo-25"', 'id="photo-1"']] as $inOrder) {
            $places = array_map(static fn (string $text): int => (int) strpos($page, $text), $inOrder);
            $sorted = $places;
            sort($sorted);
            $this->assertSame($sorted, $places);
            $this->assertTrue($places[0] > 0);
        }
    }

    public function testNoBatchHoldsWhatAVisitorOrAnotherGrowerMayNotSee(): void
    {
        foreach ([null, $this->otherGrower] as $viewer) {
            $first = $this->send('GET', self::PAGE, $viewer)->body();
            $this->assertTrue(str_contains($first, 'Showing 10 of 12.') && str_contains($first, 'Showing 24 of 26.'), 'Not counted.');

            // The private report, the draft and the private photo would each be in the first batch if they were listed.
            foreach ([$first, $this->send('GET', self::PAGE, $viewer, [], ['reports' => '2', 'photos' => '2'])->body()] as $page) {
                $this->assertFalse(str_contains($page, 'Private thoughts.'), 'A private report.');
                $this->assertFalse(str_contains($page, 'Not finished yet.'), 'A draft.');
                $this->assertFalse(str_contains($page, 'id="photo-27"'), 'A private photo.');
            }
        }
    }

    public function testTheHolderAndAModeratorAreShownAndCountedWhatTheyMaySee(): void
    {
        // The holder wrote them all: the private report, the draft and the private photo are theirs to see.
        $holder = $this->send('GET', self::PAGE, $this->grower)->body();
        $this->assertTrue(str_contains($holder, 'Private thoughts.') && str_contains($holder, 'Not finished yet.'));
        $this->assertTrue(str_contains($holder, 'id="photo-27"'));
        $this->assertTrue(str_contains($holder, 'Showing 10 of 14.') && str_contains($holder, 'Showing 24 of 27.'));

        // A Moderator reads a private report and sees a private photo, but never another member's draft (D58).
        $moderator = $this->send('GET', self::PAGE, $this->moderator, [], ['reports' => '2'])->body();
        $this->assertTrue(str_contains($moderator, 'Private thoughts.') && !str_contains($moderator, 'Not finished yet.'));
        $this->assertSame(13, substr_count($moderator, '<article class="report'));
        $this->assertTrue(str_contains($moderator, 'Showing 24 of 27.'));
    }

    public function testACopyWithFewRowsHasNoLink(): void
    {
        $this->db->run('DELETE FROM photos WHERE id > 5');
        $this->db->run("DELETE FROM reports WHERE report_date > '2003'");
        $page = $this->send('GET', self::PAGE)->body();

        $this->assertSame(3, substr_count($page, '<article class="report'));
        $this->assertSame(5, substr_count($page, 'class="photo-strip__item"'));
        $this->assertFalse(str_contains($page, 'class="show-more"'));
    }

    /** @param array<string, mixed> $columns */
    private function report(string $date, string $body, array $columns = []): void
    {
        $this->db->insert('reports', $columns + [
            'grower_copy_id' => 1, 'kind' => 'note', 'report_date' => $date, 'body' => $body,
            'created_by' => $this->grower->id, 'created_at' => Clock::now(),
        ]);
    }
}
