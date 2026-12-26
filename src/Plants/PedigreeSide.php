<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

/** Which parent a line of the Pedigree page is about (D236). */
enum PedigreeSide: string
{
    case Pod = 'pod';
    case Pollen = 'pollen';
    /** The one parent of a plant from a self-pollinated cross (D98). */
    case Selfed = 'selfed';

    /** The words the line starts with. */
    public function label(): string
    {
        return match ($this) {
            self::Pod    => 'Pod parent',
            self::Pollen => 'Pollen parent',
            self::Selfed => 'Selfed',
        };
    }
}
