<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\GrowerSheets;

use SarrSelectReg\GrowerSheets\KnownPlant;
use SarrSelectReg\GrowerSheets\PlantMatcher;
use SarrSelectReg\Tests\TestCase;

/** Which names count as the same (D234). */
final class PlantMatcherTest extends TestCase
{
    public function testNamesThatDifferOnlyInHowTheyAreWrittenMatch(): void
    {
        $matcher = new PlantMatcher([['id' => 7, 'names' => ["Leucophylla var. alba 'Bog Star'", 'Bog Star'], 'other_names' => [], 'is_held' => false]]);
        foreach (['bog star', '"Bog Star"', 'BOG-STAR', 'S. leucophylla alba Bog Star', "Sarracenia leucophylla var alba 'Bog Star'"] as $name) {
            $this->assertSame([7], array_map(static fn (KnownPlant $plant): int => $plant->id, $matcher->matching($name)), $name);
        }
        foreach (['Bog Star 2', 'Star Bog', 'Bog', '', 'S.'] as $name) {
            $this->assertSame([], $matcher->matching($name), $name);
        }
        $this->assertSame(PlantMatcher::compared('× moorei'), PlantMatcher::compared('xMoorei'));
    }

    public function testAPlantIsFoundByItsOtherNamesToo(): void
    {
        $matcher = new PlantMatcher([['id' => 7, 'names' => ['Bog Star'], 'other_names' => ['Marsh Star', '"bog star"'], 'is_held' => false]]);
        [$byOther] = $matcher->matching('S. marsh star');
        $this->assertSame([7, 'Bog Star', 'Marsh Star'], [$byOther->id, $byOther->name, $byOther->alsoKnownAs]);
        $byOwn = $matcher->matching('Bog Star');
        $this->assertSame([1, null], [count($byOwn), $byOwn[0]->alsoKnownAs], 'once, and by its own name');
    }

    public function testThePlantsOfTheMembersOwnCollectionComeFirstAndThreeAtMost(): void
    {
        $plants = array_map(static fn (int $id): array => ['id' => $id, 'names' => ['Bog Star'], 'other_names' => [], 'is_held' => $id === 4], range(1, 5));
        $found = new PlantMatcher($plants)->matching('Bog Star');
        $this->assertSame([4, 1, 2], array_map(static fn (KnownPlant $plant): int => $plant->id, $found));
    }
}
