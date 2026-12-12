<?php

declare(strict_types=1);

namespace SarrSelectReg\Import;

/**
 * What SheetImporter made for one plant (one row, or rows of one name
 * joined): the plant's ID (SARR-000123) and the number of the holder's
 * collection record of it (the page /copies/<number>).
 */
final class ImportedRecord
{
    public function __construct(
        public readonly PlannedPlant $planned,
        public readonly string $plantCode,
        public readonly int $copyId
    ) {
    }
}
