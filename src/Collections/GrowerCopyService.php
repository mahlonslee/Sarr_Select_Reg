<?php

declare(strict_types=1);

namespace SarrSelectReg\Collections;

use SarrSelectReg\Audit\ChangeLog;
use SarrSelectReg\Audit\ModeratorReason;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\PartialDate;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Fields\FieldValueService;
use SarrSelectReg\Fields\RecordType;
use SarrSelectReg\Plants\PlantRepository;
use SarrSelectReg\Users\User;

/**
 * Rules for grower copies (DECISIONS D36-D41, D52):
 *
 * - Any signed-in member adds a copy of a plant, for themselves only, of any
 *   plant that has not been removed (D36). Nobody approves it (D52).
 * - A member has one copy of each plant (D38). Once it exists, growing or
 *   ended, a second one is refused; an ended one is re-opened instead.
 * - The holder, Moderators and Admins can change, end or re-open a copy
 *   (D36). Only the holder chooses whether their name is shown (D40).
 * - A Moderator or Admin who changes, ends or re-opens someone else's copy
 *   must give a reason, kept in the change log (D61).
 * - A copy is growing, or no longer held: ended with a date and an optional
 *   short note (D39). Ending and re-opening are both logged.
 * - A copy also ends when the last clone still growing in it is ended (D59;
 *   GrowerCopyCloneService calls endWithLastClone()).
 * - "Received from" is optional: a member other than the holder, or a typed
 *   name, never both (D41). The acquired date is optional and cannot be
 *   after the date the copy ended; nor can a later receipt (endProblem()).
 * - "Held in N collections" counts the growing copies of a plant (D39, D40).
 * - A merge moves a plant's copies to the plant that is kept (D211; GrowerCopyMerger).
 * - While a plant record is removed (D27), its copies stay as
 *   they are, are hidden with it, and cannot be changed.
 * - What it was received as, how many, and whether visitors may read the
 *   source (D159): the columns are read by CopyReceipt; who reads a source
 *   is GrowerCopyReader::sourceShownTo(), the one place for that rule.
 * - Every change, including custom field values, goes in the change log.
 *
 * This class holds the actions: add, change, end, re-open. Who may change a
 * copy (canManage()), who holds a plant and who reads a source are in
 * GrowerCopyReader; the checks of the edit form's values in GrowerCopyDetails.
 * The clones listed inside a copy have their own rules: GrowerCopyCloneService.
 */
final class GrowerCopyService
{
    private const ENTITY = 'grower_copy';

    public function __construct(
        private readonly Database $db,
        private readonly GrowerCopyRepository $copies,
        private readonly PlantRepository $plants,
        private readonly FieldValueService $fieldValues,
        private readonly ChangeLog $changeLog,
        private readonly GrowerCopyReader $reader,
        private readonly GrowerCopyDetails $details,
        private readonly LaterReceiptRepository $receipts
    ) {
    }

    /**
     * Record that $actor holds the plant. Also called by Plants\PlantService
     * inside its own transaction, when a plant is picked out of a Growout or
     * entered with "I grow this plant" ticked (D37).
     *
     * The copy starts with nothing but the plant and the holder; the details
     * and custom fields are filled in on its edit page.
     *
     * @throws ValidationException when this member already has a copy of the plant
     * @throws HttpException       404 for an unknown plant, 403 for a removed one
     */
    public function add(User $actor, int $plantId): GrowerCopy
    {
        $id = $this->db->transaction(function () use ($actor, $plantId): int {
            $plant = $this->plants->find($plantId) ?? throw HttpException::notFound('That plant does not exist.');
            if ($plant->isRemoved()) {
                throw HttpException::forbidden("{$plant->code()} has been removed, so it cannot be added to a collection.")
                    ->withBackLink($plant->path(), $plant->code());
            }
            $existing = $this->copies->findFor($plant->id, $actor->id);
            if ($existing !== null) {
                throw new ValidationException(['form' => $existing->isGrowing()
                    ? "{$plant->code()} is already in your collection."
                    : "Your collection already has {$plant->code()}, recorded as no longer held. Re-open that record instead of adding a new one."]);
            }

            $id = $this->copies->create(['plant_id' => $plant->id, 'user_id' => $actor->id, 'show_holder' => 1]);
            $this->changeLog->record($actor->id, 'create', self::ENTITY, $id, null, null, null, $plant->code());

            return $id;
        });

        return $this->existing($id);
    }

    /**
     * Change a copy's details and custom fields.
     *
     * @param array<string, mixed> $input     acquired_date[], from_user_id, from_name, show_holder, and CopyReceipt's boxes (GrowerCopyDetails::validated())
     * @param array<string, mixed> $customRaw the submitted custom[...] values
     * @return bool true when anything changed
     * @throws ValidationException|HttpException
     */
    public function update(User $actor, int $copyId, array $input, array $customRaw): bool
    {
        $this->guardManageable($actor, $this->existing($copyId));

        return $this->db->transaction(function () use ($actor, $copyId, $input, $customRaw): bool {
            $copy = $this->existing($copyId);
            // Again, on the row as it is now: its plant may have been removed a moment ago.
            $this->guardManageable($actor, $copy);
            $currentCustom = $this->fieldValues->load(RecordType::GrowerCopy, $copy->id);
            $reasonErrors = [];
            $reason = ModeratorReason::read($actor, $copy->userId, $input['reason'] ?? '', $reasonErrors);
            [$columns, $custom] = ModeratorReason::check(
                $reasonErrors,
                fn (): array => $this->details->validated($actor, $copy, $input, $customRaw, $currentCustom)
            );

            $before = GrowerCopyDetails::columnsOf($copy);
            $changes = array_filter(
                $columns,
                static fn (mixed $value, string $column): bool => $value !== $before[$column],
                ARRAY_FILTER_USE_BOTH
            );
            if ($changes !== []) {
                $this->copies->update($copy->id, $changes);
                foreach ($changes as $column => $new) {
                    $this->log($actor, 'edit', $copy->id, $column, $before[$column], $new);
                }
            }
            $customChanged = $this->fieldValues->save(RecordType::GrowerCopy, $copy->id, $custom, $actor->id);

            $changed = $changes !== [] || $customChanged;
            if ($changed) {
                ModeratorReason::log($this->changeLog, $actor, self::ENTITY, $copy->id, $reason);
            }

            return $changed;
        });
    }

    /**
     * Record that the member no longer holds the plant (D39). The copy stays
     * on record; it is no longer counted.
     *
     * @param array<string, mixed> $input ended_date[] (required), ended_note, reason (from anyone but the holder)
     * @throws ValidationException|HttpException
     */
    public function end(User $actor, int $copyId, array $input): void
    {
        $this->guardManageable($actor, $this->existing($copyId));

        $this->db->transaction(function () use ($actor, $copyId, $input): void {
            $copy = $this->existing($copyId);
            $this->guardManageable($actor, $copy);
            if (!$copy->isGrowing()) {
                throw new ValidationException(['form' => 'This plant is already recorded as no longer held.']);
            }

            $errors = [];
            $reason = ModeratorReason::read($actor, $copy->userId, $input['reason'] ?? '', $errors);
            $columns = GrowerCopyDetails::endedColumns($input, $errors);
            if (!isset($errors['ended_date'])) {
                $errors += array_filter(['ended_date' => $this->endProblem($copy, $columns['ended_date'])]);
            }
            if ($errors !== []) {
                throw new ValidationException($errors);
            }

            $this->copies->update($copy->id, $columns);
            $this->changeLog->record($actor->id, 'end', self::ENTITY, $copy->id, 'ended_date', null, $columns['ended_date'], $columns['ended_note']);
            ModeratorReason::log($this->changeLog, $actor, self::ENTITY, $copy->id, $reason);
        });
    }

    /**
     * Why the copy cannot have ended on this date: it was acquired later, or
     * more of the plant arrived later (LaterReceiptService refuses the same
     * from its side). Null when it can. A date that may be either is allowed.
     *
     * @param string $endedDate as GrowerCopyDetails::endedColumns() stores it
     */
    public function endProblem(GrowerCopy $copy, string $endedDate): ?string
    {
        $ended = PartialDate::fromStored($endedDate, false);
        if ($copy->acquiredDate !== null && $ended->isSurelyBefore($copy->acquiredDate)) {
            return 'The date cannot be before the plant was acquired (' . $copy->acquiredDate->format() . ').';
        }
        foreach ($this->receipts->forCopy($copy->id) as $receipt) {
            if ($receipt->receivedDate !== null && $ended->isSurelyBefore($receipt->receivedDate)) {
                return 'The date cannot be before a later receipt of the plant (' . $receipt->receivedDate->format() . ').';
            }
        }

        return null;
    }

    /**
     * End a copy because the last clone still growing in it was ended, with
     * that clone's date and note (D59). Runs inside the caller's transaction,
     * which has already checked who is doing it, the date and any reason.
     *
     * @param array<string, mixed> $endedColumns as GrowerCopyDetails::endedColumns() builds them
     */
    public function endWithLastClone(User $actor, GrowerCopy $copy, array $endedColumns): void
    {
        $this->copies->update($copy->id, $endedColumns);
        $this->changeLog->record($actor->id, 'end', self::ENTITY, $copy->id, 'ended_date', null, $endedColumns['ended_date'], 'The last clone was ended.');
    }

    /**
     * Set an ended copy back to growing: it was ended by mistake, or the
     * member has the plant again. The old date and note stay in the change log.
     *
     * @throws ValidationException|HttpException
     */
    public function reopen(User $actor, int $copyId, string $reason = ''): void
    {
        $this->guardManageable($actor, $this->existing($copyId));

        $this->db->transaction(function () use ($actor, $copyId, $reason): void {
            $copy = $this->existing($copyId);
            $this->guardManageable($actor, $copy);
            if ($copy->isGrowing()) {
                throw new ValidationException(['form' => 'This plant is already recorded as growing.']);
            }
            $reason = $this->reasonFrom($actor, $copy, $reason);

            $this->copies->update($copy->id, ['ended_date' => null, 'ended_date_approx' => 0, 'ended_note' => null]);
            $this->changeLog->record($actor->id, 'reopen', self::ENTITY, $copy->id, 'ended_date', $copy->endedDate?->toStored(), null, $copy->endedNote);
            ModeratorReason::log($this->changeLog, $actor, self::ENTITY, $copy->id, $reason);
        });
    }

    /**
     * The reason anyone but the holder must give for a change made with one
     * button (D61), or null for the holder.
     *
     * @throws ValidationException when it is missing or too long
     */
    public function reasonFrom(User $actor, GrowerCopy $copy, string $typed): ?string
    {
        $errors = [];
        $reason = ModeratorReason::read($actor, $copy->userId, $typed, $errors);
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return $reason;
    }

    /**
     * Stop, with the reason, when this person may not change the copy. Called
     * before a transaction and again inside it, on the freshly read copy.
     *
     * @throws HttpException 403
     */
    public function guardManageable(?User $user, GrowerCopy $copy): void
    {
        if ($copy->plantRemoved) {
            throw HttpException::forbidden("{$copy->plantCode()} has been removed, so the records of who grows it cannot be changed.")
                ->withBackLink($copy->path(), 'the collection record');
        }
        if (!$this->reader->canManage($user, $copy)) {
            throw HttpException::forbidden('Only the member who holds this plant, Moderators and Admins can change this record.')
                ->withBackLink($copy->path(), 'the collection record');
        }
    }

    private function log(User $actor, string $action, int $copyId, string $field, mixed $old, mixed $new): void
    {
        $this->changeLog->record(
            $actor->id,
            $action,
            self::ENTITY,
            $copyId,
            $field,
            $old === null ? null : (string) $old,
            $new === null ? null : (string) $new
        );
    }

    private function existing(int $id): GrowerCopy
    {
        return $this->copies->find($id) ?? throw HttpException::notFound('That collection record does not exist.');
    }
}
