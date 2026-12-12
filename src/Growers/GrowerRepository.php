<?php

declare(strict_types=1);

namespace SarrSelectReg\Growers;

use SarrSelectReg\Collections\GrowerCopyRepository;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Photos\PhotoListRepository;
use SarrSelectReg\Reports\ReportRepository;

/**
 * The SQL behind the Growers pages: which members are listed, how many
 * public things each has under their name, and the records a member added.
 *
 * The rule "has something public under their name" (D149 choice 4, D151) is
 * written once, as four pieces of SQL that each pick one kind of public
 * thing of the member in the row at hand (u): RECORDS, HOLDINGS, REPORTS
 * and PHOTOS. A member is listed when any of the four finds a row (LISTED),
 * and the four numbers a row shows count the same four (COLUMNS), with one
 * exception: a report or photo about a holding that has ended stays listed
 * on the member's page but no longer counts in their numbers (D161 point 8,
 * NOT_ENDED). A member whose only public things are of that kind is still
 * listed, with numbers of 0 for them.
 *
 * A member's own page (/growers/<number>) lists what those numbers count.
 * Each list reads by the same rule as its number: ADDED here,
 * GrowerCopyRepository::HELD_UNDER_NAME, ReportRepository::UNDER_AUTHORS_NAME
 * and PhotoListRepository::UNDER_UPLOADERS_NAME.
 *
 * Every question is asked one member at a time and answered from an index on
 * the member's id (migration 0035), so its cost follows what that member
 * has, not how much the whole site holds.
 */
final class GrowerRepository
{
    /**
     * Every record someone added, one row each: its kind (an AddedKind), its
     * id, who added it and when. Each record's page says "Added by", so these
     * are public; a removed plant is left out, as in every list. Seed Crosses
     * and Growouts are counted for the member who entered them, not for the
     * member named as their maker or grower (D151).
     */
    private const ADDED = "
        SELECT 'directional_cross' AS kind, id, created_by, created_at FROM directional_crosses
        UNION ALL
        SELECT 'seed_cross', id, created_by, created_at FROM seed_crosses
        UNION ALL
        SELECT 'growout', id, created_by, created_at FROM growouts
        UNION ALL
        SELECT 'plant', id, created_by, created_at FROM plants WHERE deleted_at IS NULL";

    /*
     * The four kinds of public thing under the name of member u, each as the
     * FROM and WHERE of a query: put "SELECT COUNT(*)" before it for the
     * number, or wrap it in EXISTS for "has any".
     *
     * Why each is already public:
     *   RECORDS   a Directional Cross, Seed Cross, Growout or plant record
     *             they added (ADDED).
     *   HOLDINGS  a plant they hold now, with their name shown (D40), that is
     *             not removed (GrowerCopyRepository::HELD_UNDER_NAME).
     *   REPORTS   a report of theirs every visitor may read under their name
     *             (ReportRepository::UNDER_AUTHORS_NAME).
     *   PHOTOS    a photo of theirs every visitor may see under their name
     *             (PhotoListRepository::UNDER_UPLOADERS_NAME).
     * A report or photo about a holding that hides its name is shown as by
     * "a member" (ReportReader, PhotoReader), so it is not under the member's
     * name and is not counted; nor is one about a removed plant.
     *
     * The aliases r, ph, c and p are the ones those rules use. The condition
     * on the member comes first in each, so SQLite starts from the index on
     * the member's id.
     */
    private const RECORDS = ' FROM (' . self::ADDED . ') a WHERE a.created_by = u.id';

    private const HOLDINGS = '
          FROM grower_copies c
          JOIN plants p ON p.id = c.plant_id
         WHERE c.user_id = u.id AND ' . GrowerCopyRepository::HELD_UNDER_NAME;

    private const REPORTS = '
          FROM reports r
          LEFT JOIN grower_copies c ON c.id = r.grower_copy_id
          LEFT JOIN plants p ON p.id = c.plant_id
         WHERE r.created_by = u.id AND ' . ReportRepository::UNDER_AUTHORS_NAME;

    private const PHOTOS = "
          FROM photos ph
          LEFT JOIN reports r ON ph.entity_type = 'report' AND r.id = ph.entity_id
          LEFT JOIN grower_copies c
                 ON c.id = CASE WHEN ph.entity_type = 'grower_copy' THEN ph.entity_id ELSE r.grower_copy_id END
          LEFT JOIN plants p ON p.id = c.plant_id
         WHERE ph.uploaded_by = u.id AND " . PhotoListRepository::UNDER_UPLOADERS_NAME;

    /**
     * Added to REPORTS and PHOTOS for the numbers only: leave out a report or
     * photo about a holding (c) that has ended (D161 point 8). One that is not
     * about a holding has no c.
     */
    private const NOT_ENDED = ' AND (c.id IS NULL OR c.ended_date IS NULL)';

    /**
     * Who may be listed at all: an account that can sign in (approved and not
     * blocked, D148) and has not switched the listing off on My account.
     */
    private const LISTABLE = "u.is_blocked = 0 AND u.approval = 'approved' AND u.list_on_growers = 1";

    /**
     * The condition that makes member u a listed one: listable, and with at
     * least one public thing under their name. The kinds are asked in the
     * order that is cheapest to answer; the first that finds a row settles it.
     */
    private const LISTED = self::LISTABLE . '
           AND (EXISTS (SELECT 1' . self::RECORDS . ')
             OR EXISTS (SELECT 1' . self::HOLDINGS . ')
             OR EXISTS (SELECT 1' . self::REPORTS . ')
             OR EXISTS (SELECT 1' . self::PHOTOS . '))';

    /**
     * What a row of the list, and the top of a member's own page, is built
     * from (GrowerListing::fromRow()): the member (u) and their four numbers.
     */
    private const COLUMNS = 'SELECT u.id, u.display_name, u.location, u.show_location, u.growing_zone, u.created_at,
                (SELECT COUNT(*)' . self::RECORDS . ') AS records,
                (SELECT COUNT(*)' . self::HOLDINGS . ') AS holdings,
                (SELECT COUNT(*)' . self::REPORTS . self::NOT_ENDED . ') AS reports,
                (SELECT COUNT(*)' . self::PHOTOS . self::NOT_ENDED . ') AS photos';

    /**
     * Added to COLUMNS for a member's own page: how many reports and photos
     * its sections list, those about ended holdings included (D161 point 8),
     * for their "Show more".
     */
    private const LISTED_COUNTS = ',
                (SELECT COUNT(*)' . self::REPORTS . ') AS reports_listed,
                (SELECT COUNT(*)' . self::PHOTOS . ') AS photos_listed';

    /** The order of the list: by name, capitals ignored. */
    private const BY_NAME = ' ORDER BY u.display_name COLLATE NOCASE, u.id';

    public function __construct(private readonly Database $db)
    {
    }

    /**
     * How many members are listed.
     *
     * @param string $search part of a display name; '' for everyone
     */
    public function countListed(string $search): int
    {
        [$named, $params] = self::named($search);

        return (int) $this->db->fetchValue('SELECT COUNT(*) FROM users u WHERE ' . self::LISTED . $named, $params);
    }

    /**
     * One page of the listed members, by name (capitals ignored).
     *
     * The page's members are picked first, in the inner query, and the four
     * numbers are counted for those only: counting them for every member to
     * show fifty would read most of the database.
     *
     * The rows carry users.location and users.show_location as stored:
     * GrowerListing::fromRow() decides what of them is shown.
     *
     * @param string $search part of a display name; '' for everyone
     * @return list<array<string, mixed>>
     */
    public function listed(string $search, int $limit, int $offset): array
    {
        [$named, $params] = self::named($search);

        return $this->db->fetchAll(
            self::COLUMNS . '
               FROM (SELECT u.* FROM users u WHERE ' . self::LISTED . $named . self::BY_NAME . ' LIMIT ? OFFSET ?) u'
            . self::BY_NAME,
            [...$params, $limit, $offset]
        );
    }

    /**
     * One listed member, as listed() gives them; null for anyone who is not
     * listed (no such account, blocked, waiting, declined, switched off, or
     * with nothing public under their name).
     *
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array
    {
        return $this->db->fetchOne(
            self::COLUMNS . self::LISTED_COUNTS . ' FROM users u WHERE u.id = ? AND ' . self::LISTED,
            [$id]
        );
    }

    /**
     * Is this member listed? Then they have a page of their own that their
     * name elsewhere on the site may link to (GrowerLinks).
     */
    public function isListed(int $id): bool
    {
        return $this->db->fetchValue('SELECT 1 FROM users u WHERE u.id = ? AND ' . self::LISTED, [$id]) !== null;
    }

    /**
     * The records a member added, newest first: what the "records" number
     * counts, read from the same ADDED.
     *
     * Each row carries what AddedRecord::fromRow() shows of the record: a
     * plant's name, and for a cross, Seed Cross or Growout the parents of its
     * Directional Cross (d), found through the Growout (g) and Seed Cross (s)
     * where the record is one of those.
     *
     * @return list<array<string, mixed>>
     */
    public function addedBy(int $userId, int $limit): array
    {
        return $this->db->fetchAll(
            "SELECT a.kind, a.id, a.created_at, p.name AS plant_name, d.pod_parent, d.pollen_parent, d.is_self
               FROM (" . self::ADDED . ") a
               LEFT JOIN plants p ON a.kind = 'plant' AND p.id = a.id
               LEFT JOIN growouts g ON a.kind = 'growout' AND g.id = a.id
               LEFT JOIN seed_crosses s ON s.id = CASE a.kind WHEN 'seed_cross' THEN a.id WHEN 'growout' THEN g.seed_cross_id END
               LEFT JOIN directional_crosses d ON d.id = CASE a.kind WHEN 'directional_cross' THEN a.id ELSE s.directional_cross_id END
              WHERE a.created_by = ?
              ORDER BY a.created_at DESC, a.kind, a.id DESC
              LIMIT ?",
            [$userId, $limit]
        );
    }

    /**
     * The condition that narrows the list to names holding $search, and its
     * value. The signs LIKE gives a meaning to (% and _) are searched for as
     * themselves.
     *
     * @return array{0: string, 1: list<string>}
     */
    private static function named(string $search): array
    {
        if ($search === '') {
            return ['', []];
        }

        return [" AND u.display_name LIKE ? ESCAPE '\\'", ['%' . addcslashes($search, '\\%_') . '%']];
    }
}
