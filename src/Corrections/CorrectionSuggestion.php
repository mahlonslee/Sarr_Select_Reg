<?php

declare(strict_types=1);

namespace SarrSelectReg\Corrections;

use SarrSelectReg\Stages\RequestStatus;

/**
 * One suggested correction: a row of correction_suggestions (migration 0045)
 * with the names of the people in it. The statuses are those of a stage
 * request (Stages\RequestStatus); "approved" is shown as "Accepted".
 */
final class CorrectionSuggestion
{
    /**
     * How long after a creator's decline a Moderator may still make the
     * change; after it the decline stands (DECISIONS D162 (6a)).
     */
    public const MODERATOR_WINDOW_DAYS = 30;

    public function __construct(
        public readonly int $id,
        public readonly CorrectionTarget $target,
        public readonly int $recordId,
        /** A built-in field's key, 'field:<id>' or 'other' (CorrectionFields). */
        public readonly string $fieldKey,
        public readonly string $fieldLabel,
        /** The field's value when suggested, as text (D162 (9a)); '' for 'other'. */
        public readonly string $valueThen,
        public readonly string $suggestedValue,
        public readonly string $reason,
        public readonly int $suggestedBy,
        public readonly string $suggestedByName,
        public readonly string $createdAt,
        public readonly RequestStatus $status,
        public readonly ?int $creatorDeclinedBy,
        public readonly ?string $creatorDeclinedByName,
        public readonly ?string $creatorDeclinedAt,
        public readonly ?string $creatorNote,
        public readonly ?int $decidedBy,
        public readonly ?string $decidedByName,
        public readonly ?string $decidedAt,
        public readonly ?string $decisionNote
    ) {
    }

    /** @param array<string, mixed> $row from CorrectionRepository (with the names joined in) */
    public static function fromRow(array $row): self
    {
        $nullable = static fn (string $key): ?string => $row[$key] !== null ? (string) $row[$key] : null;

        return new self(
            (int) $row['id'],
            CorrectionTarget::from((string) $row['record_kind']),
            (int) $row['record_id'],
            (string) $row['field_key'],
            (string) $row['field_label'],
            (string) $row['value_then'],
            (string) $row['suggested_value'],
            (string) $row['reason'],
            (int) $row['suggested_by'],
            (string) $row['suggested_by_name'],
            (string) $row['created_at'],
            RequestStatus::from((string) $row['status']),
            $row['creator_declined_by'] !== null ? (int) $row['creator_declined_by'] : null,
            $nullable('creator_declined_by_name'),
            $nullable('creator_declined_at'),
            $nullable('creator_note'),
            $row['decided_by'] !== null ? (int) $row['decided_by'] : null,
            $nullable('decided_by_name'),
            $nullable('decided_at'),
            $nullable('decision_note')
        );
    }

    /** The suggestion's own page (CorrectionController). */
    public function path(): string
    {
        return '/corrections/' . $this->id;
    }

    public function isOpen(): bool
    {
        return $this->status === RequestStatus::Open;
    }

    /** True once the record's creator has declined it, whether or not it is still open. */
    public function isCreatorDeclined(): bool
    {
        return $this->creatorDeclinedAt !== null;
    }

    /**
     * When the Moderators' 30 days after a creator's decline end (UTC), or
     * null when the creator has not declined it.
     */
    public function moderatorWindowEndsAt(): ?string
    {
        return $this->creatorDeclinedAt === null
            ? null
            : self::windowEnd($this->creatorDeclinedAt);
    }

    /**
     * True when the creator declined it more than 30 days ago and nobody has
     * acted since: the decline stands, though CorrectionService may not yet
     * have written that down (it does at its next action).
     */
    public function hasLapsed(string $now): bool
    {
        return $this->isOpen() && $this->creatorDeclinedAt !== null && self::windowEnd($this->creatorDeclinedAt) <= $now;
    }

    /** The state in words, as the pages show it. */
    public function statusLabel(): string
    {
        return match (true) {
            $this->status === RequestStatus::Approved => 'Accepted',
            $this->isOpen() && $this->isCreatorDeclined() => "Declined by the record's creator; Moderators may still act",
            default => $this->status->label(),
        };
    }

    /** The UTC time 30 days after $from, in the database's format. */
    public static function windowEnd(string $from): string
    {
        return gmdate('Y-m-d H:i:s', strtotime($from . ' UTC') + self::MODERATOR_WINDOW_DAYS * 86400);
    }
}
