<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Plants;

use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * The generation of a plant (D230): its cross's when it came from a Growout,
 * else its own.
 */
final class PlantGenerationTest extends ControllerTestCase
{
    private const PARENTS = ['pod_parent' => 'S. alata', 'pollen_parent' => 'S. minor'];

    public function testAPlantFromAGrowoutShowsThatOfItsCross(): void
    {
        // Whatever the pick-out form is sent is not read.
        $plant = $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Big Red', 'generation' => 'f3'], []);
        $this->assertSame(null, $plant->generation);

        $this->app()->directionalCrossService()->update($this->grower, $this->cross->id, [
            'pod_parent' => 'S. flava', 'pollen_parent' => 'S. purpurea', 'generation' => 'bc1', 'backcross_to' => 'pollen',
        ], []);
        $this->assertSame('Backcross (BC1) to S. purpurea', $this->find($plant)->generationLine());
        $this->assertTrue(str_contains($this->send('GET', $plant->path())->body(), '<dd>Backcross (BC1) to S. purpurea</dd>'));

        // Its own form does not ask, and saving it leaves the cross's.
        $this->assertFalse(str_contains($this->send('GET', $plant->path() . '/edit', $this->grower)->body(), 'name="generation"'));
        $this->app()->plantService()->update($this->grower, $plant->id, ['name' => 'Bigger Red', 'generation' => 'f3'], []);
        $this->assertSame('Backcross (BC1) to S. purpurea', $this->find($plant)->generationLine());
    }

    public function testAPlantEnteredDirectlyHasItsOwn(): void
    {
        $this->assertRedirect($this->send('POST', '/plants/new', $this->grower, self::PARENTS + ['generation' => 'bc2', 'backcross_to' => 'pod']), '/plants/SARR-000001');

        $page = $this->send('GET', '/plants/SARR-000001')->body();
        $this->assertTrue((bool) preg_match('#<dt>Generation</dt>\s*<dd>Backcross \(BC2\) to S\. alata</dd>#', $page));
        $form = $this->send('GET', '/plants/SARR-000001/edit', $this->grower)->body();
        $this->assertTrue(str_contains($form, '<option value="bc2" data-backcross selected>'));
        $this->assertTrue(str_contains($form, '<option value="pod" selected>'));
    }

    public function testAPlantWithNoRecordedParentsCanHaveOne(): void
    {
        $plant = $this->direct(['no_cross' => '1', 'generation' => 'bc1', 'backcross_to' => 'pod']);

        $this->assertSame('Backcross 1 (BC1)', $plant->generationLine(), 'With no parents there is no side to name.');
    }

    public function testTakingTheParentsOffClearsTheSideInTheSameSaveAndLogsIt(): void
    {
        $plant = $this->direct(self::PARENTS + ['generation' => 'bc1', 'backcross_to' => 'pod']);
        $this->app()->plantService()->update($this->grower, $plant->id, ['no_cross' => '1', 'generation' => 'bc1', 'backcross_to' => 'pod'], []);

        $this->assertSame('Backcross 1 (BC1)', $this->find($plant)->generationLine());
        $this->assertSame(
            [['field' => 'backcross_to', 'old_value' => 'Pod parent', 'new_value' => null]],
            $this->db->fetchAll("SELECT field, old_value, new_value FROM change_log WHERE entity_type = 'plant' AND field IN ('generation', 'backcross_to')")
        );
    }

    public function testItChangesNeitherClassNorSharesNorName(): void
    {
        $plant = $this->direct(self::PARENTS + ['species_or_hybrid' => 'flava', 'makeup' => ['class' => 'pure_species']]);
        $this->app()->plantService()->update($this->grower, $plant->id, self::PARENTS + [
            'species_or_hybrid' => 'flava', 'makeup' => ['class' => 'pure_species'], 'generation' => 'f2',
        ], []);

        $after = $this->find($plant);
        $this->assertSame('F2', $after->generationLine());
        $this->assertSame($plant->name, $after->name);
        $this->assertSame('Pure Species', $this->app()->plantMakeupService()->of($plant->id)->line());
    }

    /** @param array<string, mixed> $input */
    private function direct(array $input): Plant
    {
        return $this->app()->plantService()->createDirect($this->grower, $input, []);
    }

    private function find(Plant $plant): Plant
    {
        return $this->app()->plantRepository()->find($plant->id) ?? $this->fail('The plant is there.');
    }
}
