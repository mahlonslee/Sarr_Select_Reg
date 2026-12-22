<?php

declare(strict_types=1);

namespace SarrSelectReg\Core;

/**
 * Public record IDs such as DC-000004: a prefix, a hyphen and the database id
 * padded to six digits.
 *
 * The code is worked out from the id rather than stored, so the two can never
 * disagree. Prefixes (docs/DECISIONS.md, D4, D246): SARR plant, DC directional cross,
 * SC seed cross, GO growout, CV cultivar.
 */
final class RecordCode
{
    /** 'DC', 4 -> 'DC-000004' */
    public static function format(string $prefix, int $id): string
    {
        return sprintf('%s-%06d', $prefix, $id);
    }

    /**
     * The id in a code, or null when the text is not a code with this prefix.
     * Forgiving about case and leading zeros: 'dc-4' and 'DC-000004' both give 4.
     */
    public static function parse(string $prefix, string $code): ?int
    {
        if (!preg_match('/\A' . preg_quote($prefix, '/') . '-(\d{1,9})\z/i', trim($code), $match)) {
            return null;
        }
        $id = (int) $match[1];

        return $id > 0 ? $id : null;
    }
}
