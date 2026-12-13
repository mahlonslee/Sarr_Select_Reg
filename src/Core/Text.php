<?php

declare(strict_types=1);

namespace SarrSelectReg\Core;

/**
 * Text helpers shared by the whole site.
 *
 * Tidying of text a person typed, before it is checked and saved. Two kinds,
 * and every service uses one of them rather than writing it out again:
 *
 * - oneLine(): for a name, a caption, a short reason; anything shown on a
 *   single line.
 * - manyLines(): for a longer text whose line breaks mean something, such as
 *   the reason for a request.
 *
 * Neither checks anything (empty, too long): that is the service's rule.
 *
 * And one for showing: number(), a count as people read it ("10,000"), so
 * every page writes its counts the same way (D180).
 */
final class Text
{
    /** Outer spaces removed; every run of spaces, tabs and line breaks becomes one space. */
    public static function oneLine(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /** Outer spaces removed and line breaks made the same (\n); the text may have several lines. */
    public static function manyLines(string $text): string
    {
        return trim(str_replace(["\r\n", "\r"], "\n", $text));
    }

    /**
     * A whole number as a person reads it, with a comma between each group of
     * three digits: 10000 gives "10,000", -1234 gives "-1,234". For counts on
     * a page; an ID or a year is not a count and is written as it is.
     */
    public static function number(int $number): string
    {
        return number_format($number);
    }
}
