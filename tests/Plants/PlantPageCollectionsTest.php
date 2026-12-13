<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Plants;

use SarrSelectReg\Collections\GrowerCopyReader;
use SarrSelectReg\Collections\GrowerCopyService;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * A plant's page after the browser review's W3-17 and W3-19 (D183): the
 * Collections card below Photos and the reports, its columns only where a
 * line has something in them, its lines as blocks on a phone; and in the
 * Origin card, the thumbnail of a parent's plant record.
 *
 * SARR-000001 "Big Red" is picked out of GO-1 by $grower, who holds it with
 * nothing recorded about how it was received; SARR-000002 is a directly
 * entered plant of $otherGrower's, used as a parent record.
 */
final class PlantPageCollectionsTest extends ControllerTestCase
{
    private const PAGE = '/plants/SARR-000001';

    private Plant $plant;
    private GrowerCopyService $copies;

    public function setUp(): void
    {
        parent::setUp();
        $this->plant = $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Big Red'], []);
        $this->copies = $this->app()->growerCopyService();
    }

    // ---- Where the card stands ------------------------------------------------

    public function testCollectionsComesAfterThePhotosAndTheReports(): void
    {
        $page = $this->send('GET', self::PAGE)->body();

        $photos = strpos($page, '<h2>Photos</h2>');
        $reports = strpos($page, '<h2>Notes and grow reports</h2>');
        $collections = strpos($page, '<h2>Collections</h2>');
        $evidence = strpos($page, '<h2>Evidence</h2>');
        $this->assertTrue($photos !== false && $reports !== false && $collections !== false && $evidence !== false, 'All four cards are drawn.');
        $this->assertTrue($photos < $reports && $reports < $collections && $collections < $evidence, 'Photos, reports, Collections, then Evidence.');
    }

    // ---- Its columns ------------------------------------------------------------

    public function testAColumnEmptyInEveryLineIsLeftOut(): void
    {
        $this->assertSame(['Grower'], self::headings($this->send('GET', self::PAGE)->body()), 'Nothing recorded: the grower alone.');

        $mine = $this->myCopy();
        $this->copies->update($this->grower, $mine, ['show_holder' => true, 'received_as' => 'division'], []);
        $this->assertSame(['Grower', 'Received as'], self::headings($this->send('GET', self::PAGE)->body()));
    }

    public function testAColumnWithSomethingInOneLineIsDrawnForEveryLine(): void
    {
        $theirs = $this->copies->add($this->otherGrower, $this->plant->id);
        $this->copies->update($this->otherGrower, $theirs->id, [
            'show_holder' => true, 'number_received' => '3', 'acquired_date' => ['year' => '2024', 'month' => '4'],
        ], []);

        $page = $this->send('GET', self::PAGE)->body();
        $this->assertSame(['Grower', 'Received', 'Number'], self::headings($page));
        $card = self::card($page);
        $this->assertSame(2, substr_count($card, '>Not recorded</span>'), "Gus's line says so in both columns.");
        $this->assertTrue(str_contains($card, 'data-label="Received">Apr 2024</span>') && str_contains($card, 'data-label="Number">3</span>'));
    }

    public function testALaterReceiptAlsoFillsAColumn(): void
    {
        $this->app()->laterReceiptService()->add($this->grower, $this->myCopy(), ['from_name' => 'Bog Nursery', 'show_source' => true]);

        // The holder reads every source; a visitor reads this one because the box is ticked.
        foreach ([$this->grower, null] as $viewer) {
            $page = $this->send('GET', self::PAGE, $viewer)->body();
            $this->assertSame(['Grower', 'From'], self::headings($page));
            $this->assertTrue(str_contains(self::card($page), 'data-label="From">Bog Nursery</span>'));
        }
    }

    public function testASourceNotShownStillCountsAsSomethingInTheColumn(): void
    {
        $this->copies->update($this->grower, $this->myCopy(), ['show_holder' => true, 'from_name' => 'Bog Nursery'], []);

        $page = $this->send('GET', self::PAGE)->body();
        $this->assertSame(['Grower', 'From'], self::headings($page));
        $this->assertTrue(str_contains(self::card($page), '>' . GrowerCopyReader::SOURCE_NOT_SHOWN . '</span>'));
        $this->assertFalse(str_contains($page, 'Bog Nursery'));
    }

    public function testEachLineCanBeABlockOnAPhone(): void
    {
        $this->copies->update($this->grower, $this->myCopy(), ['show_holder' => true, 'received_as' => 'seed'], []);
        $card = self::card($this->send('GET', self::PAGE)->body());

        $this->assertTrue(str_contains($card, '<table class="table table--stack holders-table">'), 'Stacks at phone width (site.css).');
        $this->assertTrue(str_contains($card, '<span class="holders-table__value" data-label="Received as">Seed</span>'), 'Each value names its column for the block.');
    }

    // ---- The parent's thumbnail in Origin ------------------------------------

    public function testALinkedParentShowsItsRecordsThumbnailInOrigin(): void
    {
        $parent = $this->app()->plantService()->createDirect($this->otherGrower, ['name' => 'Flava Parent', 'no_cross' => true, 'grows_it' => true], []);
        $public = $this->photoOf($parent, true);
        $this->app()->parentLinkService()->setCrossParent($this->grower, $this->cross->id, 'pod', $parent->code());

        foreach ([null, $this->otherGrower, $this->grower] as $viewer) {
            $origin = self::origin($this->send('GET', self::PAGE, $viewer)->body());
            $this->assertSame(1, substr_count($origin, 'class="list-thumb" src="/photos/' . $public . '/thumb"'), 'The pod parent only.');
            $this->assertTrue(str_contains($origin, 'href="/plants/' . $parent->code() . '"'));
            $this->assertFalse(str_contains($origin, 'Create this parent'), 'That link stays on the cross page (D183).');
        }
    }

    public function testAParentPhotoNotEveryoneMaySeeIsNoThumbnail(): void
    {
        $parent = $this->app()->plantService()->createDirect($this->otherGrower, ['name' => 'Flava Parent', 'no_cross' => true, 'grows_it' => true], []);
        $this->photoOf($parent, false);
        $this->app()->parentLinkService()->setCrossParent($this->grower, $this->cross->id, 'pod', $parent->code());

        $origin = self::origin($this->send('GET', self::PAGE, $this->otherGrower)->body());
        $this->assertFalse(str_contains($origin, 'class="list-thumb"'), 'Not even for its uploader: the thumbnail stands for the plant (D48).');
        $this->assertTrue(str_contains($origin, 'href="/plants/' . $parent->code() . '"'), 'The link is still there.');
    }

    // ---- Helpers ---------------------------------------------------------------

    /** The ID of $grower's own copy of SARR-000001, made when he picked it out. */
    private function myCopy(): int
    {
        return (int) $this->db->fetchValue('SELECT id FROM grower_copies WHERE plant_id = ? AND user_id = ?', [$this->plant->id, $this->grower->id]);
    }

    /** A photo of the plant's first grower copy, uploaded by $otherGrower. Returns its id. */
    private function photoOf(Plant $plant, bool $public): int
    {
        $copyId = (int) $this->db->fetchValue('SELECT id FROM grower_copies WHERE plant_id = ?', [$plant->id]);

        return $this->db->insert('photos', [
            'entity_type' => 'grower_copy', 'entity_id' => $copyId, 'file_name' => md5("plant {$plant->id}"),
            'width' => 800, 'height' => 600, 'is_public' => $public ? 1 : 0,
            'uploaded_by' => $this->otherGrower->id, 'created_at' => '2020-01-01 00:00:00',
        ]);
    }

    /** The Collections card's HTML. */
    private static function card(string $page): string
    {
        return explode('</section>', explode('id="holders"', $page, 2)[1] ?? '', 2)[0];
    }

    /** The Origin card's HTML. */
    private static function origin(string $page): string
    {
        return explode('</section>', explode('<h2>Origin</h2>', $page, 2)[1] ?? '', 2)[0];
    }

    /** @return list<string> the column headings of the Collections table */
    private static function headings(string $page): array
    {
        preg_match_all('~<th scope="col">(.*?)</th>~', self::card($page), $found);

        return $found[1];
    }
}
