<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Plants;

use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Plants\PlantStageService;
use SarrSelectReg\Plants\Stage;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * Moving a plant between stages by hand and the stage history (DECISIONS
 * D26, D79): PlantStageService, then the plant page and the list filter
 * through App::handle(). Who may move a plant where is tested in
 * tests/Stages/StageRulesTest.php. SARR-1 is picked out of GO-1 by $grower.
 */
final class PlantStageTest extends ControllerTestCase
{
    private PlantStageService $stages;
    private Plant $plant;

    public function setUp(): void
    {
        parent::setUp();
        $this->stages = $this->app()->plantStageService();
        $this->plant = $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Big Red'], []);
    }

    // ---- Rules --------------------------------------------------------------

    public function testAPlantIsMarkedCandidateAndSetBackWithTheHistoryKept(): void
    {
        $candidate = $this->stages->change($this->grower, $this->plant->id, 'candidate', "  darkest veining\n in the batch ");
        $this->assertSame(Stage::Candidate, $candidate->stage);

        $back = $this->stages->change($this->moderator, $this->plant->id, 'individual', 'Colour faded in its second year');
        $this->assertSame(Stage::Individual, $back->stage);

        $history = $this->stages->history($back);
        $this->assertSame(2, count($history));
        // Newest first.
        $this->assertSame([Stage::Candidate, Stage::Individual], [$history[0]->from, $history[0]->to]);
        $this->assertSame($this->moderator->displayName, $history[0]->changedByName);
        $this->assertSame([Stage::Individual, Stage::Candidate], [$history[1]->from, $history[1]->to]);
        $this->assertSame('darkest veining in the batch', $history[1]->note, 'The note is tidied to one line.');

        $logged = $this->db->fetchAll("SELECT old_value, new_value, note FROM change_log WHERE entity_type = 'plant' AND action = 'stage' ORDER BY id");
        $this->assertSame(2, count($logged));
        $this->assertSame(['individual', 'candidate', 'darkest veining in the batch'], array_values($logged[0]));
    }

    public function testANoteIsRequiredAndHasALimit(): void
    {
        $empty = $this->assertThrows(ValidationException::class, fn () => $this->stages->change($this->grower, $this->plant->id, 'candidate', " \n "));
        $this->assertTrue(isset($empty->errors()['note']));

        $long = $this->assertThrows(ValidationException::class, fn () => $this->stages->change(
            $this->grower,
            $this->plant->id,
            'candidate',
            str_repeat('a', PlantStageService::NOTE_MAX + 1)
        ));
        $this->assertTrue(isset($long->errors()['note']));

        $this->assertNothingChanged();
    }

    public function testOnlyThePersonWhoAddedItModeratorsAndAdminsCanChangeTheStage(): void
    {
        $this->assertThrows(HttpException::class, fn () => $this->stages->change($this->otherGrower, $this->plant->id, 'candidate', 'Looks good'));
        $this->assertNothingChanged();

        $this->assertSame(Stage::Candidate, $this->stages->change($this->admin, $this->plant->id, 'candidate', 'Looks good')->stage);
    }

    public function testAMoveTheRulesRefuseSavesNothing(): void
    {
        // Skipping a stage, a stage that needs review, and values that are no stage at all.
        foreach (['select', 'cultivar', 'registered_cultivar', 'nonsense', ''] as $stage) {
            $error = $this->assertThrows(ValidationException::class, fn () => $this->stages->change($this->grower, $this->plant->id, $stage, 'Why not'));
            $this->assertTrue(isset($error->errors()['stage']), $stage);
        }

        // Setting the stage it already has is refused too.
        $same = $this->assertThrows(ValidationException::class, fn () => $this->stages->change($this->grower, $this->plant->id, 'individual', 'No change'));
        $this->assertTrue(isset($same->errors()['stage']));
        $this->assertNothingChanged();
    }

    public function testAGrowerMakesTheirCandidateASelectAndSetsItBack(): void
    {
        $this->stages->change($this->grower, $this->plant->id, 'candidate', 'Tallest by June');
        $select = $this->stages->change($this->grower, $this->plant->id, 'select', 'Held its colour for three seasons');
        $this->assertSame(Stage::Select, $select->stage);

        $back = $this->stages->change($this->grower, $this->plant->id, 'candidate', 'Rot every winter');
        $this->assertSame(Stage::Candidate, $back->stage);
        $this->assertSame(3, count($this->stages->history($back)));
    }

    public function testTheStagesOnOfferFollowTheRulesAndWhoMayChangeThePlant(): void
    {
        $this->assertSame([Stage::Candidate], $this->stages->targets($this->grower, $this->plant));
        $this->assertSame([], $this->stages->targets($this->otherGrower, $this->plant));
        $this->assertSame([], $this->stages->targets(null, $this->plant));
        $this->assertSame(
            [Stage::Candidate, Stage::Select, Stage::Cultivar],
            $this->stages->targets($this->moderator, $this->plant)
        );

        // A removed plant cannot be changed by anyone, so nothing is on offer.
        $this->app()->plantRemovalService()->remove($this->moderator, $this->plant->id, 'Entered twice');
        $removed = $this->app()->plantRepository()->find($this->plant->id);
        $this->assertSame([], $this->stages->targets($this->admin, $removed));
    }
    public function testAFailedSaveLeavesTheStageUnchanged(): void
    {
        // Without the change log the last write of the transaction fails; the rest must roll back.
        $this->db->run('DROP TABLE change_log');

        $this->assertThrows(\Throwable::class, fn () => $this->stages->change($this->grower, $this->plant->id, 'candidate', 'Looks good'));

        $this->assertSame('individual', $this->db->fetchValue('SELECT stage FROM plants WHERE id = ?', [$this->plant->id]));
        $this->assertSame(0, (int) $this->db->fetchValue('SELECT COUNT(*) FROM plant_stage_history'));
    }

    // ---- Pages --------------------------------------------------------------

    public function testThePlantPageOffersTheStageFormOnlyToThoseWhoMayUseIt(): void
    {
        $path = $this->plant->path();

        $this->assertTrue(str_contains($this->send('GET', $path, $this->grower)->body(), 'Mark as Candidate'));
        // A Moderator may place it higher, so is given the list of stages.
        $this->assertTrue(str_contains($this->send('GET', $path, $this->moderator)->body(), 'value="cultivar"'));
        $this->assertFalse(str_contains($this->send('GET', $path, $this->otherGrower)->body(), $path . '/stage'));
        $this->assertFalse(str_contains($this->send('GET', $path)->body(), $path . '/stage'));
    }

    public function testChangingTheStageThroughThePage(): void
    {
        $path = $this->plant->path();

        $this->assertRedirect($this->send('POST', $path . '/stage', $this->grower, ['stage' => 'candidate', 'note' => 'Tallest by June']), $path);

        // Visitors see the new stage and its history, but no form.
        $page = $this->send('GET', $path)->body();
        $this->assertTrue(str_contains($page, 'stage-pill--2'));
        $this->assertTrue(str_contains($page, 'Tallest by June'));
        // A Candidate can go on to Select or back, so its grower is given the choice.
        $form = $this->send('GET', $path, $this->grower)->body();
        $this->assertTrue(str_contains($form, 'value="select"') && str_contains($form, 'value="individual"'));
        $this->assertFalse(str_contains($form, 'value="cultivar"'));
    }

    public function testTheStageAddressRefusesThoseWhoMayNotUseIt(): void
    {
        $path = $this->plant->path() . '/stage';
        $post = ['stage' => 'candidate', 'note' => 'Tallest by June'];

        $this->assertRedirect($this->send('POST', $path, null, $post), '/sign-in?next=%2F');
        $this->assertSame(403, $this->send('POST', $path, $this->otherGrower, $post)->status());
        $this->assertSame(400, $this->send('POST', $path, $this->grower, $post, [], false)->status(), 'No CSRF token.');
        $this->assertSame(404, $this->send('POST', '/plants/SARR-000099/stage', $this->grower, $post)->status());
        $this->assertSame(405, $this->send('GET', $path, $this->grower)->status());

        // A missing note sends the person back to the plant page with nothing saved.
        $this->assertRedirect($this->send('POST', $path, $this->grower, ['stage' => 'candidate', 'note' => '']), $this->plant->path());
        $this->assertNothingChanged();
    }

    public function testThePlantListCanBeNarrowedToOneStage(): void
    {
        $other = $this->app()->plantService()->createDirect($this->otherGrower, ['no_cross' => true, 'name' => 'Old clone'], []);
        $this->stages->change($this->grower, $this->plant->id, 'candidate', 'Tallest by June');

        $candidates = $this->send('GET', '/plants', null, [], ['stage' => 'candidate'])->body();
        $this->assertTrue(str_contains($candidates, $this->plant->path()));
        $this->assertFalse(str_contains($candidates, $other->path()));

        $individuals = $this->send('GET', '/plants', null, [], ['stage' => 'individual'])->body();
        $this->assertTrue(str_contains($individuals, $other->path()));
        $this->assertFalse(str_contains($individuals, $this->plant->path()));

        // The filter works together with the search text.
        $none = $this->send('GET', '/plants', null, [], ['stage' => 'candidate', 'q' => 'old clone'])->body();
        $this->assertFalse(str_contains($none, $other->path()));
        $this->assertTrue(str_contains($this->send('GET', '/plants', null, [], ['stage' => 'select'])->body(), 'No plants match: at the stage Select.'));

        // An unknown stage in the address is ignored.
        $all = $this->send('GET', '/plants', null, [], ['stage' => 'nonsense'])->body();
        $this->assertTrue(str_contains($all, $this->plant->path()) && str_contains($all, $other->path()));
    }

    public function testTheStageFilterIsKeptInThePageLinks(): void
    {
        $search = $this->app()->plantSearch();
        $this->app()->plantService()->createDirect($this->grower, ['no_cross' => true], []);
        $this->app()->plantService()->createDirect($this->grower, ['no_cross' => true], []);

        $found = $search->plantsNamed('', Stage::Individual, 1, 2);
        $this->assertSame(3, $found['pagination']->total);
        $this->assertSame(2, count($found['rows']));
        $this->assertSame(0, $search->plantsNamed('', Stage::Candidate)['pagination']->total);
    }

    public function testASelectSaysWhetherItIsBackedUpInAnotherCollection(): void
    {
        $path = $this->plant->path();
        // The grower's own copy (made when the plant was picked out, D37) is not a backup.
        $this->assertFalse(str_contains($this->send('GET', $path)->body(), 'backed up'), 'Not said below Select.');

        $this->stages->change($this->grower, $this->plant->id, 'candidate', 'Tallest by June');
        $this->stages->change($this->grower, $this->plant->id, 'select', 'Held its colour');
        $this->assertTrue(str_contains($this->send('GET', $path)->body(), 'Not yet backed up'));

        $this->app()->growerCopyService()->add($this->otherGrower, $this->plant->id);
        $this->assertTrue(str_contains($this->send('GET', $path)->body(), 'Backed up in 1 other collection.'));
    }

    private function assertNothingChanged(): void
    {
        $this->assertSame('individual', $this->db->fetchValue('SELECT stage FROM plants WHERE id = ?', [$this->plant->id]));
        $this->assertSame(0, (int) $this->db->fetchValue('SELECT COUNT(*) FROM plant_stage_history'));
    }
}
