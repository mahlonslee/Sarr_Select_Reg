<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Stages;

use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Plants\Stage;
use SarrSelectReg\Stages\StageRules;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;
use SarrSelectReg\Users\User;

/**
 * Who may move a plant from which stage to which by hand (DECISIONS D26,
 * D79, D80, D89, D115). SARR-1 "Big Red" is picked out of GO-1 by $grower;
 * each check puts it at a stage and asks StageRules what a person may do
 * from there. The rules about requests are in StageRequestRulesTest.
 */
final class StageRulesTest extends ControllerTestCase
{
    private Plant $plant;

    public function setUp(): void
    {
        parent::setUp();
        $this->plant = $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Big Red', 'clone_name' => 'Big Red'], []);
    }
    // ---- Moving a plant by hand (D26, D79, D80, D89)

    public function testThePersonWhoAddedAPlantMovesItOneStageAtATimeAsFarAsSelect(): void
    {
        $this->assertTargets([Stage::Candidate], $this->grower, Stage::Individual);
        $this->assertTargets([Stage::Individual, Stage::Select], $this->grower, Stage::Candidate);
        $this->assertTargets([Stage::Candidate], $this->grower, Stage::Select);
        $this->assertTargets([], $this->grower, Stage::Cultivar);
        $this->assertTargets([], $this->grower, Stage::RegisteredCultivar);
    }

    public function testAnotherGrowerMovesNothing(): void
    {
        foreach (Stage::cases() as $from) {
            $this->assertTargets([], $this->otherGrower, $from);
        }
    }

    public function testAModeratorPlacesSomeoneElsesPlantAtAnyStageUpToCultivar(): void
    {
        $this->assertTargets([Stage::Candidate, Stage::Select, Stage::Cultivar], $this->moderator, Stage::Individual);
        $this->assertTargets([Stage::Individual, Stage::Candidate, Stage::Select], $this->moderator, Stage::Cultivar);
        // Only an Admin moves a Registered Cultivar down.
        $this->assertTargets([], $this->moderator, Stage::RegisteredCultivar);
    }

    public function testAModeratorHasOnlyTheGrowersMovesOnAPlantTheyAdded(): void
    {
        $own = $this->app()->plantService()->createDirect($this->moderator, ['no_cross' => true], []);

        $this->assertSame([Stage::Candidate], StageRules::targets($this->moderator, $own));
        $this->assertFalse(StageRules::allows($this->moderator, $own, Stage::Cultivar));
    }

    public function testAnAdminPlacesAnyPlantAtAnyStage(): void
    {
        $this->assertTargets(
            [Stage::Candidate, Stage::Select, Stage::Cultivar, Stage::RegisteredCultivar],
            $this->admin,
            Stage::Individual
        );
        $this->assertTargets(
            [Stage::Individual, Stage::Candidate, Stage::Select, Stage::Cultivar],
            $this->admin,
            Stage::RegisteredCultivar
        );

        $own = $this->app()->plantService()->createDirect($this->admin, ['no_cross' => true], []);
        $this->assertTrue(StageRules::allows($this->admin, $own, Stage::RegisteredCultivar));
    }

    /** D115: with the ICPS designation the plant stays a Registered Cultivar, whoever asks. */
    public function testNobodyMovesAPlantThatHasTheIcpsDesignation(): void
    {
        $icps = $this->app()->icpsService();
        $registered = $icps->set($this->admin, $this->plant->id, 'Scarlet Belle', '');
        $this->assertSame([true, Stage::RegisteredCultivar], [$registered->icpsRegistered, $registered->stage]);

        foreach ([$this->grower, $this->moderator, $this->admin] as $actor) {
            $this->assertSame([], StageRules::targets($actor, $registered), $actor->role->value);
        }
        $this->assertFalse(StageRules::allows($this->admin, $registered, Stage::Cultivar));

        // The same plant at the same stage without the designation: an Admin moves it again.
        $cleared = $icps->clear($this->admin, $this->plant->id, Stage::RegisteredCultivar->value, 'Registration withdrawn.');
        $this->assertSame(
            [Stage::Individual, Stage::Candidate, Stage::Select, Stage::Cultivar],
            StageRules::targets($this->admin, $cleared)
        );
    }

    // ---- Helpers

    /** @param list<Stage> $expected */
    private function assertTargets(array $expected, User $actor, Stage $from): void
    {
        $this->assertSame($expected, StageRules::targets($actor, $this->plantAt($from)), "{$actor->role->value} from {$from->value}");
    }

    /** The test's plant, put at this stage directly in the database. */
    private function plantAt(Stage $stage): Plant
    {
        $this->db->updateById('plants', $this->plant->id, ['stage' => $stage->value]);

        return $this->app()->plantRepository()->find($this->plant->id);
    }
}
