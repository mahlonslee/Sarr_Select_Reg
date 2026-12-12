<?php

declare(strict_types=1);

namespace SarrSelectReg\Reports;

/**
 * The two labels a report can carry (DECISIONS D43). They are one kind of
 * record: a Note is anything, any time; a Grow report is a seasonal summary,
 * and is the one that covers a period and shows the owner's custom fields.
 * The label can be changed later, with a note in the change log (D56).
 *
 * The values are stored in reports.kind.
 */
enum ReportKind: string
{
    case Note = 'note';
    case GrowReport = 'grow_report';

    public function label(): string
    {
        return match ($this) {
            self::Note       => 'Note',
            self::GrowReport => 'Grow report',
        };
    }

    /** The form used in web addresses: 'grow-report'. */
    public function slug(): string
    {
        return str_replace('_', '-', $this->value);
    }

    /** The kind for an address slug; anything unknown is a Note. */
    public static function fromSlug(string $slug): self
    {
        return self::tryFrom(str_replace('-', '_', $slug)) ?? self::Note;
    }

    /** The other label: what "change the label" turns this one into. */
    public function other(): self
    {
        return $this === self::Note ? self::GrowReport : self::Note;
    }

    /** Only a grow report covers a period, with an optional end date (D55). */
    public function coversPeriod(): bool
    {
        return $this === self::GrowReport;
    }

    /** Only a grow report carries custom fields (D43). */
    public function hasCustomFields(): bool
    {
        return $this === self::GrowReport;
    }
}
