<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Plants;

use SarrSelectReg\Plants\HybridClass;
use SarrSelectReg\Plants\PlantMakeup;
use SarrSelectReg\Plants\Species;
use SarrSelectReg\Plants\SpeciesShare;
use SarrSelectReg\Plants\Variety;
use SarrSelectReg\Plants\VarietyMatch;
use SarrSelectReg\Plants\VarietyMatcher;
use SarrSelectReg\Plants\VarietyMatchStrength;
use SarrSelectReg\Tests\TestCase;

/**
 * How a plant's name is read for a variety (D195, VarietyMatcher), with no
 * database: the species and varieties are made here, as the owner's lists
 * have them.
 */
final class VarietyMatcherTest extends TestCase
{
    /** @var array<string, Species> by name */
    private array $species = [];

    private VarietyMatcher $matcher;

    public function setUp(): void
    {
        $lists = [
            'Alata'       => ['Alata', 'Atrorubra', 'Cuprea', 'Nigropurpurea', 'Ornata', 'Rubrioperculata'],
            'Flava'       => ['Flava', 'Atropurpurea', 'Cuprea', 'Maxima', 'Ornata', 'Rubricorpora', 'Rugelii'],
            'Purpurea'    => ['Rosea', 'Montana', 'Venosa', 'Purpurea'],
            'Minor'       => ['Minor', 'Okefenokeensis'],
            'Rubra'       => ['Alabamensis', 'Rubra', 'Jonesii', 'Wherryi', 'Viatorum', 'Gulfensis'],
            'Leucophylla' => [],
        ];
        $varieties = [];
        $id = 0;
        foreach ($lists as $speciesName => $names) {
            $species = new Species(++$id, $speciesName, true, strtolower($speciesName));
            $this->species[$speciesName] = $species;
            foreach ($names as $name) {
                $varieties[] = new Variety(++$id, $species->id, $name, true, strtolower($speciesName . '_' . $name));
            }
        }
        // A retired variety is never proposed.
        $varieties[] = new Variety(++$id, $this->species['Flava']->id, 'Retiredform', false, null);
        $this->matcher = new VarietyMatcher($varieties);
    }

    public function testTheSpeciesThenTheVarietyIsTheStrongestReading(): void
    {
        $this->assertSame(['Rubricorpora', 'WithSpecies', 'Flava Rubricorpora'], $this->one('Flava Rubricorpora', ['Flava' => 100]));
        $this->assertSame(['Rubricorpora', 'WithSpecies', 'flava var. rubricorpora'], $this->one('S. flava var. rubricorpora', ['Flava' => 100]));
        $this->assertSame(['Venosa', 'WithSpecies', 'purpurea ssp. venosa'], $this->one('Sarracenia purpurea ssp. venosa "Big"', ['Purpurea' => 100]));
        $this->assertSame(['Atropurpurea', 'WithSpecies', 'Flava Atropurpurea'], $this->one('Flava Atropurpurea Waccamaw', ['Flava' => 100]));
    }

    public function testAMarkerOrTheWordAloneAreWeaker(): void
    {
        $this->assertSame(['Rubricorpora', 'AfterMarker', 'var. rubricorpora'], $this->one('Giant var. rubricorpora', ['Flava' => 100]));
        $this->assertSame(['Cuprea', 'WordAlone', 'Cuprea'], $this->one('Cuprea Gold', ['Flava' => 100]));
        // When the name names it both ways, the strongest counts.
        $this->assertSame(['Maxima', 'WithSpecies', 'Flava Maxima'], $this->one('Maxima x Flava Maxima', ['Flava' => 100]));
    }

    public function testAliasesAreRead(): void
    {
        $this->assertSame(['Okefenokeensis', 'WithSpecies', 'Minor Oke'], $this->one('Minor Oke Giant', ['Minor' => 100]));
        $this->assertSame(['Atropurpurea', 'WithSpecies', 'flava atro'], $this->one('flava atro', ['Flava' => 100]));
        $this->assertSame(['Rugelii', 'AfterMarker', 'var. rugelli'], $this->one('var. rugelli', ['Flava' => 100]));
    }

    public function testAVarietyNamedLikeItsSpeciesNeedsTheNameTwiceOrAMarker(): void
    {
        $this->assertSame([], $this->found('Sarracenia flava', ['Flava' => 100]));
        $this->assertSame([], $this->found('Purpurea', ['Purpurea' => 100]));
        $this->assertSame(['Flava', 'WithSpecies', 'Flava var. flava'], $this->one('Flava var. flava', ['Flava' => 100]));
        $this->assertSame(['Purpurea', 'WithSpecies', 'Purpurea Purpurea'], $this->one('Purpurea Purpurea', ['Purpurea' => 100]));
        $this->assertSame(['Rubra', 'AfterMarker', 'var. rubra'], $this->one('Big var. rubra', ['Rubra' => 100]));
    }

    public function testWordsJoinedByACrossSignAreNotRead(): void
    {
        $this->assertSame([], $this->found('Rubra × Rubra', ['Rubra' => 100]));
        $this->assertSame([], $this->found('Rubra x Rubra', ['Rubra' => 100]));
        $this->assertSame([], $this->found('Flava × Purpurea', ['Flava' => 50, 'Purpurea' => 50]));
    }

    public function testAWordOfTwoSpeciesInTheMakeupNeedsItsSpecies(): void
    {
        $makeup = ['Alata' => 50, 'Flava' => 50];
        $this->assertSame([], $this->found('Cuprea Gold', $makeup, 'Flava'));
        $this->assertSame([], $this->found('Cuprea Gold', $makeup, 'Alata'));
        $this->assertSame(['Cuprea', 'WithSpecies', 'Flava Cuprea'], $this->one('Alata × Flava Cuprea', $makeup, 'Flava'));
        $this->assertSame([], $this->found('Alata × Flava Cuprea', $makeup, 'Alata'));
        // The same word in a plant with only one of the two species is read.
        $this->assertSame(['Cuprea', 'WordAlone', 'Cuprea'], $this->one('Cuprea Gold', ['Flava' => 50, 'Leucophylla' => 50], 'Flava'));
    }

    public function testEachShareOfAHybridIsReadForItsOwnSpecies(): void
    {
        $makeup = ['Flava' => 50, 'Purpurea' => 50];
        $name = 'Flava Rubricorpora × Purpurea Venosa';
        $this->assertSame(['Rubricorpora', 'WithSpecies', 'Flava Rubricorpora'], $this->one($name, $makeup, 'Flava'));
        $this->assertSame(['Venosa', 'WithSpecies', 'Purpurea Venosa'], $this->one($name, $makeup, 'Purpurea'));
    }

    public function testSeveralVarietiesOfOneSpeciesAreAllGiven(): void
    {
        $found = $this->found('Flava Cuprea × Flava Ornata', ['Flava' => 100]);

        $this->assertSame([['Cuprea', 'WithSpecies', 'Flava Cuprea'], ['Ornata', 'WithSpecies', 'Flava Ornata']], $found);
    }

    public function testNothingIsReadForAShareWithAVarietyASpeciesWithoutVarietiesOrARetiredVariety(): void
    {
        $withVariety = new SpeciesShare($this->species['Flava'], 100, new Variety(99, $this->species['Flava']->id, 'Maxima', true));
        $this->assertSame([], $this->matcher->matchesFor('Flava Rubricorpora', $withVariety, new PlantMakeup(null, [$withVariety])));
        $this->assertSame([], $this->found('Leucophylla Tarnok', ['Leucophylla' => 100]));
        $this->assertSame([], $this->found('Flava Retiredform', ['Flava' => 100]));
        $this->assertFalse($this->matcher->hasVarieties($this->species['Leucophylla']->id));
    }

    /**
     * The one match found, as [variety, strength, evidence].
     *
     * @param array<string, int> $shares species name => percent
     * @return array{0: string, 1: string, 2: string}
     */
    private function one(string $name, array $shares, ?string $read = null): array
    {
        $found = $this->found($name, $shares, $read);
        $this->assertSame(1, count($found), "One variety in \"$name\".");

        return $found[0];
    }

    /**
     * What the matcher finds for one share (the first, or the one named $read).
     *
     * @param array<string, int> $shares species name => percent
     * @return list<array{0: string, 1: string, 2: string}>
     */
    private function found(string $name, array $shares, ?string $read = null): array
    {
        $made = [];
        foreach ($shares as $speciesName => $percent) {
            $made[$speciesName] = new SpeciesShare($this->species[$speciesName], (float) $percent);
        }
        $makeup = new PlantMakeup(count($made) > 1 ? HybridClass::SimpleHybrid : HybridClass::PureSpecies, array_values($made));
        $share = $made[$read ?? array_key_first($made)];

        return array_map(
            static fn (VarietyMatch $match): array => [$match->variety->name, $match->strength->name, $match->evidence],
            $this->matcher->matchesFor($name, $share, $makeup)
        );
    }
}
