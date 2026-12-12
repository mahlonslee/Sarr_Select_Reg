<?php

declare(strict_types=1);

namespace SarrSelectReg\Crosses;

use SarrSelectReg\Audit\ChangeLog;
use SarrSelectReg\Audit\ModeratorReason;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\PartialDate;
use SarrSelectReg\Core\Text;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Users\User;

/**
 * The losses of a Growout (GrowoutService's class comment has every Growout rule):
 *
 * - Losses are dated entries that are only added, by those who may edit the
 *   Growout (GrowoutService::canEdit()). A Moderator or Admin recording one on
 *   someone else's Growout gives a reason (D61).
 * - A loss cannot be before the seed was sown, and the total lost cannot be
 *   more than the number germinated (or, before germination is counted, the
 *   number sown).
 * - Moderators and Admins can strike out a wrong loss entry, with a reason.
 *   It stays visible but no longer counts.
 * - Each loss and each strike-out goes in the change log, under the growout.
 */
final class GrowoutLossService
{
    public const LOSS_NOTE_MAX = 300;

    public function __construct(
        private readonly Database $db,
        private readonly GrowoutRepository $growouts,
        private readonly GrowoutService $growoutService,
        private readonly ChangeLog $changeLog
    ) {
    }

    /**
     * Record seedlings lost on a date. Entries are only added, never edited.
     * The growout is read again inside the transaction, so two losses saved
     * at the same moment cannot together pass the total allowed.
     *
     * @param array<string, mixed> $input loss_date[], lost, note
     * @throws ValidationException|HttpException
     */
    public function addLoss(User $actor, int $growoutId, array $input): Growout
    {
        $this->growoutService->requireCanEdit($actor, $this->existing($growoutId));

        $this->db->transaction(function () use ($actor, $growoutId, $input): void {
            $growout = $this->existing($growoutId);
            // A Moderator or Admin recording a loss on someone else's Growout says why (D61).
            $reasonErrors = [];
            $reason = ModeratorReason::read($actor, $growout->createdBy, $input['reason'] ?? '', $reasonErrors);
            $columns = ModeratorReason::check($reasonErrors, fn (): array => $this->validatedLoss($growout, $input));

            $this->growouts->addLoss($columns + ['growout_id' => $growout->id], $actor->id);
            $this->changeLog->record(
                $actor->id,
                'loss',
                GrowoutService::ENTITY,
                $growout->id,
                'lost',
                null,
                (string) $columns['lost'],
                'on ' . PartialDate::fromStored($columns['loss_date'], (bool) $columns['loss_date_approx'])->format()
            );
            ModeratorReason::log($this->changeLog, $actor, GrowoutService::ENTITY, $growout->id, $reason);
        });

        return $this->existing($growoutId);
    }

    /**
     * Strike out a wrong loss entry. Only Moderators and Admins may. The entry
     * stays visible with the reason, but no longer counts towards the total lost.
     *
     * @throws ValidationException|HttpException
     */
    public function strikeLoss(User $actor, int $growoutId, int $lossId, string $reason): Growout
    {
        // Check the role first, so a grower learns nothing about which ids exist.
        if (!$actor->canModerate()) {
            throw HttpException::forbidden('Only Moderators and Admins can strike out a loss entry.');
        }
        $growout = $this->existing($growoutId);

        $loss = $this->growouts->findLoss($lossId);
        if ($loss === null || $loss->growoutId !== $growout->id) {
            throw HttpException::notFound('That loss entry does not belong to this growout.');
        }
        if ($loss->isStruck()) {
            throw new ValidationException(['form' => 'That loss entry is already struck out.']);
        }

        $reason = Text::oneLine($reason);
        if ($reason === '' || mb_strlen($reason) > self::LOSS_NOTE_MAX) {
            throw new ValidationException(['reason' => 'Give a reason for striking out the entry (up to ' . self::LOSS_NOTE_MAX . ' characters).']);
        }

        $this->db->transaction(function () use ($actor, $growout, $loss, $reason): void {
            $this->growouts->strikeLoss($loss->id, $actor->id, $reason);
            $this->changeLog->record(
                $actor->id,
                'strike_loss',
                GrowoutService::ENTITY,
                $growout->id,
                'lost',
                (string) $loss->lost,
                '0', // the entry now counts for none
                'entry of ' . $loss->date->format() . ' struck out: ' . $reason
            );
        });

        return $this->existing($growout->id);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed> the growout_losses columns
     * @throws ValidationException
     */
    private function validatedLoss(Growout $growout, array $input): array
    {
        $errors = [];

        $date = GrowoutService::readDate($input['loss_date'] ?? null, 'loss_date', $errors);
        if ($date === null && !isset($errors['loss_date'])) {
            $errors['loss_date'] = 'Enter at least the year of the loss.';
        }
        if ($date !== null && $date->isSurelyBefore($growout->sownDate)) {
            $errors['loss_date'] = 'The loss cannot be before the seed was sown (' . $growout->sownDate->format() . ').';
        }

        $lost = trim((string) ($input['lost'] ?? ''));
        if (!preg_match('/\A\d{1,' . GrowoutService::COUNT_MAX_DIGITS . '}\z/', $lost) || (int) $lost < 1) {
            $errors['lost'] = 'Number lost must be a whole number above 0, such as 3.';
        } elseif ($growout->germinated !== null && $growout->totalLost + (int) $lost > $growout->germinated) {
            $errors['lost'] = self::tooManyLostMessage($growout->germinated - $growout->totalLost);
        } elseif ($growout->germinated === null && $growout->seedsSown !== null
            && $growout->totalLost + (int) $lost > $growout->seedsSown) {
            // Germination not counted yet: no more can be lost than were sown.
            $errors['lost'] = self::tooManyLostMessage($growout->seedsSown - $growout->totalLost, 'sown');
        }

        $note = Text::oneLine((string) ($input['note'] ?? ''));
        if (mb_strlen($note) > self::LOSS_NOTE_MAX) {
            $errors['note'] = 'The note can be at most ' . self::LOSS_NOTE_MAX . ' characters.';
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return [
            'loss_date'        => $date->toStored(),
            'loss_date_approx' => (int) $date->approximate,
            'lost'             => (int) $lost,
            'note'             => $note === '' ? null : $note,
        ];
    }

    /** @param string $counted 'germinated' or 'sown': the number the losses are checked against */
    private static function tooManyLostMessage(int $left, string $counted = 'germinated'): string
    {
        if ($left <= 0) {
            return $counted === 'sown'
                ? 'All the seeds sown are already recorded as lost.'
                : 'All the seedlings that germinated are already recorded as lost.';
        }

        return 'Only ' . $left . ($left === 1 ? ' seedling is' : ' seedlings are') . ' left, so no more than that can be recorded as lost.';
    }

    private function existing(int $id): Growout
    {
        return $this->growouts->find($id) ?? throw HttpException::notFound('That growout does not exist.');
    }
}
