<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

/**
 * Another plant that goes by one of this plant's names (D227), where at least
 * one of the two has it as an other name. Allowed, as two plants with the same
 * name are (D20); the pages say so.
 */
final class PlantNameClash
{
    /**
     * @param string $name           the shared name, as this plant has it
     * @param Plant  $plant          the other plant
     * @param bool   $isItsOtherName true when the other plant has it as an other name, false when it is its name
     */
    public function __construct(
        public readonly string $name,
        public readonly Plant $plant,
        public readonly bool $isItsOtherName
    ) {
    }

    /** What follows the other plant's ID: 'is named "Goldie"' or 'is also known as "Goldie"'. */
    public function says(): string
    {
        return ($this->isItsOtherName ? 'is also known as' : 'is named') . " \u{201C}{$this->name}\u{201D}";
    }
}
