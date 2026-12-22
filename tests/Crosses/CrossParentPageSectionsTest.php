<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Crosses;

use SarrSelectReg\Crosses\DirectionalCross;

/**
 * The Directional Cross, Seed Cross and Growout pages read alike (D173):
 * the record's card, then its photos, then its lists; each parent with its
 * plant record's thumbnail; a thumbnail for each Seed Cross and Growout in
 * the tables that list them; and "Create this parent's record" for a
 * signed-in member beside a parent with no record.
 *
 * The set-up's cross is DC-000001, S. flava × S. purpurea, with SC-000001
 * and GO-000001, all added by $grower.
 */
final class CrossParentPageSectionsTest extends ControllerTestCase
{
    private const PAGES = ['/crosses/DC-000001', '/seed-crosses/SC-000001', '/growouts/GO-000001'];
    private const CREATE = 'Create this parent’s record';
    private const CREATE_POD = '/plants/new?parent_of=DC-000001&amp;side=pod';
    private const CREATE_POLLEN = '/plants/new?parent_of=DC-000001&amp;side=pollen';

    // ---- Section order -----------------------------------------------------------

    public function testPhotosComeSecondOnEachCrossPage(): void
    {
        $orders = [
            '/crosses/DC-000001'     => ['<h2>Photos</h2>', '<h2>Seed Crosses</h2>', '<h2>Plants from this cross</h2>'],
            '/seed-crosses/SC-000001' => ['<h2>Photos</h2>', '<h2>Growouts</h2>', '<h2>Plants from this cross</h2>'],
            '/growouts/GO-000001'    => ['<h2>Photos</h2>', '<h2>Plants picked out</h2>', '<h2>Losses</h2>', '<h2>Notes and grow reports</h2>'],
        ];
        foreach ($orders as $path => $headings) {
            $page = $this->send('GET', $path)->body();
            $last = strpos($page, '<dl class="facts">');
            $this->assertTrue($last !== false, "$path: the record's card comes first.");
            foreach ($headings as $heading) {
                $at = strpos($page, $heading);
                $this->assertTrue($at !== false && $at > $last, "$path: $heading in its place.");
                $last = $at;
            }
            $this->assertTrue(str_contains($page, 'No photos yet.'), "$path: a short line while there are none.");
        }
    }

    // ---- Parent thumbnails ---------------------------------------------------------

    public function testALinkedParentShowsItsPlantsThumbnailOnAllThreePages(): void
    {
        $parent = $this->parentRecord('Flava Parent');
        $photoId = $this->photoOfPlant($parent, true);
        $this->app()->parentLinkService()->setCrossParent($this->grower, $this->cross->id, 'pod', 'SARR-000001');

        foreach (self::PAGES as $path) {
            foreach ([null, $this->otherGrower] as $viewer) {
                $page = $this->send('GET', $path, $viewer)->body();
                $this->assertTrue(str_contains($page, 'src="/photos/' . $photoId . '/thumb"'), "$path: the parent's thumbnail.");
                $this->assertTrue(str_contains($page, 'href="/plants/SARR-000001"'), "$path: the link to its record.");
            }
        }
    }

    public function testAPhotoNotEveryoneMaySeeIsNoThumbnail(): void
    {
        $parent = $this->parentRecord('Flava Parent');
        $photoId = $this->photoOfPlant($parent, false);
        $this->app()->parentLinkService()->setCrossParent($this->grower, $this->cross->id, 'pod', 'SARR-000001');

        foreach (self::PAGES as $path) {
            // Not even for the photo's own uploader: a thumbnail stands for the plant (D48).
            $page = $this->send('GET', $path, $this->otherGrower)->body();
            $this->assertFalse(str_contains($page, 'src="/photos/' . $photoId . '/thumb"'), "$path: no thumbnail.");
            $this->assertTrue(str_contains($page, 'href="/plants/SARR-000001"'), "$path: the link is still there.");
        }
    }

    // ---- Thumbnails in the Seed Crosses and Growouts tables ---------------------------

    public function testTheSeedCrossAndGrowoutTablesShowTheTopPhotoOfEach(): void
    {
        $this->photoOfGrowout(1, false, 'private');
        $public = $this->photoOfGrowout(5, true, 'public');
        $private = $this->photoOfGrowout(9, false, 'private, more votes');

        foreach (['/crosses/DC-000001' => 'Seed Crosses', '/seed-crosses/SC-000001' => 'Growouts'] as $path => $table) {
            foreach ([null, $this->grower] as $viewer) {
                $page = $this->send('GET', $path, $viewer)->body();
                $this->assertSame(1, substr_count($page, 'class="list-thumb" src="/photos/' . $public . '/thumb"'), "$path: the $table table shows the public photo.");
                $this->assertFalse(str_contains($page, 'class="list-thumb" src="/photos/' . $private . '/thumb"'), "$path: never a private one, even for its uploader.");
            }
        }
    }

    public function testARowWithNoPublicPhotoHasAnEmptyThumbnailCell(): void
    {
        foreach (['/crosses/DC-000001', '/seed-crosses/SC-000001'] as $path) {
            $page = $this->send('GET', $path)->body();
            $this->assertSame(0, substr_count($page, 'class="list-thumb"'), "$path: no thumbnail.");
            $this->assertSame(1, substr_count($page, '<th scope="col" class="table__thumb"><span class="visually-hidden">Photo</span></th>'), "$path: the column is there.");
        }
    }

    // ---- "Create this parent's record" ------------------------------------------------

    public function testOnlyASignedInMemberIsOfferedToCreateAParentsRecord(): void
    {
        foreach (self::PAGES as $path) {
            $this->assertFalse(str_contains($this->send('GET', $path)->body(), self::CREATE), "$path: not for a visitor.");

            $page = $this->send('GET', $path, $this->otherGrower)->body();
            $this->assertTrue(str_contains($page, self::CREATE_POD) && str_contains($page, self::CREATE_POLLEN), "$path: both parents, for any member.");
        }

        $this->app()->parentLinkService()->setCrossParent($this->grower, $this->cross->id, 'pod', $this->parentRecord('Flava Parent')->code());
        foreach (self::PAGES as $path) {
            $page = $this->send('GET', $path, $this->otherGrower)->body();
            $this->assertFalse(str_contains($page, self::CREATE_POD), "$path: not for a parent that has its record.");
            $this->assertTrue(str_contains($page, self::CREATE_POLLEN), "$path: still for the other.");
        }

        // Signing in leads back to the plain form: the link is only drawn for a member already signed in.
        $this->assertRedirect(
            $this->send('GET', '/plants/new', null, [], ['parent_of' => 'DC-000001', 'side' => 'pollen']),
            '/sign-in?next=%2Fplants%2Fnew%3Fparent_of%3DDC-000001%26side%3Dpollen'
        );
    }

    public function testTheFormIsFilledInAndSavingLinksTheNewRecordToTheCross(): void
    {
        $form = $this->send('GET', '/plants/new', $this->otherGrower, [], ['parent_of' => 'DC-000001', 'side' => 'pollen']);
        $this->assertSame(200, $form->status());
        $body = $form->body();
        $this->assertTrue(str_contains($body, '<h1>Add the pollen parent of DC-000001</h1>'));
        $this->assertSame(1, preg_match('/name="name"\s+value="S\. purpurea"/', $body), 'The name as typed on the cross.');
        $this->assertTrue(str_contains($body, '<input type="hidden" name="parent_of" value="DC-000001">'));
        $this->assertTrue(str_contains($body, '<input type="hidden" name="side" value="pollen">'));

        $saved = $this->send('POST', '/plants/new', $this->otherGrower, [
            'name' => 'S. purpurea', 'no_cross' => '1', 'grows_it' => '1', 'parent_of' => 'DC-000001', 'side' => 'pollen',
        ]);
        $this->assertRedirect($saved, '/plants/SARR-000001');

        $cross = $this->crossNow();
        $this->assertSame(1, $cross->pollenParentPlantId, 'Linked as the pollen parent.');
        $this->assertSame(null, $cross->podParentPlantId);
        $log = $this->db->fetchOne(
            "SELECT * FROM change_log WHERE entity_type = 'directional_cross' AND field = 'pollen_parent_plant'"
        );
        $this->assertSame('link', $log['action'] ?? null, 'The link is logged.');
        $this->assertSame($this->otherGrower->id, (int) $log['user_id']);
        $this->assertSame('SARR-000001', $log['new_value']);
    }

    public function testAMistakeInTheFormKeepsTheCrossAndLinksNothing(): void
    {
        $bad = $this->send('POST', '/plants/new', $this->otherGrower, [
            'name' => 'S. purpurea', 'pod_parent' => 'S. alata', 'parent_of' => 'DC-000001', 'side' => 'pollen',
        ]);
        $this->assertSame(422, $bad->status());
        $this->assertTrue(str_contains($bad->body(), '<input type="hidden" name="parent_of" value="DC-000001">'), 'Sent again, it still links.');
        $this->assertSame(0, $this->plantCount());
        $this->assertSame(null, $this->crossNow()->pollenParentPlantId);
    }

    public function testAParentThatHasItsRecordIsNotCreatedAgain(): void
    {
        $this->app()->parentLinkService()->setCrossParent($this->grower, $this->cross->id, 'pod', $this->parentRecord('Flava Parent')->code());

        $this->assertRedirect(
            $this->send('GET', '/plants/new', $this->otherGrower, [], ['parent_of' => 'DC-000001', 'side' => 'pod']),
            '/crosses/DC-000001'
        );

        // Sent from a form opened before the parent was linked.
        $late = $this->send('POST', '/plants/new', $this->otherGrower, [
            'name' => 'S. flava', 'no_cross' => '1', 'parent_of' => 'DC-000001', 'side' => 'pod',
        ]);
        $this->assertSame(422, $late->status());
        $this->assertTrue(str_contains($late->body(), 'already has a plant record'));
        $this->assertSame(1, $this->plantCount(), 'Nothing was added.');
        $this->assertSame(1, $this->crossNow()->podParentPlantId, 'The link stays as it was.');
    }

    public function testAParentThatIsNoOnePlantIsNotOffered(): void
    {
        $open = $this->app()->directionalCrossService()->create($this->grower, ['pod_parent' => 'S. alata', 'pollen_parent' => 'Open pollinated'], []);
        $page = $this->send('GET', $open->path(), $this->otherGrower)->body();
        $this->assertTrue(str_contains($page, 'parent_of=' . $open->code() . '&amp;side=pod'));
        $this->assertFalse(str_contains($page, 'parent_of=' . $open->code() . '&amp;side=pollen'), 'Not for "open pollinated".');
        $this->assertRedirect(
            $this->send('GET', '/plants/new', $this->otherGrower, [], ['parent_of' => $open->code(), 'side' => 'pollen']),
            $open->path()
        );

        $self = $this->app()->directionalCrossService()->create($this->grower, ['pod_parent' => 'Big Red', 'is_self' => true], []);
        $page = $this->send('GET', $self->path(), $this->otherGrower)->body();
        $this->assertTrue(str_contains($page, 'parent_of=' . $self->code() . '&amp;side=pod'));
        $this->assertFalse(str_contains($page, 'parent_of=' . $self->code() . '&amp;side=pollen'), 'A self has no pollen parent of its own (D98).');
    }

    public function testTheRecordOfASelfsParentIsLinkedOnBothSides(): void
    {
        $self = $this->app()->directionalCrossService()->create($this->grower, ['pod_parent' => 'Big Red', 'is_self' => true], []);

        $saved = $this->send('POST', '/plants/new', $this->otherGrower, [
            'name' => 'Big Red', 'no_cross' => '1', 'parent_of' => $self->code(), 'side' => 'pod',
        ]);
        $this->assertRedirect($saved, '/plants/SARR-000001');
        $now = $this->app()->directionalCrossRepository()->find($self->id);
        $this->assertSame([1, 1], [$now?->podParentPlantId, $now?->pollenParentPlantId], 'A self repeats its pod parent (migration 0030).');
    }

    public function testAnAddressThatNamesNoParentIsRefused(): void
    {
        $this->assertSame(404, $this->send('GET', '/plants/new', $this->otherGrower, [], ['parent_of' => 'DC-999999', 'side' => 'pod'])->status());
        $this->assertSame(404, $this->send('GET', '/plants/new', $this->otherGrower, [], ['parent_of' => 'nonsense', 'side' => 'pod'])->status());
        $this->assertSame(400, $this->send('GET', '/plants/new', $this->otherGrower, [], ['parent_of' => 'DC-000001', 'side' => 'stem'])->status());
        $this->assertSame(400, $this->send('POST', '/plants/new', $this->otherGrower, ['name' => 'x', 'no_cross' => '1', 'parent_of' => 'DC-000001'])->status());
        $this->assertSame(0, $this->plantCount());
    }

    // ---- Helpers ---------------------------------------------------------------------------

    /** A plant entered directly by $otherGrower, who grows it, so it has a grower copy for photos. */
    private function parentRecord(string $name): \SarrSelectReg\Plants\Plant
    {
        return $this->app()->plantService()->createDirect($this->otherGrower, ['name' => $name, 'no_cross' => true, 'grows_it' => true], []);
    }

    /** A photo of the plant's grower copy, uploaded by $otherGrower. Returns its id. */
    private function photoOfPlant(\SarrSelectReg\Plants\Plant $plant, bool $public): int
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

    private function crossNow(): DirectionalCross
    {
        return $this->app()->directionalCrossRepository()->find($this->cross->id) ?? $this->fail('The cross is gone.');
    }

    private function plantCount(): int
    {
        return (int) $this->db->fetchValue('SELECT COUNT(*) FROM plants');
    }
}
