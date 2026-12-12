<?php

declare(strict_types=1);

namespace SarrSelectReg\Import;

/**
 * Counts of what planned rows will become, value by value, so a run can be
 * checked against the counts in IMPORT_PLAN.md (and a rehearsal against the
 * real run). Only reads the planned records.
 */
final class PlanTally
{
    /**
     * Each heading => value => how many. Species and traits count cells;
     * everything else counts rows.
     *
     * @param list<PlannedRecord> $planned
     * @param int                 $refused rows the mapping refused
     * @return array<string, array<string, int>>
     */
    public static function of(array $planned, int $refused = 0): array
    {
        $tally = ['Rows' => ['planned' => count($planned), 'refused' => $refused]];
        foreach ($planned as $record) {
            self::add($tally, 'Received as', $record->kind->label());
            self::add($tally, 'Hybrid class', $record->hybridClass?->label() ?? '(none)');
            self::add($tally, 'Number received', match (true) {
                $record->passedOn               => '(none, passed on)',
                $record->numberReceived === null => '(none)',
                default                         => $record->numberReceived === 1 ? '1' : '2 or more',
            });
            self::add($tally, 'Locale or Genetics', match (true) {
                $record->wildLocale !== null && $record->lineageNote !== null => 'Wild locale and Lineage note',
                $record->wildLocale !== null                                  => 'Wild locale only',
                $record->lineageNote !== null                                 => 'Lineage note only',
                default                                                       => 'neither',
            });
            self::add($tally, 'Date received', $record->received === null ? '(none)' : 'a date');
            self::add($tally, 'Later receipts', (string) count($record->laterReceipts));
            foreach (array_keys($record->shares) as $key) {
                self::add($tally, 'Species shares', $key);
            }
            foreach (SheetMakeup::unknownShares($record->row) as $heading) {
                self::add($tally, 'Species shares', '"?" left out (' . $heading . ')');
            }
            foreach ($record->traits as $state) {
                self::add($tally, 'Trait states', $state->label());
            }
        }
        foreach ($tally as &$counts) {
            ksort($counts);
        }

        return $tally;
    }

    /** @param array<string, array<string, int>> $tally */
    private static function add(array &$tally, string $heading, string $value): void
    {
        $tally[$heading][$value] = ($tally[$heading][$value] ?? 0) + 1;
    }
}
