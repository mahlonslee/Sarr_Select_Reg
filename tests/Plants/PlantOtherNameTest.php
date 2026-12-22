<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Plants;

use SarrSelectReg\Core\Response;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Plants\OtherNameKind;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Plants\PlantNameClash;
use SarrSelectReg\Plants\PlantOtherName;
use SarrSelectReg\Plants\PlantOtherNameService;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;
use SarrSelectReg\Users\User;

/**
 * The other names of a plant (DECISIONS D227): entered on its Edit form, kept
 * on a rename, shown as "Also known as", found by the search, and warned
 * about when another plant has the same name.
 *
 *   $plant  SARR-1, 'Vintners Treasure', entered by $grower
 *   $other  SARR-2, 'Goldie', entered by $otherGrower
 */
final class PlantOtherNameTest extends ControllerTestCase
{
    private Plant $plant;
    private Plant $other;

    public function setUp(): void
    {
        parent::setUp();
        $plants = $this->app()->plantService();
        $this->plant = $plants->createDirect($this->grower, ['no_cross' => true, 'name' => 'Vintners Treasure'], []);
        $this->other = $plants->createDirect($this->otherGrower, ['no_cross' => true, 'name' => 'Goldie'], []);
    }

    // ---- A merge -------------------------------------------------------------

    public function testAMergeGivesTheKeptRecordTheNamesItDoesNotHave(): void
    {
        $service = $this->app()->plantOtherNameService();
        $this->edit([
            ['name' => 'goldie', 'kind' => 'spelling', 'note' => ''],
            ['name' => 'MK F195', 'kind' => 'label', 'note' => 'sold by Bog Nursery'],
            ['name' => 'Tray 4', 'kind' => 'label', 'note' => ''],
        ]);
        $this->db->transaction(fn () => $service->save($this->otherGrower, $this->other->id, [new PlantOtherName('TRAY 4', OtherNameKind::Label, 'mine')]));

        $this->app()->plantRemovalService()->merge($this->moderator, $this->plant->id, $this->other->code(), 'Same plant');

        // Its own name first; 'goldie' is the kept record's own name, and it has 'Tray 4' already.
        $this->assertSame([
            'TRAY 4 (label name, mine)',
            'Vintners Treasure (earlier name, name of SARR-000001)',
            'MK F195 (earlier name, sold by Bog Nursery)',
        ], $this->names($this->other));
        // The record merged away keeps its names, and the kept one's history says where they came from.
        $this->assertSame(3, count($this->names()));
        $this->assertSame(
            [['entity_id' => $this->other->id, 'new_value' => 'Vintners Treasure (earlier name, name of SARR-000001)', 'note' => 'records merged'],
             ['entity_id' => $this->other->id, 'new_value' => 'MK F195 (earlier name, sold by Bog Nursery)', 'note' => 'records merged']],
            $this->db->fetchAll("SELECT entity_id, new_value, note FROM change_log WHERE action = 'merge' AND field = 'other_name' ORDER BY id")
        );
        $page = $this->send('GET', '/plants', null, [], ['q' => 'vintners'])->body();
        $this->assertTrue(str_contains($page, '1 plant matches'), 'The merged name finds the kept plant.');
    }

    public function testAMergeKeepsEveryNameEvenPastTheFormsLimit(): void
    {
        $names = static fn (string $what): array => array_map(
            static fn (int $n): PlantOtherName => new PlantOtherName("$what $n", OtherNameKind::Label),
            range(1, PlantOtherNameService::MAX_NAMES)
        );
        $service = $this->app()->plantOtherNameService();
        $service->save($this->grower, $this->plant->id, $names('Tag'));
        $service->save($this->otherGrower, $this->other->id, $names('Label'));

        $this->app()->plantRemovalService()->merge($this->moderator, $this->plant->id, $this->other->code(), 'Same plant');

        $this->assertSame(2 * PlantOtherNameService::MAX_NAMES + 1, count($this->names($this->other)));
    }

    // ---- The Edit form -------------------------------------------------------

    public function testNamesAreAddedChangedAndTakenOffOnTheEditForm(): void
    {
        $response = $this->edit([
            ['name' => ' "Vintner\'s  Treasure" ', 'kind' => 'spelling', 'note' => ''],
            ['name' => 'MK F195', 'kind' => 'label', 'note' => ' sold by  Bog Nursery '],
            ['name' => '', 'kind' => '', 'note' => ''],
        ]);
        $this->assertSame(303, $response->status());
        $this->assertSame(["Vintner's Treasure (different spelling)", 'MK F195 (label name, sold by Bog Nursery)'], $this->names());

        // The note changes, the other name is emptied: taken off.
        $this->edit([['name' => '', 'kind' => 'spelling', 'note' => ''], ['name' => 'mk f195', 'kind' => 'label', 'note' => '']]);
        $this->assertSame(['mk f195 (label name)'], $this->names());

        $log = $this->db->fetchAll("SELECT old_value, new_value FROM change_log WHERE entity_type = 'plant' AND field = 'other_name' ORDER BY id");
        $this->assertSame([
            ['old_value' => null, 'new_value' => "Vintner's Treasure (different spelling)"],
            ['old_value' => null, 'new_value' => 'MK F195 (label name, sold by Bog Nursery)'],
            ['old_value' => "Vintner's Treasure (different spelling)", 'new_value' => null],
            ['old_value' => 'MK F195 (label name, sold by Bog Nursery)', 'new_value' => 'mk f195 (label name)'],
        ], $log);

        // Saving the same again changes nothing, and a call that sends no names leaves them.
        $service = $this->app()->plantService();
        $this->assertFalse($service->update($this->grower, $this->plant->id, $this->input([['name' => 'mk f195', 'kind' => 'label']]), []));
        $this->assertFalse($service->update($this->grower, $this->plant->id, ['no_cross' => true, 'name' => 'Vintners Treasure'], []));
        $this->assertSame(['mk f195 (label name)'], $this->names());
    }

    public function testEveryProblemIsShownAtItsBox(): void
    {
        $long = str_repeat('a', 101);
        $error = $this->assertThrows(ValidationException::class, fn () => $this->app()->plantService()->update($this->grower, $this->plant->id, $this->input([
            ['name' => 'Twice', 'kind' => 'label'],
            ['name' => 'TWICE', 'kind' => 'label'],
            ['name' => 'vintners treasure', 'kind' => 'spelling'],
            ['name' => 'No kind', 'kind' => 'other'],
            ['name' => $long, 'kind' => 'label', 'note' => $long],
            ['name' => '', 'kind' => '', 'note' => 'about nothing'],
        ]), []));
        $this->assertSame([
            'other_names.row.1.name', 'other_names.row.2.name', 'other_names.row.3.kind',
            'other_names.row.4.name', 'other_names.row.4.note', 'other_names.row.5.name',
        ], array_keys($error->errors()));

        $page = $this->edit([['name' => 'No <b>kind', 'kind' => '', 'note' => 'kept']]);
        $this->assertSame(422, $page->status());
        $this->assertTrue(str_contains($page->body(), 'value="No &lt;b&gt;kind"') && str_contains($page->body(), 'value="kept"'), 'What was typed stays.');
        $this->assertTrue(str_contains($page->body(), 'aria-describedby="field-other-name-0-kind-error"'));
        $this->assertSame([], $this->names());
    }

    public function testThereIsAMostNumberOfNames(): void
    {
        $rows = static fn (int $count): array => array_map(static fn (int $n): array => ['name' => "Name $n", 'kind' => 'label'], range(1, $count));

        $this->assertSame(303, $this->edit($rows(PlantOtherNameService::MAX_NAMES))->status());
        $page = $this->edit($rows(PlantOtherNameService::MAX_NAMES + 1));
        $this->assertSame(422, $page->status());
        $this->assertTrue(str_contains($page->body(), 'at most 20 other names'));
    }

    public function testAModeratorGivesAReasonAndAnotherGrowerIsRefused(): void
    {
        $row = [['name' => 'Evedine', 'kind' => 'spelling']];
        $this->assertSame(403, $this->edit($row, [], $this->otherGrower)->status());
        $this->assertSame(422, $this->edit($row, [], $this->moderator)->status());
        $this->assertSame([], $this->names());

        $this->assertSame(303, $this->edit($row, ['reason' => 'It is on the label'], $this->moderator)->status());
        $this->assertSame(['Evedine (different spelling)'], $this->names());
        $this->assertSame(1, (int) $this->db->fetchValue("SELECT COUNT(*) FROM change_log WHERE action = 'moderator_edit' AND note = 'It is on the label'"));
    }

    // ---- A rename ------------------------------------------------------------

    public function testARenameKeepsTheOldNameWhileTheBoxIsTicked(): void
    {
        $form = $this->send('GET', $this->plant->path() . '/edit', $this->grower)->body();
        $this->assertTrue(preg_match('/name="keep_old_name" value="1" checked>\s*If I change the name above, keep “Vintners Treasure”/', $form) === 1);

        // The same name with other capitals is not a rename.
        $this->edit([], ['name' => 'VINTNERS treasure', 'keep_old_name' => '1']);
        $this->assertSame([], $this->names());

        $this->edit([], ['name' => 'Bris', 'keep_old_name' => '1']);
        $this->assertSame(['VINTNERS treasure (earlier name)'], $this->names());

        // Not ticked: the name is not kept.
        $this->edit([['name' => 'VINTNERS treasure', 'kind' => 'earlier']], ['name' => 'Third']);
        $this->assertSame(['VINTNERS treasure (earlier name)'], $this->names());
    }

    public function testRenamingBackToAnOtherNameTakesItOffTheList(): void
    {
        $this->edit([], ['name' => 'Bris', 'keep_old_name' => '1']);
        $this->edit([['name' => 'Vintners Treasure', 'kind' => 'earlier']], ['name' => 'Vintners Treasure', 'keep_old_name' => '1']);

        $this->assertSame(['Bris (earlier name)'], $this->names());
    }

    public function testACultivarsMarksAreNotKeptInItsOldName(): void
    {
        $id = $this->plant->id;
        $service = $this->app()->plantService();
        $service->update($this->grower, $id, ['no_cross' => true, 'species_or_hybrid' => 'flava', 'clone_name' => 'Goldie Two'], []);
        $this->app()->plantStageService()->change($this->admin, $id, 'cultivar', 'Placed.');
        $this->assertSame("Sarracenia flava 'Goldie Two'", $this->app()->plantRepository()->find($id)->name);

        $service->update($this->grower, $id, ['no_cross' => true, 'species_or_hybrid' => 'flava', 'clone_name' => 'Goldie Three', 'keep_old_name' => true], []);
        $this->assertSame(['Sarracenia flava Goldie Two (earlier name)'], $this->names());
    }

    // ---- What is shown -------------------------------------------------------

    public function testThePageSaysAlsoKnownAs(): void
    {
        $this->assertFalse(str_contains($this->send('GET', $this->plant->path())->body(), 'Also known as'));

        $this->edit([['name' => 'Evedine & <i>co', 'kind' => 'spelling'], ['name' => 'MK F195', 'kind' => 'label', 'note' => 'sold so']]);
        $page = $this->send('GET', $this->plant->path())->body();
        $this->assertTrue(str_contains($page, 'Also known as:'));
        $this->assertTrue(str_contains($page, 'Evedine &amp; &lt;i&gt;co <span class="muted small">(different spelling)</span>; MK F195 <span class="muted small">(label name, sold so)</span>'));
    }

    public function testTheSearchFindsAPlantByItsOtherNameAndSaysWhy(): void
    {
        $this->edit([['name' => 'MK F195', 'kind' => 'label'], ['name' => "Vintner's Treasure", 'kind' => 'spelling']]);

        $list = $this->send('GET', '/plants', null, [], ['q' => 'f195'])->body();
        $this->assertTrue(str_contains($list, $this->plant->path()) && !str_contains($list, $this->other->path()));
        $this->assertTrue(str_contains($list, '1 plant matches'));
        $this->assertTrue(str_contains($list, '(found by its other name “MK F195”)'));

        // Found by its own name: nothing to explain, even when an other name matches too.
        $this->assertFalse(str_contains($this->send('GET', '/plants', null, [], ['q' => 'treasure'])->body(), 'found by its other name'));

        // A wildcard of SQL is only a character.
        $this->assertFalse(str_contains($this->send('GET', '/plants', null, [], ['q' => 'f1_5'])->body(), $this->plant->path()));

        $suggested = json_decode($this->send('GET', '/search/suggest', null, [], ['q' => 'f195', 'in' => 'plants'])->body(), true);
        $this->assertTrue(str_contains(json_encode($suggested, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 'Vintners Treasure (found by its other name “MK F195”)'));
    }

    // ---- A name another plant has --------------------------------------------

    public function testANameAnotherPlantHasIsSaidButAllowed(): void
    {
        $this->edit([['name' => 'goldie', 'kind' => 'label']]);
        $page = $this->send('GET', $this->plant->path())->body();
        $this->assertTrue(str_contains($page, 'Shares a name with'));
        $this->assertSame(['SARR-000002 is named “goldie”'], $this->clashes($this->plant));
        $this->assertSame(['SARR-000001 is also known as “Goldie”'], $this->clashes($this->other));

        // Two plants with one main name are "Same name", not a clash of other names.
        $twin = $this->app()->plantService()->createDirect($this->grower, ['no_cross' => true, 'name' => 'Goldie'], []);
        $this->assertSame(['SARR-000001 is also known as “Goldie”'], $this->clashes($twin));

        // A removed plant holds no names.
        $this->app()->plantRemovalService()->remove($this->moderator, $this->plant->id, 'Entered twice');
        $this->assertSame([], $this->clashes($twin));
    }

    public function testAnOtherNameDoesNotBlockACultivarButTheReviewerSeesIt(): void
    {
        $this->edit([['name' => 'Sarracenia flava Sunrise', 'kind' => 'label']]);
        $plants = $this->app()->plantService();
        $candidate = $plants->createDirect($this->otherGrower, ['no_cross' => true, 'species_or_hybrid' => 'flava', 'clone_name' => 'Sunrise'], []);
        $this->app()->plantStageService()->change($this->otherGrower, $candidate->id, 'candidate', 'Good.');
        $this->app()->plantStageService()->change($this->otherGrower, $candidate->id, 'select', 'Better.');
        $request = $this->app()->stageRequestService()->ask($this->otherGrower, $candidate->id, 'Grown widely.', '');

        $page = $this->send('GET', $request->path(), $this->moderator)->body();
        $this->assertTrue(str_contains($page, 'Other plants with this name'));
        $this->assertTrue(str_contains($page, 'is also known as “Sarracenia flava Sunrise”'));

        $this->app()->stageRequestService()->decide($this->moderator, $request->id, 'approve', 'Well documented.');
        $this->assertSame('cultivar', $this->app()->plantRepository()->find($candidate->id)->stage->value);
        $this->assertFalse(str_contains($this->send('GET', $request->path(), $this->moderator)->body(), 'Other plants with this name'));
    }

    public function testANameOfDigitsAloneStaysText(): void
    {
        $this->edit([['name' => '195', 'kind' => 'label']]);
        $this->assertSame(['195 (label name)'], $this->names());
        $this->assertSame([], $this->clashes($this->plant));
        $this->assertSame('195', (new PlantOtherName('195', OtherNameKind::Label))->key());
    }

    // ---- Helpers -------------------------------------------------------------

    /** @param list<array<string, string>> $rows */
    private function input(array $rows): array
    {
        return ['no_cross' => '1', 'name' => 'Vintners Treasure', 'other_names' => $rows];
    }

    /**
     * Send the Edit form.
     *
     * @param list<array<string, string>> $rows
     * @param array<string, string>       $more
     */
    private function edit(array $rows, array $more = [], ?User $by = null): Response
    {
        return $this->send('POST', $this->plant->path() . '/edit', $by ?? $this->grower, $more + $this->input($rows));
    }

    /** @return list<string> */
    private function names(?Plant $plant = null): array
    {
        return array_map(static fn (PlantOtherName $name): string => "{$name->name} ({$name->about()})", $this->app()->plantOtherNameService()->of(($plant ?? $this->plant)->id));
    }

    /** @return list<string> */
    private function clashes(Plant $plant): array
    {
        return array_map(
            static fn (PlantNameClash $clash): string => "{$clash->plant->code()} {$clash->says()}",
            $this->app()->plantOtherNameService()->clashesOf($plant)
        );
    }
}
