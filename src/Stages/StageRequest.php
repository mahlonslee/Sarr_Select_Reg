<?php

declare(strict_types=1);

namespace SarrSelectReg\Stages;

use SarrSelectReg\Core\RecordCode;
use SarrSelectReg\Plants\IcpsService;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Plants\Stage;

/**
 * One request, as read from the database: to move a plant up a stage, or (kind
 * Icps) a Moderator's suggestion about the plant's ICPS designation.
 * Read-only; changes go through StageRequestService and IcpsSuggestionService.
 */
final class StageRequest
{
    /**
     * @param array<string, mixed>      $evidenceAsked   the evidence summary when asked (EvidenceService::summary())
     * @param array<string, mixed>|null $evidenceDecided the same when it was approved or declined
     */
    public function __construct(
        public readonly int $id,
        public readonly int $plantId,
        public readonly ?string $plantName,
        /** Who added the plant; they take no part in deciding its requests (D83). */
        public readonly int $plantCreatedBy,
        public readonly Stage $from,
        public readonly Stage $to,
        public readonly string $reason,
        /** What has changed since an earlier request was declined (D108), or null. */
        public readonly ?string $changedSince,
        public readonly array $evidenceAsked,
        public readonly ?array $evidenceDecided,
        public readonly int $requestedBy,
        public readonly string $requestedByName,
        public readonly string $createdAt,
        public readonly RequestStatus $status,
        /** Who closed it, whatever the closing status; null while open. */
        public readonly ?int $decidedBy,
        public readonly ?string $decidedByName,
        public readonly ?string $decidedAt,
        /** The note as it is stored; pages show decisionNoteShown(). */
        public readonly ?string $decisionNote,
        /** Who gave the first of two approvals for Registered Cultivar (D86); null when none is standing. */
        public readonly ?int $firstApprovedBy = null,
        public readonly ?string $firstApprovedByName = null,
        public readonly ?string $firstApprovedAt = null,
        public readonly ?string $firstNote = null,
        public readonly RequestKind $kind = RequestKind::Stage,
        /** For a suggestion about the ICPS designation: Plants\IcpsService::SET or CLEAR; else null. */
        public readonly ?string $icpsAction = null,
        /** The registered name and the publication suggested, for SET. */
        public readonly ?string $icpsName = null,
        public readonly ?string $icpsNote = null
    ) {
    }

    /** @param array<string, mixed> $row from StageRequestRepository (with the plant and the user names joined in) */
    public static function fromRow(array $row): self
    {
        $text = static fn (string $column): ?string => $row[$column] !== null ? (string) $row[$column] : null;

        return new self(
            (int) $row['id'],
            (int) $row['plant_id'],
            $text('plant_name'),
            (int) $row['plant_created_by'],
            Stage::from((string) $row['from_stage']),
            Stage::from((string) $row['to_stage']),
            (string) $row['reason'],
            $text('changed_since'),
            (array) json_decode((string) $row['evidence_asked'], true, 8, JSON_THROW_ON_ERROR),
            $row['evidence_decided'] !== null
                ? (array) json_decode((string) $row['evidence_decided'], true, 8, JSON_THROW_ON_ERROR)
                : null,
            (int) $row['requested_by'],
            (string) $row['requested_by_name'],
            (string) $row['created_at'],
            RequestStatus::from((string) $row['status']),
            $row['decided_by'] !== null ? (int) $row['decided_by'] : null,
            $text('decided_by_name'),
            $text('decided_at'),
            $text('decision_note'),
            $row['first_approved_by'] !== null ? (int) $row['first_approved_by'] : null,
            $text('first_approved_by_name'),
            $text('first_approved_at'),
            $text('first_note'),
            RequestKind::from((string) $row['kind']),
            $text('icps_action'),
            $text('icps_name'),
            $text('icps_note')
        );
    }

    /** Is this a suggestion about the ICPS designation, and not a request for a stage? */
    public function isIcps(): bool
    {
        return $this->kind === RequestKind::Icps;
    }

    /** What is asked for, in a few words for a list: the stage, or what to do with the ICPS designation. */
    public function asksFor(): string
    {
        return match (true) {
            !$this->isIcps()               => $this->to->label(),
            $this->icpsAction === IcpsService::CLEAR => 'ICPS designation: clear',
            default                        => 'ICPS designation: ' . (string) $this->icpsName,
        };
    }

    /** The note as the pages show it: the site's own "Placed directly" says who, by the name they have now. */
    public function decisionNoteShown(): ?string
    {
        $saysWho = $this->status === RequestStatus::Closed && $this->decidedByName !== null
            && in_array($this->decisionNote, [RequestCloser::PLACED_DIRECTLY, RequestCloser::ICPS_SET, RequestCloser::ICPS_CLEARED], true);

        return $saysWho ? "{$this->decisionNote} by {$this->decidedByName}" : $this->decisionNote;
    }

    /** Is the request open with the first of two approvals given, waiting for the second (D86)? */
    public function awaitsSecondApproval(): bool
    {
        return $this->isOpen() && $this->firstApprovedBy !== null;
    }

    /** The web address of this request's page. */
    public function path(): string
    {
        return '/requests/' . $this->id;
    }

    /** The plant's public ID, e.g. SARR-000017. */
    public function plantCode(): string
    {
        return RecordCode::format(Plant::CODE_PREFIX, $this->plantId);
    }

    public function isOpen(): bool
    {
        return $this->status === RequestStatus::Open;
    }
}
