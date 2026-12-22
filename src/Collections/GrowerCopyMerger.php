<?php

declare(strict_types=1);

namespace SarrSelectReg\Collections;

use SarrSelectReg\Audit\ChangeLog;
use SarrSelectReg\Fields\FieldValueService;
use SarrSelectReg\Fields\RecordType;
use SarrSelectReg\Photos\PhotoRepository;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Reports\ReportRepository;
use SarrSelectReg\Users\User;

/**
 * What a merge of two plant records does with the collection records
 * (DECISIONS D211). Called by Plants\PlantRemovalService::merge(), inside its
 * transaction, after it has checked who may merge and the reason.
 *
 * - A member who holds only the plant merged away keeps their collection
 *   record as it is: it becomes a record of the kept plant.
 * - A member who holds both has one record per plant (D38), so the two become
 *   one, the one of the kept plant:
 *   - clones, later receipts, notes, grow reports and photos move to it;
 *   - the other record's own receipt becomes a later receipt, unless it says
 *     nothing or the same as the kept record's; the earliest dated receipt is
 *     the record's own;
 *   - custom fields left empty are filled from the other record;
 *   - it is growing when either was, else it ended when the later one did;
 *   - the holder's name is shown only when both records showed it (D40).
 *   The emptied record stays with the merged plant, with its own details, so
 *   what differed can still be read in its history.
 * - Each record's history says what happened, with the merge's reason.
 */
final class GrowerCopyMerger
{
    private const ENTITY = 'grower_copy';

    public function __construct(
        private readonly GrowerCopyRepository $copies,
        private readonly LaterReceiptRepository $receipts,
        private readonly ReportRepository $reports,
        private readonly PhotoRepository $photos,
        private readonly FieldValueService $fieldValues,
        private readonly ChangeLog $changeLog
    ) {
    }

    /** Bring every collection record of $from to $to. */
    public function moveAll(User $actor, Plant $from, Plant $to, string $reason): void
    {
        foreach ($this->copies->allForPlant($from->id) as $copy) {
            $kept = $this->copies->findFor($to->id, $copy->userId);
            if ($kept !== null) {
                $this->combine($actor, $copy, $kept, $reason);
                continue;
            }
            $this->copies->update($copy->id, ['plant_id' => $to->id]);
            $this->changeLog->record($actor->id, 'merge', self::ENTITY, $copy->id, 'plant_id', $from->code(), $to->code(), $reason);
        }
    }

    /** Put everything of one member's record into their record of the kept plant. */
    private function combine(User $actor, GrowerCopy $copy, GrowerCopy $kept, string $reason): void
    {
        $this->copies->moveClones($copy->id, $kept->id);
        $this->reports->moveToCopy($copy->id, $kept->id);
        $this->photos->moveToCopy($copy->id, $kept->id);
        $this->receipts->moveToCopy($copy->id, $kept->id);

        $changes = $this->joinReceipts($copy, $kept)
            + self::endOfBoth($copy, $kept)
            + ['show_holder' => (int) ($copy->showHolder && $kept->showHolder)];
        $this->copies->update($kept->id, $changes);
        $this->fieldValues->fillEmpty(RecordType::GrowerCopy, $kept->id, $copy->id, $actor->id);

        $this->changeLog->record($actor->id, 'merge', self::ENTITY, $copy->id, 'merged_into', null, self::nameOf($kept), $reason);
        $this->changeLog->record($actor->id, 'merge', self::ENTITY, $kept->id, 'merged_from', null, self::nameOf($copy), $reason);
        $this->logChanges($actor, $kept, $changes);
    }

    /**
     * Keep the other record's own receipt as a later receipt, then let the
     * earliest receipt be the record's own: a later one is never dated before
     * it (LaterReceiptService).
     *
     * @return array<string, mixed> the receipt columns of the kept record that change
     */
    private function joinReceipts(GrowerCopy $copy, GrowerCopy $kept): array
    {
        $own = LaterReceipt::columnsOfFirst($kept);
        $other = LaterReceipt::columnsOfFirst($copy);
        if (LaterReceipt::saysSomething($other) && $other !== $own) {
            $this->receipts->create($kept->id, $other);
        }

        $date = $kept->acquiredDate;
        if ($date === null) {
            return [];
        }
        $earliest = null;
        foreach ($this->receipts->forCopy($kept->id) as $receipt) {
            $received = $receipt->receivedDate;
            if ($received !== null && $received->isSurelyBefore($date)) {
                [$earliest, $date] = [$receipt, $received];
            }
        }
        if ($earliest === null) {
            return [];
        }

        // The two change places.
        $first = $earliest->columns();
        $this->receipts->update($earliest->id, $own);
        $first['acquired_date'] = $first['received_date'];
        $first['acquired_date_approx'] = $first['received_date_approx'];
        unset($first['received_date'], $first['received_date_approx']);

        return $first;
    }

    /** @return array<string, mixed> the "no longer held" columns of the kept record that change */
    private static function endOfBoth(GrowerCopy $copy, GrowerCopy $kept): array
    {
        // No date: that record is still held.
        [$keptEnd, $copyEnd] = [$kept->endedDate, $copy->endedDate];
        $endsLater = $keptEnd !== null && ($copyEnd === null || $keptEnd->isSurelyBefore($copyEnd));

        return !$endsLater ? [] : [
            'ended_date'        => $copyEnd?->toStored(),
            'ended_date_approx' => (int) ($copyEnd?->approximate ?? false),
            'ended_note'        => $copy->endedNote,
        ];
    }

    /** @param array<string, mixed> $changes column => new value */
    private function logChanges(User $actor, GrowerCopy $before, array $changes): void
    {
        $old = GrowerCopyDetails::columnsOf($before) + [
            'ended_date'        => $before->endedDate?->toStored(),
            'ended_date_approx' => (int) ($before->endedDate?->approximate ?? false),
            'ended_note'        => $before->endedNote,
        ];
        foreach ($changes as $column => $new) {
            if ($old[$column] !== $new) {
                $this->changeLog->record(
                    $actor->id,
                    'edit',
                    self::ENTITY,
                    $before->id,
                    $column,
                    $old[$column] === null ? null : (string) $old[$column],
                    $new === null ? null : (string) $new,
                    'records merged'
                );
            }
        }
    }

    /** A record as the change log names it: "collection record 12 (SARR-000003)". */
    private static function nameOf(GrowerCopy $copy): string
    {
        return "collection record {$copy->id} ({$copy->plantCode()})";
    }
}
