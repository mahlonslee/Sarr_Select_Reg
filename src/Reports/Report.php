<?php

declare(strict_types=1);

namespace SarrSelectReg\Reports;

use SarrSelectReg\Core\PartialDate;
use SarrSelectReg\Core\RecordCode;
use SarrSelectReg\Crosses\Growout;
use SarrSelectReg\Plants\Plant;

/**
 * One note or grow report, as read from the database: a dated entry about a
 * grower copy or about a Growout (DECISIONS D42-D44, D55-D58).
 *
 * Read-only. Changes go through ReportService.
 *
 * For a report about a copy, the copy's holder, whether the holder is named,
 * and its plant are joined in, so a list can link to them and can keep an
 * unnamed holder unnamed.
 */
final class Report
{
    public function __construct(
        public readonly int $id,
        public readonly ?int $growerCopyId,
        public readonly ?int $growoutId,
        public readonly ReportKind $kind,
        /** The date it is about; for a grow report, the start of its period. */
        public readonly PartialDate $reportDate,
        /** The end of a grow report's period, or null when reportDate alone is the period (D55). */
        public readonly ?PartialDate $endDate,
        public readonly ?string $body,
        public readonly ReportVisibility $visibility,
        public readonly ?string $struckAt,
        public readonly ?string $struckByName,
        public readonly ?string $struckReason,
        public readonly int $createdBy,
        public readonly string $authorName,
        public readonly string $createdAt,
        public readonly ?string $updatedAt,
        /** Copy reports only: the plant the copy is of. */
        public readonly ?int $plantId,
        /** Copy reports only: true when the plant record has been removed (D27). */
        public readonly bool $plantRemoved,
        /** Copy reports only: the member who holds the copy. */
        public readonly ?int $holderId,
        /** False when the copy's holder keeps their name off the plant's page (D40). */
        public readonly bool $holderShown
    ) {
    }

    /** @param array<string, mixed> $row from ReportRepository (with the copy, plant and user names joined in) */
    public static function fromRow(array $row): self
    {
        $text = static fn (string $column): ?string => $row[$column] !== null ? (string) $row[$column] : null;
        $number = static fn (string $column): ?int => $row[$column] !== null ? (int) $row[$column] : null;

        return new self(
            (int) $row['id'],
            $number('grower_copy_id'),
            $number('growout_id'),
            ReportKind::from((string) $row['kind']),
            PartialDate::fromStored((string) $row['report_date'], (bool) $row['report_date_approx']),
            $row['report_end_date'] !== null
                ? PartialDate::fromStored((string) $row['report_end_date'], (bool) $row['report_end_date_approx'])
                : null,
            $text('body'),
            ReportVisibility::fromFlags((bool) $row['is_public'], (bool) $row['is_draft']),
            $text('struck_at'),
            $text('struck_by_name'),
            $text('struck_reason'),
            (int) $row['created_by'],
            (string) $row['author_name'],
            (string) $row['created_at'],
            $text('updated_at'),
            $number('plant_id'),
            $row['plant_deleted_at'] !== null,
            $number('holder_id'),
            // A Growout report has no holder to hide.
            $row['holder_shown'] === null || (bool) $row['holder_shown']
        );
    }

    public function isAboutCopy(): bool
    {
        return $this->growerCopyId !== null;
    }

    /** "Jun 2026", or "Mar 2026 – Oct 2026" for a grow report with an end date. */
    public function period(): string
    {
        return $this->reportDate->format() . ($this->endDate !== null ? ' – ' . $this->endDate->format() : '');
    }

    public function isPublic(): bool
    {
        return $this->visibility === ReportVisibility::Public;
    }

    /** A draft is read by its author only (D58). */
    public function isDraft(): bool
    {
        return $this->visibility === ReportVisibility::Draft;
    }

    public function isStruck(): bool
    {
        return $this->struckAt !== null;
    }

    /** The page the report is shown on and returned to: its copy's, or its Growout's. */
    public function parentPath(): string
    {
        return $this->growerCopyId !== null
            ? '/copies/' . $this->growerCopyId
            : '/growouts/' . RecordCode::format(Growout::CODE_PREFIX, (int) $this->growoutId);
    }

    /** The public ID of the record the report is about: the copy's plant (SARR-000017) or the Growout (GO-000004). */
    public function subjectCode(): string
    {
        return $this->plantCode() ?? RecordCode::format(Growout::CODE_PREFIX, (int) $this->growoutId);
    }

    public function editPath(): string
    {
        return '/reports/' . $this->id . '/edit';
    }

    /** Copy reports only: the plant's public ID, e.g. SARR-000017. */
    public function plantCode(): ?string
    {
        return $this->plantId === null ? null : RecordCode::format(Plant::CODE_PREFIX, $this->plantId);
    }
}
