<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Plants;

use SarrSelectReg\Plants\PlantCards;
use SarrSelectReg\Tests\TestCase;

/**
 * Which card of a plant's page draws a custom field, by its section heading
 * (D159, answer b). No database: PlantCards only sorts rows it is given.
 */
final class PlantCardsTest extends TestCase
{
    public function testASectionNamedAfterACardJoinsThatCardAndTheRestGoToMoreDetails(): void
    {
        $cards = PlantCards::sortRows([
            self::row('Kind of plant', 'Identity'),
            self::row('Bench', 'Greenhouse'),
            self::row('Wild locale', 'Origin'),
            self::row('Nickname', null),
            self::row('Lineage note', 'Origin'),
        ]);

        $this->assertSame(['Kind of plant'], self::labels($cards[PlantCards::IDENTITY]));
        $this->assertSame(['Wild locale', 'Lineage note'], self::labels($cards[PlantCards::ORIGIN]), 'In the order given.');
        $this->assertSame(['Bench', 'Nickname'], self::labels($cards[PlantCards::MORE_DETAILS]));
    }

    public function testCapitalsAndSpacesAroundTheHeadingDoNotMatter(): void
    {
        $cards = PlantCards::sortRows([self::row('A', 'identity'), self::row('B', '  ORIGIN '), self::row('C', 'Origins')]);

        $this->assertSame(['A'], self::labels($cards[PlantCards::IDENTITY]));
        $this->assertSame(['B'], self::labels($cards[PlantCards::ORIGIN]));
        $this->assertSame(['C'], self::labels($cards[PlantCards::MORE_DETAILS]), 'A heading that is only nearly a title breaks nothing.');
    }

    public function testMakeupAndTraitsEachHaveTheirCard(): void
    {
        $cards = PlantCards::sortRows([self::row('Ploidy', 'makeup'), self::row('Scent', 'Traits')]);

        $this->assertSame(['Ploidy'], self::labels($cards[PlantCards::MAKEUP]));
        $this->assertSame(['Scent'], self::labels($cards[PlantCards::TRAITS]));
        $this->assertSame([], $cards[PlantCards::MORE_DETAILS]);
    }

    public function testEveryCardIsPresentEvenWithNoRows(): void
    {
        $this->assertSame(
            [PlantCards::IDENTITY => [], PlantCards::MAKEUP => [], PlantCards::TRAITS => [], PlantCards::ORIGIN => [], PlantCards::MORE_DETAILS => []],
            PlantCards::sortRows([])
        );
    }

    /** @return array{section: ?string, label: string, value: string, is_public: bool} */
    private static function row(string $label, ?string $section): array
    {
        return ['section' => $section, 'label' => $label, 'value' => 'x', 'is_public' => true];
    }

    /**
     * @param list<array{label: string}> $rows
     * @return list<string>
     */
    private static function labels(array $rows): array
    {
        return array_column($rows, 'label');
    }
}
