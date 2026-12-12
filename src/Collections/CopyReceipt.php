<?php

declare(strict_types=1);

namespace SarrSelectReg\Collections;

/**
 * How a plant arrived in a collection (DECISIONS D159, answers e and f): what
 * it was received as, how many were received, and whether visitors may read
 * who it came from. Three optional columns of the collection record.
 *
 * GrowerCopyService::update() saves them with the record's other columns, so
 * each change is in the record's history like any other. The rule for who
 * reads the source is GrowerCopyReader::sourceShownTo(). The choices of
 * "Received as" are an Admin list (ReceivedAs, D160 item 21).
 */
final class CopyReceipt
{
    /** The largest number that can be typed as received at once. */
    public const NUMBER_MAX = 9999;

    /**
     * Read the receipt boxes of the collection record's form.
     *
     * "Show who I received this from" is the holder's own choice, as showing
     * their name is (D40): a Moderator's or Admin's save leaves it as it is.
     *
     * @param array<string, mixed>  $input  received_as, number_received, show_source
     * @param array<string, string> $errors filled with a message for each box that is wrong
     * @return array<string, mixed> the table columns; valid only when $errors stays empty
     */
    public static function columns(GrowerCopy $copy, bool $byHolder, array $input, ReceivedAs $choices, array &$errors): array
    {
        return self::whatArrived($input, $choices, $copy->receivedAs, $errors) + [
            'show_source' => $byHolder ? (int) !empty($input['show_source']) : (int) $copy->showSource,
        ];
    }

    /**
     * Read "Received as" and "Number received", the two boxes a later receipt
     * has too (LaterReceiptService).
     *
     * @param array<string, mixed>  $input   received_as, number_received
     * @param string|null           $current the "received as" saved now, which may stay even if since retired
     * @param array<string, string> $errors  filled with a message for each box that is wrong
     * @return array{received_as: ?string, number_received: ?int}
     */
    public static function whatArrived(array $input, ReceivedAs $choices, ?string $current, array &$errors): array
    {
        $as = is_string($input['received_as'] ?? '') ? trim((string) ($input['received_as'] ?? '')) : '?';
        if ($as !== '' && !$choices->allows($as, $current)) {
            $errors['received_as'] = 'Choose one from the list.';
        }

        $typed = $input['number_received'] ?? '';
        $number = is_string($typed) || is_int($typed) ? trim((string) $typed) : '?';
        if ($number !== '' && (!ctype_digit($number) || (int) $number < 1 || (int) $number > self::NUMBER_MAX)) {
            $errors['number_received'] = 'Enter a whole number from 1 to ' . self::NUMBER_MAX . ', or leave it empty.';
        }

        return [
            'received_as'     => $as === '' ? null : $as,
            'number_received' => $number === '' ? null : (int) $number,
        ];
    }

    /** @return array<string, mixed> the same columns of an existing record, as columns() builds them */
    public static function columnsOf(GrowerCopy $copy): array
    {
        return [
            'received_as'     => $copy->receivedAs,
            'number_received' => $copy->numberReceived,
            'show_source'     => (int) $copy->showSource,
        ];
    }

    /** @return array<string, mixed> the form values of an existing record (the opposite of columns()) */
    public static function toFormInput(GrowerCopy $copy): array
    {
        return [
            'received_as'     => (string) $copy->receivedAs,
            'number_received' => $copy->numberReceived === null ? '' : (string) $copy->numberReceived,
            'show_source'     => $copy->showSource,
        ];
    }
}
