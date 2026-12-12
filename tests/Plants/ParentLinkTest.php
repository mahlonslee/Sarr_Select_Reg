<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Plants;

use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Plants\ParentLinkService;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * Linking a parent to the plant record of that parent (DECISIONS D9, D28),
 * and the same-name warning (D20).
 *
 * Besides the sample chain (DC-1 S. flava × S. purpurea > SC-1 > GO-1, by
 * $grower) each test has:
 *   $mother  SARR-1, entered directly by $otherGrower, not from a recorded cross
 *   $child   SARR-2, entered directly by $grower, 'Mother clone' × 'S. alata'
 *   $picked  SARR-3, picked out of GO-1 by $grower
 */
final class ParentLinkTest extends ControllerTestCase
{
    private ParentLinkService $links;
    private Plant $mother;
    private Plant $child;
    private Plant $picked;

    public function setUp(): void
    {
        parent::setUp();
        $this->links = $this->app()->parentLinkService();
        $plants = $this->app()->plantService();
        $this->mother = $plants->createDirect($this->otherGrower, ['no_cross' => true, 'name' => 'Mother clone'], []);
        $this->child = $plants->createDirect($this->grower, ['pod_parent' => 'Mother clone', 'pollen_parent' => 'S. alata'], []);
        $this->picked = $plants->pickOut($this->grower, $this->growout->id, ['name' => 'Big Red'], []);
    }

    // ---- Plants entered directly ---------------------------------------------

    public function testAParentOfADirectEntryIsLinkedAndUnlinked(): void
    {
        $linked = $this->links->setPlantParent($this->grower, $this->child->id, 'pod', ' sarr-1 ');
        $this->assertSame($this->mother->id, $linked?->id);

        $child = $this->fresh($this->child);
        $this->assertSame('SARR-000001', $child->podParentPlantCode());
        $this->assertSame(null, $child->pollenParentPlantCode());
        $this->assertSame('Mother clone', $child->podParent(), 'The typed name stays.');

        $this->assertSame(null, $this->links->setPlantParent($this->grower, $this->child->id, 'pod', ''));
        $this->assertSame(null, $this->fresh($this->child)->podParentPlantCode());

        $logged = $this->db->fetchAll("SELECT action, field, old_value, new_value FROM change_log WHERE entity_type = 'plant' AND field = 'pod_parent_plant' ORDER BY id");
        $this->assertSame(
            [['link', 'pod_parent_plant', null, 'SARR-000001'], ['unlink', 'pod_parent_plant', 'SARR-000001', null]],
            array_map('array_values', $logged)
        );
    }

    public function testOnlyThoseWhoMayEditThePlantMayLinkItsParents(): void
    {
        $this->assertThrows(HttpException::class, fn () => $this->links->setPlantParent($this->otherGrower, $this->child->id, 'pod', 'SARR-1'));
        $this->assertSame(null, $this->fresh($this->child)->podParentPlantCode());

        // A Moderator may, and must say why; the reason is kept in the change log (D61).
        $noReason = $this->assertThrows(ValidationException::class, fn () => $this->links->setPlantParent($this->moderator, $this->child->id, 'pod', 'SARR-1'));
        $this->assertTrue(isset($noReason->errors()['reason']));
        $this->assertSame(null, $this->fresh($this->child)->podParentPlantCode());

        $this->assertSame($this->mother->id, $this->links->setPlantParent($this->moderator, $this->child->id, 'pod', 'SARR-1', 'Known parent')?->id);
        $this->assertSame(1, (int) $this->db->fetchValue("SELECT COUNT(*) FROM change_log WHERE entity_type = 'plant' AND action = 'moderator_edit' AND note = 'Known parent'"));

        // The same on a cross that someone else added.
        $noReason = $this->assertThrows(ValidationException::class, fn () => $this->links->setCrossParent($this->moderator, $this->cross->id, 'pod', 'SARR-1'));
        $this->assertTrue(isset($noReason->errors()['reason']));
        $this->links->setCrossParent($this->moderator, $this->cross->id, 'pod', 'SARR-1', 'Known parent of the cross');
        $this->assertSame(1, (int) $this->db->fetchValue("SELECT COUNT(*) FROM change_log WHERE entity_type = 'directional_cross' AND action = 'moderator_edit'"));
    }

    public function testTheLinkedRecordMustBeAUsablePlant(): void
    {
        $removed = $this->app()->plantService()->createDirect($this->grower, ['no_cross' => true], []);
        $this->app()->plantRemovalService()->remove($this->moderator, $removed->id, 'Entered twice');

        foreach (['GO-1', 'banana', 'SARR-99', $removed->code(), $this->child->code()] as $code) {
            $error = $this->assertThrows(ValidationException::class, fn () => $this->links->setPlantParent($this->grower, $this->child->id, 'pollen', $code));
            $this->assertTrue(isset($error->errors()['plant_code']), $code);
        }
        $this->assertThrows(HttpException::class, fn () => $this->links->setPlantParent($this->grower, $this->child->id, 'sideways', 'SARR-1'));
        $this->assertSame(null, $this->fresh($this->child)->pollenParentPlantCode());
    }

    public function testPlantsWithNoParentsOfTheirOwnCannotBeLinked(): void
    {
        // Not from a recorded cross: no parent to link.
        $this->assertThrows(ValidationException::class, fn () => $this->links->setPlantParent($this->otherGrower, $this->mother->id, 'pod', $this->child->code()));
        // From a Growout: its parents are the cross's.
        $error = $this->assertThrows(ValidationException::class, fn () => $this->links->setPlantParent($this->grower, $this->picked->id, 'pod', 'SARR-1'));
        $this->assertTrue(str_contains($error->errors()['plant_code'], 'DC-000001'));
    }

    public function testALinkThatWouldMakeAPlantItsOwnAncestorIsRefused(): void
    {
        $grandchild = $this->app()->plantService()->createDirect($this->grower, ['pod_parent' => 'Child', 'pollen_parent' => 'unknown'], []);
        $this->links->setPlantParent($this->grower, $grandchild->id, 'pod', $this->child->code());

        // The grandchild cannot become a parent of the child it descends from.
        $error = $this->assertThrows(ValidationException::class, fn () => $this->links->setPlantParent($this->grower, $this->child->id, 'pollen', $grandchild->code()));
        $this->assertTrue(str_contains($error->errors()['plant_code'], 'descended'));
    }

    public function testChangingAParentNameDropsThatParentsLink(): void
    {
        $this->links->setPlantParent($this->grower, $this->child->id, 'pod', 'SARR-1');
        $plants = $this->app()->plantService();

        // A change that compares as the same name (capitals, spaces) keeps the link.
        $plants->update($this->grower, $this->child->id, ['pod_parent' => 'mother  CLONE', 'pollen_parent' => 'S. alata'], []);
        $this->assertSame('SARR-000001', $this->fresh($this->child)->podParentPlantCode());

        $plants->update($this->grower, $this->child->id, ['pod_parent' => 'Another clone', 'pollen_parent' => 'S. alata'], []);
        $this->assertSame(null, $this->fresh($this->child)->podParentPlantCode());
    }

    // ---- Directional Crosses -------------------------------------------------

    public function testACrossParentLinkShowsOnThePlantsPickedFromIt(): void
    {
        $this->links->setCrossParent($this->grower, $this->cross->id, 'pollen', 'SARR-1');

        $this->assertSame('SARR-000001', $this->app()->directionalCrossRepository()->find($this->cross->id)->pollenParentPlantCode());
        $picked = $this->fresh($this->picked);
        $this->assertSame('SARR-000001', $picked->pollenParentPlantCode());
        $this->assertSame(null, $picked->ownPollenParentPlantId, 'The plant holds no link of its own.');

        $this->assertThrows(HttpException::class, fn () => $this->links->setCrossParent($this->otherGrower, $this->cross->id, 'pod', 'SARR-1'));
    }

    public function testACrossCannotHaveAPlantThatComesFromItAsAParent(): void
    {
        $direct = $this->assertThrows(ValidationException::class, fn () => $this->links->setCrossParent($this->grower, $this->cross->id, 'pod', $this->picked->code()));
        $this->assertTrue(str_contains($direct->errors()['plant_code'], 'comes from this cross'));

        // Nor a plant whose own parent comes from it.
        $this->links->setPlantParent($this->grower, $this->child->id, 'pod', $this->picked->code());
        $through = $this->assertThrows(ValidationException::class, fn () => $this->links->setCrossParent($this->grower, $this->cross->id, 'pod', $this->child->code()));
        $this->assertTrue(str_contains($through->errors()['plant_code'], 'through SARR-000003'));
    }

    public function testChangingACrossParentNameDropsThatParentsLink(): void
    {
        $this->links->setCrossParent($this->grower, $this->cross->id, 'pod', 'SARR-1');
        $this->links->setCrossParent($this->grower, $this->cross->id, 'pollen', 'SARR-2');

        $this->app()->directionalCrossService()->update($this->grower, $this->cross->id, ['pod_parent' => 's. FLAVA', 'pollen_parent' => 'S. rosea'], []);

        $cross = $this->app()->directionalCrossRepository()->find($this->cross->id);
        $this->assertSame('SARR-000001', $cross->podParentPlantCode(), 'Same name, typed differently: the link stays.');
        $this->assertSame(null, $cross->pollenParentPlantCode());
    }

    // ---- Pages ---------------------------------------------------------------

    public function testLinksAreMadeThroughThePagesAndShownBothWays(): void
    {
        $this->assertRedirect(
            $this->send('POST', $this->cross->path() . '/parents', $this->grower, ['side' => 'pod', 'plant_code' => 'SARR-1']),
            $this->cross->path()
        );
        $this->assertRedirect(
            $this->send('POST', $this->child->path() . '/parents', $this->grower, ['side' => 'pod', 'plant_code' => 'SARR-1']),
            $this->child->path()
        );

        $this->assertTrue(str_contains($this->send('GET', $this->cross->path())->body(), '/plants/SARR-000001'));
        $this->assertTrue(str_contains($this->send('GET', $this->picked->path())->body(), '/plants/SARR-000001'));

        $mother = $this->send('GET', $this->mother->path())->body();
        $this->assertTrue(str_contains($mother, 'Used as a parent'));
        $this->assertTrue(str_contains($mother, $this->cross->path()) && str_contains($mother, $this->child->path()));
    }

    public function testTheLinkFormsAreOnlyForThoseWhoMayUseThem(): void
    {
        $post = ['side' => 'pod', 'plant_code' => 'SARR-1'];

        foreach ([$this->cross->path(), $this->child->path()] as $path) {
            $this->assertTrue(str_contains($this->send('GET', $path, $this->grower)->body(), $path . '/parents'), $path);
            $this->assertFalse(str_contains($this->send('GET', $path, $this->otherGrower)->body(), $path . '/parents'), $path);
            $this->assertFalse(str_contains($this->send('GET', $path)->body(), $path . '/parents'), $path);

            $this->assertRedirect($this->send('POST', $path . '/parents', null, $post), '/sign-in?next=%2F', $path);
            $this->assertSame(403, $this->send('POST', $path . '/parents', $this->otherGrower, $post)->status(), $path);
            $this->assertSame(400, $this->send('POST', $path . '/parents', $this->grower, $post, [], false)->status(), $path);
        }
        // A plant from a Growout is pointed to its cross instead of getting a form.
        $picked = $this->send('GET', $this->picked->path(), $this->grower)->body();
        $this->assertFalse(str_contains($picked, $this->picked->path() . '/parents'));
        $this->assertTrue(str_contains($picked, "do it on that cross's page"));
    }

    // ---- Same name (D20) -----------------------------------------------------

    public function testAnotherPlantWithTheSameNameIsAllowedAndPointedOut(): void
    {
        $plants = $this->app()->plantService();
        $twin = $plants->createDirect($this->grower, ['no_cross' => true, 'name' => 'big  RED'], []);

        $this->assertSame([$this->picked->id], array_map(static fn (Plant $plant): int => $plant->id, $plants->sameNamed($twin)));
        $this->assertSame([], $plants->sameNamed($this->child), 'A plant with no name matches nothing.');

        $page = $this->send('GET', $twin->path())->body();
        $this->assertTrue(str_contains($page, 'Same name') && str_contains($page, $this->picked->path()));
        $this->assertFalse(str_contains($this->send('GET', $this->mother->path())->body(), 'Same name'));

        // A removed record no longer counts.
        $this->app()->plantRemovalService()->remove($this->moderator, $this->picked->id, 'Entered twice');
        $this->assertSame([], $plants->sameNamed($twin));
    }

    private function fresh(Plant $plant): Plant
    {
        return $this->app()->plantRepository()->find($plant->id);
    }
}
