<?php

declare(strict_types=1);

namespace SarrSelectReg\Import;

use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Picks rows of the sheet at random for a trial import, in a way that can be
 * repeated: the same sheet, number of rows and seed always give the same rows.
 *
 * It uses its own random engine, set from the seed, so nothing else in the
 * program that draws random numbers can change which rows are picked.
 */
final class RowPicker
{
    /**
     * @param list<int> $rowNumbers every row that could be picked
     * @param int       $count      how many to pick
     * @param int       $seed       the number that fixes the choice; write it down to pick the same rows again
     * @return list<int> the picked row numbers, lowest first
     * @throws \InvalidArgumentException when $count is under 1 or more than there are rows
     */
    public static function pick(array $rowNumbers, int $count, int $seed): array
    {
        if ($count < 1 || $count > count($rowNumbers)) {
            throw new \InvalidArgumentException(
                "Cannot pick $count rows: the sheet has " . count($rowNumbers) . ' rows to pick from.'
            );
        }

        // Sorted first, so the order the rows were handed over in does not change the outcome.
        sort($rowNumbers);
        $picked = array_slice(new Randomizer(new Mt19937($seed))->shuffleArray($rowNumbers), 0, $count);
        sort($picked);

        return $picked;
    }
}
