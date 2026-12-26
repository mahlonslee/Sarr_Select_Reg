<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Cultivars;

use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Users\User;

/** "Labelled as cultivar" on the plant form (DECISIONS D248). */
final class CultivarLabelTest extends CultivarTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->app()->cultivarService()->add($this->admin, ['name' => 'Adrian Slack', 'icps_registered' => true, 'icps_name' => 'Slack’s Best']);
        $this->plant('Bris', 'cultivar');
    }

    public function testAPlantIsLabelledByNameIcpsNameOrId(): void
    {
        foreach (["'adrian  slack'", 'Slack’s Best', 'cv-1'] as $typed) {
            $plant = $this->app()->plantService()->createDirect($this->grower, ['no_cross' => true, 'name' => 'Tray 4', 'cultivar_label' => $typed], []);
            $this->assertSame("Labelled as 'Adrian Slack' (CV-000001)", $plant->cultivarLine(), $typed);
            $this->assertSame([false, null], [$plant->icpsRegistered, $plant->icpsName], 'A label gives no ICPS designation.');
        }
        $this->assertSame(3, $this->app()->cultivarReader()->labelledAs($this->cultivar('Adrian Slack'), 1)['more']->total);
    }

    public function testTheLabelIsChangedTakenOffAndLogged(): void
    {
        $plant = $this->plant('Tray 4');
        $this->assertTrue($this->edit($plant, ['cultivar_label' => 'Bris']));
        $this->assertFalse($this->edit($plant, ['cultivar_label' => 'bris']), 'The same label is no change.');
        $this->assertFalse($this->edit($plant, []), 'A form without the box leaves it.');
        $this->assertTrue($this->edit($plant, ['cultivar_label' => 'Adrian Slack']));
        $this->assertTrue($this->edit($plant, ['cultivar_label' => ' ']));
        $this->assertSame(null, $this->reread($plant)->cultivarId);

        $this->assertSame([
            [null, "Labelled as 'Bris' (CV-000002)"],
            ["Labelled as 'Bris' (CV-000002)", "Labelled as 'Adrian Slack' (CV-000001)"],
            ["Labelled as 'Adrian Slack' (CV-000001)", null],
        ], array_map(array_values(...), $this->db->fetchAll("SELECT old_value, new_value FROM change_log WHERE entity_type = 'plant' AND field = 'cultivar' ORDER BY id")));
    }

    public function testANameThatIsNotOnRecordIsRefusedAndMakesNoCultivar(): void
    {
        $plant = $this->plant('Tray 4');
        foreach (['Adrian', 'CV-99'] as $typed) {
            $refused = $this->assertThrows(ValidationException::class, fn () => $this->edit($plant, ['cultivar_label' => $typed]));
            $this->assertSame(['cultivar_label'], array_keys($refused->errors()));
        }
        $this->assertSame([2, null], [$this->cultivarCount(), $this->reread($plant)->cultivarId]);

        $page = $this->send('POST', $plant->path() . '/edit', $this->grower, ['no_cross' => '1', 'clone_name' => 'Tray 4', 'cultivar_label' => 'Adrian <b>']);
        $this->assertSame(422, $page->status());
        $this->assertTrue(str_contains($page->body(), 'value="Adrian &lt;b&gt;"'), 'What was typed is shown again, escaped.');
    }

    public function testASeedlingIsNotGivenALabel(): void
    {
        $seedling = $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['clone_name' => 'Bris', 'cultivar_label' => 'Bris'], []);
        $this->assertSame(null, $seedling->cultivarId);
        $this->assertFalse(str_contains($this->send('GET', $seedling->path() . '/edit', $this->grower)->body(), 'name="cultivar_label"'));
        $this->assertFalse($this->app()->plantService()->update($this->grower, $seedling->id, ['clone_name' => 'Bris', 'cultivar_label' => 'Bris'], []));

        // A label it has already can stay or be taken off, not changed to another.
        $this->app()->cultivarLinkService()->label($this->grower, $seedling, $this->cultivar('Bris'));
        $this->assertTrue(str_contains($this->send('GET', $seedling->path() . '/edit', $this->grower)->body(), 'name="cultivar_label"'));
        $this->assertThrows(ValidationException::class, fn () => $this->app()->plantService()->update($this->grower, $seedling->id, ['clone_name' => 'Bris', 'cultivar_label' => 'Adrian Slack'], []));
        $this->assertTrue($this->app()->plantService()->update($this->grower, $seedling->id, ['clone_name' => 'Bris', 'cultivar_label' => ''], []));
    }

    public function testTheLabelOfAConfirmedPlantIsItsStageToSay(): void
    {
        $bris = $this->app()->cultivarReader()->plantOf($this->cultivar('Bris')) ?? $this->fail('No plant.');
        $this->assertFalse(str_contains($this->send('GET', $bris->path() . '/edit', $this->grower)->body(), 'name="cultivar_label"'));
        $this->assertFalse($this->app()->plantService()->update($this->grower, $bris->id, ['no_cross' => true, 'clone_name' => 'Bris', 'cultivar_label' => 'Adrian Slack'], []));
        $this->assertSame("Confirmed as 'Bris' (CV-000002)", $this->reread($bris)->cultivarLine());
    }

    public function testAModeratorGivesAReasonAndOthersCannotLabel(): void
    {
        $plant = $this->plant('Tray 4');
        $this->assertThrows(ValidationException::class, fn () => $this->edit($plant, ['cultivar_label' => 'Bris'], $this->moderator));
        $this->assertTrue($this->edit($plant, ['cultivar_label' => 'Bris', 'reason' => 'It says so on the label'], $this->moderator));
        $this->assertSame(403, $this->send('POST', $plant->path() . '/edit', $this->otherGrower, ['no_cross' => '1', 'clone_name' => 'Tray 4', 'cultivar_label' => ''])->status());
        $this->assertSame('Bris', $this->reread($plant)->cultivarName);
    }

    /** @param array<string, mixed> $input */
    private function edit(Plant $plant, array $input, ?User $by = null): bool
    {
        return $this->app()->plantService()->update($by ?? $this->grower, $plant->id, $input + ['no_cross' => true, 'clone_name' => 'Tray 4'], []);
    }
}
