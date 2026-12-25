<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

/**
 * Which generation a cross is: a first cross, a later one, or a backcross (D230).
 *
 * The grower chooses it, as the hybrid class (D159): the site may suggest one
 * (GenerationHints) but never sets it, and it never changes the class, the
 * species shares or the name. It says nothing about species, so a cross within
 * one species has a generation too.
 *
 * The values are what the generation columns of directional_crosses and plants
 * store. Migration 0057 holds the same list in its triggers, so a new case needs
 * a new migration; GenerationGuardTest fails until it has one.
 */
enum Generation: string
{
    case F1 = 'f1';
    case F2 = 'f2';
    case F3 = 'f3';
    case F4OrLater = 'f4_or_later';
    case Backcross1 = 'bc1';
    case Backcross2 = 'bc2';
    case Backcross3OrLater = 'bc3_or_later';
    case Other = 'other';

    /** The words of the choice, in the forms, on the pages and in the change log. */
    public function label(): string
    {
        return match ($this) {
            self::F1                => 'F1',
            self::F2                => 'F2',
            self::F3                => 'F3',
            self::F4OrLater         => 'F4 or later',
            self::Backcross1        => 'Backcross 1 (BC1)',
            self::Backcross2        => 'Backcross 2 (BC2)',
            self::Backcross3OrLater => 'Backcross 3 or later',
            self::Other             => 'Something else',
        };
    }

    /** The short form, for a sentence: "F1", "BC1", "BC3 or later". */
    public function shortLabel(): string
    {
        return match ($this) {
            self::Backcross1        => 'BC1',
            self::Backcross2        => 'BC2',
            self::Backcross3OrLater => 'BC3 or later',
            default                 => $this->label(),
        };
    }

    /** True for a backcross, the only kind that goes back to one of its parents. */
    public function isBackcross(): bool
    {
        return match ($this) {
            self::Backcross1, self::Backcross2, self::Backcross3OrLater => true,
            default => false,
        };
    }

    /**
     * The generation of a self of a plant of this one, or of two of its
     * siblings crossed: F1 gives F2, F2 gives F3. Null where that has no
     * name here (a backcross, "Something else").
     */
    public function afterSelfing(): ?self
    {
        return match ($this) {
            self::F1 => self::F2,
            self::F2 => self::F3,
            self::F3, self::F4OrLater => self::F4OrLater,
            default => null,
        };
    }
}
