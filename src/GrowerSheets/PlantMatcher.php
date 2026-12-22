<?php

declare(strict_types=1);

namespace SarrSelectReg\GrowerSheets;

use SarrSelectReg\Core\NameMarks;

/**
 * Finds the plants on the site that a name in a sheet may mean (D234).
 *
 * Two names match when they are the same words in the same order, leaving
 * out what growers write differently: capitals, quotation marks and other
 * signs, "S." or "Sarracenia" in front, and "var.", "ssp." and the like. A
 * plant's full name, its ICPS name, its clone name alone and its other names
 * (D227) are all compared.
 * It is only a hint: the member decides whether it is the same plant.
 */
final class PlantMatcher
{
    /** The most plants named for one row. */
    private const MOST = 3;

    private const LEFT_OUT = ['s', 'sarracenia', 'var', 'variety', 'ssp', 'subsp', 'cv', 'x', '×'];

    /** @var array<string, list<KnownPlant>> compared name => the plants that have it */
    private array $byName = [];

    /** @param list<array{id: int, names: list<string>, other_names: list<string>, is_held: bool}> $plants PlantNameRepository::all() */
    public function __construct(array $plants)
    {
        foreach ($plants as $plant) {
            $ownName = $plant['names'][0] ?? '';
            $found = [];
            foreach ($plant['names'] as $name) {
                $found[self::compared($name)] = new KnownPlant($plant['id'], $ownName, $plant['is_held']);
            }
            foreach ($plant['other_names'] as $name) {
                $found[self::compared($name)] ??= new KnownPlant($plant['id'], $ownName, $plant['is_held'], $name);
            }
            unset($found['']);
            foreach ($found as $compared => $known) {
                $this->byName[$compared][] = $known;
            }
        }
    }

    /** @return list<KnownPlant> those in the member's own collection first */
    public function matching(string $name): array
    {
        $found = $this->byName[self::compared($name)] ?? [];
        usort($found, static fn (KnownPlant $a, KnownPlant $b): int => [$b->isInOwnCollection, $a->id] <=> [$a->isInOwnCollection, $b->id]);

        return array_slice($found, 0, self::MOST);
    }

    /** A name as it is compared; '' when nothing is left of it. */
    public static function compared(string $name): string
    {
        // The hybrid sign written against its name, as in "xMoorei", is left out like a sign on its own.
        $plain = (string) preg_replace('/(?<![\p{L}\p{N}])[x×](?=\p{Lu})/u', '', NameMarks::strip($name));
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($plain), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return implode(' ', array_diff($words, self::LEFT_OUT));
    }
}
