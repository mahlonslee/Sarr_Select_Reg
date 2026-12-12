<?php

declare(strict_types=1);

namespace SarrSelectReg\Crosses;

use SarrSelectReg\Core\PartialDate;

/**
 * One dated loss entry of a Growout: how many seedlings were lost, and when.
 *
 * Read-only. Entries are added through GrowoutLossService::addLoss() and can be
 * struck out (never edited or deleted) through GrowoutLossService::strikeLoss().
 * A struck-out entry is still shown but no longer counts towards the total lost.
 */
final class GrowoutLoss
{
    public function __construct(
        public readonly int $id,
        public readonly int $growoutId,
        public readonly PartialDate $date,
        public readonly int $lost,
        public readonly ?string $note,
        public readonly string $createdByName,
        public readonly string $createdAt,
        public readonly ?string $struckByName = null,
        public readonly ?string $struckAt = null,
        public readonly ?string $struckReason = null
    ) {
    }

    /** @param array<string, mixed> $row from GrowoutRepository (with the user names joined in) */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['id'],
            (int) $row['growout_id'],
            PartialDate::fromStored((string) $row['loss_date'], (bool) $row['loss_date_approx']),
            (int) $row['lost'],
            $row['note'] !== null ? (string) $row['note'] : null,
            (string) $row['created_by_name'],
            (string) $row['created_at'],
            $row['struck_by_name'] !== null ? (string) $row['struck_by_name'] : null,
            $row['struck_at'] !== null ? (string) $row['struck_at'] : null,
            $row['struck_reason'] !== null ? (string) $row['struck_reason'] : null
        );
    }

    /** True when a Moderator or Admin has struck this entry out, so it no longer counts. */
    public function isStruck(): bool
    {
        return $this->struckAt !== null;
    }
}
