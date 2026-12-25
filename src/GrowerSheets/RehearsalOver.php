<?php

declare(strict_types=1);

namespace SarrSelectReg\GrowerSheets;

/**
 * Thrown by SheetImportService at the end of a rehearsal, so that the
 * database undoes everything the rehearsal made (Database::transaction()).
 * It never leaves that class.
 */
final class RehearsalOver extends \RuntimeException
{
    /** @param array<int, string> $problems row number => why it cannot be imported */
    public function __construct(public readonly array $problems)
    {
        parent::__construct('The rehearsal is over.');
    }
}
