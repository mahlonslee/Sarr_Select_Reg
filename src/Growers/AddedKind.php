<?php

declare(strict_types=1);

namespace SarrSelectReg\Growers;

use SarrSelectReg\Crosses\DirectionalCross;
use SarrSelectReg\Crosses\Growout;
use SarrSelectReg\Crosses\SeedCross;
use SarrSelectReg\Plants\Plant;

/**
 * The kinds of record a member can add, as a grower's page lists them
 * ("Records added"). The values are the ones GrowerRepository::ADDED writes.
 */
enum AddedKind: string
{
    case DirectionalCross = 'directional_cross';
    case SeedCross = 'seed_cross';
    case Growout = 'growout';
    case Plant = 'plant';

    /** The kind as a reader is told it. */
    public function label(): string
    {
        return match ($this) {
            self::DirectionalCross => 'Directional Cross',
            self::SeedCross        => 'Seed Cross',
            self::Growout          => 'Growout',
            self::Plant            => 'Plant',
        };
    }

    /** The prefix of the record's public ID: DC, SC, GO or SARR. */
    public function codePrefix(): string
    {
        return match ($this) {
            self::DirectionalCross => DirectionalCross::CODE_PREFIX,
            self::SeedCross        => SeedCross::CODE_PREFIX,
            self::Growout          => Growout::CODE_PREFIX,
            self::Plant            => Plant::CODE_PREFIX,
        };
    }

    /** The folder of the record's page in the site's addresses (config/routes.php). */
    public function pathFolder(): string
    {
        return match ($this) {
            self::DirectionalCross => '/crosses/',
            self::SeedCross        => '/seed-crosses/',
            self::Growout          => '/growouts/',
            self::Plant            => '/plants/',
        };
    }
}
