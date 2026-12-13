<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Plants;

use SarrSelectReg\Plants\ClassificationGuide;
use SarrSelectReg\Plants\PlantTrait;
use SarrSelectReg\Plants\Species;
use SarrSelectReg\Plants\Variety;
use SarrSelectReg\Tests\TestCase;

/**
 * ClassificationGuide (D196): which species, varieties and traits About
 * lists, from lists built here (no database), and the key to the trait
 * pills (PlantTrait::spelledOut(), D197).
 */
final class ClassificationGuideTest extends TestCase
{
    public function testEachSpeciesInUseHasItsOwnVarietiesInUseInListOrder(): void
    {
        $guide = ClassificationGuide::from(
            [new Species(1, 'Flava', true, 'flava'), new Species(2, 'Purpurea Venosa', false, 'purpurea_venosa'), new Species(3, 'Purpurea', true, 'purpurea')],
            [
                new Variety(10, 3, 'Venosa', true),
                new Variety(11, 1, 'Rubricorpora', true),
                new Variety(12, 3, 'Burkii', false),
                new Variety(13, 3, 'Montana', true),
            ],
            []
        );

        $this->assertSame(['Flava', 'Purpurea'], array_map(static fn (array $entry): string => $entry['species']->name, $guide->species), 'A retired species is left out.');
        $this->assertSame(['Rubricorpora'], self::names($guide->species[0]['varieties']));
        $this->assertSame(['Venosa', 'Montana'], self::names($guide->species[1]['varieties']), 'A retired variety is left out.');
    }

    public function testATraitIsUnderTheSpeciesItOccursInAndATraitWithNoSpeciesUnderEvery(): void
    {
        $guide = ClassificationGuide::from(
            [new Species(1, 'Flava', true), new Species(2, 'Oreophila', true)],
            [],
            [
                new PlantTrait(20, 'Lidless', true, null, [1]),
                new PlantTrait(21, 'Speckled', true),
                new PlantTrait(22, 'Old trait', false, null, [1]),
            ]
        );

        $this->assertSame(['Lidless', 'Speckled'], self::names($guide->species[0]['traits']));
        $this->assertSame(['Speckled'], self::names($guide->species[1]['traits']), 'A trait set for no species occurs in every species.');
    }

    public function testTheKeyHoldsEveryTraitInUseInListOrder(): void
    {
        $guide = ClassificationGuide::from(
            [new Species(1, 'Flava', true)],
            [],
            [
                new PlantTrait(20, 'Anthocyanin-free', true, null, [1], 'anthocyanin_free'),
                new PlantTrait(21, 'Old trait', false),
                new PlantTrait(22, 'Lidless', true, null, [1]),
            ]
        );

        $this->assertSame(['Anthocyanin-free', 'Lidless'], self::names($guide->traits), 'A retired trait is left out.');
    }

    public function testATraitSpellsOutItsShortName(): void
    {
        $this->assertSame('Anthocyanin-free', (new PlantTrait(1, 'Anthocyanin-free', true, null, [], 'anthocyanin_free'))->spelledOut());
        $this->assertSame('Veinless', (new PlantTrait(2, 'Veinless', true, null, [], 'veinless'))->spelledOut());
        // Its full name already starts with the short one: only the words in brackets.
        $this->assertSame('Waccamaw Dwarf', (new PlantTrait(3, 'WDwarf (Waccamaw Dwarf)', true, null, [], 'waccamaw_dwarf'))->spelledOut());
        // An Admin renamed it: the whole name.
        $this->assertSame('Waccamaw dwarfism', (new PlantTrait(3, 'Waccamaw dwarfism', true, null, [], 'waccamaw_dwarf'))->spelledOut());
        // No short name: the pill already says it all.
        $this->assertSame(null, (new PlantTrait(4, 'Lidless', true))->spelledOut());
    }

    public function testWaccamawDwarfIsFoundByItsKeyWhileInUse(): void
    {
        $dwarf = new PlantTrait(30, 'WDwarf (Waccamaw Dwarf)', true, null, [1], ClassificationGuide::WACCAMAW_DWARF, 'From Waccamaw.');

        $this->assertSame($dwarf, ClassificationGuide::from([], [], [$dwarf])->waccamawDwarf);
        $this->assertSame(null, ClassificationGuide::from([], [], [new PlantTrait(30, 'Dwarf', false, null, [], ClassificationGuide::WACCAMAW_DWARF)])->waccamawDwarf);
        $this->assertSame(null, ClassificationGuide::from([], [], [])->waccamawDwarf);
    }

    /**
     * @param list<Variety|PlantTrait> $entries
     * @return list<string>
     */
    private static function names(array $entries): array
    {
        return array_map(static fn (Variety|PlantTrait $entry): string => $entry->name, $entries);
    }
}
