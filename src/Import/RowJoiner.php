<?php

declare(strict_types=1);

namespace SarrSelectReg\Import;

use SarrSelectReg\Core\NameMarks;
use SarrSelectReg\Crosses\ParentName;

/**
 * Which planned rows are one plant: the owner's rule for repeated names
 * (IMPORT_PLAN.md section 3; D163 (7) and section 9, question 5):
 *
 *   "Multiples should be the same plant unless its seed from a cross, or a
 *    growout before any individual plant records are assigned."
 *   "if there is doubt then two records"
 *
 * So rows whose names are the same by the site's own comparison
 * (nameKey(): quotation marks, capitals, spaces and "x" for a cross do not
 * matter) are one plant, except:
 *   - a seed row, which is never joined to anything;
 *   - a row Received as Unsure ("?", "Seed?"): its Type is itself a doubt
 *     (DECISIONS D165);
 *   - the names in KEPT_APART, whose rows the owner's notes doubt are one
 *     plant: each row of such a name is a plant of its own.
 *
 * Nothing here reads or writes the database. Only the rows handed over are
 * joined: the tool hands over every row of the sheet, or every row of a
 * picked row's name, so a plant is never split between two runs.
 */
final class RowJoiner
{
    /**
     * Names whose rows the owner doubts are one plant, as typed in the sheet
     * (compared by nameKey()). The rows are in IMPORT_PLAN.md section 3.
     */
    public const KEPT_APART = [
        'Flava Atropurpurea (MK F27A x MK F195 KRR)',   // rows 118 and 289: "Same or different as the one from …?"
        'xMoorei (Hot Lips x Adrian Slack)',            // rows 357 and 436 (row 481 is seed)
    ];

    /**
     * The form two names are compared in: without quotation marks (D166,
     * Core\NameMarks::strip()), then ParentName::key(). The sheet's
     * `xMoorei "Wilkerson's Red"` and `xMoorei 'Wilkerson's Red"` are one
     * name. The tool picks a row's name-mates by it too, so a plant is never
     * split between two runs.
     */
    public static function nameKey(string $name): string
    {
        return ParentName::key(NameMarks::strip($name));
    }

    /**
     * The plants the rows make, in sheet order (by each plant's first row in
     * the sheet), and the rows refused because rows of one name disagree.
     *
     * @param list<PlannedRecord> $records
     * @return array{plants: list<PlannedPlant>, refused: list<RowRefused>}
     */
    public static function join(array $records): array
    {
        $byName = [];
        foreach ($records as $record) {
            $byName[self::nameKey($record->plantName)][] = $record;
        }
        $keptApart = array_map(self::nameKey(...), self::KEPT_APART);

        $plants = [];
        $refused = [];
        foreach ($byName as $key => $sameName) {
            $joinable = in_array($key, $keptApart, true)
                ? []
                : array_values(array_filter($sameName, static fn (PlannedRecord $r): bool => $r->kind === RowKind::Division));
            if (count($joinable) > 1) {
                try {
                    $plants[] = PlannedPlant::joined($joinable);
                } catch (RowRefused $refusal) {
                    $refused[] = $refusal;
                }
            }
            foreach ($sameName as $record) {
                if (count($joinable) < 2 || !in_array($record, $joinable, true)) {
                    $plants[] = PlannedPlant::single($record, self::whyAlone($record, count($sameName), in_array($key, $keptApart, true)));
                }
            }
        }

        usort($plants, static fn (PlannedPlant $a, PlannedPlant $b): int => min($a->rowNumbers()) <=> min($b->rowNumbers()));

        return ['plants' => $plants, 'refused' => $refused];
    }

    /** Why a row whose name is on other rows too is a plant of its own; null when its name is on no other row. */
    private static function whyAlone(PlannedRecord $record, int $rowsOfName, bool $keptApart): ?string
    {
        if ($rowsOfName < 2) {
            return null;
        }
        $because = match (true) {
            $keptApart                        => 'the owner doubts the rows of this name are one plant (IMPORT_PLAN.md section 3)',
            $record->kind === RowKind::Seed   => 'a seed row is never joined',
            $record->kind === RowKind::Unsure => 'its Type is unsure, and a doubt means two records',
            default                           => 'the other rows of this name are seed or unsure rows, which are never joined',
        };

        return "The name is on $rowsOfName rows of the sheet: this row is a plant of its own, because $because.";
    }
}
