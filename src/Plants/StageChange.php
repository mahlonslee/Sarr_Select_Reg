<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

/**
 * One entry in a plant's stage history: who moved it from one stage to
 * another, when, and why. Read-only; entries are never edited or deleted.
 */
final class StageChange
{
    public function __construct(
        public readonly int $id,
        public readonly int $plantId,
        public readonly Stage $from,
        public readonly Stage $to,
        public readonly string $note,
        public readonly string $changedByName,
        public readonly string $changedAt,
        /** The approved request this change came from; null when it was made by hand. */
        public readonly ?int $requestId
    ) {
    }

    /** @param array<string, mixed> $row from StageHistoryRepository (with the user's name joined in) */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['id'],
            (int) $row['plant_id'],
            Stage::from((string) $row['from_stage']),
            Stage::from((string) $row['to_stage']),
            (string) $row['note'],
            (string) $row['changed_by_name'],
            (string) $row['changed_at'],
            $row['request_id'] !== null ? (int) $row['request_id'] : null
        );
    }
}
