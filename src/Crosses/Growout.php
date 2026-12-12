<?php

declare(strict_types=1);

namespace SarrSelectReg\Crosses;

use SarrSelectReg\Core\PartialDate;
use SarrSelectReg\Core\RecordCode;

/**
 * One Growout, as read from the database: one grower's stratification and
 * germination of seed from one Seed Cross.
 *
 * Read-only. Changes go through GrowoutService. The total lost is added up
 * from the loss entries, so it is never stored.
 */
final class Growout
{
    public const CODE_PREFIX = 'GO';

    public function __construct(
        public readonly int $id,
        public readonly int $seedCrossId,
        public readonly ?int $growerUserId,
        public readonly ?string $growerUserName,
        public readonly ?string $growerName,
        public readonly PartialDate $sownDate,
        public readonly ?int $seedsSown,
        public readonly ?int $germinated,
        public readonly int $totalLost,
        public readonly int $createdBy,
        public readonly string $createdByName,
        public readonly string $createdAt,
        public readonly ?string $updatedByName,
        public readonly ?string $updatedAt
    ) {
    }

    /** @param array<string, mixed> $row from GrowoutRepository (with the user names and total lost joined in) */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['id'],
            (int) $row['seed_cross_id'],
            $row['grower_user_id'] !== null ? (int) $row['grower_user_id'] : null,
            $row['grower_user_name'] !== null ? (string) $row['grower_user_name'] : null,
            $row['grower_name'] !== null ? (string) $row['grower_name'] : null,
            PartialDate::fromStored((string) $row['sown_date'], (bool) $row['sown_date_approx']),
            $row['seeds_sown'] !== null ? (int) $row['seeds_sown'] : null,
            $row['germinated'] !== null ? (int) $row['germinated'] : null,
            (int) $row['total_lost'],
            (int) $row['created_by'],
            (string) $row['created_by_name'],
            (string) $row['created_at'],
            $row['updated_by_name'] !== null ? (string) $row['updated_by_name'] : null,
            $row['updated_at'] !== null ? (string) $row['updated_at'] : null
        );
    }

    /** The public ID, e.g. GO-000004. */
    public function code(): string
    {
        return RecordCode::format(self::CODE_PREFIX, $this->id);
    }

    /** The web address of this growout's page. */
    public function path(): string
    {
        return '/growouts/' . $this->code();
    }

    /** Who grew the seed: the member's name, or the typed name. */
    public function grower(): string
    {
        return (string) ($this->growerUserName ?? $this->growerName);
    }

    /** Seedlings still alive, or null when the number germinated is not known. */
    public function aliveNow(): ?int
    {
        return $this->germinated === null ? null : $this->germinated - $this->totalLost;
    }
}
