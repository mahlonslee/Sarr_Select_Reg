<?php

declare(strict_types=1);

namespace SarrSelectReg\Photos;

use SarrSelectReg\Core\PartialDate;
use SarrSelectReg\Core\RecordCode;
use SarrSelectReg\Crosses\Growout;
use SarrSelectReg\Plants\Plant;

/**
 * One photo, as read from the database (DECISIONS D44-D50, D60).
 *
 * Read-only. Changes go through PhotoService. The two image files are found
 * through PhotoStorage, by $fileName.
 *
 * What the photo is attached to is joined in as far as the rules need it:
 * the report's privacy (for a photo of a report), and the grower copy's
 * holder and plant (for a photo of a copy, or of a report about a copy).
 */
final class Photo
{
    /** The side of a thumbnail, which is square, in pixels (D46, D51). */
    public const THUMB_MAX = 400;

    /** For this many days after upload a photo counts as new (D73). */
    public const NEW_DAYS = 14;

    public function __construct(
        public readonly int $id,
        public readonly PhotoSubject $subject,
        /** The id of the grower copy, report or Growout it is attached to. */
        public readonly int $subjectId,
        /** Copy photos only: the one clone of the copy it shows, when marked (D60). */
        public readonly ?int $cloneId,
        public readonly ?string $cloneLabel,
        public readonly string $fileName,
        /** Size of the display copy, in pixels. */
        public readonly int $width,
        public readonly int $height,
        public readonly bool $watermarked,
        public readonly ?string $caption,
        public readonly ?PartialDate $takenDate,
        public readonly bool $isPublic,
        public readonly ?string $removedAt,
        public readonly int $uploadedBy,
        public readonly string $uploaderName,
        public readonly string $createdAt,
        /** Report photos only: false when the report is private or a draft. */
        public readonly bool $reportPublic,
        /** Report photos only: true when the report is a draft, which only its author reads (D58). */
        public readonly bool $reportDraft,
        /** Report photos only: true when the report has been struck out. */
        public readonly bool $reportStruck,
        public readonly ?int $reportAuthorId,
        /** The grower copy it belongs to, directly or through a report about that copy. */
        public readonly ?int $copyId,
        /** The Growout it belongs to, directly or through a report about that Growout. */
        public readonly ?int $growoutId,
        /** False when the copy's holder keeps their name off the plant's page (D40). */
        public readonly bool $holderShown,
        /** True when the plant of that copy has been removed (D27). */
        public readonly bool $plantRemoved,
        /** The plant of that copy. */
        public readonly ?int $plantId = null,
        /** How many members voted for it (D49). */
        public readonly int $votes = 0,
        /** How many times its page was opened by someone other than its uploader (D73). */
        public readonly int $views = 0,
        /** The square the thumbnail shows, once framed (D51): centre across and down (0 to 1), and zoom (1 to 4). */
        public readonly ?float $frameX = null,
        public readonly ?float $frameY = null,
        public readonly ?float $frameZoom = null,
        /** The name drawn into the picture as a watermark, as it was at upload; null when it has none (D78). */
        public readonly ?string $watermarkName = null
    ) {
    }

    /** @param array<string, mixed> $row read with PhotoSql::SELECT (with the joined columns) */
    public static function fromRow(array $row): self
    {
        $text = static fn (string $column): ?string => $row[$column] !== null ? (string) $row[$column] : null;
        $number = static fn (string $column): ?int => $row[$column] !== null ? (int) $row[$column] : null;

        return new self(
            (int) $row['id'],
            PhotoSubject::from((string) $row['entity_type']),
            (int) $row['entity_id'],
            $number('clone_id'),
            $text('clone_label'),
            (string) $row['file_name'],
            (int) $row['width'],
            (int) $row['height'],
            (bool) $row['watermarked'],
            $text('caption'),
            $row['taken_date'] !== null
                ? PartialDate::fromStored((string) $row['taken_date'], (bool) $row['taken_date_approx'])
                : null,
            (bool) $row['is_public'],
            $text('removed_at'),
            (int) $row['uploaded_by'],
            (string) $row['uploader_name'],
            (string) $row['created_at'],
            // A photo that is not of a report has no report to hide it.
            $row['report_public'] === null || (bool) $row['report_public'],
            (bool) $row['report_draft'],
            $row['report_struck_at'] !== null,
            $number('report_author'),
            $number('copy_id'),
            $number('growout_id'),
            $row['holder_shown'] === null || (bool) $row['holder_shown'],
            $row['plant_deleted_at'] !== null,
            $number('plant_id'),
            (int) ($row['votes'] ?? 0),
            (int) ($row['view_count'] ?? 0),
            isset($row['frame_x']) ? (float) $row['frame_x'] : null,
            isset($row['frame_y']) ? (float) $row['frame_y'] : null,
            isset($row['frame_zoom']) ? (float) $row['frame_zoom'] : null,
            (bool) $row['watermarked'] ? (string) ($row['watermark_name'] ?? $row['uploader_name']) : null
        );
    }

    /** True once the photo has been taken down: its files are gone (D50). */
    public function isRemoved(): bool
    {
        return $this->removedAt !== null;
    }

    /**
     * True for the first NEW_DAYS days after upload: what the order of D73
     * calls new (PhotoReader::order()). The "new" tag a member sees is
     * another rule, PhotoReader::isNewTo() (D182). $now and createdAt are
     * UTC, "YYYY-MM-DD HH:MM:SS".
     */
    public function isNew(string $now): bool
    {
        return strtotime($now . ' UTC') - strtotime($this->createdAt . ' UTC') <= self::NEW_DAYS * 86400;
    }

    /**
     * The moment from which an upload counts as new at $now, in the form
     * created_at is stored in: the same line isNew() draws, for SQL.
     */
    public static function newSince(string $now): string
    {
        return gmdate('Y-m-d H:i:s', strtotime($now . ' UTC') - self::NEW_DAYS * 86400);
    }

    /** The photo's own page: the picture large, with its details and the vote button. */
    public function viewPath(): string
    {
        return '/photos/' . $this->id . '/view';
    }

    /**
     * What to add to the thumbnail's address so a browser fetches it again
     * after it was framed anew, instead of showing the one it kept.
     *
     * @return array<string, string>
     */
    public function thumbQuery(): array
    {
        return $this->frameX === null ? [] : ['f' => substr(md5($this->frameX . '/' . $this->frameY . '/' . $this->frameZoom), 0, 8)];
    }

    /** The public ID of the plant it shows, e.g. SARR-000017, or null for a Growout's photo. */
    public function plantCode(): ?string
    {
        return $this->plantId === null ? null : RecordCode::format(Plant::CODE_PREFIX, $this->plantId);
    }

    /** The address of the display copy (an image file, sent by PhotoController). */
    public function path(): string
    {
        return '/photos/' . $this->id;
    }

    public function thumbPath(): string
    {
        return '/photos/' . $this->id . '/thumb';
    }

    public function editPath(): string
    {
        return '/photos/' . $this->id . '/edit';
    }

    /** The page the photo is shown on and returned to: its copy's, or its Growout's. */
    public function parentPath(): string
    {
        return $this->copyId !== null
            ? '/copies/' . $this->copyId
            : '/growouts/' . RecordCode::format(Growout::CODE_PREFIX, (int) $this->growoutId);
    }

    /**
     * The side of the thumbnail, which is square, for the width and height of
     * its <img>. A zoomed-in thumbnail of a small photo is smaller than
     * THUMB_MAX, because a thumbnail is never enlarged (ImageResizer::square()).
     */
    public function thumbSide(): int
    {
        return max(1, min(self::THUMB_MAX, (int) round(min($this->width, $this->height) / ($this->frameZoom ?? 1.0))));
    }

    /**
     * Scale a size down, never up, so its longest side is at most $max.
     *
     * @return array{0: int, 1: int} [width, height]
     */
    public static function fit(int $width, int $height, int $max): array
    {
        $longest = max($width, $height);
        if ($longest <= $max) {
            return [$width, $height];
        }

        return [max(1, (int) round($width * $max / $longest)), max(1, (int) round($height * $max / $longest))];
    }

    /** Words for a screen reader and for when the image does not load. */
    public function altText(): string
    {
        return $this->caption ?? 'Photo by ' . ($this->holderShown ? $this->uploaderName : 'a member');
    }
}
