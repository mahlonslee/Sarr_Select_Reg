<?php

declare(strict_types=1);

namespace SarrSelectReg\Core;

/**
 * The rules for the site secret ('security.secret' in the config).
 *
 * The secret keys the hashes that stand in for email and IP addresses
 * (Core\RateLimiter, Photos\PhotoViewCounter). There are two rules:
 *
 *   - assertLongEnough(): the least any computer must have before such a hash
 *     is made. A development PC only has to pass this one.
 *   - weakness(): the stricter rule a public host must pass before the site
 *     starts at all (Core\Environment::startupProblems()).
 *
 * Nothing here ever puts the secret itself into a message.
 */
final class SiteSecret
{
    /** Shortest secret accepted: 32 characters (16 random bytes as hex). */
    public const MIN_LENGTH = 32;

    /**
     * Fewest different characters a public host's secret may have. Random hex
     * of 32 characters or more has well over this; "aaaa..." or a repeated
     * word has fewer.
     */
    public const MIN_DIFFERENT_CHARACTERS = 8;

    /**
     * Stop when the secret is missing or too short to key a hash with.
     *
     * @throws \RuntimeException saying what to set, never the secret itself
     */
    public static function assertLongEnough(string $secret): void
    {
        if (strlen($secret) < self::MIN_LENGTH) {
            throw new \RuntimeException(
                "Set 'security.secret' in config/config.local.php to a random text of at least "
                . self::MIN_LENGTH . ' characters (see config/config.local.example.php).'
            );
        }
    }

    /**
     * Why this secret is too weak for a public host, or null when it is fine.
     */
    public static function weakness(string $secret): ?string
    {
        if ($secret === '') {
            return 'it is not set';
        }
        if (strlen($secret) < self::MIN_LENGTH) {
            return 'it is shorter than ' . self::MIN_LENGTH . ' characters';
        }
        if (count(array_unique(str_split($secret))) < self::MIN_DIFFERENT_CHARACTERS) {
            return 'it repeats too few different characters to be random';
        }

        return null;
    }
}
