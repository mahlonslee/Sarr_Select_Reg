<?php

declare(strict_types=1);

namespace SarrSelectReg\Crosses;

use SarrSelectReg\Core\PartialDate;
use SarrSelectReg\Core\RecordCode;

/**
 * One Seed Cross, as read from the database: one person's specific cross
 * event under a Directional Cross.
 *
 * Read-only. Changes go through SeedCrossService.
 */
final class SeedCross
{
    public const CODE_PREFIX = 'SC';

    public function __construct(
        public readonly int $id,
        public readonly int $directionalCrossId,
        public readonly ?int $madeByUserId,
        public readonly ?string $madeByUserName,
        public readonly ?string $madeByName,
        public readonly PartialDate $crossDate,
        public readonly ?PartialDate $harvestDate,
        public readonly ?int $seedCount,
        public readonly int $createdBy,
        public readonly string $createdByName,
        public readonly string $createdAt,
        public readonly ?string $updatedByName,
        public readonly ?string $updatedAt
    ) {
    }

    /** @param array<string, mixed> $row from SeedCrossRepository (with the user names joined in) */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['id'],
            (int) $row['directional_cross_id'],
            $row['made_by_user_id'] !== null ? (int) $row['made_by_user_id'] : null,
            $row['made_by_user_name'] !== null ? (string) $row['made_by_user_name'] : null,
            $row['made_by_name'] !== null ? (string) $row['made_by_name'] : null,
            PartialDate::fromStored((string) $row['cross_date'], (bool) $row['cross_date_approx']),
            $row['harvest_date'] !== null ? PartialDate::fromStored((string) $row['harvest_date'], (bool) $row['harvest_date_approx']) : null,
            $row['seed_count'] !== null ? (int) $row['seed_count'] : null,
            (int) $row['created_by'],
            (string) $row['created_by_name'],
            (string) $row['created_at'],
            $row['updated_by_name'] !== null ? (string) $row['updated_by_name'] : null,
            $row['updated_at'] !== null ? (string) $row['updated_at'] : null
        );
    }

    /** The public ID, e.g. SC-000004. */
    public function code(): string
    {
        return RecordCode::format(self::CODE_PREFIX, $this->id);
    }

    /** The web address of this seed cross's page. */
    public function path(): string
    {
        return '/seed-crosses/' . $this->code();
    }

    /** Who made the cross: the member's name, or the typed name. */
    public function madeBy(): string
    {
        return (string) ($this->madeByUserName ?? $this->madeByName);
    }
}
