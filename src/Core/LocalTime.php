<?php

declare(strict_types=1);

namespace SarrSelectReg\Core;

/**
 * Shows stored UTC times in one person's time zone (DECISIONS D13).
 *
 * The database keeps every time in UTC as 'YYYY-MM-DD HH:MM:SS' (see Clock).
 * Templates reach this through View::localDate() and View::localDateTime(), or
 * View::isoDateTime() in the change log and the backups.
 * Which zone is used: the signed-in person's choice on My account, otherwise
 * the site default (config app.display_timezone).
 */
final class LocalTime
{
    private readonly \DateTimeZone $zone;

    /** @throws \InvalidArgumentException when $zoneName is not a known time zone */
    public function __construct(string $zoneName)
    {
        if (!self::isKnownZone($zoneName)) {
            throw new \InvalidArgumentException("Unknown time zone '$zoneName'.");
        }
        $this->zone = new \DateTimeZone($zoneName);
    }

    /** Is this one of the time zone names PHP knows, such as 'Europe/London'? ('UTC' counts.) */
    public static function isKnownZone(string $zoneName): bool
    {
        return in_array($zoneName, \DateTimeZone::listIdentifiers(), true);
    }

    /**
     * Every time zone name, grouped by the part before the first slash, for a
     * choice list. 'UTC' is in its own group.
     *
     * @return array<string, list<string>> e.g. ['America' => ['America/Adak', ...], ...]
     */
    public static function zonesByRegion(): array
    {
        $groups = [];
        foreach (\DateTimeZone::listIdentifiers() as $name) {
            $region = str_contains($name, '/') ? strstr($name, '/', true) : $name;
            $groups[$region][] = $name;
        }

        return $groups;
    }

    public function zoneName(): string
    {
        return $this->zone->getName();
    }

    /**
     * A stored UTC time as a local date for people to read, e.g. 'Dec 5, 2026': the style of
     * every date the site shows (D185), and of the dates typed with a record (PartialDate).
     */
    public function date(string $utc): string
    {
        return $this->toLocal($utc)->format('M j, Y');
    }

    /**
     * A stored UTC time as a local month for people to read, e.g. 'Dec 2026': for a
     * column where the day would only take room, such as "Added" in the Plants list.
     */
    public function month(string $utc): string
    {
        return $this->toLocal($utc)->format('M Y');
    }

    /** A stored UTC time as a local date and time for people to read, e.g. 'Dec 5, 2026, 10:30 AM PST'. */
    public function dateTime(string $utc): string
    {
        return $this->toLocal($utc)->format('M j, Y, g:i A T');
    }

    /**
     * A stored UTC time as a local date written YYYY-MM-DD, e.g. '2026-12-05': for code
     * that reads the date's parts, such as a form filled in with today's date.
     */
    public function isoDate(string $utc): string
    {
        return $this->toLocal($utc)->format('Y-m-d');
    }

    /**
     * A stored UTC time as a local date and time written YYYY-MM-DD HH:MM, e.g.
     * '2026-12-05 10:30 PST'. Only the change log and the Admin's backups use it
     * (D185): they are records an Admin reads down and compares, where a date
     * that sorts as text is clearer.
     */
    public function isoDateTime(string $utc): string
    {
        return $this->toLocal($utc)->format('Y-m-d H:i T');
    }

    /**
     * The stored UTC time at which a local day begins, e.g. '2026-12-05' in
     * Los Angeles gives '2026-12-05 08:00:00'. With $daysLater = 1 it is the
     * start of the day after, which is where a range that includes the day ends.
     * Null when the text is not a real date written YYYY-MM-DD.
     */
    public function startOfDayUtc(string $localDate, int $daysLater = 0): ?string
    {
        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $localDate, $this->zone);
        // 2026-02-31 is read as 3 March, so the date is checked by writing it out again.
        if ($day === false || $day->format('Y-m-d') !== $localDate) {
            return null;
        }

        return $day->modify('+' . $daysLater . ' day')->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    private function toLocal(string $utc): \DateTimeImmutable
    {
        $time = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $utc, new \DateTimeZone('UTC'));
        if ($time === false) {
            throw new \InvalidArgumentException("Not a stored UTC time: '$utc'.");
        }

        return $time->setTimezone($this->zone);
    }
}
