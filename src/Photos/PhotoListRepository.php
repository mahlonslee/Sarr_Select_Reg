<?php

declare(strict_types=1);

namespace SarrSelectReg\Photos;

use SarrSelectReg\Core\Database;

/**
 * SQL for the photo lists that depend on who may see a photo. Returns Photo
 * objects; contains no rules other than the SQL forms of PhotoReader's.
 *
 * - The "top" lists and their counts take the viewer, leave out in SQL what
 *   that viewer may not see and put the rest in the order photos are listed
 *   in, so a long list can be cut with LIMIT and its count gives nothing
 *   away. Their condition is seenBy(), the SQL form of PhotoReader::canSee().
 * - The main photo of plants and crosses (D48) and which plants have one,
 *   chosen among the photos every visitor may see (SEEN_BY_ALL).
 *
 * This class is the one place these SQL forms are written. The plain lists
 * that leave the choice to PhotoReader::visibleTo() are in PhotoRepository.
 */
final class PhotoListRepository
{
    /**
     * The order photos are listed in (D73), the SQL form of PhotoReader::order():
     * most votes; among those without a vote, the new ones first; then most
     * views; then the newest upload. Its one value is Photo::newSince().
     */
    private const TOP_FIRST = ' ORDER BY votes DESC, (votes = 0 AND ph.created_at >= ?) DESC, ph.view_count DESC, ph.id DESC';

    /**
     * Which photo stands for a plant or a cross (D48), the SQL form of
     * PhotoReader::mainAmong(): the most votes, and among equals the newest
     * upload. Views play no part, unlike in TOP_FIRST.
     */
    private const MAIN_FIRST = 'ph.vote_count DESC, ph.id DESC';

    /**
     * What makes a photo one that every visitor may see (the SQL form of
     * PhotoReader::canSee() for nobody). It reads the photo (ph), its report
     * (r) and its plant (p), joined as in PhotoSql::FROM.
     */
    public const SEEN_BY_ALL = ' ph.is_public = 1 AND ph.removed_at IS NULL AND p.deleted_at IS NULL
        AND (r.id IS NULL OR (r.is_public = 1 AND r.is_draft = 0 AND r.struck_at IS NULL))';

    /**
     * What makes a photo one that every visitor may see with its uploader's
     * name on it: SEEN_BY_ALL, and not of a holding (c) that hides its name,
     * which is shown as by "a member" (D40). A photo of a Growout has no
     * holding and always carries the name. The Growers pages count and list
     * by this one rule (D151); public so that Growers\GrowerRepository counts
     * by it and not a copy of it.
     */
    public const UNDER_UPLOADERS_NAME = self::SEEN_BY_ALL . ' AND (c.id IS NULL OR c.show_holder = 1)';

    /** The most plant ids one query is given (each is bound twice; old SQLite allows 999 values). */
    private const IDS_PER_QUERY = 400;

    public function __construct(private readonly Database $db)
    {
    }

    /**
     * The first photos of one plant (those of its grower copies and of the
     * reports about them) that this viewer may see, in the order photos are
     * listed in.
     *
     * @param int|null $viewerId  the signed-in member, or null for a visitor
     * @param bool     $moderates whether that member is a Moderator or Admin
     * @param string   $newSince  uploads from this moment on count as new (Photo::newSince())
     * @return list<Photo>
     */
    public function topOfPlant(int $plantId, ?int $viewerId, bool $moderates, string $newSince, int $limit): array
    {
        return $this->top(PhotoSql::ofCopies(PhotoSql::COPY_OF_PLANT), [$plantId, $plantId], $viewerId, $moderates, $newSince, $limit);
    }

    /** How many photos topOfPlant() would return with no limit. */
    public function countOfPlant(int $plantId, ?int $viewerId, bool $moderates): int
    {
        return $this->countSeen(PhotoSql::ofCopies(PhotoSql::COPY_OF_PLANT), [$plantId, $plantId], $viewerId, $moderates);
    }

    /**
     * The first photos attached to one record itself that this viewer may see.
     *
     * @return list<Photo>
     */
    public function topOfSubject(PhotoSubject $subject, int $subjectId, ?int $viewerId, bool $moderates, string $newSince, int $limit): array
    {
        return $this->top('ph.entity_type = ? AND ph.entity_id = ?', [$subject->value, $subjectId], $viewerId, $moderates, $newSince, $limit);
    }

    /** How many photos topOfSubject() would return with no limit. */
    public function countOfSubject(PhotoSubject $subject, int $subjectId, ?int $viewerId, bool $moderates): int
    {
        return $this->countSeen('ph.entity_type = ? AND ph.entity_id = ?', [$subject->value, $subjectId], $viewerId, $moderates);
    }

    /**
     * The first photos of the plants picked out of one Growout that this
     * viewer may see.
     *
     * @return list<Photo>
     */
    public function topOfGrowoutPlants(int $growoutId, ?int $viewerId, bool $moderates, string $newSince, int $limit): array
    {
        return $this->top(PhotoSql::ofCopies(PhotoSql::COPY_OF_GROWOUT_PLANT), [$growoutId, $growoutId], $viewerId, $moderates, $newSince, $limit);
    }

    /** How many photos topOfGrowoutPlants() would return with no limit. */
    public function countOfGrowoutPlants(int $growoutId, ?int $viewerId, bool $moderates): int
    {
        return $this->countSeen(PhotoSql::ofCopies(PhotoSql::COPY_OF_GROWOUT_PLANT), [$growoutId, $growoutId], $viewerId, $moderates);
    }

    /**
     * The first photos uploaded by one member that every visitor may see under
     * the member's name (UNDER_UPLOADERS_NAME), in the order photos are listed
     * in: what the member's Growers page shows. The same for every viewer, so
     * it takes none.
     *
     * @param string $newSince uploads from this moment on count as new (Photo::newSince())
     * @return list<Photo>
     */
    public function topUnderNameOf(int $uploaderId, string $newSince, int $limit): array
    {
        $rows = $this->db->fetchAll(
            PhotoSql::SELECT . ' WHERE ph.uploaded_by = ? AND' . self::UNDER_UPLOADERS_NAME . self::TOP_FIRST . ' LIMIT ?',
            [$uploaderId, $newSince, $limit]
        );

        return array_map([Photo::class, 'fromRow'], $rows);
    }

    /**
     * The first photos that descend from one Seed Cross (PhotoRepository::forSeedCross())
     * that this viewer may see, in the order photos are listed in.
     *
     * @return list<Photo>
     */
    public function topOfSeedCross(int $seedCrossId, ?int $viewerId, bool $moderates, string $newSince, int $limit): array
    {
        [$subject, $params] = PhotoSql::ofGrowouts(PhotoSql::GROWOUT_OF_SEED_CROSS, [$seedCrossId]);

        return $this->top($subject, $params, $viewerId, $moderates, $newSince, $limit);
    }

    /** How many photos topOfSeedCross() would return with no limit. */
    public function countOfSeedCross(int $seedCrossId, ?int $viewerId, bool $moderates): int
    {
        [$subject, $params] = PhotoSql::ofGrowouts(PhotoSql::GROWOUT_OF_SEED_CROSS, [$seedCrossId]);

        return $this->countSeen($subject, $params, $viewerId, $moderates);
    }

    /**
     * The first photos that descend from one Directional Cross
     * (PhotoRepository::forDirectionalCross()) that this viewer may see, in
     * the order photos are listed in.
     *
     * @return list<Photo>
     */
    public function topOfDirectionalCross(int $directionalCrossId, ?int $viewerId, bool $moderates, string $newSince, int $limit): array
    {
        [$subject, $params] = PhotoSql::ofDirectionalCrosses([$directionalCrossId]);

        return $this->top($subject, $params, $viewerId, $moderates, $newSince, $limit);
    }

    /** How many photos topOfDirectionalCross() would return with no limit. */
    public function countOfDirectionalCross(int $directionalCrossId, ?int $viewerId, bool $moderates): int
    {
        [$subject, $params] = PhotoSql::ofDirectionalCrosses([$directionalCrossId]);

        return $this->countSeen($subject, $params, $viewerId, $moderates);
    }

    /**
     * The main photo of each of these plants (D48): of the photos every
     * visitor may see, the pinned one (plants.main_photo_id), or else the
     * first by MAIN_FIRST.
     *
     * @param list<int> $plantIds one page of plants, not a whole table: each id is bound twice
     * @return array<int, Photo> plant id => photo; a plant with no photo everyone may see is left out
     */
    public function mainOfPlants(array $plantIds): array
    {
        if ($plantIds === []) {
            return [];
        }
        $marks = implode(', ', array_fill(0, count($plantIds), '?'));

        return $this->firstOfEach(
            'c.plant_id',
            'COALESCE(ph.id = p.main_photo_id, 0) DESC, ',
            PhotoSql::ofCopies("xc.plant_id IN ($marks)"),
            [...$plantIds, ...$plantIds],
            'plant_id'
        );
    }

    /**
     * Which of these plants have a photo that every visitor may see, and so
     * a main photo (D48).
     *
     * @param list<int> $plantIds
     * @return list<int>
     */
    public function plantsSeenByAll(array $plantIds): array
    {
        $found = [];
        // In parts, so a very large family stays under SQLite's limit on values in one query.
        foreach (array_chunk($plantIds, self::IDS_PER_QUERY) as $part) {
            $marks = implode(', ', array_fill(0, count($part), '?'));
            $rows = $this->db->fetchColumn(
                'SELECT DISTINCT c.plant_id' . PhotoSql::FROM . ' WHERE' . self::SEEN_BY_ALL . ' AND ' . PhotoSql::ofCopies("xc.plant_id IN ($marks)"),
                [...$part, ...$part]
            );
            $found = [...$found, ...array_map('intval', $rows)];
        }

        return $found;
    }

    /**
     * The photo that stands for each of these Directional Crosses: of the
     * photos descending from it that every visitor may see, the first by
     * MAIN_FIRST. A cross has no pinned photo.
     *
     * @param list<int> $crossIds one page of crosses
     * @return array<int, Photo> cross id => photo; a cross with no such photo is left out
     */
    public function mainOfDirectionalCrosses(array $crossIds): array
    {
        if ($crossIds === []) {
            return [];
        }
        [$subject, $params] = PhotoSql::ofDirectionalCrosses($crossIds);

        return $this->firstOfEach('s.directional_cross_id', '', $subject, $params, 'directional_cross_id');
    }

    /**
     * The photo that stands for each of these Seed Crosses: of the photos
     * that descend from it (as for a Directional Cross) and that every
     * visitor may see, the one MAIN_FIRST puts first.
     *
     * @param list<int> $seedCrossIds
     * @return array<int, Photo> Seed Cross id => photo; one with no such photo is left out
     */
    public function mainOfSeedCrosses(array $seedCrossIds): array
    {
        if ($seedCrossIds === []) {
            return [];
        }
        [$subject, $params] = PhotoSql::ofSeedCrosses($seedCrossIds);

        return $this->firstOfEach('g.seed_cross_id', '', $subject, $params, 'from_seed_cross_id');
    }

    /**
     * The same for each of these Growouts: of its own photos, those of its
     * reports and those of the plants picked out of it.
     *
     * @param list<int> $growoutIds
     * @return array<int, Photo> Growout id => photo
     */
    public function mainOfGrowouts(array $growoutIds): array
    {
        if ($growoutIds === []) {
            return [];
        }
        [$subject, $params] = PhotoSql::ofGrowoutIds($growoutIds);

        return $this->firstOfEach('g.id', '', $subject, $params, 'from_growout_id');
    }

    /**
     * One photo for each plant or cross: the first, by $pinnedFirst and then
     * MAIN_FIRST, of those every visitor may see. The choice is made in the
     * database (ROW_NUMBER numbers each group's photos in that order), so only
     * the chosen rows are read in full and returned.
     *
     * @param string      $group       the column that tells the groups apart, e.g. 'c.plant_id'
     * @param string      $pinnedFirst an ORDER BY term that puts a pinned photo first, ending ', '; or ''
     * @param string      $subject     a condition that picks the photos of the plants or crosses
     * @param list<int>   $params      its values
     * @param string      $groupColumn the name under which PhotoSql::SELECT returns the group's id
     * @return array<int, Photo> group id => its photo
     */
    private function firstOfEach(string $group, string $pinnedFirst, string $subject, array $params, string $groupColumn): array
    {
        $rows = $this->db->fetchAll(
            PhotoSql::SELECT . " WHERE ph.id IN (
                SELECT id FROM (
                    SELECT ph.id, ROW_NUMBER() OVER (PARTITION BY $group ORDER BY $pinnedFirst" . self::MAIN_FIRST . ') AS place'
                    . PhotoSql::FROM . ' WHERE' . self::SEEN_BY_ALL . " AND $subject)
                 WHERE place = 1)",
            $params
        );
        $chosen = [];
        foreach ($rows as $row) {
            $chosen[(int) $row[$groupColumn]] = Photo::fromRow($row);
        }

        return $chosen;
    }

    /**
     * The SQL form of PhotoReader::canSee(). Keep the two in step;
     * tests/Photos/PhotoListingTest.php compares them case by case.
     *
     * Nobody sees a photo that was taken down. A Moderator or Admin sees
     * every other one, except those of someone else's draft. Anyone else sees
     * no photo of a removed plant; a photo of their own draft; and otherwise
     * a photo whose report (if it has one) they may read, when the photo is
     * public or their own.
     *
     * @return array{0: string, 1: list<int>} a condition on the joined tables, and its values
     */
    private static function seenBy(?int $viewerId, bool $moderates): array
    {
        // No member has id 0, so a visitor is nobody's author or uploader.
        $viewer = $viewerId ?? 0;
        if ($moderates) {
            return ['(ph.removed_at IS NULL AND (COALESCE(r.is_draft, 0) = 0 OR r.created_by = ?))', [$viewer]];
        }

        return [
            '(ph.removed_at IS NULL AND p.deleted_at IS NULL AND (
                (r.is_draft = 1 AND r.created_by = ?)
                OR (COALESCE(r.is_draft, 0) = 0
                    AND (r.id IS NULL OR (r.is_public = 1 AND r.struck_at IS NULL) OR r.created_by = ?)
                    AND (ph.is_public = 1 OR ph.uploaded_by = ?))))',
            [$viewer, $viewer, $viewer],
        ];
    }

    /**
     * @param string      $subject       a condition that picks the plant, record or Growout
     * @param list<mixed> $subjectParams its values
     * @return list<Photo>
     */
    private function top(string $subject, array $subjectParams, ?int $viewerId, bool $moderates, string $newSince, int $limit): array
    {
        [$seen, $params] = self::seenBy($viewerId, $moderates);
        $rows = $this->db->fetchAll(
            PhotoSql::SELECT . " WHERE $subject AND $seen" . self::TOP_FIRST . ' LIMIT ?',
            [...$subjectParams, ...$params, $newSince, $limit]
        );

        return array_map([Photo::class, 'fromRow'], $rows);
    }

    /** @param list<mixed> $subjectParams */
    private function countSeen(string $subject, array $subjectParams, ?int $viewerId, bool $moderates): int
    {
        [$seen, $params] = self::seenBy($viewerId, $moderates);

        return (int) $this->db->fetchValue(
            'SELECT COUNT(*)' . PhotoSql::FROM . " WHERE $subject AND $seen",
            [...$subjectParams, ...$params]
        );
    }
}
