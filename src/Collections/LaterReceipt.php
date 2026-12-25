<?php

declare(strict_types=1);

namespace SarrSelectReg\Collections;

use SarrSelectReg\Core\PartialDate;

/**
 * One later receipt of a plant already in a member's collection: a further
 * delivery of the same plant, with its own date, what it arrived as, how many
 * and who it came from (DECISIONS D159, question f, answer (2)). The
 * collection record's own date and source are the first receipt; these are
 * the lines after it. Still one collection record per plant per member (D38).
 *
 * Read-only. Changes go through LaterReceiptService.
 */
final class LaterReceipt
{
    public function __construct(
        public readonly int $id,
        public readonly int $growerCopyId,
        public readonly ?PartialDate $receivedDate,
        /** The key of a choice of the list "Received as" (ReceivedAs), or null when not recorded. */
        public readonly ?string $receivedAs,
        public readonly ?int $numberReceived,
        public readonly ?int $fromUserId,
        private readonly ?string $fromUserName,
        public readonly ?string $fromName,
        /** True when the holder lets visitors read who this receipt came from (GrowerCopyReader::sourceShownTo()). */
        public readonly bool $showSource,
        public readonly string $createdAt
    ) {
    }

    /** @param array<string, mixed> $row a row of copy_receipts, with from_user_name joined in */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['id'],
            (int) $row['grower_copy_id'],
            $row['received_date'] !== null
                ? PartialDate::fromStored((string) $row['received_date'], (bool) $row['received_date_approx'])
                : null,
            $row['received_as'] !== null ? (string) $row['received_as'] : null,
            $row['number_received'] !== null ? (int) $row['number_received'] : null,
            $row['from_user_id'] !== null ? (int) $row['from_user_id'] : null,
            $row['from_user_name'] !== null ? (string) $row['from_user_name'] : null,
            $row['from_name'] !== null ? (string) $row['from_name'] : null,
            (bool) $row['show_source'],
            (string) $row['created_at']
        );
    }

    /** Who it came from: the member's name, the typed name, or null when not recorded (D41). */
    public function receivedFrom(): ?string
    {
        return $this->fromUserId !== null ? $this->fromUserName : $this->fromName;
    }

    /** @return array<string, mixed> its columns in copy_receipts, without its ID and record */
    public function columns(): array
    {
        return self::columnsFrom($this->receivedDate, $this);
    }

    /**
     * A collection record's own (first) receipt, in the columns of a later
     * one, for when two records become one (GrowerCopyMerger).
     *
     * @return array<string, mixed>
     */
    public static function columnsOfFirst(GrowerCopy $copy): array
    {
        return self::columnsFrom($copy->acquiredDate, $copy);
    }

    /**
     * Does a receipt say anything? One with no date, no "received as", no
     * number and no source does not, whatever its "show" box holds.
     *
     * @param array<string, mixed> $columns as columns() gives them
     */
    public static function saysSomething(array $columns): bool
    {
        return array_filter(
            [$columns['received_date'], $columns['received_as'], $columns['number_received'], $columns['from_user_id'], $columns['from_name']],
            static fn (mixed $value): bool => $value !== null
        ) !== [];
    }

    /** @return array<string, mixed> */
    private static function columnsFrom(?PartialDate $date, self|GrowerCopy $source): array
    {
        return [
            'received_date'        => $date?->toStored(),
            'received_date_approx' => (int) ($date?->approximate ?? false),
            'received_as'          => $source->receivedAs,
            'number_received'      => $source->numberReceived,
            'from_user_id'         => $source->fromUserId,
            'from_name'            => $source->fromName,
            'show_source'          => (int) $source->showSource,
        ];
    }

    /** The web address its forms are sent to, under its collection record. */
    public function path(): string
    {
        return '/copies/' . $this->growerCopyId . '/receipts/' . $this->id;
    }
}
