<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Crosses;

use SarrSelectReg\Plants\Plant;

/**
 * Thumbnails in the lists (D176): the top photo of each Growout in Home's
 * "Newest growouts", and a small thumbnail of each parent's plant record
 * beside its name in the Crosses list and the Plants list. Only a photo
 * every visitor may see is ever drawn, whoever is viewing (D48).
 *
 * The set-up's cross is DC-000001, S. flava × S. purpurea, with SC-000001
 * and GO-000001, all added by $grower.
 */
final class ListThumbnailsTest extends ControllerTestCase
{
    private const SMALL = 'class="list-thumb list-thumb--small" src="/photos/';

    // ---- Home: Newest growouts ------------------------------------------------------

    public function testNewestGrowoutsShowTheTopPublicPhotoOfEach(): void
    {
        $public = $this->photoOfGrowout(5, true, 'public');
        $private = $this->photoOfGrowout(9, false, 'private, more votes');

        foreach ([null, $this->grower] as $viewer) {
            $growouts = $this->growoutsCard($this->send('GET', '/', $viewer)->body());
            $this->assertTrue(str_contains($growouts, 'class="list-thumb" src="/photos/' . $public . '/thumb"'), 'The public photo stands for GO-000001.');
            $this->assertFalse(str_contains($growouts, '/photos/' . $private . '/thumb'), 'Never a private one, even for its uploader.');
        }
    }

    public function testAGrowoutWithNoPublicPhotoHasAnEmptyThumbnailCell(): void
    {
        $this->photoOfGrowout(3, false, 'private');

        $growouts = $this->growoutsCard($this->send('GET', '/')->body());
        $this->assertTrue(str_contains($growouts, 'GO-000001'), 'The Growout is listed.');
        $this->assertFalse(str_contains($growouts, 'class="list-thumb'), 'No thumbnail.');
        $this->assertTrue(str_contains($growouts, '<th scope="col" class="table__thumb"><span class="visually-hidden">Photo</span></th>'), 'The column is there.');
    }

    // ---- Crosses list: parent thumbnails ----------------------------------------------

    public function testTheCrossesListShowsEachLinkedParentsThumbnail(): void
    {
        $pod = $this->parentRecord('Flava Parent');
        $pollen = $this->parentRecord('Purpurea Parent');
        $podPhoto = $this->photoOfPlant($pod, true);
        $pollenPhoto = $this->photoOfPlant($pollen, true);
        $this->linkParent('pod', $pod);
        $this->linkParent('pollen', $pollen);

        foreach ([null, $this->otherGrower] as $viewer) {
            $page = $this->send('GET', '/crosses', $viewer)->body();
            $this->assertTrue(str_contains($page, self::SMALL . $podPhoto . '/thumb"'), "The pod parent's thumbnail.");
            $this->assertTrue(str_contains($page, self::SMALL . $pollenPhoto . '/thumb"'), "The pollen parent's thumbnail.");
            $this->assertTrue(
                strpos($page, '/photos/' . $podPhoto . '/thumb') < strpos($page, 'S. flava</span>')
                && strpos($page, 'S. flava</span>') < strpos($page, '/photos/' . $pollenPhoto . '/thumb'),
                'Each thumbnail stands in front of its own parent.'
            );
        }
    }

    public function testAParentWithoutARecordOrAPublicPhotoHasNoThumbnail(): void
    {
        $pod = $this->parentRecord('Flava Parent');
        $privatePhoto = $this->photoOfPlant($pod, false);
        $this->linkParent('pod', $pod);

        // Not even for the photo's own uploader: a thumbnail stands for the plant (D48).
        $page = $this->send('GET', '/crosses', $this->otherGrower)->body();
        $this->assertFalse(str_contains($page, '/photos/' . $privatePhoto . '/thumb'), 'No private photo.');
        $this->assertFalse(str_contains($page, 'list-thumb--small'), 'The unlinked pollen parent has none either.');
        $this->assertTrue(str_contains($page, 'S. flava</span>'), 'The names are still there.');
    }

    public function testASelfsPollenSideHasNoThumbnailOfItsOwn(): void
    {
        $parent = $this->parentRecord('Big Red');
        $photoId = $this->photoOfPlant($parent, true);
        $self = $this->app()->directionalCrossService()->create($this->grower, ['pod_parent' => 'Big Red', 'is_self' => true], []);
        $this->app()->parentLinkService()->setCrossParent($this->grower, $self->id, 'pod', $parent->code());
        $now = $this->app()->directionalCrossRepository()->find($self->id);
        $this->assertSame([$parent->id, $parent->id], [$now?->podParentPlantId, $now?->pollenParentPlantId], 'A self repeats its pod parent (migration 0030).');

        $page = $this->send('GET', '/crosses')->body();
        $this->assertSame(1, substr_count($page, self::SMALL . $photoId . '/thumb"'), 'Only the pod side shows it.');
        $this->assertTrue(str_contains($page, 'Self</span>'), 'The pollen side reads "Self".');
    }

    // ---- Plants list: parent thumbnails -------------------------------------------------

    public function testThePlantsListShowsTheParentsThumbnailsOfAPlantFromTheCross(): void
    {
        $pod = $this->parentRecord('Flava Parent');
        $podPhoto = $this->photoOfPlant($pod, true);
        $this->linkParent('pod', $pod);
        $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Seedling One'], []);

        $page = $this->send('GET', '/plants')->body();
        $seedlingRow = substr($page, (int) strpos($page, 'Seedling One'));
        $this->assertTrue(str_contains($seedlingRow, self::SMALL . $podPhoto . '/thumb"'), "The seedling's pod parent's thumbnail.");
        $this->assertTrue(str_contains($seedlingRow, 'S. purpurea</span>'), 'The pollen parent, with no record, is named.');
    }

    // ---- PhotoReader::mainOfParents() ---------------------------------------------------

    public function testMainOfParentsReadsEachParentOnceAndKeepsEveryRow(): void
    {
        $shared = $this->parentRecord('Shared Parent');
        $photoId = $this->photoOfPlant($shared, true);
        $noPhoto = $this->parentRecord('No Photo');

        $photos = $this->app()->photoReader()->mainOfParents([
            7 => [$shared->id, null],
            9 => [$noPhoto->id, $shared->id],
        ]);

        $this->assertSame([7, 9], array_keys($photos));
        $this->assertSame($photoId, $photos[7]['pod']?->id);
        $this->assertSame(null, $photos[7]['pollen']);
        $this->assertSame(null, $photos[9]['pod'], 'A record with no public photo gives none.');
        $this->assertSame($photoId, $photos[9]['pollen']?->id, 'A shared parent gives the same photo on every row.');
        $this->assertSame([], $this->app()->photoReader()->mainOfParents([]));
    }

    // ---- Helpers ------------------------------------------------------------------------

    /** The "Newest growouts" card of the Home page. */
    private function growoutsCard(string $page): string
    {
        $start = strpos($page, '<h2>Newest growouts</h2>');
        $this->assertTrue($start !== false, 'Home has its Newest growouts card.');

        return substr($page, (int) $start, (int) strpos($page, '</section>', (int) $start) - (int) $start);
    }

    /** A plant entered directly by $otherGrower, who grows it, so it has a grower copy for photos. */
    private function parentRecord(string $name): Plant
    {
        return $this->app()->plantService()->createDirect($this->otherGrower, ['name' => $name, 'no_cross' => true, 'grows_it' => true], []);
    }

    /** Links the set-up's cross to $plant as its 'pod' or 'pollen' parent, as its recorder would. */
    private function linkParent(string $side, Plant $plant): void
    {
        $this->app()->parentLinkService()->setCrossParent($this->grower, $this->cross->id, $side, $plant->code());
    }

    /** A photo of the plant's grower copy, uploaded by $otherGrower. Returns its id. */
    private function photoOfPlant(Plant $plant, bool $public): int
    {
        $copyId = (int) $this->db->fetchValue('SELECT id FROM grower_copies WHERE plant_id = ?', [$plant->id]);

        return $this->db->insert('photos', [
            'entity_type' => 'grower_copy', 'entity_id' => $copyId, 'file_name' => md5("plant {$plant->id}"),
            'width' => 800, 'height' => 600, 'is_public' => $public ? 1 : 0,
            'uploaded_by' => $this->otherGrower->id, 'created_at' => '2020-01-01 00:00:00',
        ]);
    }

    /** A photo of GO-000001 itself with this many votes, uploaded by $grower. Returns its id. */
    private function photoOfGrowout(int $votes, bool $public, string $name): int
    {
        return $this->db->insert('photos', [
            'entity_type' => 'growout', 'entity_id' => $this->growout->id, 'file_name' => md5($name),
            'width' => 800, 'height' => 600, 'is_public' => $public ? 1 : 0, 'vote_count' => $votes,
            'uploaded_by' => $this->grower->id, 'created_at' => '2020-01-01 00:00:00',
        ]);
    }
}
