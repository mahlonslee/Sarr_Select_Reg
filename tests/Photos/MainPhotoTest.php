<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Photos;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Photos\Photo;
use SarrSelectReg\Photos\PhotoReader;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;
use SarrSelectReg\Users\User;

/**
 * The main photo of a plant, and the photo that stands for a cross, are
 * chosen in SQL, one row for each (PhotoListRepository::mainOfPlants(),
 * mainOfDirectionalCrosses()). The rule is PhotoReader::mainAmong(), over
 * the photos PhotoReader::canSee() lets a visitor see; these tests hold the
 * SQL to both.
 *
 * SARR-1, SARR-2 and SARR-3 are picked out of GO-1 by $grower (copies 1 to 3);
 * $otherGrower also holds SARR-1 (copy 4). Rows are written straight to the
 * tables: no picture files are needed to choose among photos.
 *
 *   SARR-1  photos 1, 2 on copy 1; 3 private; 4 taken down; 5 on copy 4;
 *           6 on a public report; 7 on a private report; 8 on a draft
 *   SARR-2  photo 9, private: it has no main photo
 *   SARR-3  photos 10 and 11
 *   GO-1    photo 12, of the batch itself
 */
final class MainPhotoTest extends ControllerTestCase
{
    private int $made = 0;

    public function setUp(): void
    {
        parent::setUp();
        foreach (['Big Red', 'Shy One', 'Third'] as $name) {
            $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => $name], []);
        }
        $this->app()->growerCopyService()->add($this->otherGrower, 1);

        $this->photo('grower_copy', 1, $this->grower);
        $this->photo('grower_copy', 1, $this->grower);
        $this->photo('grower_copy', 1, $this->grower, ['is_public' => 0]);
        $this->photo('grower_copy', 1, $this->grower, ['removed_at' => Clock::now(), 'removed_by' => $this->grower->id]);
        $this->photo('grower_copy', 4, $this->otherGrower);
        $this->photo('report', $this->report([]), $this->grower);
        $this->photo('report', $this->report(['is_public' => 0]), $this->grower);
        $this->photo('report', $this->report(['is_public' => 0, 'is_draft' => 1]), $this->grower);
        $this->photo('grower_copy', 2, $this->grower, ['is_public' => 0]);
        $this->photo('grower_copy', 3, $this->grower);
        $this->photo('grower_copy', 3, $this->grower);
        $this->photo('growout', $this->growout->id, $this->grower);
    }

    public function testWithoutVotesTheNewestPhotoEveryoneMaySeeIsChosen(): void
    {
        $this->assertSame([1 => 6, 3 => 11], $this->mainIds(), 'One for each plant; none for the plant with only a private photo.');
        $this->assertFollowsTheRule();
    }

    public function testTheMostVotedIsChosenAndTheNewestAmongEquals(): void
    {
        $this->vote(1, $this->otherGrower);
        $this->assertSame(1, $this->mainIds()[1]);

        // Photos 2 and 5 overtake it with two votes each: the newer of the two.
        foreach ([2, 5] as $photoId) {
            $this->vote($photoId, $this->otherGrower);
            $this->vote($photoId, $this->moderator);
        }
        $this->assertSame(5, $this->mainIds()[1]);
        $this->assertFollowsTheRule();
    }

    public function testVotesForAPhotoNotEveryoneMaySeeDoNotCount(): void
    {
        foreach ([3, 4, 7, 8] as $hidden) {
            $this->vote($hidden, $this->grower);
        }
        $this->assertSame(6, $this->mainIds()[1], 'Private, taken down, of a private report, of a draft: none can stand for the plant.');
        $this->assertFollowsTheRule();
    }

    public function testViewsPlayNoPart(): void
    {
        $this->db->run('UPDATE photos SET view_count = 500 WHERE id = 1');
        $this->assertSame(6, $this->mainIds()[1]);
        $this->assertFollowsTheRule();
    }

    public function testAPinnedPhotoComesBeforeTheVotesWhileEveryoneMaySeeIt(): void
    {
        $this->vote(5, $this->moderator);
        $this->db->run('UPDATE plants SET main_photo_id = 2 WHERE id = 1');
        $this->assertSame([1 => 2, 3 => 11], $this->mainIds(), 'The pin of one plant does not touch another.');
        $this->assertFollowsTheRule();

        $this->db->run('UPDATE photos SET is_public = 0 WHERE id = 2');
        $this->assertSame(5, $this->mainIds()[1], 'A pinned photo made private is passed over.');
        $this->assertFollowsTheRule();
    }

    public function testAPlantOutsideTheListIsNotReturned(): void
    {
        $photos = $this->app()->photoReader();
        $this->assertSame([3], array_keys($photos->mainOfPlants([2, 3])));
        $this->assertSame([], $photos->mainOfPlants([]));
        $this->assertSame(6, $photos->mainOfPlant(1)?->id);
        $this->assertSame(null, $photos->mainOfPlant(2));
    }

    public function testACrossIsStoodForByTheMostVotedOfAllThatDescendFromIt(): void
    {
        $photos = $this->app()->photoReader();
        $other = $this->app()->directionalCrossService()->create($this->grower, ['pod_parent' => 'S. alata', 'pollen_parent' => 'S. minor'], []);
        $crossIds = [$this->cross->id, $other->id];

        $main = $photos->topOfDirectionalCrosses($crossIds);
        $this->assertSame([$this->cross->id], array_keys($main), 'A cross with no photo is left out.');
        $this->assertSame(12, $main[$this->cross->id]->id, 'The newest: the photo of the Growout itself.');

        $this->vote(10, $this->otherGrower);
        $main = $photos->topOfDirectionalCrosses($crossIds);
        $this->assertSame(10, $main[$this->cross->id]->id, 'Then the most voted, here a photo of one of its plants.');

        $every = $this->app()->photoRepository()->forDirectionalCross($this->cross->id);
        $this->assertSame(PhotoReader::mainAmong($this->seenByAll($every), null)?->id, $main[$this->cross->id]->id);
    }

    /**
     * For every plant, the SQL's choice is what mainAmong() chooses among
     * the photos of the plant that canSee() lets a visitor see.
     */
    private function assertFollowsTheRule(): void
    {
        $chosen = $this->mainIds();
        foreach ([1, 2, 3] as $plantId) {
            $pinned = $this->db->fetchValue('SELECT main_photo_id FROM plants WHERE id = ?', [$plantId]);
            $expected = PhotoReader::mainAmong(
                $this->seenByAll($this->app()->photoRepository()->forPlant($plantId)),
                $pinned === null ? null : (int) $pinned
            );
            $this->assertSame($expected?->id, $chosen[$plantId] ?? null, "The main photo of plant $plantId.");
        }
    }

    /** @return array<int, int> plant id => the id of its main photo, lowest plant first */
    private function mainIds(): array
    {
        $ids = array_map(static fn (Photo $photo): int => $photo->id, $this->app()->photoReader()->mainOfPlants([1, 2, 3]));
        ksort($ids);

        return $ids;
    }

    /**
     * @param list<Photo> $photos
     * @return list<Photo> those a visitor may see
     */
    private function seenByAll(array $photos): array
    {
        $service = $this->app()->photoReader();

        return array_values(array_filter($photos, static fn (Photo $photo): bool => $service->canSee(null, $photo)));
    }

    private function vote(int $photoId, User $voter): void
    {
        $this->app()->photoVoteRepository()->addVote($photoId, $voter->id);
    }

    /**
     * A note about copy 1.
     *
     * @param array<string, mixed> $columns
     */
    private function report(array $columns): int
    {
        return $this->db->insert('reports', $columns + [
            'grower_copy_id' => 1, 'kind' => 'note', 'report_date' => '2026', 'body' => 'Text.',
            'created_by' => $this->grower->id, 'created_at' => Clock::now(),
        ]);
    }

    /** @param array<string, mixed> $columns */
    private function photo(string $type, int $entityId, User $by, array $columns = []): int
    {
        return $this->db->insert('photos', $columns + [
            'entity_type' => $type, 'entity_id' => $entityId, 'file_name' => md5('main photo ' . ++$this->made),
            'width' => 800, 'height' => 600, 'uploaded_by' => $by->id, 'created_at' => Clock::now(),
        ]);
    }
}
