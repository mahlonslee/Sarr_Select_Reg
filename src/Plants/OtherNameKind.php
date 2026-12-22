<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

/**
 * What an other name of a plant is (D227). The values are stored in
 * plant_other_names.kind; its CHECK (migration 0054) names the same three.
 */
enum OtherNameKind: string
{
    case Earlier = 'earlier';
    case Label = 'label';
    case Spelling = 'spelling';

    /** The choice on the plant form. */
    public function label(): string
    {
        return match ($this) {
            self::Earlier  => 'Earlier name',
            self::Label    => 'Label or trade name',
            self::Spelling => 'Different spelling',
        };
    }

    /** The words in brackets after the name: "MK F195 Red Ruffles (label name)". */
    public function shortLabel(): string
    {
        return match ($this) {
            self::Earlier  => 'earlier name',
            self::Label    => 'label name',
            self::Spelling => 'different spelling',
        };
    }
}
