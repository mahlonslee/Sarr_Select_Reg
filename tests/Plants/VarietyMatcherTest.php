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

    /** @var list<Variety> */
    private array $varieties;

    public function setUp(): void
    {
        $lists = [
            'Alata'       => ['Alata', 'Atrorubra', 'Cuprea', 'Nigropurpurea', 'Ornata', 'Rubrioperculata'],
            'Flava'       => ['Flava', 'Atropurpurea', 'Cuprea', 'Maxima', 'Ornata', 'Rubricorpora', 'Rugelii'],
            'Purpurea'    => ['Rosea', 'Montana', 'Venosa', 'Purpurea'],
            'Minor'       => ['Minor', 'Okefenokeensis'],
            'Rubra'       => ['Alabamensis', 'Rubra', 'Jonesii', 'Wherryi', 'Viatorum', 'Gulfensis'],
            'Leucophylla' => [],
            'Oreophila'   => [],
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
        $this->varieties = $varieties;
        $this->matcher = new VarietyMatcher($varieties, array_values($this->species));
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

    public function testWordsOthersUseAreReadUnlessTheyAlreadyMeanSomething(): void
    {
        $id = array_column(array_map(static fn (Variety $one): array => [$one->name, $one->id], $this->varieties), 1, 0);
        $words = [$id['Venosa'] => ['burkii', 'purpurea', 'montana', 'venosa']];
        $this->matcher = new VarietyMatcher($this->varieties, array_values($this->species), $words);

        $this->assertSame(['Venosa', 'WithSpecies', 'purpurea var. burkii'], $this->one('S. purpurea var. burkii', ['Purpurea' => 100]));
        $this->assertSame([], $this->found('Sarracenia purpurea', ['Purpurea' => 100]));
        $this->assertSame(['Montana', 'WithSpecies', 'Purpurea Montana'], $this->one('Purpurea Montana', ['Purpurea' => 100]));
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

    /** The two wrong proposals of the bulk review of 2026-12-22 (section 5, "Strike"). */
    public function testAWordRightAfterAnotherSpeciesIsNotRead(): void
    {
        $makeup = ['Oreophila' => 50, 'Flava' => 50];
        $this->assertSame([], $this->found('(Oreophila Ornata x Flava Kimber MK F195)', $makeup, 'Flava'));
        $this->assertSame([], $this->found('Oreophila Ornata x Kimber Red Ruffles', $makeup, 'Flava'));
        $this->assertSame([], $this->found('Oreophila var. ornata x Flava Kimber', $makeup, 'Flava'));
        // The species need not be in the makeup recorded.
        $this->assertSame([], $this->found('Oreophila Ornata x Kimber', ['Flava' => 50], 'Flava'));
        // After the cross sign it is the other parent's own word again.
        $this->assertSame(['Ornata', 'WordAlone', 'Ornata'], $this->one('Oreophila x Ornata Giant', $makeup, 'Flava'));
    }

    /** The names the bulk review of 2026-12-22 lists as named for one parent, or part of the share, only. */
    public function testAVarietyNamedForOnePlantOfACrossDoesNotCoverTheWholeShare(): void
    {
        $partly = [
            ['Flava Goldie x Flava Ornata BV Bulloch Co', ['Flava' => 100], 'Ornata', 50.0],
            ['Purpurea Purpurea x Venosa', ['Purpurea' => 100], 'Purpurea', 50.0],
            ['Faulisi Maxima x Flava Goldie', ['Flava' => 100], 'Maxima', 50.0],
            ['Flava Waccamaw x Maxima Addison Bog', ['Flava' => 100], 'Maxima', 50.0],
            ['Purpurea Purpurea x Rosea North AF F1', ['Purpurea' => 100], 'Purpurea', 50.0],
            ['Purpurea Purpurea x Rosea South het. AF F1', ['Purpurea' => 100], 'Purpurea', 50.0],
            ["Purpurea Jerry's Giant x Purpurea Montana", ['Purpurea' => 100], 'Montana', 50.0],
            ['Flava Maxima x Flava AF Suspicion', ['Flava' => 100], 'Maxima', 50.0],
            ['Flava Rubr. Claret x Flava Atro. MK F198', ['Flava' => 100], 'Atropurpurea', 50.0],
            ['Flava Rubr. Claret x Flava Ornata', ['Flava' => 100], 'Ornata', 50.0],
            ['Flava Shallotte AF x Flava Maxima', ['Flava' => 100], 'Maxima', 50.0],
            ['Purpurea x Rosea', ['Purpurea' => 100], 'Rosea', 50.0],
            ['Flava (Ornata Miramar, FL x Improved Black Veins) PF', ['Flava' => 100], 'Ornata', 50.0],
            ['xCatesbaei 12.5 DS (Flava Ornata Outlaw x King Cobra)', ['Flava' => 87.49, 'Purpurea' => 12.5], 'Ornata', 50.0],
            ['x((Mitchelliana x Rosea HV) x Double Drool) PF', ['Purpurea' => 62.5, 'Leucophylla' => 37.5], 'Rosea', 25.0],
            ['xMitchelliana (Mitch ABG x Rosea Heavy Veined) PF', ['Purpurea' => 75, 'Leucophylla' => 25], 'Rosea', 50.0],
            ['xMitchelliana (Mitcheliana ABG x Rosea Heavy Veined) PF', ['Purpurea' => 75, 'Leucophylla' => 25], 'Rosea', 50.0],
        ];
        foreach ($partly as [$name, $shares, $variety, $percent]) {
            $match = $this->match($name, $shares);
            $this->assertSame([$variety, $percent, false], [$match->variety->name, $match->spokenFor, $match->coversShare()], $name);
        }
    }

    public function testAVarietyThatAccountsForItsShareCoversIt(): void
    {
        $covered = [
            'no cross'                     => ['Flava Rubricorpora MK F25C Claret', ['Flava' => 100]],
            'both parents'                 => ['Flava Maxima x Flava Maxima', ['Flava' => 100]],
            'both parents, one word alone' => ['Maxima x Flava Maxima', ['Flava' => 100]],
            'a self'                       => ['Flava Maxima × Self', ['Flava' => 100]],
            'the one parent of its species' => ['Leucophylla Tarnok x Flava Ornata', ['Flava' => 50, 'Leucophylla' => 50]],
            'inside a named hybrid'        => ['xCatesbaei (Flava Ornata x Rosea Heavy Veined) PF', ['Flava' => 50, 'Purpurea' => 50]],
            'a backcross'                  => ['(Flava Ornata x Leucophylla) x Leucophylla', ['Flava' => 25, 'Leucophylla' => 75]],
            'outside the cross'            => ['Flava Ornata (Goldie x Kimber)', ['Flava' => 100]],
            'a hybrid sign, not a cross'   => ['S. x moorei Flava Ornata', ['Flava' => 50, 'Leucophylla' => 50]],
            'a rounded share'              => ['Flava Ornata x Purpurea', ['Flava' => 50.5, 'Purpurea' => 49.5]],
        ];
        foreach ($covered as $what => [$name, $shares]) {
            $this->assertTrue($this->match($name, $shares)->coversShare(), $what);
        }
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
     * The one match found for the first share, itself.
     *
     * @param array<string, int|float> $shares species name => percent
     */
    private function match(string $name, array $shares): VarietyMatch
    {
        $found = $this->matches($name, $shares, null);
        $this->assertSame(1, count($found), "One variety in \"$name\".");

        return $found[0];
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
        return array_map(
            static fn (VarietyMatch $match): array => [$match->variety->name, $match->strength->name, $match->evidence],
            $this->matches($name, $shares, $read)
        );
    }

    /**
     * @param array<string, int|float> $shares species name => percent
     * @return list<VarietyMatch>
     */
    private function matches(string $name, array $shares, ?string $read): array
    {
        $made = [];
        foreach ($shares as $speciesName => $percent) {
            $made[$speciesName] = new SpeciesShare($this->species[$speciesName], (float) $percent);
        }
        $makeup = new PlantMakeup(count($made) > 1 ? HybridClass::SimpleHybrid : HybridClass::PureSpecies, array_values($made));
        $share = $made[$read ?? array_key_first($made)];

        return $this->matcher->matchesFor($name, $share, $makeup);
    }
}
