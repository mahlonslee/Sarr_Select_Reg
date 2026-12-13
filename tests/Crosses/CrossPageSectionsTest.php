<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Crosses;

use SarrSelectReg\Crosses\GrowoutService;
use SarrSelectReg\Crosses\SeedCrossService;
use SarrSelectReg\Photos\PhotoSectionReader;

/**
 * The long sections of a Directional Cross's page and of a Seed Cross's page
 * show their first rows and a "Show more" link (D129): 20 Seed Crosses or
 * Growouts, 50 plants, and one row of photos (PhotoSectionReader::CROSS_TOP,
 * 6, D182).
 *
 * DC-000001 is given 22 Seed Crosses; its first, SC-000001, 22 Growouts; the
 * first of those, GO-000001, 52 plants, 26 public photos of its own and a
 * private one, and 26 photos of its first plant. So each page has 52 plants
 * and 52 photos a visitor may see. The photos are written straight to the
 * table.
 */
final class CrossPageSectionsTest extends ControllerTestCase
{
    private const CROSS = '/crosses/DC-000001';
    private const SEED_CROSS = '/seed-crosses/SC-000001';

    public function setUp(): void
    {
        parent::setUp();
        foreach (range(2001, 2021) as $year) {
            $this->app()->seedCrossService()->create($this->grower, $this->cross, [
                'made_by' => SeedCrossService::MADE_BY_MEMBER, 'cross_date' => ['year' => (string) $year],
            ], []);
        }
        foreach (range(1, 21) as $number) {
            $this->app()->growoutService()->create($this->grower, $this->seedCross, [
                'grower' => GrowoutService::GROWER_MEMBER, 'sown_date' => ['year' => '2027'],
                'seeds_sown' => (string) (100 + $number), 'germinated' => '10',
            ], []);
        }

        $this->db->run('UPDATE growouts SET germinated = 100 WHERE id = ?', [$this->growout->id]);
        foreach (range(1, 52) as $number) {
            $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => sprintf('Seedling %02d', $number)], []);
        }

        // Photos 1 to 26 of the Growout, 27 its private one (the most seen of those); 28 to 53 of its first plant's copy.
        foreach (range(1, 53) as $number) {
            $this->db->insert('photos', [
                'entity_type' => $number <= 27 ? 'growout' : 'grower_copy', 'entity_id' => $number <= 27 ? $this->growout->id : 1,
                'file_name' => md5("photo $number"), 'width' => 800, 'height' => 600,
                'is_public' => $number === 27 ? 0 : 1, 'view_count' => $number, 'uploaded_by' => $this->grower->id,
                'created_at' => '2020-01-01 00:00:00',
            ]);
        }
    }

    public function testACrossShowsOneBatchOfEachSection(): void
    {
        $page = $this->send('GET', self::CROSS)->body();

        $this->assertSame(20, substr_count($page, 'href="/seed-crosses/SC-'), 'The first 20 Seed Crosses.');
        $this->assertTrue(str_contains($page, 'href="/crosses/DC-000001?seed_crosses=2#seed_crosses">Show 2 more</a>'));
        $this->assertTrue(str_contains($page, 'Showing 20 of 22.'));

        $this->assertTrue(str_contains($page, 'Seedling 50') && !str_contains($page, 'Seedling 51'), 'The first 50 plants.');
        $this->assertTrue(str_contains($page, 'href="/crosses/DC-000001?plants=2#plants">Show 2 more</a>'));
        $this->assertTrue(str_contains($page, 'Showing 50 of 52.'));

        $this->assertSame(PhotoSectionReader::CROSS_TOP, substr_count($page, 'class="photo-strip__item"'), 'The first row of photos.');
        $this->assertTrue(str_contains($page, 'id="photo-53"') && str_contains($page, 'id="photo-48"') && !str_contains($page, 'id="photo-47"'), 'The most seen come first (D73).');
        $this->assertTrue(str_contains($page, 'href="/crosses/DC-000001?photos=2#photos">Show 6 more</a>'));
        $this->assertTrue(str_contains($page, 'Showing 6 of 52.'));
    }

    public function testASeedCrossShowsOneBatchOfEachSection(): void
    {
        $page = $this->send('GET', self::SEED_CROSS)->body();

        $this->assertSame(20, substr_count($page, '<td class="nowrap list-blocks__title"><a href="/growouts/GO-'), 'The first 20 Growouts.');
        $this->assertTrue(str_contains($page, 'href="/seed-crosses/SC-000001?growouts=2#growouts">Show 2 more</a>'));
        $this->assertTrue(str_contains($page, 'Showing 20 of 22.'));

        $this->assertTrue(str_contains($page, 'Seedling 50') && !str_contains($page, 'Seedling 51'), 'The first 50 plants.');
        $this->assertTrue(str_contains($page, 'href="/seed-crosses/SC-000001?plants=2#plants">Show 2 more</a>'));

        $this->assertSame(PhotoSectionReader::CROSS_TOP, substr_count($page, 'class="photo-strip__item"'), 'The first row of photos.');
        $this->assertTrue(str_contains($page, 'href="/seed-crosses/SC-000001?photos=2#photos">Show 6 more</a>'));
        $this->assertTrue(str_contains($page, 'Showing 6 of 52.'));
    }

    public function testShowMoreAddsTheNextBatchOfThatSectionOnly(): void
    {
        foreach ([self::CROSS => 'seed_crosses', self::SEED_CROSS => 'growouts'] as $path => $list) {
            $page = $this->send('GET', $path, null, [], ['photos' => '2'])->body();
            $this->assertSame(12, substr_count($page, 'class="photo-strip__item"'), "$path: two batches of photos.");
            $this->assertTrue(str_contains($page, 'Showing 12 of 52.') && str_contains($page, 'Showing 50 of 52.'), "$path: the plants stay at their first batch.");
            $this->assertTrue(str_contains($page, '?plants=2&amp;photos=2#plants'), "$path: the other links keep the photos open.");

            $all = $this->send('GET', $path, null, [], [$list => '2', 'plants' => '2', 'photos' => '9'])->body();
            $this->assertTrue(str_contains($all, 'Seedling 52'));
            $this->assertSame(52, substr_count($all, 'class="photo-strip__item"'));
            $this->assertFalse(str_contains($all, 'class="show-more"'), "$path: every section shows everything.");
        }
    }

    public function testWhatAViewerMayNotSeeIsNeitherShownNorCounted(): void
    {
        foreach ([self::CROSS, self::SEED_CROSS] as $path) {
            foreach ([null, $this->otherGrower] as $viewer) {
                $all = $this->send('GET', $path, $viewer, [], ['photos' => '9'])->body();
                $this->assertFalse(str_contains($all, 'id="photo-27"'), "$path: the private photo is not shown.");
                $this->assertTrue(str_contains($this->send('GET', $path, $viewer)->body(), 'Showing 6 of 52.'), "$path: nor counted.");
            }
            foreach ([$this->grower, $this->moderator] as $viewer) {
                $all = $this->send('GET', $path, $viewer, [], ['photos' => '9'])->body();
                $this->assertTrue(str_contains($all, 'id="photo-27"'), "$path: shown to those who may see it.");
                $this->assertTrue(str_contains($this->send('GET', $path, $viewer)->body(), 'Showing 6 of 53.'), "$path: and counted for them.");
            }
        }
    }

    // ---- On a phone (R2-7) and the counts (R2-4), wave 5 batch X2, D188

    public function testTheTablesOfACrossAreMarkedUpForTheirPhoneBlocks(): void
    {
        // SC-000002 (made in 2001) is the first listed; SC-000001 (2025) comes after the first 20.
        $this->db->run('UPDATE seed_crosses SET seed_count = 1500 WHERE id = 2');
        $page = $this->send('GET', self::CROSS)->body();

        $this->assertSame(2, substr_count($page, '<table class="table list-blocks list-blocks--thumb">'), 'Seed Crosses and Plants from this cross.');
        $this->assertTrue(str_contains($page, '<td class="nowrap list-blocks__title"><a href="/seed-crosses/SC-000002">SC-000002</a></td>'));
        $this->assertTrue(str_contains($page, '<td data-label="Made by">'));
        $this->assertTrue(str_contains($page, '<td class="list-blocks__count" data-label="Seeds">1,500</td>'), 'A count with its separator.');
        $this->assertTrue(str_contains($page, '<td class="list-blocks__empty"><span class="muted">—</span></td>'), 'A Seed Cross with no count leaves the dash out of its block.');
        $this->assertTrue(str_contains($page, '<td class="nowrap list-blocks__title"><a href="/plants/SARR-000001">SARR-000001</a></td>'));
        $this->assertTrue(str_contains($page, '<td class="nowrap" data-label="Growout"><a href="/growouts/GO-000001">GO-000001</a></td>'));
    }

    public function testTheGrowoutsOfASeedCrossAreMarkedUpForTheirPhoneBlocks(): void
    {
        $this->db->run('UPDATE seed_crosses SET seed_count = 12000 WHERE id = ?', [$this->seedCross->id]);
        $this->db->run('UPDATE growouts SET germinated = 2500 WHERE id = ?', [$this->growout->id]);
        $page = $this->send('GET', self::SEED_CROSS)->body();

        $this->assertTrue(str_contains($page, '<dd>12,000</dd>'), 'Seeds harvested, with its separator.');
        $this->assertTrue(str_contains($page, '<td class="list-blocks__count" data-label="Germinated">2,500</td>'));
        $this->assertTrue(str_contains($page, '<td data-label="Grower">'));
        $this->assertTrue(str_contains($page, '<td class="nowrap list-blocks__count" data-label="Sown">'));
    }
}
