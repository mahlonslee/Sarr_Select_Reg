<?php

declare(strict_types=1);

namespace SarrSelectReg\Collections;

use SarrSelectReg\Core\PartialDate;
use SarrSelectReg\Core\RecordCode;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Plants\Stage;

/**
 * One grower copy, as read from the database: one member holding one plant
 * in their collection (DECISIONS D36-D41).
 *
 * A copy is not a new plant and has no public ID of its own; its address is
 * /copies/<id>. Read-only: changes go through GrowerCopyService and
 * GrowerCopyCloneService.
 *
 * The plant's ID, name and stage are joined in for lists, never stored here.
 */
final class GrowerCopy
{
    public function __construct(
        public readonly int $id,
        public readonly int $plantId,
        public readonly ?string $plantName,
        public readonly Stage $plantStage,
        /** True when the plant record has been removed or merged away (D27). */
        public readonly bool $plantRemoved,
        public readonly int $userId,
        public readonly string $holderName,
        public readonly ?PartialDate $acquiredDate,
        public readonly ?int $fromUserId,
        private readonly ?string $fromUserName,
        public readonly ?string $fromName,
        /** What arrived: the key of a choice of the list "Received as" (ReceivedAs), or null when not recorded. */
        public readonly ?string $receivedAs,
        /** How many were received, or null when not recorded. Not how many are alive now. */
        public readonly ?int $numberReceived,
        /** True when the holder lets visitors read who the plant came from (D159); see GrowerCopyReader::sourceShownTo(). */
        public readonly bool $showSource,
        /** True when the holder lets their name be shown on the plant's page (D40). */
        public readonly bool $showHolder,
        public readonly ?PartialDate $endedDate,
        public readonly ?string $endedNote,
        /** How many clones listed in this copy are still growing. */
        public readonly int $growingClones,
        public readonly string $createdAt,
        public readonly ?string $updatedAt
    ) {
    }

    /** @param array<string, mixed> $row from GrowerCopyRepository (with the plant and the user names joined in) */
    public static function fromRow(array $row): self
    {
        $text = static fn (string $column): ?string => $row[$column] !== null ? (string) $row[$column] : null;
        $date = static fn (string $column): ?PartialDate => $row[$column] !== null
            ? PartialDate::fromStored((string) $row[$column], (bool) $row[$column . '_approx'])
            : null;

        return new self(
            (int) $row['id'],
            (int) $row['plant_id'],
            $text('plant_name'),
            Stage::from((string) $row['plant_stage']),
            $row['plant_deleted_at'] !== null,
            (int) $row['user_id'],
            (string) $row['holder_name'],
            $date('acquired_date'),
            $row['from_user_id'] !== null ? (int) $row['from_user_id'] : null,
            $text('from_user_name'),
            $text('from_name'),
            $text('received_as'),
            $row['number_received'] !== null ? (int) $row['number_received'] : null,
            (bool) $row['show_source'],
            (bool) $row['show_holder'],
            $date('ended_date'),
            $text('ended_note'),
            (int) $row['growing_clones'],
            (string) $row['created_at'],
            $text('updated_at')
        );
    }

    /** The web address of this copy's page. */
    public function path(): string
    {
        return '/copies/' . $this->id;
    }

    /** The plant's public ID, e.g. SARR-000017. */
    public function plantCode(): string
    {
        return RecordCode::format(Plant::CODE_PREFIX, $this->plantId);
    }

    public function plantPath(): string
    {
        return '/plants/' . $this->plantCode();
    }

    /** True while the member still has the plant; false once the copy was ended (D39). */
    public function isGrowing(): bool
    {
        return $this->endedDate === null;
    }

    /** Who the plant came from: the member's name, the typed name, or null when not recorded (D41). */
    public function receivedFrom(): ?string
    {
        return $this->fromUserId !== null ? $this->fromUserName : $this->fromName;
    }
}
