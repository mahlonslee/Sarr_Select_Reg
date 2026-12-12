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
use SarrSelectReg\Users\UserRepository;

/**
 * Rules for the later receipts of a collection record (DECISIONS D159,
 * question f, answer (2); PLANT_PAGE_PLAN.md step 6):
 *
 * - A member keeps one collection record per plant (D38). More of the same
 *   plant arriving later is a receipt line in that record, not a second
 *   record. The record's own date and source stay the first line.
 * - A receipt has its own date (a partial date, maybe approximate), what it
 *   arrived as, how many, and who it came from: a member other than the
 *   holder or a typed name, never both (D41). Each box is optional, but a
 *   receipt with every box empty says nothing and is refused.
 * - Its date cannot be surely before the record's own date (that one came
 *   first), nor surely after the date the plant was no longer held.
 * - "Show who I received this from" is a box of its own on each receipt,
 *   unticked to start, and the holder's choice only, as on the record: a
 *   Moderator's or Admin's change leaves it as it is. Who reads a receipt's
 *   source is GrowerCopyReader::sourceShownTo(), the same rule as the record's.
 * - Whoever may change the record may add, change and take off its receipts
 *   (GrowerCopyReader::canManage()); a Moderator or Admin on someone else's
 *   record gives a reason (D61).
 * - Every change goes in the record's own history (change log entries about
 *   the grower copy, the field named "receipt <number>: <column>"). A receipt
 *   taken off is deleted; the log keeps what it said.
 */
final class LaterReceiptService
{
    /** The change log kind: a receipt's changes are in the history of its collection record. */
    private const ENTITY = 'grower_copy';

    public function __construct(
        private readonly Database $db,
        private readonly GrowerCopyRepository $copies,
        private readonly LaterReceiptRepository $receipts,
        private readonly GrowerCopyService $copyService,
        private readonly GrowerCopyDetails $details,
        private readonly ChangeLog $changeLog,
        private readonly ReceivedAs $receivedAs,
        private readonly UserRepository $users
    ) {
    }

    /**
     * Add a later receipt to the record.
     *
     * @param array<string, mixed> $input received_date[], received_as, number_received, from_user_id, from_name, show_source, reason
     * @throws ValidationException|HttpException
     */
    public function add(User $actor, int $copyId, array $input): LaterReceipt
    {
        $this->copyService->guardManageable($actor, $this->copy($copyId));

        $id = $this->db->transaction(function () use ($actor, $copyId, $input): int {
            $copy = $this->copy($copyId);
            $this->copyService->guardManageable($actor, $copy);
            [$columns, $reason] = $this->validated($actor, $copy, null, $input);

            $id = $this->receipts->create($copy->id, $columns);
            $this->changeLog->record($actor->id, 'add_receipt', self::ENTITY, $copy->id, self::field($id), null, null, $this->summary($columns));
            ModeratorReason::log($this->changeLog, $actor, self::ENTITY, $copy->id, $reason);

            return $id;
        });

        return $this->receipts->find($id);
    }

    /**
     * Change a later receipt.
     *
     * @param array<string, mixed> $input as for add()
     * @return bool true when anything changed
     * @throws ValidationException|HttpException
     */
    public function update(User $actor, int $copyId, int $receiptId, array $input): bool
    {
        $this->copyService->guardManageable($actor, $this->copy($copyId));

        return $this->db->transaction(function () use ($actor, $copyId, $receiptId, $input): bool {
            $copy = $this->copy($copyId);
            $this->copyService->guardManageable($actor, $copy);
            $receipt = $this->receiptOf($copy, $receiptId);
            [$columns, $reason] = $this->validated($actor, $copy, $receipt, $input);

            $before = self::columnsOf($receipt);
            $changes = array_filter(
                $columns,
                static fn (mixed $value, string $column): bool => $value !== $before[$column],
                ARRAY_FILTER_USE_BOTH
            );
            if ($changes === []) {
                return false;
            }

            $this->receipts->update($receipt->id, $changes);
            foreach ($changes as $column => $new) {
                $old = $before[$column];
                $this->changeLog->record(
                    $actor->id,
                    'edit_receipt',
                    self::ENTITY,
                    $copy->id,
                    self::field($receipt->id, $column),
                    $old === null ? null : (string) $old,
                    $new === null ? null : (string) $new
                );
            }
            ModeratorReason::log($this->changeLog, $actor, self::ENTITY, $copy->id, $reason);

            return true;
        });
    }

    /**
     * Take a later receipt off the record, for one entered by mistake. What it
     * said stays in the change log.
     *
     * @throws ValidationException|HttpException
     */
    public function remove(User $actor, int $copyId, int $receiptId, string $reason = ''): void
    {
        $this->copyService->guardManageable($actor, $this->copy($copyId));

        $this->db->transaction(function () use ($actor, $copyId, $receiptId, $reason): void {
            $copy = $this->copy($copyId);
            $this->copyService->guardManageable($actor, $copy);
            $receipt = $this->receiptOf($copy, $receiptId);
            $reason = $this->copyService->reasonFrom($actor, $copy, $reason);

            $this->receipts->delete($receipt->id);
            $this->changeLog->record($actor->id, 'remove_receipt', self::ENTITY, $copy->id, self::field($receipt->id), null, null, $this->summary(self::columnsOf($receipt)));
            ModeratorReason::log($this->changeLog, $actor, self::ENTITY, $copy->id, $reason);
        });
    }

    /**
     * The form values of an existing receipt (the opposite of validated()).
     *
     * @return array<string, mixed>
     */
    public static function toFormInput(LaterReceipt $receipt): array
    {
        return [
            'received_date'   => $receipt->receivedDate?->toFormArray() ?? [],
            'received_as'     => (string) $receipt->receivedAs,
            'number_received' => $receipt->numberReceived === null ? '' : (string) $receipt->numberReceived,
            'from_user_id'    => $receipt->fromUserId === null ? '' : (string) $receipt->fromUserId,
            'from_name'       => (string) $receipt->fromName,
            'show_source'     => $receipt->showSource,
        ];
    }

    /** The receipt, which must belong to this record. */
    public function receiptOf(GrowerCopy $copy, int $receiptId): LaterReceipt
    {
        $receipt = $this->receipts->find($receiptId);
        if ($receipt === null || $receipt->growerCopyId !== $copy->id) {
            throw HttpException::notFound('That receipt is not listed in this collection record.');
        }

        return $receipt;
    }

    /**
     * Check every box of the form at once, with a Moderator's reason.
     *
     * @param LaterReceipt|null    $receipt the receipt being changed, or null for a new one
     * @param array<string, mixed> $input
     * @return array{0: array<string, mixed>, 1: ?string} [table columns, the reason]
     * @throws ValidationException
     */
    private function validated(User $actor, GrowerCopy $copy, ?LaterReceipt $receipt, array $input): array
    {
        $errors = [];
        $reason = ModeratorReason::read($actor, $copy->userId, $input['reason'] ?? '', $errors);

        $columns = self::dateColumns($copy, $input, $errors)
            + CopyReceipt::whatArrived($input, $this->receivedAs, $receipt?->receivedAs, $errors)
            + $this->details->sourceColumns($copy, $input, $errors);
        // Showing the source is the holder's own choice: anyone else's save leaves it as it is (0 for a new receipt).
        $columns['show_source'] = $actor->id === $copy->userId
            ? (int) !empty($input['show_source'])
            : (int) ($receipt?->showSource ?? false);

        $said = array_filter(
            [$columns['received_date'], $columns['received_as'], $columns['number_received'], $columns['from_user_id'], $columns['from_name']],
            static fn (mixed $value): bool => $value !== null
        );
        if ($errors === [] && $said === []) {
            $errors['form'] = 'Fill in at least one box: the date, what it arrived as, how many, or who it came from.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return [$columns, $reason];
    }

    /**
     * @param array<string, mixed>  $input
     * @param array<string, string> $errors
     * @return array<string, mixed> received_date, received_date_approx
     */
    private static function dateColumns(GrowerCopy $copy, array $input, array &$errors): array
    {
        $date = null;
        try {
            $date = PartialDate::fromFormArray($input['received_date'] ?? null);
        } catch (\InvalidArgumentException $error) {
            $errors['received_date'] = $error->getMessage();
        }
        if ($date !== null && $copy->acquiredDate !== null && $date->isSurelyBefore($copy->acquiredDate)) {
            $errors['received_date'] = 'A later receipt cannot be dated before the record\'s own date (' . $copy->acquiredDate->format()
                . '). If this one came first, change the record\'s own date instead.';
        } elseif ($date !== null && $copy->endedDate !== null && $copy->endedDate->isSurelyBefore($date)) {
            $errors['received_date'] = 'The date cannot be after the plant was no longer held (' . $copy->endedDate->format() . ').';
        }

        return [
            'received_date'        => $date?->toStored(),
            'received_date_approx' => (int) ($date?->approximate ?? false),
        ];
    }

    /** @return array<string, mixed> the table columns of an existing receipt, as validated() builds them */
    private static function columnsOf(LaterReceipt $receipt): array
    {
        return [
            'received_date'        => $receipt->receivedDate?->toStored(),
            'received_date_approx' => (int) ($receipt->receivedDate?->approximate ?? false),
            'received_as'          => $receipt->receivedAs,
            'number_received'      => $receipt->numberReceived,
            'from_user_id'         => $receipt->fromUserId,
            'from_name'            => $receipt->fromName,
            'show_source'          => (int) $receipt->showSource,
        ];
    }

    /** The change log's field for a receipt, or for one of its columns: "receipt 4" or "receipt 4: received_as". */
    private static function field(int $receiptId, ?string $column = null): string
    {
        return 'receipt ' . $receiptId . ($column === null ? '' : ': ' . $column);
    }

    /**
     * What a receipt said, in one line of plain words for the change log's
     * note (D160, item 11; small fixes 1c), such as
     * "received c. Mar 2025; received as Division; number received 2; from Bog Nursery".
     * A list choice is shown by its label and a member by their name, as they
     * were when the line was written; the boxes left empty are left out.
     *
     * @param array<string, mixed> $columns as validated() and columnsOf() build them
     */
    private function summary(array $columns): string
    {
        $parts = [];
        if ($columns['received_date'] !== null) {
            $parts[] = 'received ' . PartialDate::fromStored((string) $columns['received_date'], $columns['received_date_approx'] === 1)->format();
        }
        if ($columns['received_as'] !== null) {
            $parts[] = 'received as ' . ($this->receivedAs->label((string) $columns['received_as']) ?? $columns['received_as']);
        }
        if ($columns['number_received'] !== null) {
            $parts[] = 'number received ' . $columns['number_received'];
        }
        if ($columns['from_user_id'] !== null) {
            $member = $this->users->findById((int) $columns['from_user_id']);
            $parts[] = 'from ' . ($member?->displayName ?? 'member ' . $columns['from_user_id']);
        }
        if ($columns['from_name'] !== null) {
            $parts[] = 'from ' . $columns['from_name'];
        }
        if ($columns['show_source'] === 1) {
            $parts[] = 'who it came from is shown';
        }

        return implode('; ', $parts);
    }

    private function copy(int $id): GrowerCopy
    {
        return $this->copies->find($id) ?? throw HttpException::notFound('That collection record does not exist.');
    }
}
