<?php

declare(strict_types=1);

namespace SarrSelectReg\Crosses;

use SarrSelectReg\Core\RecordCode;
use SarrSelectReg\Plants\RecordedGeneration;

/**
 * One Directional Cross, as read from the database: this pod parent crossed
 * with this pollen parent, in this direction.
 *
 * A self ($isSelf) is the pod parent pollinated with its own pollen
 * (DECISIONS D98). It has no pollen parent of its own: $pollenParent and
 * $pollenParentPlantId repeat the pod parent's, and it has no reciprocal.
 * Show its pollen side with pollenLabel(), never with $pollenParent.
 *
 * Read-only. Changes go through DirectionalCrossService, and the links to
 * the parents' plant records through Plants\ParentLinkService.
 */
final class DirectionalCross
{
    public const CODE_PREFIX = 'DC';

    /** What stands in the pollen parent's place for a self: "S. flava × Self". */
    public const SELF_LABEL = 'Self';

    public function __construct(
        public readonly int $id,
        public readonly string $podParent,
        public readonly string $pollenParent,
        public readonly ?int $reciprocalId,
        /** True when a Moderator made the reciprocal link by hand (it survives parent-name edits, D16). */
        public readonly bool $reciprocalByHand,
        public readonly int $createdBy,
        public readonly string $createdByName,
        public readonly string $createdAt,
        public readonly ?string $updatedByName,
        public readonly ?string $updatedAt,
        /** The plant record of each parent, when one has been linked by hand (D9, D28). */
        public readonly ?int $podParentPlantId = null,
        public readonly ?int $pollenParentPlantId = null,
        /** True for a self-pollinated cross (D98). */
        public readonly bool $isSelf = false,
        /** F1, a backcross...: that of every plant from this cross (D230); null when not recorded. */
        public readonly ?RecordedGeneration $generation = null
    ) {
    }

    /** @param array<string, mixed> $row from DirectionalCrossRepository (with the user names joined in) */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['id'],
            (string) $row['pod_parent'],
            (string) $row['pollen_parent'],
            $row['reciprocal_id'] !== null ? (int) $row['reciprocal_id'] : null,
            (bool) ($row['reciprocal_by_hand'] ?? false),
            (int) $row['created_by'],
            (string) $row['created_by_name'],
            (string) $row['created_at'],
            $row['updated_by_name'] !== null ? (string) $row['updated_by_name'] : null,
            $row['updated_at'] !== null ? (string) $row['updated_at'] : null,
            ($row['pod_parent_plant_id'] ?? null) !== null ? (int) $row['pod_parent_plant_id'] : null,
            ($row['pollen_parent_plant_id'] ?? null) !== null ? (int) $row['pollen_parent_plant_id'] : null,
            (bool) ($row['is_self'] ?? false),
            RecordedGeneration::fromColumns($row['generation'] ?? null, $row['backcross_to'] ?? null)
        );
    }

    /** The public ID, e.g. DC-000004. */
    public function code(): string
    {
        return RecordCode::format(self::CODE_PREFIX, $this->id);
    }

    /** The reciprocal's public ID, or null when none is linked. */
    public function reciprocalCode(): ?string
    {
        return $this->reciprocalId === null ? null : RecordCode::format(self::CODE_PREFIX, $this->reciprocalId);
    }

    /** The ID of the linked pod parent's plant record, e.g. SARR-000004, or null. */
    public function podParentPlantCode(): ?string
    {
        return $this->podParentPlantId === null ? null : RecordCode::format('SARR', $this->podParentPlantId);
    }

    public function pollenParentPlantCode(): ?string
    {
        return $this->pollenParentPlantId === null ? null : RecordCode::format('SARR', $this->pollenParentPlantId);
    }

    /** The pollen side as shown: the pollen parent's name, or "Self". */
    public function pollenLabel(): string
    {
        return $this->isSelf ? self::SELF_LABEL : $this->pollenParent;
    }

    /**
     * The plant records whose photos stand for the two parents in a list
     * (D176): [pod, pollen], null where no record is linked. A self's pollen
     * side is shown as "Self", with no record of its own (D98).
     *
     * @return array{0: ?int, 1: ?int}
     */
    public function parentPlantIds(): array
    {
        return [$this->podParentPlantId, $this->isSelf ? null : $this->pollenParentPlantId];
    }

    /** "pod × pollen", the usual way to write a cross; "pod × Self" for a self. */
    public function title(): string
    {
        return $this->podParent . ' × ' . $this->pollenLabel();
    }

    /** The generation as shown, "F1" or "Backcross (BC1) to S. flava"; null when not recorded. */
    public function generationLine(): ?string
    {
        return $this->generation?->line($this->podParent, $this->pollenParent);
    }

    /** The web address of this cross's page. */
    public function path(): string
    {
        return '/crosses/' . $this->code();
    }
}
