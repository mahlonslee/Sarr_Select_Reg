<?php

declare(strict_types=1);

namespace SarrSelectReg\Photos;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Core\Database;

/**
 * SQL for photo rows: one photo, the plain lists of a record's photos, and
 * writing a photo and its view count. Returns Photo objects; contains no rules.
 *
 * The lists leave out photos that were taken down (their files are gone), but
 * return private ones and those of private reports: PhotoReader::visibleTo()
 * decides what a viewer sees. Newest first.
 *
 * Elsewhere: the lists that leave out in SQL what a viewer may not see, and
 * the main photos, are in PhotoListRepository; votes in PhotoVoteRepository;
 * the joins all three read photos with in PhotoSql.
 */
final class PhotoRepository
{
    private const LISTED = ' AND ph.removed_at IS NULL ORDER BY ph.id DESC';

    public function __construct(private readonly Database $db)
    {
    }

    /** Also finds a photo that was taken down. */
    public function find(int $id): ?Photo
    {
        $row = $this->db->fetchOne(PhotoSql::SELECT . ' WHERE ph.id = ?', [$id]);

        return $row === null ? null : Photo::fromRow($row);
    }

    /**
     * The photos attached to one record itself (not those of its reports).
     *
     * @return list<Photo>
     */
    public function forSubject(PhotoSubject $subject, int $subjectId): array
    {
        return $this->all(' WHERE ph.entity_type = ? AND ph.entity_id = ?', [$subject->value, $subjectId]);
    }

    /**
     * The photos of several reports at once, for a list of reports.
     *
     * @param list<int> $reportIds
     * @return array<int, list<Photo>> report id => its photos
     */
    public function forReports(array $reportIds): array
    {
        if ($reportIds === []) {
            return [];
        }
        $marks = implode(', ', array_fill(0, count($reportIds), '?'));
        $byReport = [];
        foreach ($this->all(" WHERE ph.entity_type = 'report' AND ph.entity_id IN ($marks)", $reportIds) as $photo) {
            $byReport[$photo->subjectId][] = $photo;
        }

        return $byReport;
    }

    /**
     * Every photo of one plant: those of its grower copies and of the reports
     * about those copies.
     *
     * @return list<Photo>
     */
    public function forPlant(int $plantId): array
    {
        return $this->all(' WHERE ' . PhotoSql::ofCopies(PhotoSql::COPY_OF_PLANT), [$plantId, $plantId]);
    }

    /**
     * Every photo whose files are still stored: all but those taken down.
     *
     * @return list<Photo>
     */
    public function allStored(): array
    {
        return $this->all(' WHERE 1 = 1', []);
    }

    /**
     * The photos of the plants picked out of one Growout (not the Growout's own).
     *
     * @return list<Photo>
     */
    public function forPlantsOfGrowout(int $growoutId): array
    {
        return $this->all(' WHERE ' . PhotoSql::ofCopies(PhotoSql::COPY_OF_GROWOUT_PLANT), [$growoutId, $growoutId]);
    }

    /**
     * Every photo that descends from one Seed Cross: those of its Growouts,
     * of the plants picked out of them, and of the reports about either.
     *
     * @return list<Photo>
     */
    public function forSeedCross(int $seedCrossId): array
    {
        [$subject, $params] = PhotoSql::ofGrowouts(PhotoSql::GROWOUT_OF_SEED_CROSS, [$seedCrossId]);

        return $this->all(" WHERE $subject", $params);
    }

    /**
     * Every photo that descends from one Directional Cross, through all its
     * Seed Crosses.
     *
     * @return list<Photo>
     */
    public function forDirectionalCross(int $directionalCrossId): array
    {
        [$subject, $params] = PhotoSql::ofDirectionalCrosses([$directionalCrossId]);

        return $this->all(" WHERE $subject", $params);
    }

    /**
     * Count a view of the photo's page, unless this visitor's view of it was
     * already counted that day (D135; who the visitor is and which views
     * count at all: PhotoViewCounter).
     *
     * The row in photo_views is what makes it "once": its primary key is the
     * photo, the visitor and the day, so a second insert the same day is
     * ignored and the count is left alone. Rows of earlier days are of no
     * further use and are deleted here, each time a view is counted, so the
     * table never holds much more than a day.
     *
     * @param string $visitorKey 'member:<id>' or 'visitor:<hash>', never an address
     * @param string $day        the UTC day, 'YYYY-MM-DD'
     * @return bool true when the view was counted
     */
    public function addViewOnce(int $photoId, string $visitorKey, string $day): bool
    {
        return $this->db->transaction(function () use ($photoId, $visitorKey, $day): bool {
            $added = $this->db->run(
                'INSERT OR IGNORE INTO photo_views (photo_id, visitor_key, view_day) VALUES (?, ?, ?)',
                [$photoId, $visitorKey, $day]
            )->rowCount() === 1;
            if (!$added) {
                return false;
            }

            $this->db->run('UPDATE photos SET view_count = view_count + 1 WHERE id = ?', [$photoId]);
            $this->db->run('DELETE FROM photo_views WHERE view_day < ?', [$day]);

            return true;
        });
    }

    /** @param array<string, mixed> $columns */
    public function create(array $columns, int $userId): int
    {
        return $this->db->insert('photos', $columns + ['uploaded_by' => $userId, 'created_at' => Clock::now()]);
    }

    /** @param array<string, mixed> $changes column => new value */
    public function update(int $id, array $changes): void
    {
        $this->db->updateById('photos', $id, $changes + ['updated_at' => Clock::now()]);
    }

    /** Move every photo of one grower copy to another, those taken down too (Collections\GrowerCopyMerger). */
    public function moveToCopy(int $fromCopyId, int $toCopyId): void
    {
        $this->db->run(
            'UPDATE photos SET entity_id = ? WHERE entity_type = ? AND entity_id = ?',
            [$toCopyId, PhotoSubject::GrowerCopy->value, $fromCopyId]
        );
    }

    /** Mark a photo as taken down. The row stays (D50); PhotoStorage deletes the files. */
    public function markRemoved(int $id, int $userId): void
    {
        $this->db->updateById('photos', $id, ['removed_at' => Clock::now(), 'removed_by' => $userId]);
    }

    /**
     * @param list<mixed> $params
     * @return list<Photo>
     */
    private function all(string $where, array $params): array
    {
        return array_map([Photo::class, 'fromRow'], $this->db->fetchAll(PhotoSql::SELECT . $where . self::LISTED, $params));
    }
}
