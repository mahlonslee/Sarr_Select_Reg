<?php

declare(strict_types=1);

namespace SarrSelectReg\Photos;

use SarrSelectReg\Core\SiteSecret;
use SarrSelectReg\Users\User;

/**
 * Decides whether an opening of a photo's page counts as a view (D73, D135).
 *
 * The rules:
 * - The uploader looking at their own photo is not counted (D73).
 * - A known bot (a search engine's crawler, a link previewer, a script) is
 *   not counted. Bots are told by the browser's name, the User-Agent header:
 *   see BOT_WORDS. A request that sends no browser name at all is treated as
 *   a script, since every real browser sends one.
 * - Anyone else is counted once per photo per day. The day turns over at
 *   midnight Pacific time (D138, D161 point 1), not UTC: see dayOf(). "Anyone"
 *   is the member when signed in, otherwise
 *   the visitor's IP address. So a member is counted once a day whatever
 *   device they use, and the same person signed out and then signed in is
 *   counted twice.
 *
 * No address is stored. A visitor is remembered for the day as a hash of
 * their address and the day, made with the site secret (HMAC-SHA-256), the
 * way Core\RateLimiter keeps its keys. Because the day is hashed in, one
 * address has a different key each day.
 *
 * The rows that remember who was counted are in the table photo_views
 * (migration 0031); PhotoRepository::addViewOnce() writes them and clears
 * the rows of earlier days.
 */
final class PhotoViewCounter
{
    /**
     * Words that mark a browser's name as a bot's, in lower case. A name that
     * contains any of them is not counted. The general words catch most
     * crawlers ("Googlebot", "bingbot", "AhrefsBot", "YandexBot", "GPTBot",
     * "Baiduspider", "Yahoo! Slurp"); the rest are link previewers,
     * monitoring services and scripts that do not use those words.
     * Add to the list as new ones turn up in the server's log.
     */
    private const BOT_WORDS = [
        'bot', 'crawl', 'spider', 'slurp',
        'facebookexternalhit', 'whatsapp', 'preview', 'embedly',
        'pingdom', 'uptime', 'monitor', 'lighthouse', 'headless',
        'curl', 'wget', 'python', 'java/', 'go-http-client', 'okhttp', 'libwww', 'httpclient', 'scrapy',
    ];

    /** The time zone whose midnight starts a new view day (D161 point 1). */
    public const DAY_TIME_ZONE = 'America/Los_Angeles';

    /** @param string $secret the site secret, 'security.secret' in the config */
    public function __construct(private readonly PhotoRepository $photos, private readonly string $secret)
    {
    }

    /**
     * Count this opening of the photo's page, if it is one that counts.
     *
     * @param string $address the visitor's IP address (Request::clientIp()); hashed, never stored
     * @param string $browser the browser's name (the User-Agent header); '' when none was sent
     * @param string $day     the view day, 'YYYY-MM-DD', from dayOf()
     * @return bool true when the photo's view count went up
     */
    public function count(Photo $photo, ?User $viewer, string $address, string $browser, string $day): bool
    {
        if ($viewer?->id === $photo->uploadedBy || self::isBot($browser)) {
            return false;
        }

        return $this->photos->addViewOnce($photo->id, $this->visitorKey($viewer, $address, $day), $day);
    }

    /**
     * The view day of a UTC time from the database's clock: the date in
     * Pacific time (summer time included), e.g. '2026-12-10 07:59:59' UTC is
     * '2026-12-09'.
     *
     * @param string $utcTime 'YYYY-MM-DD HH:MM:SS', UTC (Core\Clock::now())
     * @return string 'YYYY-MM-DD'
     */
    public static function dayOf(string $utcTime): string
    {
        return (new \DateTimeImmutable($utcTime, new \DateTimeZone('UTC')))
            ->setTimezone(new \DateTimeZone(self::DAY_TIME_ZONE))
            ->format('Y-m-d');
    }

    /** Is this browser name a known bot's, or missing? */
    public static function isBot(string $browser): bool
    {
        $name = strtolower(trim($browser));
        if ($name === '') {
            return true;
        }
        foreach (self::BOT_WORDS as $word) {
            if (str_contains($name, $word)) {
                return true;
            }
        }

        return false;
    }

    /**
     * What stands for the viewer in photo_views.visitor_key. The two kinds
     * have their own prefix, so a member's id can never equal a visitor's hash.
     *
     * @throws \RuntimeException when a visitor's address has to be hashed and
     *                           the site secret is missing or too short: the
     *                           same rule as Core\RateLimiter, so the site
     *                           never stores a hash anyone could reverse
     */
    private function visitorKey(?User $viewer, string $address, string $day): string
    {
        if ($viewer !== null) {
            return 'member:' . $viewer->id;
        }
        SiteSecret::assertLongEnough($this->secret);

        return 'visitor:' . hash_hmac('sha256', strtolower(trim($address)) . '|' . $day, $this->secret);
    }
}
