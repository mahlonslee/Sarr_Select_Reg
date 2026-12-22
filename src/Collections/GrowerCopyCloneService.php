<?php

declare(strict_types=1);

namespace SarrSelectReg\Collections;

use SarrSelectReg\Audit\ChangeLog;
use SarrSelectReg\Audit\ModeratorReason;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\PartialDate;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Users\User;

/**
 * Rules for the clones (divisions) a member lists inside a grower copy
 * (DECISIONS D38):
 *
 * - Listing clones is optional. Each is one line with the grower's own label.
 * - Whoever may change the copy may add, relabel, end and re-open its clones
 *   (GrowerCopyReader::canManage()).
 * - A clone is ended on its own, with a date and an optional short note.
 *   While another clone is still growing the copy goes on (D54). Ending the
 *   last one still growing ends the copy too, with the same date and note (D59).
 * - A Moderator or Admin changing the clones of someone else's copy must
 *   give a reason, kept in the change log (D61).
 * - While the copy itself is ended, its clone lines are kept as they are and
 *   cannot be changed: the copy is re-opened first.
 * - Every change goes in the change log.
 */
final class GrowerCopyCloneService
{
    private const ENTITY = 'grower_copy_clone';

    public const LABEL_MAX = 100;

    public function __construct(
        private readonly Database $db,
        private readonly GrowerCopyRepository $copies,
        private readonly GrowerCopyService $copyService,
        private readonly ChangeLog $changeLog
    ) {
    }

    /**
     * List a clone in the copy.
     *
     * @throws ValidationException|HttpException
     */
    public function add(User $actor, int $copyId, string $label, string $reason = ''): GrowerCopyClone
    {
        $this->copyService->guardManageable($actor, $this->copy($copyId));

        $id = $this->db->transaction(function () use ($actor, $copyId, $label, $reason): int {
            $copy = $this->openCopy($actor, $copyId);
            $label = self::validLabel($label);
            $reason = $this->copyService->reasonFrom($actor, $copy, $reason);

            $id = $this->copies->createClone($copy->id, $label);
            $this->changeLog->record($actor->id, 'create', self::ENTITY, $id, null, null, null, $label);
            ModeratorReason::log($this->changeLog, $actor, self::ENTITY, $id, $reason);

            return $id;
        });

        return $this->copies->findClone($id);
    }

    /**
     * Change a clone's label.
     *
     * @return bool true when the label changed
     * @throws ValidationException|HttpException
     */
    public function relabel(User $actor, int $copyId, int $cloneId, string $label, string $reason = ''): bool
    {
        $this->copyService->guardManageable($actor, $this->copy($copyId));

        return $this->db->transaction(function () use ($actor, $copyId, $cloneId, $label, $reason): bool {
            $copy = $this->openCopy($actor, $copyId);
            $clone = $this->cloneOf($copy, $cloneId);
            $label = self::validLabel($label);
            $reason = $this->copyService->reasonFrom($actor, $copy, $reason);
            if ($label === $clone->label) {
                return false;
            }

            $this->copies->updateClone($clone->id, ['label' => $label]);
            $this->changeLog->record($actor->id, 'edit', self::ENTITY, $clone->id, 'label', $clone->label, $label);
            ModeratorReason::log($this->changeLog, $actor, self::ENTITY, $clone->id, $reason);

            return true;
        });
    }

    /**
     * Record that the member no longer has this clone. The copy goes on
     * while another clone is still growing (D54); when this was the last one,
     * the copy ends with it (D59).
     *
     * @param array<string, mixed> $input ended_date[] (required), ended_note, reason (from anyone but the holder)
     * @return bool true when the copy itself was ended too
     * @throws ValidationException|HttpException
     */
    public function end(User $actor, int $copyId, int $cloneId, array $input): bool
    {
        $this->copyService->guardManageable($actor, $this->copy($copyId));

        return $this->db->transaction(function () use ($actor, $copyId, $cloneId, $input): bool {
            $copy = $this->openCopy($actor, $copyId);
            $clone = $this->cloneOf($copy, $cloneId);
            if (!$clone->isGrowing()) {
                throw new ValidationException(['form' => "“{$clone->label}” is already recorded as no longer held."]);
            }

            $errors = [];
            $reason = ModeratorReason::read($actor, $copy->userId, $input['reason'] ?? '', $errors);
            $columns = GrowerCopyDetails::endedColumns($input, $errors);
            // The same check as for the copy itself (GrowerCopyService::end()).
            if (!isset($errors['ended_date']) && $copy->acquiredDate !== null
                && PartialDate::fromStored($columns['ended_date'], false)->isSurelyBefore($copy->acquiredDate)) {
                $errors['ended_date'] = 'The date cannot be before the plant was acquired (' . $copy->acquiredDate->format() . ').';
            }
            if ($errors !== []) {
                throw new ValidationException($errors);
            }

            $this->copies->updateClone($clone->id, $columns);
            $this->changeLog->record($actor->id, 'end', self::ENTITY, $clone->id, 'ended_date', null, $columns['ended_date'], $columns['ended_note']);
            ModeratorReason::log($this->changeLog, $actor, self::ENTITY, $clone->id, $reason);

            // Read again after the save: was that the last clone still growing?
            foreach ($this->copies->clones($copy->id) as $other) {
                if ($other->isGrowing()) {
                    return false;
                }
            }
            // The whole record ends with it, so its later receipts count too. Refusing here undoes the save above.
            $problem = $this->copyService->endProblem($copy, $columns['ended_date']);
            if ($problem !== null) {
                throw new ValidationException(['ended_date' => 'This is the last clone still growing, so the whole record ends with it. ' . $problem]);
            }
            $this->copyService->endWithLastClone($actor, $copy, $columns);

            return true;
        });
    }

    /**
     * Set an ended clone back to growing. The old date and note stay in the change log.
     *
     * @throws ValidationException|HttpException
     */
    public function reopen(User $actor, int $copyId, int $cloneId, string $reason = ''): void
    {
        $this->copyService->guardManageable($actor, $this->copy($copyId));

        $this->db->transaction(function () use ($actor, $copyId, $cloneId, $reason): void {
            $copy = $this->openCopy($actor, $copyId);
            $clone = $this->cloneOf($copy, $cloneId);
            if ($clone->isGrowing()) {
                throw new ValidationException(['form' => "“{$clone->label}” is already recorded as growing."]);
            }
            $reason = $this->copyService->reasonFrom($actor, $copy, $reason);

            $this->copies->updateClone($clone->id, ['ended_date' => null, 'ended_date_approx' => 0, 'ended_note' => null]);
            $this->changeLog->record($actor->id, 'reopen', self::ENTITY, $clone->id, 'ended_date', $clone->endedDate?->toStored(), null, $clone->endedNote);
            ModeratorReason::log($this->changeLog, $actor, self::ENTITY, $clone->id, $reason);
        });
    }

    /**
     * The copy, read again inside the transaction, which $actor may change
     * and which is still growing.
     *
     * @throws ValidationException|HttpException
     */
    private function openCopy(User $actor, int $copyId): GrowerCopy
    {
        $copy = $this->copy($copyId);
        $this->copyService->guardManageable($actor, $copy);
        if (!$copy->isGrowing()) {
            throw new ValidationException(['form' => 'This plant is recorded as no longer held. Re-open the record before changing its clones.']);
        }

        return $copy;
    }

    /** The clone, which must belong to this copy. */
    private function cloneOf(GrowerCopy $copy, int $cloneId): GrowerCopyClone
    {
        $clone = $this->copies->findClone($cloneId);
        if ($clone === null || $clone->growerCopyId !== $copy->id) {
            throw HttpException::notFound('That clone is not listed in this collection record.');
        }

        return $clone;
    }

    /** @throws ValidationException */
    private static function validLabel(string $label): string
    {
        $label = GrowerCopyDetails::tidy($label);
        if ($label === '') {
            throw new ValidationException(['label' => 'Type a label for the clone, such as "bog bed" or "pot 2".']);
        }
        if (mb_strlen($label) > self::LABEL_MAX) {
            throw new ValidationException(['label' => 'The label can be at most ' . self::LABEL_MAX . ' characters.']);
        }

        return $label;
    }

    private function copy(int $id): GrowerCopy
    {
        return $this->copies->find($id) ?? throw HttpException::notFound('That collection record does not exist.');
    }
}
