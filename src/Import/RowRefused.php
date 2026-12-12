<?php

declare(strict_types=1);

namespace SarrSelectReg\Import;

/**
 * A row of the sheet holds a value the mapping has no rule for (a trait cell
 * of 0.33, a class that is not Pure, SH or CH, a source "Multiples" the tool
 * was not told about), or rows of one name disagree. The row is not imported; the message names the cell
 * and what it holds, for the report the owner reads. Nothing is guessed.
 */
final class RowRefused extends \RuntimeException
{
    /** @var list<int> the rows refused */
    private array $rowNumbers = [];

    public static function cell(SheetRow $row, string $heading, string $value, string $why): self
    {
        $refusal = new self('Row ' . $row->rowNumber . ', ' . $heading . ' "' . $value . '": ' . $why);
        $refusal->rowNumbers = [$row->rowNumber];

        return $refusal;
    }

    /**
     * Rows of one name that cannot be joined into one plant (their makeup or
     * traits disagree): none of them is imported.
     *
     * @param list<int> $rowNumbers
     */
    public static function joined(array $rowNumbers, string $why): self
    {
        $refusal = new self('Rows ' . implode(', ', $rowNumbers) . ' (one name, to be one plant): ' . $why);
        $refusal->rowNumbers = $rowNumbers;

        return $refusal;
    }

    /** @return list<int> */
    public function rowNumbers(): array
    {
        return $this->rowNumbers;
    }
}
