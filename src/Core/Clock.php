<?php

declare(strict_types=1);

namespace SarrSelectReg\Core;

/**
 * The current time, in the one format the database uses everywhere:
 * UTC, 'YYYY-MM-DD HH:MM:SS'.
 */
final class Clock
{
    /** The current UTC time, e.g. '2026-12-05 18:30:00'. */
    public static function now(): string
    {
        return gmdate('Y-m-d H:i:s');
    }

    /** The UTC time a number of seconds ago, in the same format. */
    public static function secondsAgo(int $seconds): string
    {
        return gmdate('Y-m-d H:i:s', time() - $seconds);
    }
}
