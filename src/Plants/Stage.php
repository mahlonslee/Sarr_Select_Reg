<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

/**
 * The stages a plant moves through, lowest first (CLAUDE.md; names from
 * DECISIONS D5). The list is fixed here rather than editable by an Admin
 * (D25), because the rules for reaching each stage are code too.
 *
 * The values are stored in plants.stage. Every new plant starts as an
 * Individual Plant Record. Who may move a plant where is Stages\StageRules.
 */
enum Stage: string
{
    case Individual = 'individual';
    case Candidate = 'candidate';
    case Select = 'select';
    case Cultivar = 'cultivar';
    case RegisteredCultivar = 'registered_cultivar';

    public function label(): string
    {
        return match ($this) {
            self::Individual         => 'Individual Plant Record',
            self::Candidate          => 'Candidate',
            self::Select             => 'Select',
            self::Cultivar           => 'Cultivar',
            self::RegisteredCultivar => 'Registered Cultivar',
        };
    }

    /** What the stage means, in a sentence, for the pages that offer it (CLAUDE.md). */
    public function meaning(): string
    {
        return match ($this) {
            self::Individual         => 'A unique plant with its own ID, not singled out for anything yet.',
            self::Candidate          => 'A plant that has been noticed and is worth watching, to see whether it should become a Select.',
            self::Select             => 'The grower\'s chosen plant after further observation: worth keeping, naming and backing up in another grower\'s collection.',
            self::Cultivar           => 'A plant that has spread to more growers and is documented in their conditions with grow reports, notes and photos.',
            self::RegisteredCultivar => 'An exemplary, popular plant held in many collections and well documented.',
        };
    }

    /** Position on the ladder, 1 (lowest) to 5; also picks the pill colour (.stage-pill--N). */
    public function rank(): int
    {
        return match ($this) {
            self::Individual         => 1,
            self::Candidate          => 2,
            self::Select             => 3,
            self::Cultivar           => 4,
            self::RegisteredCultivar => 5,
        };
    }
}
