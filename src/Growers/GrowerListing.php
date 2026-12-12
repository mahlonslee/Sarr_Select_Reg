<?php

declare(strict_types=1);

namespace SarrSelectReg\Growers;

/**
 * One member as the Growers list and their own page show them (DECISIONS
 * D149 choice 6, D151).
 *
 * It holds only what every visitor may read. The email address is never
 * here, and a location the member keeps private is dropped in fromRow(), so
 * a template cannot show it by mistake.
 */
final class GrowerListing
{
    public function __construct(
        /** The member's number (users.id), which their own page's address uses (path()). */
        public readonly int $id,
        public readonly string $displayName,
        /** Where they grow, or null when they have not said or do not show it. */
        public readonly ?string $location,
        /** Their growing zone, or null when they have not said or do not show where they grow. */
        public readonly ?string $growingZone,
        /** When the account was made, as stored (UTC). */
        public readonly string $joinedAt,
        /** Crosses, Seed Crosses, Growouts and plant records they added (removed plants left out). */
        public readonly int $records,
        /** Plants they hold now with their name shown (D40). */
        public readonly int $holdings,
        /** Their notes and grow reports that everyone may read under their name, those about an ended holding left out (D161 point 8). */
        public readonly int $reports,
        /** Their photos that everyone may see under their name, those about an ended holding left out. */
        public readonly int $photos,
        /** How many reports their own page lists: $reports and those about ended holdings. */
        public readonly int $reportsListed,
        /** How many photos their own page lists: $photos and those about ended holdings. */
        public readonly int $photosListed
    ) {
    }

    /**
     * @param array<string, mixed> $row a row from GrowerRepository::listed() or find(); only
     *                                  find() gives reports_listed and photos_listed
     */
    public static function fromRow(array $row): self
    {
        // My account says of the zone "Shown together with your location",
        // so the one switch (users.show_location) hides both (D151).
        $shown = (bool) $row['show_location'];

        return new self(
            (int) $row['id'],
            (string) $row['display_name'],
            $shown ? self::textOrNull($row['location']) : null,
            $shown ? self::textOrNull($row['growing_zone']) : null,
            (string) $row['created_at'],
            (int) $row['records'],
            (int) $row['holdings'],
            (int) $row['reports'],
            (int) $row['photos'],
            (int) ($row['reports_listed'] ?? $row['reports']),
            (int) ($row['photos_listed'] ?? $row['photos'])
        );
    }

    /** The web address of this member's own page. */
    public function path(): string
    {
        return self::pathOf($this->id);
    }

    /** The address of the page of the member with this number; it answers "not found" unless they are listed. */
    public static function pathOf(int $userId): string
    {
        return '/growers/' . $userId;
    }

    /** The month the member joined, e.g. "March 2025" (counted in UTC). */
    public function joinedMonth(): string
    {
        return gmdate('F Y', (int) strtotime($this->joinedAt . ' UTC'));
    }

    private static function textOrNull(mixed $value): ?string
    {
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }
}
