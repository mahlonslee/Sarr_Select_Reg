<?php

declare(strict_types=1);

namespace SarrSelectReg\GrowerSheets;

use SarrSelectReg\Core\RecordCode;
use SarrSelectReg\Plants\Plant;

/**
 * A plant on the site whose name a row of a sheet may mean (PlantMatcher).
 */
final class KnownPlant
{
    /**
     * @param string      $name        its own name, '' for a plant without one
     * @param string|null $alsoKnownAs the other name (D227) the row matches, when its own name does not
     */
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly bool $isInOwnCollection,
        public readonly ?string $alsoKnownAs = null
    ) {
    }

    public function code(): string
    {
        return RecordCode::format(Plant::CODE_PREFIX, $this->id);
    }
}
