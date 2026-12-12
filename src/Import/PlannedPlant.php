<?php

declare(strict_types=1);

namespace SarrSelectReg\Import;

use SarrSelectReg\Plants\HybridClass;
use SarrSelectReg\Plants\TraitState;

/**
 * One plant the import will make: the planned rows that are this plant
 * (IMPORT_PLAN.md section 3). Usually one row; rows of one name that
 * RowJoiner joined are several.
 *
 * The rows are in the order they were received: the earliest makes the
 * collection record (its date, source, Received as and number), and each
 * later row becomes a later receipt on it. Every row keeps its own note.
 *
 * What belongs to the plant rather than to a receipt is put together from
 * all its rows (DECISIONS D165):
 *   - class and species shares: the rows that give them must agree;
 *   - traits: every trait any row records; one trait recorded two ways is
 *     a disagreement;
 *   - "Wild locale" and "Lineage note": each different text once, joined
 *     with "; ", so no row's words are lost.
 * A disagreement refuses all the rows (RowRefused): nothing is guessed.
 *
 * The plant's holding is ended "Passed on" only when every row has a count
 * of 0. A row of 0 among others is a later receipt with no number, and its
 * note says it was passed on.
 */
final class PlannedPlant
{
    /** The line added to the note of a row of 0 that does not end the holding. */
    public const PASSED_ON_LINE = 'Count 0 in the sheet: this receipt was passed on.';

    /**
     * @param list<PlannedRecord>       $records earliest first
     * @param array<string, float>      $shares  species key => percent
     * @param array<string, TraitState> $traits  trait label => state
     * @param list<string>              $remarks about the joining, for the report
     */
    private function __construct(
        public readonly array $records,
        public readonly ?HybridClass $hybridClass,
        public readonly array $shares,
        public readonly array $traits,
        public readonly ?string $wildLocale,
        public readonly ?string $lineageNote,
        public readonly array $remarks
    ) {
    }

    /**
     * A plant of one row; $remark, when given, says why it was not joined to
     * other rows of its name.
     */
    public static function single(PlannedRecord $record, ?string $remark = null): self
    {
        return new self(
            [$record],
            $record->hybridClass,
            $record->shares,
            $record->traits,
            $record->wildLocale,
            $record->lineageNote,
            $remark === null ? [] : [$remark]
        );
    }

    /**
     * Rows of one name joined into one plant.
     *
     * @param list<PlannedRecord> $records two or more, in any order
     * @throws RowRefused when their makeup or traits disagree
     */
    public static function joined(array $records): self
    {
        usort($records, static fn (PlannedRecord $a, PlannedRecord $b): int =>
            [$a->received === null, $a->received, $a->row->rowNumber] <=> [$b->received === null, $b->received, $b->row->rowNumber]);
        $rowNumbers = array_map(static fn (PlannedRecord $record): int => $record->row->rowNumber, $records);

        $classes = array_unique(array_filter(array_map(static fn (PlannedRecord $r): ?string => $r->hybridClass?->value, $records)));
        if (count($classes) > 1) {
            throw RowRefused::joined($rowNumbers, 'their Pure, Simple or Complex Hybrid cells differ.');
        }
        $shareSets = array_unique(array_map('serialize', array_filter(array_map(static fn (PlannedRecord $r): array => $r->shares, $records))));
        if (count($shareSets) > 1) {
            throw RowRefused::joined($rowNumbers, 'their species shares differ.');
        }

        $traits = [];
        foreach ($records as $record) {
            foreach ($record->traits as $label => $state) {
                if (isset($traits[$label]) && $traits[$label] !== $state) {
                    throw RowRefused::joined($rowNumbers, 'they record ' . $label . ' differently.');
                }
                $traits[$label] = $state;
            }
        }

        $later = array_slice($rowNumbers, 1);

        return new self(
            $records,
            $classes === [] ? null : HybridClass::from(reset($classes)),
            $shareSets === [] ? [] : unserialize(reset($shareSets)),
            $traits,
            self::eachOnce(array_map(static fn (PlannedRecord $r): ?string => $r->wildLocale, $records)),
            self::eachOnce(array_map(static fn (PlannedRecord $r): ?string => $r->lineageNote, $records)),
            ['Rows ' . implode(', ', $rowNumbers) . ' have one name and are one plant: row ' . $rowNumbers[0]
                . ' (received first) makes the collection record; row' . (count($later) > 1 ? 's ' : ' ')
                . implode(', ', $later) . ' ' . (count($later) > 1 ? 'are later receipts' : 'is a later receipt') . ' on it.']
        );
    }

    /** The row that makes the collection record. */
    public function first(): PlannedRecord
    {
        return $this->records[0];
    }

    /**
     * The rows that become later receipts.
     *
     * @return list<PlannedRecord>
     */
    public function later(): array
    {
        return array_slice($this->records, 1);
    }

    public function name(): string
    {
        return $this->first()->plantName;
    }

    /** @return list<int> */
    public function rowNumbers(): array
    {
        return array_map(static fn (PlannedRecord $record): int => $record->row->rowNumber, $this->records);
    }

    /** True when the holding ends "Passed on": every row has a count of 0. */
    public function isPassedOn(): bool
    {
        foreach ($this->records as $record) {
            if (!$record->passedOn) {
                return false;
            }
        }

        return true;
    }

    /** One row's note, '' for none: its words, and the passed-on line for a 0 that does not end the holding. */
    public function noteBodyOf(PlannedRecord $record): string
    {
        if (!$record->passedOn || $this->isPassedOn()) {
            return $record->noteBody;
        }

        return ltrim($record->noteBody . "\n" . self::PASSED_ON_LINE);
    }

    /**
     * Each different text once, in order, joined with "; "; null for none.
     *
     * @param list<?string> $texts
     */
    private static function eachOnce(array $texts): ?string
    {
        $distinct = array_values(array_unique(array_filter($texts, static fn (?string $text): bool => $text !== null)));

        return $distinct === [] ? null : implode('; ', $distinct);
    }
}
