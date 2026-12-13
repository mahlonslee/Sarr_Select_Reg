<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Photos;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Crosses\DirectionalCross;
use SarrSelectReg\Crosses\Growout;
use SarrSelectReg\Crosses\GrowoutService;
use SarrSelectReg\Crosses\SeedCrossService;
use SarrSelectReg\Photos\Photo;
use SarrSelectReg\Photos\PhotoReader;
use SarrSelectReg\Photos\PhotoSubject;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;
use SarrSelectReg\Users\User;

/**
 * The "top" photo lists of PhotoListRepository leave out in SQL what a viewer may
 * not see and sort in SQL. The rules themselves are PhotoReader::canSee()
 * and PhotoReader::order(); these tests hold the SQL to them, photo by
 * photo and viewer by viewer.
 *
 * SARR-000001 was picked out of GO-1 by $grower (copy 1); $otherGrower holds
 * copy 2. Rows are written straight to the tables: no picture files are needed
 * to list photos.
 */
final class PhotoListingTest extends ControllerTestCase
{
    private int $made = 0;

    public function setUp(): void
    {
        parent::setUp();
        $plant = $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Big Red'], []);
        $this->app()->growerCopyService()->add($this->otherGrower, $plant->id);

        // Every kind of report a photo can hang on: public, private, draft, struck out; on a copy and on the Growout.
        $kinds = [
            'public'  => [],
            'private' => ['is_public' => 0],
            'draft'   => ['is_public' => 0, 'is_draft' => 1],
            'struck'  => ['struck_at' => Clock::now(), 'struck_by' => $this->moderator->id, 'struck_reason' => 'Wrong plant'],
        ];
        foreach ($kinds as $columns) {
            foreach ([['grower_copy_id' => 1], ['growout_id' => $this->growout->id]] as $about) {
                $report = $this->db->insert('reports', $columns + $about + [
                    'kind' => 'note', 'report_date' => '2026', 'body' => 'Text.',
                    'created_by' => $this->grower->id, 'created_at' => Clock::now(),
                ]);
                $this->photo('report', $report, $this->grower);
                $this->photo('report', $report, $this->grower, ['is_public' => 0]);
            }
        }
        // On each copy and on the Growout itself: public, private, and one taken down.
        foreach ([['grower_copy', 1, $this->grower], ['grower_copy', 2, $this->otherGrower], ['growout', $this->growout->id, $this->grower]] as [$type, $id, $by]) {
            $this->photo($type, $id, $by);
            $this->photo($type, $id, $by);
            $this->photo($type, $id, $by, ['is_public' => 0]);
            $this->photo($type, $id, $by, ['removed_at' => Clock::now(), 'removed_by' => $by->id]);
        }

        // So that the order has something to decide: old and new uploads, different views, a few votes.
        $this->db->run("UPDATE photos SET view_count = (id * 7) % 5, created_at = CASE WHEN id % 3 = 0 THEN '2020-01-01 00:00:00' ELSE created_at END");
        foreach ([[1, $this->otherGrower], [1, $this->moderator], [9, $this->moderator], [18, $this->admin]] as [$photoId, $voter]) {
            $this->app()->photoVoteRepository()->addVote($photoId, $voter->id);
        }
    }

    public function testThePlantsListAgreesWithTheRulesForEveryViewer(): void
    {
        $repository = $this->app()->photoRepository();
        $lists = $this->app()->photoListRepository();
        foreach ($this->viewers() as $name => $viewer) {
            $this->assertListed(
                $viewer,
                $repository->forPlant(1),
                $lists->topOfPlant(1, $viewer?->id, $this->moderates($viewer), Photo::newSince(Clock::now()), 1000),
                $lists->countOfPlant(1, $viewer?->id, $this->moderates($viewer)),
                "The plant's photos, for $name"
            );
        }
    }

    public function testTheGrowoutsListsAgreeWithTheRulesForEveryViewer(): void
    {
        $repository = $this->app()->photoRepository();
        $lists = $this->app()->photoListRepository();
        $growoutId = $this->growout->id;
        foreach ($this->viewers() as $name => $viewer) {
            [$id, $moderates, $since] = [$viewer?->id, $this->moderates($viewer), Photo::newSince(Clock::now())];
            $this->assertListed(
                $viewer,
                $repository->forSubject(PhotoSubject::Growout, $growoutId),
                $lists->topOfSubject(PhotoSubject::Growout, $growoutId, $id, $moderates, $since, 1000),
                $lists->countOfSubject(PhotoSubject::Growout, $growoutId, $id, $moderates),
                "The Growout's own photos, for $name"
            );
            $this->assertListed(
                $viewer,
                $repository->forPlantsOfGrowout($growoutId),
                $lists->topOfGrowoutPlants($growoutId, $id, $moderates, $since, 1000),
                $lists->countOfGrowoutPlants($growoutId, $id, $moderates),
                "The photos of the Growout's plants, for $name"
            );
        }
    }

    public function testTheCrossesListsAgreeWithTheRulesForEveryViewer(): void
    {
        $repository = $this->app()->photoRepository();
        $lists = $this->app()->photoListRepository();
        // So far every photo descends from SC-1 and DC-1: of GO-1, of its plant's copies, of the reports about either.
        $ofSeedCross = $repository->allStored();
        // One more under the same Directional Cross but another Seed Cross, and one under another cross altogether.
        $sibling = $this->photo('growout', $this->growoutUnder($this->cross, '2024')->id, $this->grower);
        $otherCross = $this->app()->directionalCrossService()->create($this->grower, ['pod_parent' => 'S. alata', 'pollen_parent' => 'S. minor'], []);
        $stranger = $this->photo('growout', $this->growoutUnder($otherCross, '2024')->id, $this->grower);
        $ofCross = [...$ofSeedCross, $repository->find($sibling)];

        foreach ($this->viewers() as $name => $viewer) {
            [$id, $moderates, $since] = [$viewer?->id, $this->moderates($viewer), Photo::newSince(Clock::now())];
            $this->assertListed(
                $viewer,
                $ofSeedCross,
                $lists->topOfSeedCross($this->seedCross->id, $id, $moderates, $since, 1000),
                $lists->countOfSeedCross($this->seedCross->id, $id, $moderates),
                "The photos descending from the Seed Cross, for $name"
            );
            $this->assertListed(
                $viewer,
                $ofCross,
                $lists->topOfDirectionalCross($this->cross->id, $id, $moderates, $since, 1000),
                $lists->countOfDirectionalCross($this->cross->id, $id, $moderates),
                "The photos descending from the Directional Cross, for $name"
            );
        }

        // The unfiltered lists pick the same photos, and the list of crosses gives each cross its own.
        $this->assertSame(self::sorted($ofSeedCross), self::sorted($repository->forSeedCross($this->seedCross->id)));
        $this->assertSame(self::sorted($ofCross), self::sorted($repository->forDirectionalCross($this->cross->id)));
        $this->assertSame([$stranger], self::ids($repository->forDirectionalCross($otherCross->id)));
        $main = array_map(
            static fn (Photo $photo): int => $photo->id,
            $this->app()->photoReader()->topOfDirectionalCrosses([$this->cross->id, $otherCross->id])
        );
        ksort($main);
        $this->assertSame([$this->cross->id => 1, $otherCross->id => $stranger], $main, 'Photo 1 has the most votes.');
    }

    public function testWhileThePlantIsRemovedOnlyModeratorsAndAdminsAreGivenItsPhotos(): void
    {
        $this->app()->plantRemovalService()->remove($this->moderator, 1, 'Made by mistake');
        $repository = $this->app()->photoRepository();
        $lists = $this->app()->photoListRepository();

        foreach ($this->viewers() as $name => $viewer) {
            $count = $lists->countOfPlant(1, $viewer?->id, $this->moderates($viewer));
            $this->assertSame($this->moderates($viewer), $count > 0, "Removed plant, for $name");
            $this->assertListed(
                $viewer,
                $repository->forPlant(1),
                $lists->topOfPlant(1, $viewer?->id, $this->moderates($viewer), Photo::newSince(Clock::now()), 1000),
                $count,
                "The removed plant's photos, for $name"
            );
        }
    }

    public function testThePhotosTitleIsTheLastLineOfItsCaption(): void
    {
        $this->db->run("UPDATE photos SET caption = 'Pitchers in May' WHERE id = 1");
        $page = $this->send('GET', '/plants/SARR-000001', $this->grower)->body();

        // Votes, details, then the title (D189): with no title the empty line is at the foot, not under the picture.
        foreach (['Pitchers in May', ''] as $title) {
            $this->assertTrue(
                (bool) preg_match('~<span class="photo-strip__line">.*?</span>\s*<span class="photo-strip__line muted">.*?</span>\s*<span class="photo-strip__caption"[^>]*>' . $title . '</span>\s*</figcaption>~s', $page),
                "The title line \"$title\" comes last."
            );
        }
    }

    public function testTheLimitCutsTheListAfterItIsPutInOrder(): void
    {
        $lists = $this->app()->photoListRepository();
        $all = $lists->topOfPlant(1, null, false, Photo::newSince(Clock::now()), 1000);
        $firstThree = $lists->topOfPlant(1, null, false, Photo::newSince(Clock::now()), 3);

        $this->assertSame(array_slice(self::ids($all), 0, 3), self::ids($firstThree));
        $this->assertSame(1, $firstThree[0]->id, 'The photo with the most votes comes first.');
    }

    public function testTheServiceGivesTheFirstBatchAndSaysHowManyThereAre(): void
    {
        $photos = $this->app()->photoSectionReader();
        $visitor = $photos->topOfPlant(null, 1);
        $author = $photos->topOfPlant($this->grower, 1);

        $this->assertSame(count($visitor['items']), $visitor['more']->total, 'Fewer than one batch: all are shown.');
        $this->assertTrue($author['more']->total > $visitor['more']->total, 'The author is counted their private photos; a visitor is not.');
        $this->assertSame($visitor['more']->total, $photos->publicCountOfPlant(1), 'The evidence summary counts what a visitor sees.');
    }

    /** @return array<string, ?User> */
    private function viewers(): array
    {
        return [
            'a visitor' => null, 'the author' => $this->grower, 'another grower' => $this->otherGrower,
            'a Moderator' => $this->moderator, 'an Admin' => $this->admin,
        ];
    }

    private function moderates(?User $viewer): bool
    {
        return $viewer !== null && $viewer->canModerate();
    }

    /**
     * The SQL list must hold exactly the photos canSee() allows, in the order
     * of order(), and the count must be their number.
     *
     * @param list<Photo> $every  every photo of the subject, as the unfiltered list gives them
     * @param list<Photo> $listed what the SQL list returned
     */
    private function assertListed(?User $viewer, array $every, array $listed, int $count, string $what): void
    {
        $service = $this->app()->photoReader();
        $allowed = array_values(array_filter($every, static fn (Photo $photo): bool => $service->canSee($viewer, $photo)));

        $this->assertSame(self::ids(PhotoReader::order($allowed, Clock::now())), self::ids($listed), "$what: the same photos in the same order.");
        $this->assertSame(count($allowed), $count, "$what: the count.");
    }

    /**
     * @param list<Photo> $photos
     * @return list<int>
     */
    private static function ids(array $photos): array
    {
        return array_map(static fn (Photo $photo): int => $photo->id, $photos);
    }

    /**
     * @param list<Photo> $photos
     * @return list<int> their ids, lowest first
     */
    private static function sorted(array $photos): array
    {
        $ids = self::ids($photos);
        sort($ids);

        return $ids;
    }

    /** A new Seed Cross under that Directional Cross, with one Growout. */
    private function growoutUnder(DirectionalCross $cross, string $year): Growout
    {
        $seedCross = $this->app()->seedCrossService()->create($this->grower, $cross, [
            'made_by' => SeedCrossService::MADE_BY_MEMBER, 'cross_date' => ['year' => $year],
        ], []);

        return $this->app()->growoutService()->create($this->grower, $seedCross, [
            'grower' => GrowoutService::GROWER_MEMBER, 'sown_date' => ['year' => '2026'],
            'seeds_sown' => '20', 'germinated' => '10',
        ], []);
    }
    /** @param array<string, mixed> $columns */
    private function photo(string $type, int $entityId, User $by, array $columns = []): int
    {
        return $this->db->insert('photos', $columns + [
            'entity_type' => $type, 'entity_id' => $entityId, 'file_name' => md5('photo ' . ++$this->made),
            'width' => 800, 'height' => 600, 'uploaded_by' => $by->id, 'created_at' => Clock::now(),
        ]);
    }
}
