<?php

declare(strict_types=1);

namespace SarrSelectReg\Crosses;

/**
 * Which records a search box suggests (D171): its `data-suggest` value,
 * sent to /search/suggest as `in=`. The Home box suggests every kind, the
 * Plants box plants, the Crosses box the three cross levels.
 */
enum SuggestScope: string
{
    case Records = 'records';
    case Plants = 'plants';
    case Crosses = 'crosses';

    /** The scope an address asks for; anything unknown suggests every kind. */
    public static function fromQuery(string $value): self
    {
        return self::tryFrom($value) ?? self::Records;
    }

    public function includesPlants(): bool
    {
        return $this !== self::Crosses;
    }

    public function includesCrosses(): bool
    {
        return $this !== self::Plants;
    }
}
