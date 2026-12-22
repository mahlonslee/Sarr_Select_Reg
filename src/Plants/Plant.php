<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

use SarrSelectReg\Core\PartialDate;
use SarrSelectReg\Core\RecordCode;
use SarrSelectReg\Crosses\DirectionalCross;
use SarrSelectReg\Crosses\Growout;
use SarrSelectReg\Crosses\SeedCross;
use SarrSelectReg\Cultivars\Cultivar;
use SarrSelectReg\Cultivars\CultivarLink;
use SarrSelectReg\Cultivars\CultivarLinkService;

/**
 * One Individual Plant Record, as read from the database: a unique plant with
 * a permanent SARR- ID.
 *
 * $name is the full name, the one text every page shows: typed, or put
 * together from the parts of the name (PlantName, D159).
 *
 * Read-only. Changes go through PlantService, PlantStageService,
 * ParentLinkService and PlantRemovalService.
 *
 * A plant picked out of a Growout has no parents of its own: podParent(),
 * pollenParent() and the links to the parents' plant records give those of
 * the Growout's Directional Cross (DECISIONS D23). A plant entered directly
 * has the names typed for it, or none when it is not from a recorded cross (D21).
 * $generation follows the same rule: the cross's, or the plant's own (D230).
 *
 * A plant can belong to a cultivar (D246): $cultivarLink says whether it is
 * that cultivar or was only received under its name. $icpsRegistered,
 * $icpsName and $icpsNote are its cultivar's, for the confirmed plant only.
 *
 * A removed record stays in the database (D27): isRemoved() is true, and
 * isMerged() too when it was removed as a second record of the same plant.
 */
final class Plant
{
    public const CODE_PREFIX = 'SARR';

    public function __construct(
        public readonly int $id,
        public readonly ?int $growoutId,
        public readonly ?int $seedCrossId,
        public readonly ?int $directionalCrossId,
        public readonly ?string $name,
        public readonly ?string $typedPodParent,
        public readonly ?string $typedPollenParent,
        private readonly ?string $crossPodParent,
        private readonly ?string $crossPollenParent,
        /** The parent links stored on the plant itself (direct entries only). */
        public readonly ?int $ownPodParentPlantId,
        public readonly ?int $ownPollenParentPlantId,
        private readonly ?int $crossPodParentPlantId,
        private readonly ?int $crossPollenParentPlantId,
        public readonly Stage $stage,
        public readonly ?PartialDate $pickedDate,
        public readonly int $createdBy,
        public readonly string $createdByName,
        public readonly string $createdAt,
        public readonly ?string $updatedByName,
        public readonly ?string $updatedAt,
        public readonly ?string $removedAt,
        public readonly ?string $removedByName,
        public readonly ?string $removeReason,
        public readonly ?int $mergedIntoId,
        /** The photo pinned as the main photo (D48), or null for "the most voted". */
        public readonly ?int $mainPhotoId = null,
        /** True while its cultivar has the ICPS designation (D101) and this is its plant, then a Registered Cultivar (D102). */
        public readonly bool $icpsRegistered = false,
        /** The name it is registered under with the ICPS, and where that is published. */
        public readonly ?string $icpsName = null,
        public readonly ?string $icpsNote = null,
        /** True for a plant from a Growout of a self-pollinated cross (D98). */
        public readonly bool $isFromSelf = false,
        /** The name in parts (D159, PlantName): each as typed, null when not filled. */
        public readonly ?string $speciesOrHybrid = null,
        public readonly ?string $variety = null,
        public readonly ?string $cloneName = null,
        /** The breeder's own code for the plant; shown and searched, never part of the name. */
        public readonly ?string $breederCode = null,
        /** True when $name was put together from the parts, false when it was typed (or there is none). */
        public readonly bool $nameIsFromParts = false,
        /** F1, a backcross...: the cross's for a plant from a Growout, else its own; null when not recorded. */
        public readonly ?RecordedGeneration $generation = null,
        /** The cultivar it is or is labelled as (D246), with that cultivar's name; null for none. */
        public readonly ?int $cultivarId = null,
        public readonly ?string $cultivarName = null,
        public readonly ?CultivarLink $cultivarLink = null
    ) {
    }

    /** @param array<string, mixed> $row from PlantRepository (with the cross's parents and the user names joined in) */
    public static function fromRow(array $row): self
    {
        $text = static fn (string $column): ?string => $row[$column] !== null ? (string) $row[$column] : null;
        $number = static fn (string $column): ?int => $row[$column] !== null ? (int) $row[$column] : null;

        return new self(
            (int) $row['id'],
            $number('growout_id'),
            $number('seed_cross_id'),
            $number('directional_cross_id'),
            $text('name'),
            $text('pod_parent'),
            $text('pollen_parent'),
            $text('cross_pod_parent'),
            $text('cross_pollen_parent'),
            $number('pod_parent_plant_id'),
            $number('pollen_parent_plant_id'),
            $number('cross_pod_parent_plant_id'),
            $number('cross_pollen_parent_plant_id'),
            Stage::from((string) $row['stage']),
            $row['picked_date'] !== null
                ? PartialDate::fromStored((string) $row['picked_date'], (bool) $row['picked_date_approx'])
                : null,
            (int) $row['created_by'],
            (string) $row['created_by_name'],
            (string) $row['created_at'],
            $text('updated_by_name'),
            $text('updated_at'),
            $text('deleted_at'),
            $text('deleted_by_name'),
            $text('delete_reason'),
            $number('merged_into_id'),
            isset($row['main_photo_id']) ? (int) $row['main_photo_id'] : null,
            !empty($row['icps_registered']),
            isset($row['icps_name']) ? (string) $row['icps_name'] : null,
            isset($row['icps_note']) ? (string) $row['icps_note'] : null,
            !empty($row['cross_is_self']),
            isset($row['species_or_hybrid']) ? (string) $row['species_or_hybrid'] : null,
            isset($row['variety']) ? (string) $row['variety'] : null,
            isset($row['clone_name']) ? (string) $row['clone_name'] : null,
            isset($row['breeder_code']) ? (string) $row['breeder_code'] : null,
            !empty($row['name_from_parts']),
            $row['growout_id'] !== null
                ? RecordedGeneration::fromColumns($text('cross_generation'), $text('cross_backcross_to'))
                : RecordedGeneration::fromColumns($text('generation'), $text('backcross_to')),
            $number('cultivar_id'),
            $text('cultivar_name'),
            $row['cultivar_link'] === null ? null : CultivarLink::from((string) $row['cultivar_link'])
        );
    }

    /** The public ID, e.g. SARR-000017. */
    public function code(): string
    {
        return RecordCode::format(self::CODE_PREFIX, $this->id);
    }

    /** The web address of this plant's page. */
    public function path(): string
    {
        return '/plants/' . $this->code();
    }

    /**
     * The parts of the name that are filled, as label => text, in the order
     * of PlantName::PARTS. Empty for a plant whose name was only typed.
     *
     * @return array<string, string>
     */
    public function nameParts(): array
    {
        $parts = array_combine(
            array_values(PlantName::PARTS),
            [$this->speciesOrHybrid, $this->variety, $this->cloneName, $this->breederCode]
        );

        return array_filter($parts, static fn (?string $part): bool => $part !== null);
    }

    /** True when the plant was picked out of a Growout, false for a direct entry. */
    public function isFromGrowout(): bool
    {
        return $this->growoutId !== null;
    }

    public function podParent(): ?string
    {
        return $this->isFromGrowout() ? $this->crossPodParent : $this->typedPodParent;
    }

    /** The pollen parent as shown: "Self" for a plant from a self-pollinated cross (D98). */
    public function pollenParent(): ?string
    {
        if ($this->isFromSelf) {
            return DirectionalCross::SELF_LABEL;
        }

        return $this->isFromGrowout() ? $this->crossPollenParent : $this->typedPollenParent;
    }

    /** False for a plant entered as "not from a recorded cross". */
    public function hasParents(): bool
    {
        return $this->podParent() !== null;
    }

    /** 'S. flava × S. purpurea', or null when the plant is not from a recorded cross. */
    public function parentsTitle(): ?string
    {
        return $this->hasParents() ? $this->podParent() . ' × ' . $this->pollenParent() : null;
    }

    /** The generation as shown, "F1" or "Backcross (BC1) to S. flava"; null when not recorded. */
    public function generationLine(): ?string
    {
        return $this->generation?->line($this->podParent(), $this->pollenParent());
    }

    /** The plant record of the pod parent, when one is linked (its own link, or its cross's). */
    public function podParentPlantId(): ?int
    {
        return $this->isFromGrowout() ? $this->crossPodParentPlantId : $this->ownPodParentPlantId;
    }

    public function pollenParentPlantId(): ?int
    {
        return $this->isFromGrowout() ? $this->crossPollenParentPlantId : $this->ownPollenParentPlantId;
    }

    /**
     * The plant records whose photos stand for the two parents in a list
     * (D176): [pod, pollen], null where no record is linked. The pollen side
     * of a plant from a self is shown as "Self", with no record of its own (D98).
     *
     * @return array{0: ?int, 1: ?int}
     */
    public function parentPlantIds(): array
    {
        return [$this->podParentPlantId(), $this->isFromSelf ? null : $this->pollenParentPlantId()];
    }

    /**
     * What a linked parent is to this plant, in words for a list of that
     * parent's offspring: 'pod parent', 'pollen parent', 'both parents', or
     * 'self-pollinated' for a plant from a self (D98), whose one parent it is.
     *
     * @param int $parentPlantId a plant record this plant has linked as a parent
     */
    public function parentRoleOf(int $parentPlantId): string
    {
        $isPod = $this->podParentPlantId() === $parentPlantId;
        $isPollen = $this->pollenParentPlantId() === $parentPlantId;

        return match (true) {
            $this->isFromSelf    => 'self-pollinated',
            $isPod && $isPollen  => 'both parents',
            $isPod               => 'pod parent',
            default              => 'pollen parent',
        };
    }

    /** The ID of the linked pod parent's record, e.g. SARR-000004, or null. */
    public function podParentPlantCode(): ?string
    {
        return self::codeOrNull($this->podParentPlantId());
    }

    public function pollenParentPlantCode(): ?string
    {
        return self::codeOrNull($this->pollenParentPlantId());
    }

    /** Is this the plant of its cultivar, and not only labelled as it (D246)? */
    public function isConfirmed(): bool
    {
        return $this->cultivarLink === CultivarLink::Confirmed;
    }

    /** The ID of its cultivar, e.g. CV-000004, or null. */
    public function cultivarCode(): ?string
    {
        return $this->cultivarId === null ? null : RecordCode::format(Cultivar::CODE_PREFIX, $this->cultivarId);
    }

    /** The address of its cultivar's page, or null. */
    public function cultivarPath(): ?string
    {
        return $this->cultivarId === null ? null : '/cultivars/' . $this->cultivarCode();
    }

    /** Its cultivar in words, "Confirmed as 'Bris' (CV-000004)", or null. */
    public function cultivarLine(): ?string
    {
        return $this->cultivarId === null || $this->cultivarLink === null
            ? null
            : CultivarLinkService::inWords($this->cultivarLink, (string) $this->cultivarName, (string) $this->cultivarCode());
    }

    /** True when the record was removed, for any reason (including a merge). */
    public function isRemoved(): bool
    {
        return $this->removedAt !== null;
    }

    /** True when it was removed as a second record of the plant that mergedIntoId names. */
    public function isMerged(): bool
    {
        return $this->mergedIntoId !== null;
    }

    public function mergedIntoCode(): ?string
    {
        return self::codeOrNull($this->mergedIntoId);
    }

    /** The ID of the Growout it was picked from, e.g. GO-000004, or null. */
    public function growoutCode(): ?string
    {
        return $this->growoutId === null ? null : RecordCode::format(Growout::CODE_PREFIX, $this->growoutId);
    }

    public function seedCrossCode(): ?string
    {
        return $this->seedCrossId === null ? null : RecordCode::format(SeedCross::CODE_PREFIX, $this->seedCrossId);
    }

    public function directionalCrossCode(): ?string
    {
        return $this->directionalCrossId === null
            ? null
            : RecordCode::format(DirectionalCross::CODE_PREFIX, $this->directionalCrossId);
    }

    private static function codeOrNull(?int $plantId): ?string
    {
        return $plantId === null ? null : RecordCode::format(self::CODE_PREFIX, $plantId);
    }
}
