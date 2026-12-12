<?php

declare(strict_types=1);

namespace SarrSelectReg\Photos;

/**
 * The SQL pieces the photo repositories share: what a photo row is read
 * with, and the conditions that pick the photos of some plants, Growouts or
 * crosses. Constants and string helpers only; no database, no rules.
 *
 * Used by PhotoRepository (the plain lists) and PhotoListRepository (the
 * lists a viewer may see). Who may see a photo is not here: its SQL form is
 * in PhotoListRepository, its rule in PhotoReader::canSee().
 */
final class PhotoSql
{
    /**
     * A photo with its uploader, its clone's label, its report's privacy, the
     * grower copy and plant it belongs to (directly, or through a report), its
     * number of votes (stored on the photo, migration 0043; see
     * PhotoVoteRepository::addVote()), and the Growout (g) and Seed Cross (s)
     * it descends from: its own Growout, or the one its plant was picked out of.
     * growout_id is only the Growout a photo or its report is filed under;
     * from_growout_id also follows a plant back to its Growout.
     */
    public const SELECT = "SELECT ph.*, up.display_name AS uploader_name, k.label AS clone_label,
            r.is_public AS report_public, COALESCE(r.is_draft, 0) AS report_draft,
            r.struck_at AS report_struck_at, r.created_by AS report_author,
            c.id AS copy_id, c.plant_id AS plant_id, c.show_holder AS holder_shown, p.deleted_at AS plant_deleted_at,
            CASE WHEN ph.entity_type = 'growout' THEN ph.entity_id ELSE r.growout_id END AS growout_id,
            ph.vote_count AS votes,
            g.id AS from_growout_id, g.seed_cross_id AS from_seed_cross_id,
            s.directional_cross_id AS directional_cross_id" . self::FROM;

    /** The joins that SELECT, the visibility conditions and the counts all rely on. */
    public const FROM = "
        FROM photos ph
        JOIN users up ON up.id = ph.uploaded_by
        LEFT JOIN grower_copy_clones k ON k.id = ph.clone_id
        LEFT JOIN reports r ON ph.entity_type = 'report' AND r.id = ph.entity_id
        LEFT JOIN grower_copies c
               ON c.id = CASE WHEN ph.entity_type = 'grower_copy' THEN ph.entity_id ELSE r.grower_copy_id END
        LEFT JOIN plants p ON p.id = c.plant_id
        LEFT JOIN growouts g
               ON g.id = COALESCE(CASE WHEN ph.entity_type = 'growout' THEN ph.entity_id ELSE r.growout_id END, p.growout_id)
        LEFT JOIN seed_crosses s ON s.id = g.seed_cross_id";

    /**
     * Picks the photos of some grower copies: their own, and those of the
     * reports about them. %s is a condition on the copy (xc), used twice.
     *
     * Written as a list of photo ids found from the copies, because a
     * condition on c or p in the main query cannot use an index (the copy is
     * joined through a CASE) and would read every photo there is.
     *
     * CROSS JOIN is SQLite's way of being told to join in the order written:
     * from the few copies to their photos. Left to choose, it starts from
     * every photo of that kind and looks the copy up for each (15 ms instead
     * of 1 ms with 50,000 photos).
     */
    private const OF_COPIES = "ph.id IN (
            SELECT x.id FROM grower_copies xc
             CROSS JOIN photos x ON x.entity_type = 'grower_copy' AND x.entity_id = xc.id
             WHERE %s
            UNION ALL
            SELECT x.id FROM grower_copies xc
             CROSS JOIN reports xr ON xr.grower_copy_id = xc.id
             CROSS JOIN photos x ON x.entity_type = 'report' AND x.entity_id = xr.id
             WHERE %s)";

    /** The copies of one plant, and of the plants picked out of one Growout, for ofCopies(). */
    public const COPY_OF_PLANT = 'xc.plant_id = ?';
    public const COPY_OF_GROWOUT_PLANT = 'xc.plant_id IN (SELECT id FROM plants WHERE growout_id = ?)';

    /**
     * Picks every photo that descends from some Growouts (D47): their own,
     * those of the reports about them, and those of the plants picked out of
     * them (as in OF_COPIES). %s is a condition on the Growout (xg), used
     * four times.
     *
     * A list of photo ids found from the Growouts, for the same reasons as
     * OF_COPIES: a condition on g or s in the main query would read every
     * photo, and so would these joins in another order (hence CROSS JOIN).
     */
    private const OF_GROWOUTS = "ph.id IN (
            SELECT x.id FROM growouts xg
             CROSS JOIN photos x ON x.entity_type = 'growout' AND x.entity_id = xg.id
             WHERE %1\$s
            UNION ALL
            SELECT x.id FROM growouts xg
             CROSS JOIN reports xr ON xr.growout_id = xg.id
             CROSS JOIN photos x ON x.entity_type = 'report' AND x.entity_id = xr.id
             WHERE %1\$s
            UNION ALL
            SELECT x.id FROM growouts xg
             CROSS JOIN plants xp ON xp.growout_id = xg.id
             CROSS JOIN grower_copies xc ON xc.plant_id = xp.id
             CROSS JOIN photos x ON x.entity_type = 'grower_copy' AND x.entity_id = xc.id
             WHERE %1\$s
            UNION ALL
            SELECT x.id FROM growouts xg
             CROSS JOIN plants xp ON xp.growout_id = xg.id
             CROSS JOIN grower_copies xc ON xc.plant_id = xp.id
             CROSS JOIN reports xr ON xr.grower_copy_id = xc.id
             CROSS JOIN photos x ON x.entity_type = 'report' AND x.entity_id = xr.id
             WHERE %1\$s)";

    /** How many times OF_GROWOUTS uses its condition, and so needs its values. */
    private const OF_GROWOUTS_USES = 4;

    /** The Growouts of one Seed Cross, and of every Seed Cross of some Directional Crosses (%s: their placeholders), for ofGrowouts(). */
    public const GROWOUT_OF_SEED_CROSS = 'xg.seed_cross_id = ?';
    private const GROWOUT_OF_DIRECTIONAL_CROSSES = 'xg.seed_cross_id IN (SELECT id FROM seed_crosses WHERE directional_cross_id IN (%s))';

    /** Some Growouts, and the Growouts of some Seed Crosses (%s: their placeholders), for ofGrowouts(). */
    private const GROWOUT_AMONG = 'xg.id IN (%s)';
    private const GROWOUT_OF_SEED_CROSSES = 'xg.seed_cross_id IN (%s)';

    /** Only constants and static helpers. */
    private function __construct()
    {
    }

    /** OF_COPIES for the copies that meet $copyCondition, which has one placeholder: give its value twice. */
    public static function ofCopies(string $copyCondition): string
    {
        return sprintf(self::OF_COPIES, $copyCondition, $copyCondition);
    }

    /**
     * OF_GROWOUTS for the Growouts that meet $growoutCondition.
     *
     * @param list<int> $values the values of the condition's placeholders, once
     * @return array{0: string, 1: list<int>} the condition on ph, and its values
     */
    public static function ofGrowouts(string $growoutCondition, array $values): array
    {
        return [
            sprintf(self::OF_GROWOUTS, $growoutCondition),
            array_merge(...array_fill(0, self::OF_GROWOUTS_USES, $values)),
        ];
    }

    /**
     * OF_GROWOUTS for every Growout under these Directional Crosses.
     *
     * @param non-empty-list<int> $crossIds
     * @return array{0: string, 1: list<int>}
     */
    public static function ofDirectionalCrosses(array $crossIds): array
    {
        $marks = implode(', ', array_fill(0, count($crossIds), '?'));

        return self::ofGrowouts(sprintf(self::GROWOUT_OF_DIRECTIONAL_CROSSES, $marks), $crossIds);
    }

    /**
     * OF_GROWOUTS for every Growout of these Seed Crosses.
     *
     * @param non-empty-list<int> $seedCrossIds
     * @return array{0: string, 1: list<int>}
     */
    public static function ofSeedCrosses(array $seedCrossIds): array
    {
        return self::ofGrowouts(sprintf(self::GROWOUT_OF_SEED_CROSSES, self::marks($seedCrossIds)), $seedCrossIds);
    }

    /**
     * OF_GROWOUTS for these Growouts.
     *
     * @param non-empty-list<int> $growoutIds
     * @return array{0: string, 1: list<int>}
     */
    public static function ofGrowoutIds(array $growoutIds): array
    {
        return self::ofGrowouts(sprintf(self::GROWOUT_AMONG, self::marks($growoutIds)), $growoutIds);
    }

    /**
     * One placeholder for each value: '?, ?, ?'.
     *
     * @param list<int> $values
     */
    private static function marks(array $values): string
    {
        return implode(', ', array_fill(0, count($values), '?'));
    }
}
