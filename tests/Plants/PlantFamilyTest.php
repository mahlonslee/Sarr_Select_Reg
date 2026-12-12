<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Plants;

use SarrSelectReg\Plants\PlantFamily;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * The "Family" strip of a plant's page shows the first 12 relatives that have
 * a main photo, then "Show more" (D130), and loads only those.
 *
 * SARR-1 to SARR-15 are picked out of GO-1 by $grower. SARR-16 is entered by
 * $otherGrower and linked as the pod parent of the cross, so of all fifteen.
 * SARR-17 is entered with SARR-1 as its pod parent. Both are grown by whoever
 * entered them, so they have a copy to hang a photo on. Every plant has one
 * public photo, except SARR-3 (a private one only) and SARR-4 (none). The
 * photos are written straight to the table.
 *
 * So SARR-1 has 14 relatives to show, in the order of the strip: its pod parent
 * (16), its twelve siblings with a public photo (2, and 5 to 15), its offspring (17).
 */
final class PlantFamilyTest extends ControllerTestCase
{
    private const PAGE = '/plants/SARR-000001';

    private PlantFamily $family;

    public function setUp(): void
    {
        parent::setUp();
        $plants = $this->app()->plantService();
        $this->db->run('UPDATE growouts SET germinated = 100 WHERE id = ?', [$this->growout->id]);
        foreach (range(1, 15) as $number) {
            $plants->pickOut($this->grower, $this->growout->id, ['name' => sprintf('Seedling %02d', $number)], []);
        }
        $mother = $plants->createDirect($this->otherGrower, ['no_cross' => true, 'name' => 'Mother clone', 'grows_it' => '1'], []);
        $this->app()->parentLinkService()->setCrossParent($this->grower, $this->cross->id, 'pod', $mother->code());
        $child = $plants->createDirect($this->grower, ['pod_parent' => 'Seedling 01', 'pollen_parent' => 'S. alata', 'name' => 'Grandchild', 'grows_it' => '1'], []);
        $this->app()->parentLinkService()->setPlantParent($this->grower, $child->id, 'pod', 'SARR-1');

        foreach (range(1, 17) as $plantId) {
            if ($plantId !== 4) {
                $this->photoOf($plantId, $plantId !== 3);
            }
        }
        $this->family = $this->app()->plantFamily();
    }

    public function testTheStripShowsTheFirstTwelveRelativesWithAPhotoInOrder(): void
    {
        $strip = $this->family->strip($this->app()->plantRepository()->find(1));

        $this->assertSame([16, 2, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14], self::plantIds($strip['items']), 'Parent first, then siblings oldest first; none without a public photo.');
        $this->assertSame('pod parent', $strip['items'][0]['relation']);
        $this->assertSame('same Growout', $strip['items'][1]['relation']);
        $this->assertSame(14, $strip['more']->total);
        $this->assertTrue($strip['more']->hasMore());
    }

    public function testShowMoreAddsTheRest(): void
    {
        $strip = $this->family->strip($this->app()->plantRepository()->find(1), 2);

        $this->assertSame([16, 2, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 17], self::plantIds($strip['items']));
        $this->assertSame('offspring', $strip['items'][13]['relation']);
        $this->assertFalse($strip['more']->hasMore());
    }

    public function testEachRelativeIsShownWithItsOwnMainPhoto(): void
    {
        foreach ($this->family->strip($this->app()->plantRepository()->find(1), 2)['items'] as $item) {
            $this->assertSame($item['plant']->id, $item['photo']->plantId);
        }
    }

    public function testThePageHasTheLinkAndTheCountForEveryViewerAlike(): void
    {
        // The strip is made of photos everyone may see, so the owner of SARR-3's private photo is shown no more than a visitor.
        foreach ([null, $this->grower, $this->moderator] as $viewer) {
            $page = $this->send('GET', self::PAGE, $viewer)->body();
            $this->assertTrue(str_contains($page, '<section class="card" id="family">'));
            $this->assertTrue(str_contains($page, 'href="/plants/SARR-000001?family=2#family">Show 2 more</a>'));
            $this->assertTrue(str_contains($page, 'Showing 12 of 14.'));
            $this->assertTrue(str_contains($page, '· pod parent') && !str_contains($page, '· offspring'), 'The offspring is in the second batch.');
        }

        $all = $this->send('GET', self::PAGE, null, [], ['family' => '2'])->body();
        $this->assertTrue(str_contains($all, '· offspring') && !str_contains($all, 'family=3'));
    }

    public function testARemovedRelativeIsNeitherShownNorCounted(): void
    {
        $this->app()->plantRemovalService()->remove($this->moderator, 2, 'Made by mistake');
        $strip = $this->family->strip($this->app()->plantRepository()->find(1));

        $this->assertSame(13, $strip['more']->total);
        $this->assertFalse(in_array(2, self::plantIds($strip['items']), true));
    }

    public function testAPlantWithNoRelativeWithAPhotoHasNoStrip(): void
    {
        $this->db->run('UPDATE photos SET is_public = 0');

        $this->assertSame([], $this->family->strip($this->app()->plantRepository()->find(1))['items']);
        $this->assertFalse(str_contains($this->send('GET', self::PAGE)->body(), '<h2>Family</h2>'));
    }

    /**
     * @param list<array<string, mixed>> $items
     * @return list<int>
     */
    private static function plantIds(array $items): array
    {
        return array_map(static fn (array $item): int => $item['plant']->id, $items);
    }

    /** One photo on the first grower copy of that plant. */
    private function photoOf(int $plantId, bool $public): void
    {
        $this->db->insert('photos', [
            'entity_type' => 'grower_copy',
            'entity_id'   => (int) $this->db->fetchValue('SELECT MIN(id) FROM grower_copies WHERE plant_id = ?', [$plantId]),
            'file_name'   => md5("photo of plant $plantId"), 'width' => 800, 'height' => 600,
            'is_public'   => (int) $public, 'uploaded_by' => $this->grower->id, 'created_at' => '2020-01-01 00:00:00',
        ]);
    }
}
