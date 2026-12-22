<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Crosses;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Photos\PhotoSectionReader;

/**
 * The long sections of a Growout's page show their first rows and a "Show
 * more" link (D128): 50 plants, 10 reports, and one row of photos of the
 * batch and one of its plants (PhotoSectionReader::CROSS_TOP, 6, D182).
 *
 * GO-000001 (added by $grower) is given 52 plants, 12 public reports and a
 * private one, 26 public photos of its own and a private one, and 26 photos of
 * its first plant. The reports and photos are written straight to the tables.
 */
final class GrowoutPageSectionsTest extends ControllerTestCase
{
    private const PAGE = '/growouts/GO-000001';

    public function setUp(): void
    {
        parent::setUp();
        $this->db->run('UPDATE growouts SET germinated = 100 WHERE id = ?', [$this->growout->id]);
        foreach (range(1, 52) as $number) {
            $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => sprintf('Seedling %02d', $number)], []);
        }

        foreach (range(2001, 2012) as $year) {
            $this->report((string) $year, "Batch report of $year.");
        }
        $this->report('2020', 'Private thoughts.', ['is_public' => 0]);

        // Photos 1 to 26 of the batch, 27 the private one (the most seen); 28 to 53 of its first plant's copy.
        foreach (range(1, 53) as $number) {
            $this->db->insert('photos', [
                'entity_type' => $number <= 27 ? 'growout' : 'grower_copy', 'entity_id' => $number <= 27 ? $this->growout->id : 1,
                'file_name' => md5("photo $number"), 'width' => 800, 'height' => 600,
                'is_public' => $number === 27 ? 0 : 1, 'view_count' => $number, 'uploaded_by' => $this->grower->id,
                'created_at' => '2020-01-01 00:00:00',
            ]);
        }
    }

    public function testTheFirstViewShowsOneBatchOfEachSection(): void
    {
        $page = $this->send('GET', self::PAGE)->body();

        $this->assertTrue(str_contains($page, 'Seedling 50') && !str_contains($page, 'Seedling 51'), 'The first 50 plants.');
        $this->assertTrue(str_contains($page, '52 of the 100 that germinated'), 'The sentence counts them all.');
        $this->assertTrue(str_contains($page, 'href="/growouts/GO-000001?plants=2#plants">Show 2 more</a>'));
        $this->assertTrue(str_contains($page, 'Showing 50 of 52.'));

        $this->assertSame(10, substr_count($page, '<article class="report'), 'The latest 10 reports.');
        $this->assertTrue(str_contains($page, 'Batch report of 2003.') && !str_contains($page, 'Batch report of 2002.'));
        $this->assertTrue(str_contains($page, 'href="/growouts/GO-000001?reports=2#reports">Show 2 more</a>'));

        $this->assertSame(2 * PhotoSectionReader::CROSS_TOP, substr_count($page, 'class="photo-strip__item"'), 'A row of the batch and a row of its plants.');
        $this->assertTrue(str_contains($page, 'id="photo-26"') && str_contains($page, 'id="photo-21"') && !str_contains($page, 'id="photo-20"'));
        $this->assertTrue(str_contains($page, 'id="photo-53"') && str_contains($page, 'id="photo-48"') && !str_contains($page, 'id="photo-47"'));
        $this->assertTrue(str_contains($page, 'href="/growouts/GO-000001?photos=2#photos">Show 6 more</a>'));
        $this->assertTrue(str_contains($page, 'href="/growouts/GO-000001?plant_photos=2#plant_photos">Show 6 more</a>'));
        $this->assertSame(2, substr_count($page, 'Showing 6 of 26.'));
    }

    public function testShowMoreAddsTheNextBatchOfThatSectionOnly(): void
    {
        $page = $this->send('GET', self::PAGE, null, [], ['plants' => '2'])->body();
        $this->assertTrue(str_contains($page, 'Seedling 52') && !str_contains($page, 'plants=3'));
        $this->assertSame(10, substr_count($page, '<article class="report'));
        $this->assertTrue(str_contains($page, '?reports=2&amp;plants=2#reports'), 'The other links keep the plants open.');

        $all = $this->send('GET', self::PAGE, null, [], ['plants' => '2', 'reports' => '2', 'photos' => '5', 'plant_photos' => '5'])->body();
        $this->assertSame(12, substr_count($all, '<article class="report'));
        $this->assertSame(52, substr_count($all, 'class="photo-strip__item"'));
        $this->assertFalse(str_contains($all, 'class="show-more"'), 'Every section shows everything.');
    }

    public function testWhatAViewerMayNotSeeIsNeitherShownNorCounted(): void
    {
        foreach ([null, $this->otherGrower] as $viewer) {
            $all = $this->send('GET', self::PAGE, $viewer, [], ['reports' => '2', 'photos' => '5'])->body();
            $this->assertFalse(str_contains($all, 'Private thoughts.') || str_contains($all, 'id="photo-27"'), 'Not shown.');

            $first = $this->send('GET', self::PAGE, $viewer)->body();
            $this->assertTrue(str_contains($first, 'Showing 10 of 12.') && !str_contains($first, 'of 27.'), 'Not counted.');
        }

        foreach ([$this->grower, $this->moderator] as $viewer) {
            $first = $this->send('GET', self::PAGE, $viewer)->body();
            $this->assertTrue(str_contains($first, 'Private thoughts.') && str_contains($first, 'id="photo-27"'), 'Shown to those who may see them.');
            $this->assertTrue(str_contains($first, 'Showing 10 of 13.') && str_contains($first, 'Showing 6 of 27.'));
        }
    }

    /** @param array<string, mixed> $columns */
    private function report(string $date, string $body, array $columns = []): void
    {
        $this->db->insert('reports', $columns + [
            'growout_id' => $this->growout->id, 'kind' => 'note', 'report_date' => $date, 'body' => $body,
            'created_by' => $this->grower->id, 'created_at' => Clock::now(),
        ]);
    }

    // ---- On a phone (R2-7) and the counts (R2-4), wave 5 batch X2, D188

    public function testTheCountsHaveThousandsSeparators(): void
    {
        $this->db->run('UPDATE growouts SET seeds_sown = 5000, germinated = 4000 WHERE id = ?', [$this->growout->id]);
        $this->db->insert('growout_losses', [
            'growout_id' => $this->growout->id, 'loss_date' => '2026-02-01', 'lost' => 1200, 'note' => null,
            'created_by' => $this->grower->id, 'created_at' => Clock::now(),
        ]);
        $page = $this->send('GET', self::PAGE)->body();

        foreach (['<dt>Seeds sown</dt>', '<dt>Germinated</dt>', '<dt>Lost</dt>', '<dt>Alive now</dt>'] as $index => $term) {
            $this->assertSame(1, preg_match('~' . preg_quote($term, '~') . '\s*<dd>' . ['5,000', '4,000', '1,200', '2,800'][$index] . '</dd>~', $page), $term);
        }
        $this->assertTrue(str_contains($page, '52 of the 4,000 that germinated'));
        $this->assertTrue(str_contains($page, '<td class="loss-row__value list-blocks__count" data-label="Lost">1,200</td>'));
    }

    public function testThePlantsAndLossesAreMarkedUpForTheirPhoneBlocks(): void
    {
        $this->db->insert('growout_losses', [
            'growout_id' => $this->growout->id, 'loss_date' => '2026-02-01', 'lost' => 3, 'note' => null,
            'created_by' => $this->grower->id, 'created_at' => Clock::now(),
        ]);
        $page = $this->send('GET', self::PAGE)->body();

        $this->assertTrue(str_contains($page, '<table class="table list-blocks list-blocks--thumb">'), 'Plants picked out.');
        $this->assertTrue(str_contains($page, '<td class="nowrap list-blocks__title"><a href="/plants/SARR-000001">SARR-000001</a></td>'));
        $this->assertSame(50, substr_count($page, '<td class="list-blocks__lesser">'), 'Who added each plant is on its own page.');
        $this->assertTrue(str_contains($page, '<th scope="col" class="list-blocks__lesser">Added by</th>'));

        $this->assertTrue(str_contains($page, '<table class="table list-blocks">'), 'Losses.');
        $this->assertTrue(str_contains($page, '<td class="nowrap loss-row__value list-blocks__title">Feb 1, 2026</td>'));
        $this->assertTrue(str_contains($page, '<td class="loss-row__value list-blocks__empty">'), 'No note: its dash is left out.');
        $this->assertTrue(str_contains($page, '<td data-label="Added by">'));
        $this->assertSame(1, preg_match('~<td class="list-blocks__empty">\s*<span class="muted">—</span>\s*</td>\s*</tr>~', $page), 'A visitor cannot strike it out: nothing to show.');

        $moderated = $this->send('GET', self::PAGE, $this->moderator)->body();
        $this->assertSame(1, preg_match('~<td>\s*<form method="post" class="inline-form"~', $moderated), 'The strike-out form stands alone in its block.');
    }
}
