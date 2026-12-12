<?php

declare(strict_types=1);

namespace SarrSelectReg\Collections;

use SarrSelectReg\Core\PartialDate;
use SarrSelectReg\Core\Text;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Fields\FieldValueService;
use SarrSelectReg\Fields\RecordType;
use SarrSelectReg\Users\User;
use SarrSelectReg\Users\UserRepository;

/**
 * The values of a grower copy's forms, checked once for every place that
 * saves them: the acquired date, "received from" (D41), CopyReceipt's boxes,
 * the holder's choice to show their name (D40), the custom fields, and the
 * "no longer held" date and note of a copy or a clone (D39, D59).
 *
 * validated() and sourceColumns() read the database (members, custom fields,
 * the "Received as" list) but change nothing; GrowerCopyService and
 * LaterReceiptService save what they return. toFormInput() is the opposite
 * of validated(), for the edit form.
 */
final class GrowerCopyDetails
{
    public const FROM_NAME_MAX = 100;
    public const ENDED_NOTE_MAX = 200;

    public function __construct(
        private readonly UserRepository $users,
        private readonly FieldValueService $fieldValues,
        private readonly ReceivedAs $receivedAs
    ) {
    }

    /**
     * The form values for an existing copy (the opposite of validated()).
     *
     * @return array<string, mixed>
     */
    public static function toFormInput(GrowerCopy $copy): array
    {
        return [
            'acquired_date' => $copy->acquiredDate?->toFormArray() ?? [],
            'from_user_id'  => $copy->fromUserId === null ? '' : (string) $copy->fromUserId,
            'from_name'     => (string) $copy->fromName,
            'show_holder'   => $copy->showHolder,
        ] + CopyReceipt::toFormInput($copy);
    }

    /**
     * Read the "no longer held" boxes of a copy or of a clone: a required
     * date and an optional short note.
     *
     * @param array<string, mixed>  $input  ended_date[], ended_note
     * @param array<string, string> $errors filled with 'ended_date' / 'ended_note' messages
     * @return array{ended_date: string, ended_date_approx: int, ended_note: ?string} valid only when $errors stays empty
     */
    public static function endedColumns(array $input, array &$errors): array
    {
        $date = null;
        try {
            $date = PartialDate::fromFormArray($input['ended_date'] ?? null);
            if ($date === null) {
                $errors['ended_date'] = 'Give the date, at least the year.';
            }
        } catch (\InvalidArgumentException $error) {
            $errors['ended_date'] = $error->getMessage();
        }

        $note = self::tidy((string) ($input['ended_note'] ?? ''));
        if (mb_strlen($note) > self::ENDED_NOTE_MAX) {
            $errors['ended_note'] = 'The note can be at most ' . self::ENDED_NOTE_MAX . ' characters.';
        }

        return [
            'ended_date'        => (string) $date?->toStored(),
            'ended_date_approx' => (int) ($date?->approximate ?? false),
            'ended_note'        => $note === '' ? null : $note,
        ];
    }

    /** Trimmed, with runs of spaces made one. */
    public static function tidy(string $text): string
    {
        return Text::oneLine($text);
    }

    /**
     * Check the built-in and custom fields together, so the form shows every
     * problem at once. Called inside GrowerCopyService::update()'s transaction.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $customRaw
     * @param array<string, mixed> $currentCustom
     * @return array{0: array<string, mixed>, 1: array<string, mixed>} [table columns, custom values]
     * @throws ValidationException
     */
    public function validated(User $actor, GrowerCopy $copy, array $input, array $customRaw, array $currentCustom): array
    {
        $errors = [];
        $columns = self::acquiredColumns($copy, $input, $errors) + $this->sourceColumns($copy, $input, $errors)
            + CopyReceipt::columns($copy, $actor->id === $copy->userId, $input, $this->receivedAs, $errors);
        if ($actor->id === $copy->userId) {
            // Showing the name is the holder's own choice (D40): a Moderator's save leaves it as it is.
            $columns['show_holder'] = (int) !empty($input['show_holder']);
        }

        $custom = [];
        try {
            $custom = $this->fieldValues->readInput(RecordType::GrowerCopy, $customRaw, $currentCustom);
        } catch (ValidationException $error) {
            $errors += $error->errors();
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return [$columns, $custom];
    }

    /**
     * @param array<string, mixed>  $input
     * @param array<string, string> $errors
     * @return array<string, mixed> acquired_date, acquired_date_approx
     */
    private static function acquiredColumns(GrowerCopy $copy, array $input, array &$errors): array
    {
        $acquired = null;
        try {
            $acquired = PartialDate::fromFormArray($input['acquired_date'] ?? null);
        } catch (\InvalidArgumentException $error) {
            $errors['acquired_date'] = $error->getMessage();
        }
        if ($acquired !== null && $copy->endedDate !== null && $copy->endedDate->isSurelyBefore($acquired)) {
            $errors['acquired_date'] = 'The plant cannot have been acquired after it was no longer held (' . $copy->endedDate->format() . ').';
        }

        return [
            'acquired_date'        => $acquired?->toStored(),
            'acquired_date_approx' => (int) ($acquired?->approximate ?? false),
        ];
    }

    /**
     * Who the plant came from: a member other than the holder, or a typed
     * name, or neither (D41). Also read for a later receipt (LaterReceiptService).
     * $copy is the record it was or will be received into.
     *
     * @param array<string, mixed>  $input
     * @param array<string, string> $errors
     * @return array<string, mixed> from_user_id, from_name
     */
    public function sourceColumns(GrowerCopy $copy, array $input, array &$errors): array
    {
        $memberId = null;
        $typedId = trim((string) ($input['from_user_id'] ?? ''));
        if ($typedId !== '') {
            $member = ctype_digit($typedId) ? $this->users->findById((int) $typedId) : null;
            if ($member === null) {
                $errors['from_user_id'] = 'Choose a member from the list.';
            } elseif ($member->id === $copy->userId) {
                $errors['from_user_id'] = 'A plant cannot be received from the member who holds it. Leave this empty for a plant they raised.';
            } else {
                $memberId = $member->id;
            }
        }

        $name = self::tidy((string) ($input['from_name'] ?? ''));
        if ($name !== '' && $typedId !== '') {
            $errors['from_name'] = 'Choose a member or type a name, not both.';
        } elseif (mb_strlen($name) > self::FROM_NAME_MAX) {
            $errors['from_name'] = 'The name can be at most ' . self::FROM_NAME_MAX . ' characters.';
        }

        return ['from_user_id' => $memberId, 'from_name' => $name === '' ? null : $name];
    }

    /** @return array<string, mixed> the table columns of an existing copy, as validated() builds them */
    public static function columnsOf(GrowerCopy $copy): array
    {
        return [
            'acquired_date'        => $copy->acquiredDate?->toStored(),
            'acquired_date_approx' => (int) ($copy->acquiredDate?->approximate ?? false),
            'from_user_id'         => $copy->fromUserId,
            'from_name'            => $copy->fromName,
            'show_holder'          => (int) $copy->showHolder,
        ] + CopyReceipt::columnsOf($copy);
    }
}
