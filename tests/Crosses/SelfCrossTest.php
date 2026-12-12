<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Crosses;

use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Crosses\DirectionalCross;
use SarrSelectReg\Crosses\DuplicateCrossException;
use SarrSelectReg\Crosses\GrowoutService;
use SarrSelectReg\Crosses\SeedCrossService;
use SarrSelectReg\Plants\Plant;

/**
 * Self-pollinated Directional Crosses (DECISIONS D98, D134): recording and
 * editing one, what counts as the same self, the reciprocal link that goes
 * when a cross is made a self, and "× Self" on the pages and lists.
 *
 * Besides the sample chain (DC-1 S. flava × S. purpurea > SC-1 > GO-1, by
 * $grower) the tests make their own crosses and plants.
 */
final class SelfCrossTest extends ControllerTestCase
{
    // ---- Recording a self ------------------------------------------------------

    public function testASelfIsRecordedWithNoPollenParentOfItsOwn(): void
    {
        // Whatever is still in the pollen box is ignored once "Self-pollinated" is ticked.
        $self = $this->service()->create($this->grower, ['pod_parent' => ' Big  Red ', 'pollen_parent' => 'S. alata', 'is_self' => true], []);

        $this->assertTrue($self->isSelf);
        $this->assertSame('Big Red', $self->podParent);
        $this->assertSame('Self', $self->pollenLabel());
        $this->assertSame('Big Red × Self', $self->title());
        $this->assertSame(null, $self->reciprocalId);
        $this->assertSame(
            'Big Red × Self',
            $this->db->fetchValue("SELECT new_value FROM change_log WHERE entity_type = 'directional_cross' AND action = 'create' AND entity_id = ?", [$self->id])
        );
    }

    public function testASelfNeedsOnlyAPodParent(): void
    {
        $error = $this->assertThrows(ValidationException::class, fn () => $this->service()->create($this->grower, ['pod_parent' => ' ', 'is_self' => true], []));

        $this->assertSame(['pod_parent'], array_keys($error->errors()));
    }

    public function testASelfIsRecordedThroughTheForm(): void
    {
        $form = $this->send('GET', '/crosses/new', $this->grower)->body();
        $this->assertTrue(str_contains($form, 'name="is_self"'), 'The form has the Self-pollinated box.');
        $this->assertFalse(str_contains($form, 'name="is_self" value="1" data-self-cross checked'), 'It starts unticked.');

        $response = $this->send('POST', '/crosses/new', $this->grower, ['pod_parent' => 'Big Red', 'pollen_parent' => 'left over', 'is_self' => '1']);
        $this->assertRedirect($response, '/crosses/DC-000002');
        $this->assertTrue($this->find(2)->isSelf);

        // Editing it: the box is ticked and the pollen box is empty, ready for unticking (D98).
        $edit = $this->send('GET', '/crosses/DC-000002/edit', $this->grower)->body();
        $this->assertTrue(str_contains($edit, 'name="is_self" value="1" data-self-cross checked'));
        $this->assertFalse(str_contains($edit, 'value="left over"'));
        $this->assertTrue((bool) preg_match('/name="pollen_parent"[^>]*value=""/', $edit), 'The pollen box is empty.');
    }

    // ---- What counts as the same cross -----------------------------------------

    public function testThereIsOneSelfPerPodParentName(): void
    {
        $first = $this->selfOf('Big Red');

        $duplicate = $this->assertThrows(DuplicateCrossException::class, fn () => $this->selfOf(' big  RED'));
        $this->assertSame($first->id, $duplicate->existing->id);

        // The form says which record it is.
        $page = $this->send('POST', '/crosses/new', $this->grower, ['pod_parent' => 'Big Red', 'is_self' => '1']);
        $this->assertSame(422, $page->status());
        $this->assertTrue(str_contains($page->body(), $first->code()) && str_contains($page->body(), 'Big Red × Self'));
    }

    public function testASelfAndTheSameNameTypedTwiceAreDifferentCrosses(): void
    {
        $self = $this->selfOf('Big Red');
        // "A × A" typed by hand is not turned into a self, and does not clash with one (D98).
        $typed = $this->service()->create($this->grower, ['pod_parent' => 'Big Red', 'pollen_parent' => 'Big Red'], []);

        $this->assertFalse($typed->isSelf);
        $this->assertSame('Big Red × Big Red', $typed->title());
        $this->assertSame(null, $typed->reciprocalId, 'Neither is the other\'s reciprocal.');
        $this->assertSame(null, $this->find($self->id)->reciprocalId);

        // The other way round too: a self may be recorded when "A × A" is there.
        $this->service()->create($this->grower, ['pod_parent' => 'Leah', 'pollen_parent' => 'Leah'], []);
        $this->assertTrue($this->selfOf('Leah')->isSelf);
    }

    public function testEachPlantRecordOfTheSameNameHasItsOwnSelf(): void
    {
        [$one, $two] = $this->twoPlantsNamed('Big Red');
        $links = $this->app()->parentLinkService();

        // The first self, then linked to the first plant: it is the self of that plant.
        $selfOfOne = $this->selfOf('Big Red');
        $links->setCrossParent($this->grower, $selfOfOne->id, 'pod', $one->code());
        $linked = $this->find($selfOfOne->id);
        $this->assertSame($one->id, $linked->podParentPlantId);
        $this->assertSame($one->id, $linked->pollenParentPlantId, 'The pollen link repeats the pod parent\'s.');
        $this->assertSame(1, $this->countLog($selfOfOne->id, 'link'), 'Logged once, as the pod parent.');

        // A second self of the same name can now be recorded, for the other plant (D134) ...
        $selfOfTwo = $this->selfOf('Big Red');
        // ... but not linked to the plant that already has its self.
        $taken = $this->assertThrows(ValidationException::class, fn () => $links->setCrossParent($this->grower, $selfOfTwo->id, 'pod', $one->code()));
        $this->assertTrue(str_contains($taken->errors()['plant_code'], $selfOfOne->code()));

        // While the second is not linked, unlinking the first would make two the same.
        $same = $this->assertThrows(ValidationException::class, fn () => $links->setCrossParent($this->grower, $selfOfOne->id, 'pod', ''));
        $this->assertTrue(str_contains($same->errors()['plant_code'], $selfOfTwo->code()));
        // And a third self with no link is the second one again.
        $this->assertSame($selfOfTwo->id, $this->assertThrows(DuplicateCrossException::class, fn () => $this->selfOf('Big Red'))->existing->id);

        $links->setCrossParent($this->grower, $selfOfTwo->id, 'pod', $two->code());
        $this->assertSame($two->id, $this->find($selfOfTwo->id)->podParentPlantId);
    }

    public function testASelfHasNoPollenParentToLink(): void
    {
        [$one] = $this->twoPlantsNamed('Big Red');
        $self = $this->selfOf('Big Red');

        $error = $this->assertThrows(ValidationException::class, fn () => $this->app()->parentLinkService()->setCrossParent($this->grower, $self->id, 'pollen', $one->code()));

        $this->assertTrue(isset($error->errors()['plant_code']));
        $this->assertSame(null, $this->find($self->id)->pollenParentPlantId);
    }

    // ---- Editing ---------------------------------------------------------------

    public function testTickingSelfRemovesTheReciprocalLinkAndLogsIt(): void
    {
        $reverse = $this->service()->create($this->grower, ['pod_parent' => 'S. purpurea', 'pollen_parent' => 'S. flava'], []);
        $this->assertSame($reverse->id, $this->find($this->cross->id)->reciprocalId, 'The site linked the two.');

        $response = $this->send('POST', $this->cross->path() . '/edit', $this->grower, ['pod_parent' => 'S. flava', 'pollen_parent' => 'S. purpurea', 'is_self' => '1']);
        $this->assertRedirect($response, $this->cross->path());

        $self = $this->find($this->cross->id);
        $this->assertTrue($self->isSelf);
        $this->assertSame('S. flava × Self', $self->title());
        $this->assertSame(null, $self->reciprocalId);
        $this->assertSame(null, $this->find($reverse->id)->reciprocalId, 'Removed on the other cross too.');

        // One entry on each cross says which link went and why (D134).
        $unlinks = $this->db->fetchAll("SELECT entity_id, old_value, note FROM change_log
            WHERE entity_type = 'directional_cross' AND action = 'unlink' AND field = 'reciprocal' ORDER BY entity_id");
        $this->assertSame(
            [[$this->cross->id, $reverse->code(), 'now a self'], [$reverse->id, $this->cross->code(), 'now a self']],
            array_map('array_values', $unlinks)
        );
        // The edit itself: the pollen parent is gone, and the cross is a self.
        $edits = $this->db->fetchAll("SELECT field, old_value, new_value FROM change_log
            WHERE entity_type = 'directional_cross' AND action = 'edit' AND entity_id = ? ORDER BY id", [$this->cross->id]);
        $this->assertSame(
            [['pollen_parent', 'S. purpurea', null], ['is_self', 'no', 'yes']],
            array_map('array_values', $edits)
        );
    }

    public function testTickingSelfAlsoRemovesALinkAModeratorMadeByHand(): void
    {
        $other = $this->service()->create($this->grower, ['pod_parent' => 'S. purpurea ssp. venosa', 'pollen_parent' => 'S. flava'], []);
        $this->app()->reciprocalLinkService()->linkReciprocal($this->moderator, $this->cross->id, $other->code(), 'Typed differently');

        $this->service()->update($this->grower, $this->cross->id, ['pod_parent' => 'S. flava', 'is_self' => true], []);

        $this->assertSame(null, $this->find($this->cross->id)->reciprocalId);
        $this->assertSame(null, $this->find($other->id)->reciprocalId);
        $this->assertFalse($this->find($other->id)->reciprocalByHand);
    }

    public function testTickingSelfDropsThePollenParentsPlantLink(): void
    {
        [$one, $two] = $this->twoPlantsNamed('Big Red');
        $links = $this->app()->parentLinkService();
        $links->setCrossParent($this->grower, $this->cross->id, 'pod', $one->code());
        $links->setCrossParent($this->grower, $this->cross->id, 'pollen', $two->code());

        $this->service()->update($this->grower, $this->cross->id, ['pod_parent' => 'S. flava', 'is_self' => true], []);

        $self = $this->find($this->cross->id);
        $this->assertSame($one->id, $self->podParentPlantId, 'The pod parent keeps its link: the self is of that plant.');
        $this->assertSame($one->id, $self->pollenParentPlantId);
        $this->assertSame(
            [$two->code(), 'now a self'],
            array_values($this->db->fetchOne("SELECT old_value, note FROM change_log WHERE action = 'unlink' AND field = 'pollen_parent_plant'") ?? [])
        );
    }

    public function testUntickingSelfAsksForAPollenParentAndLinksItsReciprocal(): void
    {
        [$one] = $this->twoPlantsNamed('Big Red');
        $self = $this->selfOf('Big Red');
        $this->app()->parentLinkService()->setCrossParent($this->grower, $self->id, 'pod', $one->code());
        $reverse = $this->service()->create($this->grower, ['pod_parent' => 'S. alata', 'pollen_parent' => 'Big Red'], []);

        $missing = $this->assertThrows(ValidationException::class, fn () => $this->service()->update($this->grower, $self->id, ['pod_parent' => 'Big Red', 'pollen_parent' => ''], []));
        $this->assertSame(['pollen_parent'], array_keys($missing->errors()));

        $this->service()->update($this->grower, $self->id, ['pod_parent' => 'Big Red', 'pollen_parent' => 'S. alata'], []);

        $cross = $this->find($self->id);
        $this->assertFalse($cross->isSelf);
        $this->assertSame('Big Red × S. alata', $cross->title());
        $this->assertSame($reverse->id, $cross->reciprocalId, 'An ordinary cross again, so its reverse is linked.');
        $this->assertSame($one->id, $cross->podParentPlantId);
        $this->assertSame(null, $cross->pollenParentPlantId, 'The new pollen parent starts with no plant record linked.');
        $edits = $this->db->fetchAll("SELECT field, old_value, new_value FROM change_log
            WHERE entity_type = 'directional_cross' AND action = 'edit' AND entity_id = ? ORDER BY id", [$self->id]);
        $this->assertSame(
            [['pollen_parent', null, 'S. alata'], ['is_self', 'yes', 'no']],
            array_map('array_values', $edits)
        );
    }

    public function testACrossIsNotEditedIntoASelfThatIsAlreadyRecorded(): void
    {
        $self = $this->selfOf('S. flava');

        $duplicate = $this->assertThrows(DuplicateCrossException::class, fn () => $this->service()->update($this->grower, $this->cross->id, ['pod_parent' => 'S. flava', 'is_self' => true], []));
        $this->assertSame($self->id, $duplicate->existing->id);
        $this->assertFalse($this->find($this->cross->id)->isSelf);

        // Renaming one self to the name of another is the same clash.
        $other = $this->selfOf('Leah');
        $this->assertThrows(DuplicateCrossException::class, fn () => $this->service()->update($this->grower, $other->id, ['pod_parent' => 's. flava', 'is_self' => true], []));
    }

    public function testRenamingASelfsPodParentDropsItsPlantLink(): void
    {
        [$one] = $this->twoPlantsNamed('Big Red');
        $self = $this->selfOf('Big Red');
        $this->app()->parentLinkService()->setCrossParent($this->grower, $self->id, 'pod', $one->code());

        $this->service()->update($this->grower, $self->id, ['pod_parent' => 'Leah', 'is_self' => true], []);

        $renamed = $this->find($self->id);
        $this->assertSame('Leah × Self', $renamed->title());
        $this->assertSame(null, $renamed->podParentPlantId, 'The link was made for the old name (D28).');
        $this->assertSame(null, $renamed->pollenParentPlantId);
        $this->assertSame(1, $this->countLog($self->id, 'unlink'), 'Logged once, as the pod parent.');
        $this->assertSame(1, $this->countLog($self->id, 'edit'), 'Only the pod parent changed.');
    }

    public function testASelfIsNeverLinkedAsAReciprocal(): void
    {
        $self = $this->selfOf('Big Red');

        foreach ([[$self, $this->cross], [$this->cross, $self]] as [$from, $to]) {
            $error = $this->assertThrows(ValidationException::class, fn () => $this->app()->reciprocalLinkService()->linkReciprocal($this->moderator, $from->id, $to->code(), 'Trying'));
            $this->assertTrue(str_contains($error->errors()['reciprocal_code'], 'no reciprocal'));
        }
        $this->assertSame(null, $this->find($self->id)->reciprocalId);
    }

    // ---- Merging plant records ---------------------------------------------------

    public function testMergingPlantsMovesASelfToTheKeptRecord(): void
    {
        [$one, $two] = $this->twoPlantsNamed('Big Red');
        $self = $this->selfOf('Big Red');
        $this->app()->parentLinkService()->setCrossParent($this->grower, $self->id, 'pod', $two->code());

        $this->app()->plantRemovalService()->merge($this->moderator, $two->id, $one->code(), 'Same plant');

        $moved = $this->find($self->id);
        $this->assertSame([$one->id, $one->id], [$moved->podParentPlantId, $moved->pollenParentPlantId]);
        $this->assertSame(1, (int) $this->db->fetchValue("SELECT COUNT(*) FROM change_log WHERE entity_type = 'directional_cross' AND note = 'records merged'"));
    }

    public function testPlantsThatEachHaveASelfAreNotMerged(): void
    {
        [$one, $two] = $this->twoPlantsNamed('Big Red');
        $links = $this->app()->parentLinkService();
        $selfOfOne = $this->selfOf('Big Red');
        $links->setCrossParent($this->grower, $selfOfOne->id, 'pod', $one->code());
        $selfOfTwo = $this->selfOf('Big Red');
        $links->setCrossParent($this->grower, $selfOfTwo->id, 'pod', $two->code());

        $error = $this->assertThrows(ValidationException::class, fn () => $this->app()->plantRemovalService()->merge($this->moderator, $two->id, $one->code(), 'Same plant'));

        $this->assertTrue(str_contains($error->errors()['into_code'], $selfOfOne->code()) && str_contains($error->errors()['into_code'], $selfOfTwo->code()));
        $this->assertFalse($this->app()->plantRepository()->find($two->id)->isRemoved(), 'Nothing was changed.');
        $this->assertSame($two->id, $this->find($selfOfTwo->id)->podParentPlantId);
    }

    // ---- "× Self" on the pages and lists -------------------------------------------

    public function testTheCrossPageShowsSelfAndNothingAboutAReciprocal(): void
    {
        $self = $this->selfOf('Big Red');

        $page = $this->send('GET', $self->path(), $this->moderator)->body();

        $this->assertTrue(str_contains($page, '<h2>Big Red × Self</h2>'));
        $this->assertTrue(str_contains($page, 'Self <span class="muted">(self-pollinated)</span>'), 'In place of the pollen parent.');
        $this->assertFalse(str_contains($page, 'Reciprocal'), 'No reciprocal row, and no link or unlink controls even for a Moderator.');
        $this->assertTrue(str_contains($page, 'name="side" value="pod"'), 'The pod parent can be linked to its plant record.');
        $this->assertFalse(str_contains($page, 'name="side" value="pollen"'), 'There is no pollen parent to link.');

        // An ordinary cross still has all of it.
        $ordinary = $this->send('GET', $this->cross->path(), $this->moderator)->body();
        $this->assertTrue(str_contains($ordinary, 'Reciprocal cross') && str_contains($ordinary, 'name="side" value="pollen"'));
    }

    public function testTheCrossListAndItsSearchShowSelf(): void
    {
        $this->selfOf('Big Red');

        // The parents are drawn with their thumbnails (D176): compared as the text a reader sees.
        $this->assertTrue(str_contains(self::shownText($this->send('GET', '/crosses')->body()), 'Big Red × Self'));

        // Searched the way it is shown; an ordinary cross does not match "self".
        $search = self::shownText($this->send('GET', '/crosses', null, [], ['q' => 'big red x self'])->body());
        $this->assertTrue(str_contains($search, 'Big Red × Self'));
        $all = self::shownText($this->send('GET', '/crosses', null, [], ['q' => 'self'])->body());
        $this->assertTrue(str_contains($all, 'Big Red × Self') && !str_contains($all, 'S. purpurea'));
        // Its pod parent's name, repeated in the pollen column, is not a pollen parent to find.
        $this->assertFalse(str_contains(self::shownText($this->send('GET', '/crosses', null, [], ['q' => 'big red x big red'])->body()), 'Big Red × Self'));
    }

    public function testSeedCrossGrowoutAndPlantPagesShowSelf(): void
    {
        [$one] = $this->twoPlantsNamed('Big Red');
        $self = $this->selfOf('Big Red');
        $this->app()->parentLinkService()->setCrossParent($this->grower, $self->id, 'pod', $one->code());
        $seedCross = $this->app()->seedCrossService()->create($this->grower, $self, [
            'made_by' => SeedCrossService::MADE_BY_MEMBER, 'cross_date' => ['year' => '2025'],
        ], []);
        $growout = $this->app()->growoutService()->create($this->grower, $seedCross, [
            'grower' => GrowoutService::GROWER_MEMBER, 'sown_date' => ['year' => '2026'], 'seeds_sown' => '20', 'germinated' => '10',
        ], []);
        $seedling = $this->app()->plantService()->pickOut($this->grower, $growout->id, ['name' => 'Red Child'], []);

        foreach ([$seedCross->path(), $growout->path()] as $path) {
            $this->assertTrue(str_contains($this->send('GET', $path)->body(), 'Big Red × Self'), $path);
        }

        // The plant picked out of the Growout: "Self" as its pollen parent, in the plant too.
        $seedling = $this->app()->plantRepository()->find($seedling->id);
        $this->assertTrue($seedling->isFromSelf);
        $this->assertSame('Big Red × Self', $seedling->parentsTitle());
        $plantPage = $this->send('GET', $seedling->path())->body();
        $this->assertTrue((bool) preg_match('~<dt>Pollen parent</dt>\s*<dd>\s*Self\s*</dd>~', $plantPage), 'Self, with no second link to the pod parent\'s record.');
        $this->assertSame(1, substr_count($plantPage, 'href="' . $one->path() . '"'), 'The pod parent\'s record is linked once.');

        // The plant list shows it and finds it by "self".
        $this->assertTrue(str_contains(self::shownText($this->send('GET', '/plants')->body()), 'Big Red × Self'));
        $found = $this->send('GET', '/plants', null, [], ['q' => 'big red x self'])->body();
        $this->assertTrue(str_contains($found, $seedling->code()));

        // The parent's own page lists the self under "Used as a parent".
        $parentPage = $this->send('GET', $one->path())->body();
        $this->assertTrue(str_contains($parentPage, 'Big Red × Self') && str_contains($parentPage, '(self-pollinated)'));
        $this->assertFalse(str_contains($parentPage, '(both parents)'));
    }

    // ---- Helpers -----------------------------------------------------------------

    private function service(): \SarrSelectReg\Crosses\DirectionalCrossService
    {
        return $this->app()->directionalCrossService();
    }

    private function selfOf(string $podParent): DirectionalCross
    {
        return $this->service()->create($this->grower, ['pod_parent' => $podParent, 'is_self' => true], []);
    }

    private function find(int $id): DirectionalCross
    {
        return $this->app()->directionalCrossRepository()->find($id) ?? $this->fail("There is no cross $id.");
    }

    /**
     * Two different plant records that share a name, each entered directly.
     *
     * @return array{0: Plant, 1: Plant}
     */
    private function twoPlantsNamed(string $name): array
    {
        $plants = $this->app()->plantService();

        return [
            $plants->createDirect($this->grower, ['no_cross' => true, 'name' => $name], []),
            $plants->createDirect($this->grower, ['no_cross' => true, 'name' => $name], []),
        ];
    }

    /** How many change-log entries of one action a cross has. */
    private function countLog(int $crossId, string $action): int
    {
        return (int) $this->db->fetchValue(
            "SELECT COUNT(*) FROM change_log WHERE entity_type = 'directional_cross' AND entity_id = ? AND action = ?",
            [$crossId, $action]
        );
    }

    /** A page as the text a reader sees: no tags, each run of spaces and line breaks one space. */
    private static function shownText(string $html): string
    {
        return (string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($html)));
    }
}
