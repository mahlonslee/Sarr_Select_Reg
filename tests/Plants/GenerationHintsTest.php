<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Plants;

use SarrSelectReg\Crosses\DirectionalCross;
use SarrSelectReg\Plants\GenerationHint;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * What the edit form suggests as a generation (GenerationHints, D230), and
 * when it stays silent.
 */
final class GenerationHintsTest extends ControllerTestCase
{
    public function testAnF1OfTwoSpeciesWithAPurePlantOfOneIsABackcrossToIt(): void
    {
        // The owner's own example, xMoorei: Leucophylla Covington x Elvis Wilkerson.
        $covington = $this->plant('Leucophylla Covington', ['Leucophylla' => '100'], 'pure_species');
        $elvis = $this->plant('Elvis Wilkerson', ['Flava' => '50', 'Leucophylla' => '50'], 'simple_hybrid', 'f1');
        $cross = $this->crossOf($covington, $elvis);

        $this->assertSame([
            'Elvis Wilkerson is an F1 with Leucophylla in it, and Leucophylla Covington is pure Leucophylla, so this looks like a BC1 to the pod parent.',
        ], $this->sentences($cross));

        // It is offered on the edit form and sets nothing.
        $form = $this->send('GET', $cross->path() . '/edit', $this->grower)->body();
        $this->assertTrue(str_contains($form, 'so this looks like a BC1 to the pod parent.'));
        $this->assertTrue(str_contains($form, '<option value="bc1" data-backcross>'), 'Not chosen for the grower.');

        // Once recorded, there is nothing left to say.
        $this->record($cross, 'bc1', 'pod');
        $this->assertSame([], $this->sentences($cross));
    }

    public function testAPlantRecordedAsAParentOfTheF1IsEnoughEvenWithinOneSpecies(): void
    {
        $mother = $this->plant('Goldie');
        $f1 = $this->childOf($mother, $this->plant('Ornata'), 'f1');

        $this->assertSame(["Child is an F1 with Goldie as a parent, so this looks like a BC1 to the pollen parent."], $this->sentences($this->crossOf($f1, $mother)));
    }

    public function testNoHintFromSpeciesWithoutAnF1OfExactlyTwoAndAPurePlantOfOne(): void
    {
        $pure = $this->plant('Pure', ['Flava' => '100'], 'pure_species');
        $cases = [
            'not recorded as an F1'       => $this->plant('A', ['Flava' => '50', 'Minor' => '50']),
            'an F2'                       => $this->plant('B', ['Flava' => '50', 'Minor' => '50'], '', 'f2'),
            'an F1 within one species'    => $this->plant('C', ['Flava' => '100'], '', 'f1'),
            'an F1 of three species'      => $this->plant('D', ['Flava' => '50', 'Minor' => '25', 'Alata' => '25'], '', 'f1'),
            'an F1 of two other species'  => $this->plant('E', ['Alata' => '50', 'Minor' => '50'], '', 'f1'),
        ];
        foreach ($cases as $what => $other) {
            $this->assertSame([], $this->sentences($this->crossOf($pure, $other)), $what);
        }
        $notPure = $this->plant('Flava, class not recorded', ['Flava' => '100']);
        $f1 = $this->plant('F', ['Flava' => '50', 'Minor' => '50'], '', 'f1');
        $this->assertSame([], $this->sentences($this->crossOf($notPure, $f1)), 'The class is the grower\'s word for "pure".');
    }

    public function testASelfGivesTheNextGeneration(): void
    {
        foreach (['f1' => 'F2', 'f2' => 'F3', 'f3' => 'F4 or later', 'f4_or_later' => 'F4 or later'] as $generation => $next) {
            $plant = $this->plant('Plant ' . $generation, [], '', $generation);
            $self = $this->app()->directionalCrossService()->create($this->grower, ['pod_parent' => (string) $plant->name, 'is_self' => true], []);
            $this->link($self, 'pod', $plant);

            $hints = $this->hints($self);
            $this->assertSame(1, count($hints), $generation);
            $this->assertTrue(str_ends_with($hints[0]->sentence, "and this is its self, so this looks like an {$next}."), $hints[0]->sentence);
        }
        $backcross = $this->plant('A backcross', [], '', 'bc1');
        $this->assertSame([], $this->sentences($this->crossOf($backcross, $backcross)));
    }

    public function testTwoF1PlantsOfTheSameCrossGiveAnF2(): void
    {
        $this->record($this->cross, 'f1');
        $pick = fn (string $name): Plant => $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => $name], []);
        $siblings = $this->crossOf($pick('One'), $pick('Two'));
        $this->assertSame(['Both parents are F1 plants from the same two parents, so this looks like an F2.'], $this->sentences($siblings));

        // The same two parents either way round, on plants entered directly.
        [$a, $b] = [$this->plant('Goldie'), $this->plant('Ornata')];
        $this->assertSame(1, count($this->sentences($this->crossOf($this->childOf($a, $b, 'f1', 'First'), $this->childOf($b, $a, 'f1', 'Second')))));

        // Two F1 plants of different crosses are not siblings.
        $this->assertSame([], $this->sentences($this->crossOf($pick('Three'), $this->childOf($a, $b, 'f1', 'Third'))));
    }

    public function testTheReciprocalsGenerationIsOfferedWithTheSideSwapped(): void
    {
        $this->record($this->cross, 'bc1', 'pod');
        $reciprocal = $this->app()->directionalCrossService()->create($this->grower, ['pod_parent' => 'S. purpurea', 'pollen_parent' => 'S. flava'], []);

        $this->assertSame(null, $reciprocal->generation, 'Not filled in by itself.');
        $this->assertSame(
            ['The reciprocal, DC-000001, is recorded as BC1 to the pod parent. For this cross that would be BC1 to the pollen parent.'],
            $this->sentences($reciprocal)
        );
        $this->record($this->cross, 'f1');
        $this->assertSame(['The reciprocal, DC-000001, is recorded as F1. For this cross that would be the same.'], $this->sentences($reciprocal));
    }

    public function testAPlantEnteredDirectlyIsGivenHintsFromItsOwnParents(): void
    {
        $f1 = $this->plant('Red', [], '', 'f1');
        $child = $this->childOf($f1, $f1, '');
        $this->assertSame(['Red is an F1, and this is its self, so this looks like an F2.'], array_column($this->app()->generationHints()->forPlant($child), 'sentence'));
        $this->assertTrue(str_contains($this->send('GET', $child->path() . '/edit', $this->grower)->body(), 'so this looks like an F2.'));

        // A parent whose record was removed says nothing.
        $this->app()->plantRemovalService()->remove($this->moderator, $f1->id, 'Entered by mistake.');
        $this->assertSame([], $this->app()->generationHints()->forPlant($child));
    }

    /** @param array<string, string> $shares species => percent */
    private function plant(string $name, array $shares = [], string $class = '', string $generation = ''): Plant
    {
        $rows = [];
        foreach ($shares as $species => $percent) {
            $id = $this->db->fetchValue(
                "SELECT i.id FROM option_items i JOIN option_lists l ON l.id = i.list_id WHERE l.system_key = 'species' AND i.label = ?",
                [$species]
            );
            $rows[] = ['species' => (string) $id, 'percent' => $percent];
        }

        return $this->app()->plantService()->createDirect($this->grower, [
            'name' => $name, 'no_cross' => '1', 'generation' => $generation, 'makeup' => ['class' => $class, 'rows' => $rows],
        ], []);
    }

    /** A plant entered directly with both parents linked to their records. */
    private function childOf(Plant $pod, Plant $pollen, string $generation, string $name = 'Child'): Plant
    {
        $child = $this->app()->plantService()->createDirect($this->grower, [
            'name' => $name, 'pod_parent' => (string) $pod->name, 'pollen_parent' => (string) $pollen->name, 'generation' => $generation,
        ], []);
        $this->app()->parentLinkService()->setPlantParent($this->grower, $child->id, 'pod', $pod->code());
        $this->app()->parentLinkService()->setPlantParent($this->grower, $child->id, 'pollen', $pollen->code());

        return $this->app()->plantRepository()->find($child->id) ?? $this->fail('The plant is there.');
    }

    private function crossOf(Plant $pod, Plant $pollen): DirectionalCross
    {
        $cross = $this->app()->directionalCrossService()->create($this->grower, ['pod_parent' => (string) $pod->name, 'pollen_parent' => (string) $pollen->name], []);
        $this->link($cross, 'pod', $pod);
        $this->link($cross, 'pollen', $pollen);

        return $cross;
    }

    private function link(DirectionalCross $cross, string $side, Plant $plant): void
    {
        $this->app()->parentLinkService()->setCrossParent($this->grower, $cross->id, $side, $plant->code());
    }

    private function record(DirectionalCross $cross, string $generation, string $side = ''): void
    {
        $this->app()->directionalCrossService()->update($this->grower, $cross->id, [
            'pod_parent' => $cross->podParent, 'pollen_parent' => $cross->pollenParent, 'generation' => $generation, 'backcross_to' => $side,
        ], []);
    }

    /** @return list<GenerationHint> for the cross as it is now */
    private function hints(DirectionalCross $cross): array
    {
        $now = $this->app()->directionalCrossRepository()->find($cross->id) ?? $this->fail('The cross is there.');

        return $this->app()->generationHints()->forCross($now);
    }

    /** @return list<string> */
    private function sentences(DirectionalCross $cross): array
    {
        return array_column($this->hints($cross), 'sentence');
    }
}
