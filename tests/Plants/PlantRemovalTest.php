<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Plants;

use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Plants\PlantRemovalService;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * Removing, restoring and merging plant records (DECISIONS D27).
 *
 *   $picked  SARR-1, picked out of GO-1 by $grower, named 'Big Red'
 *   $twin    SARR-2, entered directly by $otherGrower: a second record of the same plant
 *   $child   SARR-3, entered directly by $grower, 'Big Red' × 'S. alata'
 */
final class PlantRemovalTest extends ControllerTestCase
{
    private PlantRemovalService $removal;
    private Plant $picked;
    private Plant $twin;
    private Plant $child;

    public function setUp(): void
    {
        parent::setUp();
        $this->removal = $this->app()->plantRemovalService();
        $plants = $this->app()->plantService();
        $this->picked = $plants->pickOut($this->grower, $this->growout->id, ['name' => 'Big Red'], []);
        $this->twin = $plants->createDirect($this->otherGrower, ['no_cross' => true, 'name' => 'Big Red'], []);
        $this->child = $plants->createDirect($this->grower, ['pod_parent' => 'Big Red', 'pollen_parent' => 'S. alata'], []);
    }

    // ---- Remove and restore --------------------------------------------------

    public function testARemovedRecordIsHiddenButKept(): void
    {
        $this->removal->remove($this->moderator, $this->picked->id, "  Made by\n mistake ");

        $removed = $this->fresh($this->picked);
        $this->assertTrue($removed->isRemoved() && !$removed->isMerged());
        $this->assertSame('Made by mistake', $removed->removeReason);
        $this->assertSame($this->moderator->displayName, $removed->removedByName);

        // Gone from the list, the search, the Growout's list and its count.
        $this->assertFalse(str_contains($this->send('GET', '/plants')->body(), $this->picked->path()));
        $this->assertFalse(str_contains($this->send('GET', '/plants', null, [], ['q' => 'big red'])->body(), $this->picked->path()));
        $this->assertFalse(str_contains($this->send('GET', $this->growout->path())->body(), $this->picked->path()));
        $this->assertSame(0, $this->app()->plantRepository()->countForGrowout($this->growout->id));

        // Its address says what happened, and shows nothing else.
        $page = $this->send('GET', $this->picked->path());
        $this->assertSame(410, $page->status());
        $this->assertTrue(str_contains($page->body(), 'This plant record was removed'));
        // Who removed it and why: signed-in members only (D161 point 9).
        $this->assertFalse(str_contains($page->body(), 'Made by mistake'), 'No reason for visitors.');
        $this->assertFalse(str_contains($page->body(), $this->moderator->displayName));
        $this->assertTrue(str_contains($this->send('GET', $this->picked->path(), $this->grower)->body(), 'Made by mistake'));
        $this->assertFalse(str_contains($page->body(), 'Big Red'));
        $this->assertFalse(str_contains($page->body(), '/restore'), 'No restore button for visitors.');
        $this->assertTrue(str_contains($this->send('GET', $this->picked->path(), $this->moderator)->body(), '/restore'));

        $this->assertSame(1, (int) $this->db->fetchValue("SELECT COUNT(*) FROM change_log WHERE entity_type = 'plant' AND action = 'remove' AND note = 'Made by mistake'"));
    }

    public function testARemovedRecordCannotBeChanged(): void
    {
        $this->removal->remove($this->admin, $this->picked->id, 'Made by mistake');

        $this->assertFalse($this->app()->plantService()->canEdit($this->grower, $this->fresh($this->picked)));
        $this->assertFalse($this->app()->plantService()->canEdit($this->admin, $this->fresh($this->picked)));
        $this->assertSame(403, $this->send('GET', $this->picked->path() . '/edit', $this->grower)->status());
        $this->assertSame(403, $this->send('POST', $this->picked->path() . '/stage', $this->grower, ['stage' => 'candidate', 'note' => 'x'])->status());
        $this->assertThrows(ValidationException::class, fn () => $this->removal->remove($this->admin, $this->picked->id, 'Again'));
    }

    public function testOnlyModeratorsAndAdminsRemoveRestoreAndMerge(): void
    {
        // Not even the person who added the plant.
        $this->assertThrows(HttpException::class, fn () => $this->removal->remove($this->grower, $this->picked->id, 'Mine'));
        $this->assertThrows(HttpException::class, fn () => $this->removal->merge($this->grower, $this->picked->id, 'SARR-2', 'Mine'));
        $this->assertFalse(str_contains($this->send('GET', $this->picked->path(), $this->grower)->body(), 'Moderator tools'));
        $this->assertTrue(str_contains($this->send('GET', $this->picked->path(), $this->moderator)->body(), 'Moderator tools'));

        foreach (['remove', 'restore', 'merge'] as $action) {
            $path = $this->picked->path() . '/' . $action;
            $post = ['reason' => 'Mine', 'into_code' => 'SARR-2'];
            $this->assertRedirect($this->send('POST', $path, null, $post), '/sign-in?next=%2F', $action);
            $this->assertSame(403, $this->send('POST', $path, $this->grower, $post)->status(), $action);
            $this->assertSame(400, $this->send('POST', $path, $this->moderator, $post, [], false)->status(), $action);
        }
        $this->assertFalse($this->fresh($this->picked)->isRemoved());
    }

    public function testAReasonIsRequired(): void
    {
        foreach (['', "  \n ", str_repeat('a', PlantRemovalService::REASON_MAX + 1)] as $reason) {
            $this->assertThrows(ValidationException::class, fn () => $this->removal->remove($this->moderator, $this->picked->id, $reason));
            $this->assertThrows(ValidationException::class, fn () => $this->removal->merge($this->moderator, $this->twin->id, 'SARR-1', $reason));
        }
        $this->assertFalse($this->fresh($this->picked)->isRemoved() || $this->fresh($this->twin)->isRemoved());
    }

    public function testARemovedRecordIsRestored(): void
    {
        $this->removal->remove($this->moderator, $this->picked->id, 'Made by mistake');
        $this->assertRedirect($this->send('POST', $this->picked->path() . '/restore', $this->moderator), $this->picked->path());

        $this->assertFalse($this->fresh($this->picked)->isRemoved());
        $this->assertSame(200, $this->send('GET', $this->picked->path())->status());
        $this->assertTrue(str_contains($this->send('GET', '/plants')->body(), $this->picked->path()));

        // Restoring a record that is not removed is refused.
        $this->assertThrows(ValidationException::class, fn () => $this->removal->restore($this->moderator, $this->picked->id));
    }

    public function testARecordIsNotRestoredIntoAGrowoutThatHasFilledUp(): void
    {
        $this->app()->growoutService()->update($this->grower, $this->growout->id, [
            'grower' => \SarrSelectReg\Crosses\GrowoutService::GROWER_MEMBER, 'sown_date' => ['year' => '2026'],
            'seeds_sown' => '20', 'germinated' => '1',
        ], []);
        $this->removal->remove($this->moderator, $this->picked->id, 'Made by mistake');
        // Removing it made room for one, which is now taken.
        $this->app()->plantService()->pickOut($this->grower, $this->growout->id, [], []);

        $error = $this->assertThrows(ValidationException::class, fn () => $this->removal->restore($this->moderator, $this->picked->id));
        $this->assertTrue(str_contains($error->errors()['form'], 'no room'));
        $this->assertTrue($this->fresh($this->picked)->isRemoved());
    }

    // ---- Merge ---------------------------------------------------------------

    public function testAMergedRecordForwardsToTheKeptOneAndItsLinksMove(): void
    {
        $links = $this->app()->parentLinkService();
        $links->setPlantParent($this->grower, $this->child->id, 'pod', $this->twin->code());
        $other = $this->app()->directionalCrossService()->create($this->grower, ['pod_parent' => 'S. minor', 'pollen_parent' => 'Big Red'], []);
        $links->setCrossParent($this->grower, $other->id, 'pollen', $this->twin->code());

        $response = $this->send('POST', $this->twin->path() . '/merge', $this->moderator, ['into_code' => 'sarr-1', 'reason' => 'Same plant, entered twice']);
        $this->assertRedirect($response, $this->picked->path());

        $merged = $this->fresh($this->twin);
        $this->assertTrue($merged->isRemoved() && $merged->isMerged());
        $this->assertSame('SARR-000001', $merged->mergedIntoCode());

        // The old address forwards; the old ID in a search box gets there too.
        $this->assertRedirect($this->send('GET', $this->twin->path()), $this->picked->path());
        $this->assertFalse(str_contains($this->send('GET', '/plants')->body(), $this->twin->path()));

        // Parent links that named the merged record now name the kept one.
        $this->assertSame('SARR-000001', $this->fresh($this->child)->podParentPlantCode());
        $this->assertSame('SARR-000001', $this->app()->directionalCrossRepository()->find($other->id)->pollenParentPlantCode());

        $this->assertSame(2, (int) $this->db->fetchValue("SELECT COUNT(*) FROM change_log WHERE action = 'merge' AND note = 'Same plant, entered twice'"));
        $this->assertSame(2, (int) $this->db->fetchValue("SELECT COUNT(*) FROM change_log WHERE action = 'link' AND note = 'records merged' AND old_value = 'SARR-000002' AND new_value = 'SARR-000001'"));

        // A merge is not undone with Restore.
        $this->assertThrows(ValidationException::class, fn () => $this->removal->restore($this->moderator, $this->twin->id));
    }

    public function testTheMergeFormSaysWhatHappensToTheHoldersRecords(): void
    {
        $page = $this->send('GET', $this->twin->path(), $this->moderator)->body();
        $this->assertTrue(str_contains($page, 'so do the collection records of the members who hold it'));
    }

    public function testAMergeFollowsOnWhenTheKeptRecordIsMergedLater(): void
    {
        $this->removal->merge($this->moderator, $this->twin->id, 'SARR-1', 'Same plant');
        $third = $this->app()->plantService()->createDirect($this->grower, ['no_cross' => true], []);
        $this->removal->merge($this->moderator, $this->picked->id, $third->code(), 'Same plant again');

        $this->assertSame($third->id, $this->removal->forwardedTo($this->fresh($this->twin))->id);
        $this->assertRedirect($this->send('GET', $this->twin->path()), $third->path());
    }

    public function testTheRecordToKeepMustBeAnotherLivePlant(): void
    {
        $gone = $this->app()->plantService()->createDirect($this->grower, ['no_cross' => true], []);
        $this->removal->remove($this->moderator, $gone->id, 'Made by mistake');

        foreach (['', 'DC-1', 'SARR-99', $this->twin->code(), $gone->code()] as $code) {
            $error = $this->assertThrows(ValidationException::class, fn () => $this->removal->merge($this->moderator, $this->twin->id, $code, 'Same plant'));
            $this->assertTrue(isset($error->errors()['into_code']), $code);
        }
        $this->assertFalse($this->fresh($this->twin)->isRemoved());
    }

    public function testAPlantIsNotMergedWithItsOwnAncestorOrDescendant(): void
    {
        $this->app()->parentLinkService()->setPlantParent($this->grower, $this->child->id, 'pod', $this->twin->code());

        $down = $this->assertThrows(ValidationException::class, fn () => $this->removal->merge($this->moderator, $this->twin->id, $this->child->code(), 'Same plant'));
        $this->assertTrue(str_contains($down->errors()['into_code'], 'ancestor'));
        $up = $this->assertThrows(ValidationException::class, fn () => $this->removal->merge($this->moderator, $this->child->id, $this->twin->code(), 'Same plant'));
        $this->assertTrue(str_contains($up->errors()['into_code'], 'ancestor'));

        // Through a cross as well: SARR-1 was picked out of DC-1, so DC-1's parent is its ancestor.
        $this->app()->parentLinkService()->setCrossParent($this->grower, $this->cross->id, 'pod', $this->twin->code());
        $this->assertThrows(ValidationException::class, fn () => $this->removal->merge($this->moderator, $this->twin->id, $this->picked->code(), 'Same plant'));
        $this->assertFalse($this->fresh($this->twin)->isRemoved() || $this->fresh($this->child)->isRemoved());
    }

    public function testAFailedMergeChangesNothing(): void
    {
        $this->app()->parentLinkService()->setPlantParent($this->grower, $this->child->id, 'pod', $this->twin->code());
        // Without the change log a write inside the transaction fails; the rest must roll back.
        $this->db->run('DROP TABLE change_log');

        $this->assertThrows(\Throwable::class, fn () => $this->removal->merge($this->moderator, $this->twin->id, 'SARR-1', 'Same plant'));

        $this->assertFalse($this->fresh($this->twin)->isRemoved());
        $this->assertSame('SARR-000002', $this->fresh($this->child)->podParentPlantCode());
    }

    // ---- Links to and from removed records (D35, and the 2026-12-06 review) ----

    public function testLinksToARemovedPlantAreKeptAndShownAsRemoved(): void
    {
        $links = $this->app()->parentLinkService();
        $links->setPlantParent($this->grower, $this->child->id, 'pod', $this->twin->code());
        $other = $this->app()->directionalCrossService()->create($this->grower, ['pod_parent' => 'Big Red', 'pollen_parent' => 'S. minor'], []);
        $links->setCrossParent($this->grower, $other->id, 'pod', $this->twin->code());

        $this->removal->remove($this->moderator, $this->twin->id, 'Made by mistake');

        $this->assertSame($this->twin->code(), $this->fresh($this->child)->podParentPlantCode(), 'The link is kept.');
        foreach ([$this->child->path(), $other->path()] as $path) {
            $page = $this->send('GET', $path)->body();
            $this->assertTrue(str_contains($page, $this->twin->path()), $path);
            $this->assertTrue(str_contains($page, 'removed</span>)'), $path);
        }

        // Restored: the same link, no longer marked.
        $this->removal->restore($this->moderator, $this->twin->id);
        $this->assertFalse(str_contains($this->send('GET', $this->child->path())->body(), 'removed</span>)'));
    }

    public function testARemovedPlantCannotBeLinkedAsAParentOfACross(): void
    {
        $this->removal->remove($this->moderator, $this->twin->id, 'Made by mistake');

        $error = $this->assertThrows(
            ValidationException::class,
            fn () => $this->app()->parentLinkService()->setCrossParent($this->grower, $this->cross->id, 'pod', $this->twin->code())
        );
        $this->assertTrue(str_contains($error->errors()['plant_code'], 'removed'));
    }

    public function testAMergeAlsoMovesTheLinksOfRemovedPlants(): void
    {
        // SARR-3's pod parent is SARR-2; SARR-3 is removed, then SARR-2 is merged into SARR-1.
        $links = $this->app()->parentLinkService();
        $links->setPlantParent($this->grower, $this->child->id, 'pod', $this->twin->code());
        $this->removal->remove($this->moderator, $this->child->id, 'Made by mistake');
        $this->removal->merge($this->moderator, $this->twin->id, $this->picked->code(), 'Same plant');

        // Restored, SARR-3 names the kept record, not the merged one.
        $this->removal->restore($this->moderator, $this->child->id);
        $this->assertSame($this->picked->code(), $this->fresh($this->child)->podParentPlantCode());
    }

    public function testTheAncestorCheckFollowsAMerge(): void
    {
        // A link left pointing at a merged record (made here straight in the table, as
        // older data might have it) must still count as a link to the kept record.
        $kept = $this->app()->plantService()->createDirect($this->grower, ['pod_parent' => 'unknown', 'pollen_parent' => 'unknown'], []);
        $this->removal->merge($this->moderator, $this->twin->id, $kept->code(), 'Same plant');
        $this->db->updateById('plants', $this->child->id, ['pod_parent_plant_id' => $this->twin->id]);

        // SARR-3 descends from SARR-2, which is now $kept: $kept cannot take SARR-3 as a parent.
        $error = $this->assertThrows(
            ValidationException::class,
            fn () => $this->app()->parentLinkService()->setPlantParent($this->grower, $kept->id, 'pod', $this->child->code())
        );
        $this->assertTrue(str_contains($error->errors()['plant_code'], 'descended'));
    }

    public function testEveryChangeToARemovedRecordIsRefusedSayingWhy(): void
    {
        $this->removal->remove($this->moderator, $this->child->id, 'Made by mistake');
        $path = $this->child->path();

        foreach ([$this->grower, $this->moderator] as $user) {
            $this->assertSame(403, $this->send('POST', $path . '/edit', $user, ['pod_parent' => 'A', 'pollen_parent' => 'B'])->status());
            $this->assertSame(403, $this->send('POST', $path . '/parents', $user, ['side' => 'pod', 'plant_code' => 'SARR-1'])->status());
            $this->assertSame(403, $this->send('POST', $path . '/stage', $user, ['stage' => 'candidate', 'note' => 'x'])->status());
        }
        $error = $this->assertThrows(HttpException::class, fn () => $this->app()->plantService()->guardEditable($this->moderator, $this->fresh($this->child)));
        $this->assertTrue(str_contains($error->getMessage(), 'has been removed'), 'Not "only the person who added it".');
    }

    public function testARemovedPlantFreesItsPlaceInTheGrowout(): void
    {
        $this->app()->growoutService()->update($this->grower, $this->growout->id, [
            'grower' => \SarrSelectReg\Crosses\GrowoutService::GROWER_MEMBER, 'sown_date' => ['year' => '2026'],
            'seeds_sown' => '20', 'germinated' => '1',
        ], []);
        $this->assertThrows(ValidationException::class, fn () => $this->app()->plantService()->pickOut($this->grower, $this->growout->id, [], []));

        $this->removal->remove($this->moderator, $this->picked->id, 'Made by mistake');

        $this->assertSame(1, $this->app()->plantRepository()->countForGrowout(
            $this->app()->plantService()->pickOut($this->grower, $this->growout->id, [], [])->growoutId
        ));
    }

    private function fresh(Plant $plant): Plant
    {
        return $this->app()->plantRepository()->find($plant->id);
    }
}
