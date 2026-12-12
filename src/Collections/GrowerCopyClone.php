<?php

declare(strict_types=1);

namespace SarrSelectReg\Collections;

use SarrSelectReg\Core\PartialDate;

/**
 * One clone (division) a member lists inside a grower copy: a line with the
 * grower's own label, which can be ended on its own without ending the copy
 * (DECISIONS D38).
 *
 * Read-only. Changes go through GrowerCopyCloneService.
 */
final class GrowerCopyClone
{
    public function __construct(
        public readonly int $id,
        public readonly int $growerCopyId,
        public readonly string $label,
        public readonly ?PartialDate $endedDate,
        public readonly ?string $endedNote,
        public readonly string $createdAt
    ) {
    }

    /** @param array<string, mixed> $row a row of grower_copy_clones */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['id'],
            (int) $row['grower_copy_id'],
            (string) $row['label'],
            $row['ended_date'] !== null
                ? PartialDate::fromStored((string) $row['ended_date'], (bool) $row['ended_date_approx'])
                : null,
            $row['ended_note'] !== null ? (string) $row['ended_note'] : null,
            (string) $row['created_at']
        );
    }

    /** True while the member still has this clone. */
    public function isGrowing(): bool
    {
        return $this->endedDate === null;
    }
}
