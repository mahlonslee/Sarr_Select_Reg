<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Plants;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Crosses\ParentName;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;
use SarrSelectReg\Users\Role;
use SarrSelectReg\Users\User;
use SarrSelectReg\Users\UserRepository;

/**
 * The long sections of a plant's page show their first rows and a "Show more"
 * link (D128): 10 reports, 24 photos, 20 holders, 20 crosses and 20 plants.
 *
 * SARR-000001 ("Big Red", picked out of GO-1 by $grower, copy 1) is given a
 * little more than one batch of each, and one private report and one private
 * photo of $grower's that only they, Moderators and Admins may see. The rows
 * are written straight to the tables.
 */
final class PlantPageSectionsTest extends ControllerTestCase
{
    private const PAGE = '/plants/SARR-000001';

    public function setUp(): void
    {
        parent::setUp();
        $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Big Red'], []);
        $now = Clock::now();

        // 12 public reports dated 2001 to 2012, and a private one dated 2020: the newest of all.
        foreach (range(2001, 2012) as $year) {
            $this->report((string) $year, "Public report of $year.");
        }
        $this->report('2020', 'Private thoughts.', ['is_public' => 0]);

        // 26 public photos (photo N has N views) and a private one with the most views; none is new.
        foreach (range(1, 27) as $number) {
            $this->db->insert('photos', [
                'entity_type' => 'grower_copy', 'entity_id' => 1, 'file_name' => md5("photo $number"), 'width' => 800, 'height' => 600,
                'is_public' => $number === 27 ? 0 : 1, 'view_count' => $number, 'uploaded_by' => $this->grower->id,
                'created_at' => '2020-01-01 00:00:00',
            ]);
        }

        // 22 more holders: 21 who show their name, and Hidden Holder who does not.
        $users = new UserRepository($this->db);
        foreach (range(1, 22) as $number) {
            $name = $number === 22 ? 'Hidden Holder' : sprintf('Holder %02d', $number);
            $this->db->insert('grower_copies', [
                'plant_id' => 1, 'user_id' => $users->create($name, "holder$number@example.org", self::unusedPasswordHash(), Role::Grower),
                'show_holder' => $number === 22 ? 0 : 1, 'created_at' => $now,
            ]);
        }

        // 21 crosses and 21 directly entered plants with Big Red as their pod parent.
        foreach (range(1, 21) as $number) {
            $this->db->insert('directional_crosses', [
                'pod_parent' => 'Big Red', 'pollen_parent' => "Pollen $number",
                'pod_parent_key' => ParentName::key('Big Red'), 'pollen_parent_key' => ParentName::key("Pollen $number"),
                'pod_parent_plant_id' => 1, 'created_by' => $this->grower->id, 'created_at' => $now,
            ]);
            $this->app()->plantService()->createDirect($this->grower, ['name' => "Child $number", 'pod_parent' => 'Big Red', 'pollen_parent' => 'Unknown'], []);
        }
        $this->db->run('UPDATE plants SET pod_parent_plant_id = 1 WHERE id > 1');
    }

    public function testTheFirstViewShowsOneBatchOfEachSection(): void
    {
        $page = $this->send('GET', self::PAGE)->body();

        $this->assertSame(10, substr_count($page, '<article class="report'), 'The latest 10 reports.');
        $this->assertTrue(str_contains($page, 'Public report of 2012.') && str_contains($page, 'Public report of 2003.'));
        $this->assertFalse(str_contains($page, 'Public report of 2002.'), 'The older ones wait behind "Show more".');
        $this->assertTrue(str_contains($page, 'href="/plants/SARR-000001?reports=2#reports">Show 2 more</a>'));
        $this->assertTrue(str_contains($page, 'Showing 10 of 12.'));

        $this->assertSame(24, substr_count($page, 'class="photo-strip__item"'), 'The first 24 photos.');
        $this->assertTrue(str_contains($page, 'id="photo-26"') && !str_contains($page, 'id="photo-2"'), 'Most views first; the two least seen wait.');
        $this->assertTrue(str_contains($page, 'href="/plants/SARR-000001?photos=2#photos">Show 2 more</a>'));
        $this->assertTrue(str_contains($page, 'Showing 24 of 26.'));

        $this->assertTrue(str_contains($page, 'Held in 23 collections; 22 show their name (5 listed here).'), 'The three numbers in one sentence (D149 choice 13).');
        $holders = explode('</section>', explode('id="holders"', $page, 2)[1], 2)[0];
        $this->assertSame(5, substr_count($holders, 'href="/copies/'), 'The first 5 holders who show their name (D183).');
        $this->assertTrue(str_contains($page, 'Gus Grower') && str_contains($page, 'Holder 04') && !str_contains($page, 'Holder 05'));
        $this->assertTrue(str_contains($page, 'href="/plants/SARR-000001?holders=2#holders">Show 5 more</a>'));
        $this->assertTrue(str_contains($page, 'aria-label="Show 5 more growers"'));
        $this->assertTrue(str_contains($page, 'Showing 5 of 22.'));
        $this->assertTrue(str_contains($page, '1 member who does not show their name'), 'Names still to be shown are not counted as hidden.');

        $this->assertTrue(str_contains($page, 'Pollen 20') && !str_contains($page, 'Pollen 21'), 'The first 20 crosses.');
        $this->assertTrue(str_contains($page, 'href="/plants/SARR-000001?crosses=2#crosses">Show 1 more</a>'));
        $this->assertTrue(str_contains($page, 'Child 20') && !str_contains($page, 'Child 21'), 'The first 20 plants.');
        $this->assertTrue(str_contains($page, 'href="/plants/SARR-000001?plants=2#plants">Show 1 more</a>'));
        $this->assertSame(2, substr_count($page, 'Showing 20 of 21.'));
    }

    public function testShowMoreAddsTheNextBatchAndKeepsTheOtherSectionsAsTheyAre(): void
    {
        $page = $this->send('GET', self::PAGE, null, [], ['photos' => '2'])->body();

        $this->assertSame(26, substr_count($page, 'class="photo-strip__item"'), 'Both batches: every photo a visitor may see.');
        $this->assertFalse(str_contains($page, 'photos=3'), 'Nothing more to show.');
        $this->assertSame(10, substr_count($page, '<article class="report'), 'The reports stay at their first batch.');
        $this->assertTrue(str_contains($page, '?reports=2&amp;photos=2#reports'), 'The other links keep the photos open.');

        $both = $this->send('GET', self::PAGE, null, [], ['photos' => '2', 'reports' => '2', 'holders' => '5', 'crosses' => '2', 'plants' => '2'])->body();
        $this->assertSame(12, substr_count($both, '<article class="report'));
        $this->assertTrue(str_contains($both, 'Public report of 2001.') && str_contains($both, 'Holder 21') && str_contains($both, 'Pollen 21') && str_contains($both, 'Child 21'));
        $this->assertFalse(str_contains($both, 'class="show-more"'), 'Every section shows everything.');
        $this->assertTrue(str_contains($both, 'Held in 23 collections.'), 'With every name listed the sentence is the short one.');
    }

    public function testANumberThatIsNoNumberOrFarTooLargeIsHarmless(): void
    {
        $first = $this->send('GET', self::PAGE, null, [], ['photos' => 'all', 'reports' => '-1'])->body();
        $this->assertSame(24, substr_count($first, 'class="photo-strip__item"'));
        $this->assertSame(10, substr_count($first, '<article class="report'));

        $all = $this->send('GET', self::PAGE, null, [], ['photos' => '999999'])->body();
        $this->assertSame(26, substr_count($all, 'class="photo-strip__item"'));
    }

    public function testWhatAViewerMayNotSeeIsNeitherShownNorCounted(): void
    {
        foreach ([null, $this->otherGrower] as $viewer) {
            $page = $this->send('GET', self::PAGE, $viewer, [], ['photos' => '2', 'reports' => '2'])->body();
            $this->assertFalse(str_contains($page, 'Private thoughts.') || str_contains($page, 'id="photo-27"'), 'Not shown.');
            $this->assertSame(12, substr_count($page, '<article class="report'));
            $this->assertSame(26, substr_count($page, 'class="photo-strip__item"'));
            $this->assertFalse(str_contains($page, 'Hidden Holder'));

            $first = $this->send('GET', self::PAGE, $viewer)->body();
            $this->assertTrue(str_contains($first, 'Showing 10 of 12.') && str_contains($first, 'Showing 24 of 26.'), 'Not counted.');
            $this->assertTrue(str_contains($first, 'Showing 5 of 22.'), 'The hidden holder is not among the names to come.');
        }
    }

    public function testTheAuthorAndModeratorsAreShownAndCountedTheirs(): void
    {
        foreach ([$this->grower, $this->moderator] as $viewer) {
            $page = $this->send('GET', self::PAGE, $viewer)->body();
            $this->assertTrue(str_contains($page, 'Private thoughts.'), 'The private report is the newest, so it is in the first batch.');
            $this->assertTrue(str_contains($page, 'id="photo-27"'), 'The private photo has the most views, so it is in the first batch.');
            $this->assertTrue(str_contains($page, 'Showing 10 of 13.') && str_contains($page, 'Showing 24 of 27.'), $viewer->displayName);
        }

        // Only Moderators and Admins are told the holder who does not show their name (D62).
        $this->assertTrue(str_contains($this->send('GET', self::PAGE, $this->grower)->body(), 'Showing 5 of 22.'));
        $this->assertTrue(
            str_contains($this->send('GET', self::PAGE, $this->moderator)->body(), 'Held in 23 collections (5 listed here).'),
            'A Moderator is given every name, so nothing is said about who shows theirs.'
        );
        $moderator = $this->send('GET', self::PAGE, $this->moderator, [], ['holders' => '5'])->body();
        $this->assertTrue(str_contains($moderator, 'Hidden Holder') && !str_contains($moderator, 'who does not show their name</span>'));
    }

    public function testTheEvidenceStillCountsEverythingEveryoneMaySee(): void
    {
        $evidence = $this->app()->evidenceService()->summary($this->app()->plantRepository()->find(1));

        $this->assertSame(23, $evidence['collections']);
        $this->assertSame(26, $evidence['photos'], 'All the public photos, not the 24 shown.');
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
