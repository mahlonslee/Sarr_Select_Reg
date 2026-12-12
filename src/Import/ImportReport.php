<?php

declare(strict_types=1);

namespace SarrSelectReg\Import;

use SarrSelectReg\Core\NameMarks;

/**
 * The text of a run's report (IMPORT_PLAN.md section 5, the rehearsal's
 * point 4): a line per plant with the SARR number it got, the totals, how
 * many names lost their quotation marks (D166), the
 * counts of each mapped value, the rows joined and kept apart, the rows that
 * needed a judgement, the notes that name a price, and the rows refused.
 * The tool prints it and keeps it in a file. Only reads what it is given.
 */
final class ImportReport
{
    /** A price in a note: "$25", "25 dollars", "25 USD". */
    private const PRICE = '/\$\s?\d|\d\s?(dollars?|usd)\b/i';

    /**
     * @param list<ImportOutcome> $outcomes every plant and every refused row of the run
     * @return list<string>
     */
    public static function lines(array $outcomes): array
    {
        $lines = [];
        $plantsByStatus = [];
        $rowsByStatus = [];
        foreach ($outcomes as $outcome) {
            $lines[] = sprintf(
                '%-14s %-8s  %-8s  %s%s',
                (count($outcome->rowNumbers) > 1 ? 'rows ' : 'row ') . implode(', ', $outcome->rowNumbers),
                $outcome->status,
                $outcome->plant?->first()->kind->label() ?? '-',
                $outcome->plant?->name() ?? '',
                $outcome->detail === '' ? '' : '  [' . $outcome->detail . ']'
            );
            $plantsByStatus[$outcome->status] = ($plantsByStatus[$outcome->status] ?? 0) + ($outcome->plant === null ? 0 : 1);
            $rowsByStatus[$outcome->status] = ($rowsByStatus[$outcome->status] ?? 0) + count($outcome->rowNumbers);
        }

        $plants = array_values(array_filter(array_map(static fn (ImportOutcome $o): ?PlannedPlant => $o->plant, $outcomes)));
        $records = array_merge([], ...array_map(static fn (PlannedPlant $plant): array => $plant->records, $plants));
        $refusedRows = $rowsByStatus[ImportOutcome::REFUSED] ?? 0;

        $lines[] = '';
        $lines[] = 'Totals, rows: ' . self::countsText($rowsByStatus) . ' (' . array_sum($rowsByStatus) . ' rows)';
        $lines[] = 'Totals, plants: ' . self::countsText(array_filter($plantsByStatus)) . ' (' . count($plants) . ' plants)';
        $lines[] = 'Records each plant makes: ' . count($plants) . ' collection records, '
            . self::laterReceiptCount($plants) . ' later receipts, ' . self::noteCount($plants) . ' notes (all public).';
        $lines[] = 'Names whose quotation marks were taken out (D166; the ledger keeps the sheet\'s text): '
            . count(array_filter($records, static fn (PlannedRecord $r): bool => NameMarks::has($r->row->name))) . ' rows.';

        $lines[] = '';
        $lines[] = 'What the rows become, value by value:';
        foreach (PlanTally::of($records, $refusedRows) as $heading => $counts) {
            $lines[] = '  ' . $heading . ': ' . self::countsText($counts);
        }

        $lines[] = '';
        $lines[] = 'Rows of one name, joined or kept apart (IMPORT_PLAN.md section 3):';
        $lines = array_merge($lines, self::orNone(self::remarkLines($plants)));

        $lines[] = '';
        $lines[] = 'Rows that needed a judgement:';
        $judged = [];
        foreach ($records as $record) {
            foreach ($record->remarks as $remark) {
                $judged[] = sprintf('row %3d  %s  --  %s', $record->row->rowNumber, $record->plantName, $remark);
            }
        }
        $lines = array_merge($lines, self::orNone($judged));

        $lines[] = '';
        $lines[] = 'Notes that name a price (all public; the owner may switch any to private):';
        $priced = [];
        foreach ($records as $record) {
            if (preg_match(self::PRICE, $record->row->notes) === 1) {
                $priced[] = sprintf('row %3d  %s', $record->row->rowNumber, $record->plantName);
            }
        }
        $lines = array_merge($lines, self::orNone($priced));

        $lines[] = '';
        $lines[] = 'Rows refused (not imported; nothing guessed):';
        $refused = [];
        foreach ($outcomes as $outcome) {
            if ($outcome->isProblem()) {
                $refused[] = $outcome->status . '  ' . $outcome->detail;
            }
        }

        return array_merge($lines, self::orNone($refused));
    }

    /** @param list<PlannedPlant> $plants */
    private static function laterReceiptCount(array $plants): int
    {
        $count = 0;
        foreach ($plants as $plant) {
            $count += count($plant->later());
            foreach ($plant->records as $record) {
                $count += count($record->laterReceipts);
            }
        }

        return $count;
    }

    /** @param list<PlannedPlant> $plants */
    private static function noteCount(array $plants): int
    {
        $count = 0;
        foreach ($plants as $plant) {
            foreach ($plant->records as $record) {
                $count += $plant->noteBodyOf($record) === '' ? 0 : 1;
            }
        }

        return $count;
    }

    /**
     * @param list<PlannedPlant> $plants
     * @return list<string>
     */
    private static function remarkLines(array $plants): array
    {
        $lines = [];
        foreach ($plants as $plant) {
            foreach ($plant->remarks as $remark) {
                $lines[] = sprintf('row %3d  %s  --  %s', $plant->rowNumbers()[0], $plant->name(), $remark);
            }
        }

        return $lines;
    }

    /**
     * @param list<string> $lines
     * @return list<string>
     */
    private static function orNone(array $lines): array
    {
        return $lines === [] ? ['(none)'] : $lines;
    }

    /**
     * "IMPORTED 98, SKIPPED 2" from status => count.
     *
     * @param array<string, int> $counts
     */
    private static function countsText(array $counts): string
    {
        $parts = [];
        foreach ($counts as $what => $count) {
            $parts[] = $what . ' ' . $count;
        }

        return $parts === [] ? '(none)' : implode(', ', $parts);
    }
}
