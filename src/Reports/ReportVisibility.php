<?php

declare(strict_types=1);

namespace SarrSelectReg\Reports;

/**
 * Who may read a note or grow report (DECISIONS D44, D58):
 *
 *   Public   everyone
 *   Private  its author, Moderators and Admins
 *   Draft    its author only, until they make it private or public
 *
 * Stored as two flags, reports.is_public and reports.is_draft; a draft is
 * never public. The values here are the ones the form sends.
 */
enum ReportVisibility: string
{
    case Public = 'public';
    case PrivateToStaff = 'private';
    case Draft = 'draft';

    public function label(): string
    {
        return match ($this) {
            self::Public         => 'Public',
            self::PrivateToStaff => 'Private',
            self::Draft          => 'Draft',
        };
    }

    /** One line saying who reads it, for the form. */
    public function description(): string
    {
        return match ($this) {
            self::Public         => 'Everyone can read it.',
            self::PrivateToStaff => 'Only you, Moderators and Admins can read it.',
            self::Draft          => 'Only you can read it, until you change this.',
        };
    }

    /** What a form sent; anything unknown is Public, the default (D44). */
    public static function fromInput(mixed $value): self
    {
        return is_string($value) ? (self::tryFrom($value) ?? self::Public) : self::Public;
    }

    public static function fromFlags(bool $isPublic, bool $isDraft): self
    {
        return match (true) {
            $isDraft  => self::Draft,
            $isPublic => self::Public,
            default   => self::PrivateToStaff,
        };
    }
}
