<?php

declare(strict_types=1);

namespace SarrSelectReg\Core;

/**
 * Counts recent attempts of an action (failed sign-ins, registrations, ...) so
 * the site can refuse when there are too many in a short time.
 *
 * The key (an email address, or what Request::visitorKey() gives for a
 * visitor: their IPv4 address or IPv6 network) is never stored as the address
 * itself, only as a hash made with the site secret (HMAC-SHA-256).
 * A plain hash would not be enough: there are few enough IP addresses, and
 * email addresses are guessable enough, to try them all against a copy of the
 * database. With the secret, a copy of the database alone (a backup, the test
 * copy) does not give the addresses away; someone who also has the secret
 * (config/config.local.php) could still test guesses.
 *
 * Changing the secret makes earlier attempts uncountable, which only matters
 * for the hour or so the limits look back. Rows older than a day are removed.
 */
final class RateLimiter
{
    /** Shortest secret accepted; the rule itself is in Core\SiteSecret. */
    public const SECRET_MIN_LENGTH = SiteSecret::MIN_LENGTH;

    private const KEEP_SECONDS = 86400;

    /**
     * @param string $secret the site secret, 'security.secret' in the config
     * @throws \RuntimeException when the secret is missing or too short, so the
     *                           site never falls back to hashes anyone can reverse
     */
    public function __construct(private readonly Database $db, private readonly string $secret)
    {
        SiteSecret::assertLongEnough($secret);
    }

    /** Record one attempt of $action for $key. */
    public function hit(string $action, string $key): void
    {
        $this->db->insert('rate_limits', [
            'action'     => $action,
            'key_hash'   => $this->hash($key),
            'created_at' => Clock::now(),
        ]);

        $this->db->run('DELETE FROM rate_limits WHERE created_at < ?', [Clock::secondsAgo(self::KEEP_SECONDS)]);
    }

    /** True when $key already has $limit or more attempts of $action in the last $seconds. */
    public function tooMany(string $action, string $key, int $limit, int $seconds): bool
    {
        $count = (int) $this->db->fetchValue(
            'SELECT COUNT(*) FROM rate_limits WHERE action = ? AND key_hash = ? AND created_at >= ?',
            [$action, $this->hash($key), Clock::secondsAgo($seconds)]
        );

        return $count >= $limit;
    }

    /** Forget earlier attempts (e.g. failed sign-ins once the person signs in correctly). */
    public function clear(string $action, string $key): void
    {
        $this->db->run('DELETE FROM rate_limits WHERE action = ? AND key_hash = ?', [$action, $this->hash($key)]);
    }

    /** Capital letters and outer spaces do not make a different key. */
    private function hash(string $key): string
    {
        return hash_hmac('sha256', mb_strtolower(trim($key)), $this->secret);
    }
}
