<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Crosses;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Users\MemberVisitRepository;
use SarrSelectReg\Users\MemberVisits;

/**
 * The photo changes of wave 4 batch V3 (D182) on the three cross pages:
 * the "new" tag only for a signed-in member, on photos added since their
 * previous visit (W3-15); the shorter "name hidden" and the caption's fixed
 * lines (W3-14); and each plant's main photo in the tables of plants
 * (W3-16). The one-row photo sections (W3-13) are in CrossPageSectionsTest
 * and GrowoutPageSectionsTest.
 *
 * Photo 1 is of the Growout, added in 2020 with a caption; photo 2 of the
 * Growout's first plant's copy, added now, without one. Both by $grower.
 * The rows are written straight to the table, as in CrossPageSectionsTest.
 */
final class CrossPhotosAndThumbsTest extends ControllerTestCase
{
    private const PAGES = ['/crosses/DC-000001', '/seed-crosses/SC-000001', '/growouts/GO-000001'];

    public function setUp(): void
    {
        parent::setUp();
        $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Seedling'], []);
        $this->photo('growout', $this->growout->id, '2020-01-01 00:00:00', 'Pitchers in May');
        $this->photo('grower_copy', 1, Clock::now(), null);
        $this->db->run('DELETE FROM member_visits');
    }

    public function testAVisitorSeesNoPhotoMarkedNew(): void
    {
        foreach (self::PAGES as $path) {
            $this->assertFalse(str_contains($this->send('GET', $path)->body(), 'class="photo-tag"'), $path);
        }
    }

    public function testAMemberSeesNewOnlyOnPhotosAddedSinceTheirPreviousVisit(): void
    {
        $this->visit($this->otherGrower->id, '2021-06-01 00:00:00');

        foreach (['/crosses/DC-000001', '/seed-crosses/SC-000001'] as $path) {
            $page = $this->send('GET', $path, $this->otherGrower)->body();
            $this->assertSame(1, substr_count($page, 'class="photo-tag"'), "$path: one new photo.");
            $this->assertTrue(str_contains($this->item($page, 2), 'class="photo-tag"'), "$path: the one added after 2021.");
        }

        // The uploader is never told their own photos are new.
        $this->visit($this->grower->id, '2021-06-01 00:00:00');
        $this->assertFalse(str_contains($this->send('GET', '/crosses/DC-000001', $this->grower)->body(), 'class="photo-tag"'));
    }

    public function testAMemberWithNoPreviousVisitSeesNothingNew(): void
    {
        $page = $this->send('GET', '/crosses/DC-000001', $this->otherGrower)->body();
        $this->assertFalse(str_contains($page, 'class="photo-tag"'));
        $this->assertSame(1, (int) $this->db->fetchValue('SELECT COUNT(*) FROM member_visits WHERE user_id = ?', [$this->otherGrower->id]), 'The page opening is recorded.');
    }

    public function testAVisitIsARunOfPagesWithoutALongGap(): void
    {
        $visits = new MemberVisits(new MemberVisitRepository($this->db));
        $id = $this->otherGrower->id;

        $visits->record($id, '2026-01-01 10:00:00');
        $this->assertSame(null, $visits->newSince($id), 'The first time: no previous visit.');

        // Within WRITE_EVERY nothing is written; after it, the time moves on.
        $visits->record($id, '2026-01-01 10:01:00');
        $this->assertSame('2026-01-01 10:00:00', $this->lastSeen($id));
        $visits->record($id, '2026-01-01 10:30:00');
        $this->assertSame('2026-01-01 10:30:00', $this->lastSeen($id));
        $this->assertSame(null, $visits->newSince($id), 'Still the same visit.');

        // More than VISIT_GAP later: a new visit, and the last one ended at 10:30.
        $visits->record($id, '2026-01-01 11:30:01');
        $this->assertSame('2026-01-01 10:30:00', $visits->newSince($id));
        $this->assertSame('2026-01-01 11:30:01', $this->lastSeen($id));

        // Pages within that visit keep the same line.
        $visits->record($id, '2026-01-01 11:40:00');
        $this->assertSame('2026-01-01 10:30:00', $visits->newSince($id));
    }

    public function testCaptionsHaveTheSameLinesAndAShortWordForAHiddenName(): void
    {
        $this->app()->growerCopyService()->update($this->grower, 1, ['show_holder' => false], []);
        $page = $this->send('GET', '/crosses/DC-000001')->body();

        foreach ([1, 2] as $photo) {
            $item = $this->item($page, $photo);
            $this->assertSame(1, substr_count($item, 'class="photo-strip__caption"'), "Photo $photo has a caption line, empty or not.");
            $this->assertSame(2, substr_count($item, 'class="photo-strip__line'), "Photo $photo has the two detail lines.");
        }
        $this->assertTrue(str_contains($this->item($page, 1), '>Pitchers in May</span>'));
        $this->assertTrue(str_contains($this->item($page, 2), 'name hidden'), 'The copy\'s holder hides their name.');
        $this->assertFalse(str_contains($page, 'a member who does not show their name'));
    }

    public function testTheTablesOfPlantsShowEachPlantsMainPhoto(): void
    {
        foreach (self::PAGES as $path) {
            $page = $this->send('GET', $path)->body();
            $this->assertTrue(
                (bool) preg_match('#<td class="table__thumb">\s*<img class="list-thumb" src="/photos/2/thumb[^"]*"[^>]*>\s*</td>\s*<td class="nowrap list-blocks__title"><a href="/plants/SARR-000001">#', $page),
                "$path: the plant's row starts with its main photo."
            );
        }
    }

    private function photo(string $entityType, int $entityId, string $createdAt, ?string $caption): void
    {
        $this->db->insert('photos', [
            'entity_type' => $entityType, 'entity_id' => $entityId, 'caption' => $caption,
            'file_name' => md5($entityType . $entityId), 'width' => 800, 'height' => 600,
            'is_public' => 1, 'uploaded_by' => $this->grower->id, 'created_at' => $createdAt,
        ]);
    }

    /** A member whose previous visit ended at $previous and who is on the site now. */
    private function visit(int $userId, string $previous): void
    {
        $this->db->run('DELETE FROM member_visits WHERE user_id = ?', [$userId]);
        $this->db->insert('member_visits', ['user_id' => $userId, 'last_seen_at' => Clock::now(), 'previous_visit_at' => $previous]);
    }

    private function lastSeen(int $userId): string
    {
        return (string) $this->db->fetchValue('SELECT last_seen_at FROM member_visits WHERE user_id = ?', [$userId]);
    }

    /** One photo's list item on a page. */
    private function item(string $page, int $photoId): string
    {
        $start = strpos($page, 'id="photo-' . $photoId . '"');
        $this->assertTrue($start !== false, "Photo $photoId is on the page.");

        return substr($page, (int) $start, (int) strpos($page, '</li>', (int) $start) - (int) $start);
    }
}
