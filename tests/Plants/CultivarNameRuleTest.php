<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Plants;

use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Plants\Stage;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * The name rule from Cultivar upward where no request is involved (DECISIONS
 * D105, D117): placing a plant by hand, and renaming one. The same rule for
 * requests is tested in Stages\StageRequestTest and StageDecisionTest.
 * SARR-1 "Big Red" is a Cultivar.
 */
final class CultivarNameRuleTest extends ControllerTestCase
{
    private Plant $cultivar;

    public function setUp(): void
    {
        parent::setUp();
        $this->cultivar = $this->place($this->pick('Big Red'), Stage::Cultivar);
    }

    public function testAPlantPlacedAtCultivarByHandNeedsAName(): void
    {
        $unnamed = $this->pick(null);

        $this->assertPlacingRefused($unnamed, Stage::Cultivar, 'has no name');
        $this->assertPlacingRefused($unnamed, Stage::RegisteredCultivar, 'has no name');
        // Below Cultivar a name is not needed (D20).
        $this->assertSame(Stage::Select, $this->place($unnamed, Stage::Select)->stage);
    }

    public function testAPlantPlacedAtCultivarByHandNeedsANameNoOtherCultivarHas(): void
    {
        // The same name, however it is typed.
        $twin = $this->place($this->pick('big  RED'), Stage::Select);

        $this->assertPlacingRefused($twin, Stage::Cultivar, $this->cultivar->code());
        $this->assertPlacingRefused($twin, Stage::RegisteredCultivar, $this->cultivar->code());

        // Once the first is no longer a Cultivar, the name is free again.
        $this->place($this->cultivar, Stage::Select);
        $this->assertSame(Stage::Cultivar, $this->place($twin, Stage::Cultivar)->stage);
    }

    public function testARemovedCultivarDoesNotHoldItsName(): void
    {
        $this->app()->plantRemovalService()->remove($this->moderator, $this->cultivar->id, 'Entered twice');

        $this->assertSame(Stage::Cultivar, $this->place($this->pick('Big Red'), Stage::Cultivar)->stage);
    }

    public function testARemovedCultivarIsNotRestoredWhileAnotherHasItsName(): void
    {
        $removal = $this->app()->plantRemovalService();
        $removal->remove($this->moderator, $this->cultivar->id, 'Entered twice');
        $second = $this->place($this->pick('big  RED'), Stage::Cultivar);

        $error = $this->assertThrows(ValidationException::class, fn () => $removal->restore($this->moderator, $this->cultivar->id));
        $this->assertTrue(str_contains($error->errors()['form'], 'is already that of ' . $second->code()));
        $this->assertTrue($this->reread($this->cultivar)->isRemoved());

        // Once the other plant is below Cultivar the name is free, and the record comes back.
        $this->place($second, Stage::Select);
        $removal->restore($this->moderator, $this->cultivar->id);
        $this->assertFalse($this->reread($this->cultivar)->isRemoved());
    }

    public function testARemovedPlantBelowCultivarIsRestoredWhateverItsName(): void
    {
        $removal = $this->app()->plantRemovalService();
        $select = $this->place($this->pick('Big Red'), Stage::Select);
        $removal->remove($this->moderator, $select->id, 'Entered twice');

        // SARR-1 "Big Red" is still a Cultivar; below Cultivar names stay free (D20).
        $removal->restore($this->moderator, $select->id);
        $this->assertFalse($this->reread($select)->isRemoved());
    }

    public function testACultivarCannotTakeAnotherCultivarsNameOrLoseItsOwn(): void
    {
        $second = $this->place($this->pick('Pale One'), Stage::Cultivar);

        $this->assertRenameRefused($second, ' BIG red ', $this->cultivar->code());
        $this->assertRenameRefused($second, '', 'has no name');
        $this->assertSame("'Pale One'", $this->reread($second)->name);

        // A free name, and its own name typed another way, are fine.
        $this->assertTrue($this->rename($second, 'Pale Two'));
        $this->assertTrue($this->rename($second, 'PALE two'));
        $this->assertSame("'PALE two'", $this->reread($second)->name);
    }

    public function testBelowCultivarNamesStayFree(): void
    {
        $select = $this->place($this->pick('Pale One'), Stage::Select);

        $this->assertTrue($this->rename($select, 'Big Red'), 'A Select may share a Cultivar\'s name (D20).');
        $this->assertTrue($this->rename($select, ''));
    }

    public function testTheEditFormShowsTheProblemUnderTheName(): void
    {
        $second = $this->place($this->pick('Pale One'), Stage::Cultivar);

        $refused = $this->send('POST', $second->path() . '/edit', $this->grower, ['name' => 'Big Red', 'clone_name' => 'Big Red']);
        $this->assertSame(422, $refused->status());
        $this->assertTrue(str_contains($refused->body(), 'is already that of ' . $this->cultivar->code()));

        // Placing by hand from the plant page: the reason is shown there.
        $twin = $this->pick('Big Red');
        $this->assertRedirect($this->send('POST', $twin->path() . '/stage', $this->admin, ['stage' => 'cultivar', 'note' => 'Long established']), $twin->path());
        $this->assertSame(Stage::Individual, $this->reread($twin)->stage);
    }

    /**
     * A plant picked out of the sample Growout by $grower, with this name or
     * none. The whole name is its clone name, which a plant needs from
     * Cultivar upward (D166); that rule is tested in NameMarksStageTest.
     */
    private function pick(?string $name): Plant
    {
        return $this->app()->plantService()->pickOut($this->grower, $this->growout->id, $name === null ? [] : ['name' => $name, 'clone_name' => $name], []);
    }

    /** Place a plant at a stage by hand, as the site's Admin. */
    private function place(Plant $plant, Stage $stage): Plant
    {
        return $this->app()->plantStageService()->change($this->admin, $plant->id, $stage->value, 'Set up for the test');
    }

    /** Rename a plant as the grower who added it; the whole name is its clone name, as in pick(). */
    private function rename(Plant $plant, string $name): bool
    {
        return $this->app()->plantService()->update($this->grower, $plant->id, ['name' => $name, 'clone_name' => $name], []);
    }

    private function reread(Plant $plant): Plant
    {
        return $this->app()->plantRepository()->find($plant->id);
    }

    /** Placing the plant at the stage by hand is refused with $expected in the message, and the plant stays where it was. */
    private function assertPlacingRefused(Plant $plant, Stage $stage, string $expected): void
    {
        try {
            $this->place($plant, $stage);
            $this->fail("{$plant->code()} was placed at {$stage->label()}.");
        } catch (ValidationException $error) {
            $this->assertTrue(str_contains($error->errors()['stage'], $expected), $error->errors()['stage']);
        }
        $this->assertSame($plant->stage, $this->reread($plant)->stage);
    }

    /** Renaming the plant is refused with $expected in the message under the name field. */
    private function assertRenameRefused(Plant $plant, string $name, string $expected): void
    {
        try {
            $this->rename($plant, $name);
            $this->fail("{$plant->code()} was renamed to '$name'.");
        } catch (ValidationException $error) {
            $this->assertTrue(str_contains($error->errors()['name'], $expected), $error->errors()['name']);
        }
    }
}
