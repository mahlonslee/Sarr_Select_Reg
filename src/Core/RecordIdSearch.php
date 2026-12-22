<?php

declare(strict_types=1);

namespace SarrSelectReg\Core;

/**
 * Search text that reads as a record ID, whole or in part (D171): digits
 * alone ("001", "17"), or a prefix with digits ("SARR-17", "dc 4"). A
 * record matches when its code contains the digits, so "001" finds
 * SARR-000001, SARR-001000 and DC-000010… The record whose number is the
 * digits ("001" is 1) is the exact match and is listed first.
 *
 * Without a prefix the text can name any kind of record; with one, only
 * that kind (covers()). A prefix with no digits is not an ID search.
 *
 * Only the text is read here. The SQL that compares a code is sqlMatch(),
 * so every repository compares in the same way as RecordCode::format()
 * writes the code.
 */
final class RecordIdSearch
{
    /** The prefixes of RecordCode (D4, D246): plant, Directional Cross, Seed Cross, Growout, cultivar. */
    public const PREFIXES = ['SARR', 'DC', 'SC', 'GO', 'CV'];

    /**
     * @param string|null $prefix one of PREFIXES, upper case, or null when only digits were typed
     * @param string      $digits the digits as typed, leading zeros kept ("001")
     */
    private function __construct(public readonly ?string $prefix, public readonly string $digits)
    {
    }

    /** The ID search the text asks for, or null when the text is not one. */
    public static function from(string $query): ?self
    {
        $prefixes = implode('|', self::PREFIXES);
        if (!preg_match('/\A\s*(?:(' . $prefixes . ')[\s-]*)?(\d{1,9})\s*\z/i', $query, $match)) {
            return null;
        }

        return new self($match[1] === '' ? null : strtoupper($match[1]), $match[2]);
    }

    /** True when records with this prefix ('SARR', 'DC', ...) can match. */
    public function covers(string $prefix): bool
    {
        return $this->prefix === null || $this->prefix === $prefix;
    }

    /** The record number the digits name ("001" is 1), or null for 0. */
    public function exactId(): ?int
    {
        $id = (int) $this->digits;

        return $id > 0 ? $id : null;
    }

    /** The full code of the exact match ('SARR-000001'), or null without a prefix or a number. */
    public function exactCode(): ?string
    {
        $id = $this->exactId();

        return $this->prefix === null || $id === null ? null : RecordCode::format($this->prefix, $id);
    }

    /**
     * True when a record's code ('DC-000001') is one the digits name exactly:
     * its number is theirs, and its kind is one the search covers.
     */
    public function isExactCode(string $code): bool
    {
        $id = $this->exactId();
        if ($id === null || !preg_match('/\A([A-Z]+)-/', $code, $match)) {
            return false;
        }

        return $this->covers($match[1]) && $code === RecordCode::format($match[1], $id);
    }

    /** The value for sqlMatch()'s placeholder: "contains the digits". Digits need no LIKE escaping. */
    public function likePattern(): string
    {
        return '%' . $this->digits . '%';
    }

    /**
     * SQL that is true when the record whose id is in $idColumn has a code
     * containing the digits, with one placeholder for likePattern().
     * printf('%06d') pads the id as RecordCode::format() does, so the
     * digits are compared with the number as it is shown.
     */
    public static function sqlMatch(string $idColumn): string
    {
        return "printf('%06d', $idColumn) LIKE ?";
    }
}
