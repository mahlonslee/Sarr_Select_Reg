<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Photos;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\Migrator;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;
use SarrSelectReg\Users\Role;
use SarrSelectReg\Users\UserRepository;

/**
 * Each photo's stored number of votes, photos.vote_count (D160 item 24,
 * migration 0043). It must always equal the photo's rows in photo_votes:
 * when a vote is cast, sent twice, taken back or refused, and when the photo,
 * its plant or its uploader is removed or blocked (all of which keep their
 * rows, so the number stays as it was).
 *
 * SARR-000001 was picked out of GO-1 by $grower, who holds copy 1 of it.
 * Photos 1 and 2 are $grower's public photos of copy 1, put straight into
 * the table (no picture files are needed to vote).
 */
final class PhotoVoteCountTest extends ControllerTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Big Red'], []);
        foreach ([1, 2] as $n) {
            $this->db->insert('photos', [
                'entity_type' => 'grower_copy', 'entity_id' => 1, 'file_name' => md5("vote-count-$n"),
                'width' => 800, 'height' => 600, 'uploaded_by' => $this->grower->id, 'created_at' => Clock::now(),
            ]);
        }
    }

    public function testCastingAndTakingBackAVoteKeepsTheNumberRight(): void
    {
        $service = $this->app()->photoVoteService();
        $this->assertCounts([1 => 0, 2 => 0]);

        $service->setVote($this->otherGrower, 1, true);
        $service->setVote($this->moderator, 1, true);
        $service->setVote($this->admin, 2, true);
        $this->assertCounts([1 => 2, 2 => 1]);

        // Sent twice (a double click): no second vote, no second count.
        $service->setVote($this->otherGrower, 1, true);
        $this->assertCounts([1 => 2, 2 => 1]);

        $service->setVote($this->otherGrower, 1, false);
        $this->assertCounts([1 => 1, 2 => 1]);

        // Taking back a vote the member does not have changes nothing.
        $service->setVote($this->otherGrower, 1, false);
        $service->setVote($this->otherGrower, 2, false);
        $this->assertCounts([1 => 1, 2 => 1]);

        // A vote cast again after it was taken back counts again.
        $service->setVote($this->otherGrower, 1, true);
        $this->assertCounts([1 => 2, 2 => 1]);

        // What the pages read: the photo's votes come from the stored number.
        $this->assertSame(2, $this->app()->photoRepository()->find(1)?->votes);
    }

    public function testAVoteThroughThePageKeepsTheNumberRight(): void
    {
        $this->assertRedirect($this->send('POST', '/photos/1/vote', $this->otherGrower, ['vote' => '1']), '/photos/1/view');
        $this->send('POST', '/photos/1/vote', $this->moderator, ['vote' => '1']);
        $this->send('POST', '/photos/1/vote', $this->moderator, ['vote' => '0']);
        $this->assertCounts([1 => 1, 2 => 0]);
    }

    public function testARefusedVoteChangesNothing(): void
    {
        $service = $this->app()->photoVoteService();

        $this->assertThrows(HttpException::class, fn () => $service->setVote($this->grower, 1, true)); // Not for your own photo (D49).
        $this->assertThrows(HttpException::class, fn () => $service->setVote($this->otherGrower, 99, true)); // No such photo.
        $this->assertSame(403, $this->send('POST', '/photos/1/vote', $this->grower, ['vote' => '1'])->status());
        $this->assertCounts([1 => 0, 2 => 0]);
    }

    public function testTheVoteAndTheNumberAreUndoneTogether(): void
    {
        $repository = $this->app()->photoVoteRepository();

        // Work that fails after the vote is undone whole: the row and the number.
        $this->assertThrows(\RuntimeException::class, fn () => $this->db->transaction(function () use ($repository): void {
            $repository->addVote(1, $this->otherGrower->id);
            throw new \RuntimeException('Something later in the same work failed.');
        }));
        $this->assertCounts([1 => 0, 2 => 0]);

        // A second vote by the same member is refused by the table, before the number moves.
        $repository->addVote(1, $this->otherGrower->id);
        $this->assertThrows(\PDOException::class, fn () => $this->db->transaction(
            fn () => $repository->addVote(1, $this->otherGrower->id)
        ));
        $this->assertCounts([1 => 1, 2 => 0]);
    }

    public function testRemovingThePhotoItsPlantOrBlockingItsUploaderKeepsTheNumber(): void
    {
        $service = $this->app()->photoVoteService();
        $service->setVote($this->otherGrower, 1, true);
        $service->setVote($this->moderator, 1, true);
        $service->setVote($this->moderator, 2, true);

        $this->app()->photoService()->remove($this->grower, 1, '');
        $this->assertCounts([1 => 2, 2 => 1]);

        $this->app()->plantRemovalService()->remove($this->moderator, 1, 'A duplicate record.');
        $this->assertCounts([1 => 2, 2 => 1]);

        // A voter blocked, and the photos' uploader blocked: their rows are kept.
        $this->app()->userAdminService()->block($this->admin, $this->otherGrower->id, 'Testing the count.');
        $this->app()->userAdminService()->block($this->admin, $this->grower->id, 'Testing the count.');
        $this->assertCounts([1 => 2, 2 => 1]);
    }

    public function testTheMigrationFillsTheNumberFromTheVotesAlreadyCast(): void
    {
        $all = dirname(__DIR__, 2) . '/database/migrations';
        $folder = sys_get_temp_dir() . '/sarrreg_before_0043_' . bin2hex(random_bytes(4));
        mkdir($folder);
        try {
            foreach (glob($all . '/*.sql') ?: [] as $file) {
                if (strcmp(basename($file), '0043') < 0) {
                    copy($file, $folder . '/' . basename($file));
                }
            }
            $db = new Database(':memory:');
            (new Migrator($db, $folder))->migrate();
            $users = new UserRepository($db);
            $uploader = $users->create('Una Uploader', 'una@example.org', self::unusedPasswordHash(), Role::Grower);
            $voters = [
                $users->create('Vic Voter', 'vic@example.org', self::unusedPasswordHash(), Role::Grower),
                $users->create('Val Voter', 'val@example.org', self::unusedPasswordHash(), Role::Grower),
            ];
            foreach ([1, 2, 3] as $n) {
                $db->insert('photos', [
                    'entity_type' => 'grower_copy', 'entity_id' => 1, 'file_name' => "old-$n",
                    'width' => 800, 'height' => 600, 'uploaded_by' => $uploader, 'created_at' => '2026-12-01 10:00:00',
                ]);
            }
            foreach ([[1, $voters[0]], [1, $voters[1]], [3, $voters[1]]] as [$photo, $voter]) {
                $db->insert('photo_votes', ['photo_id' => $photo, 'user_id' => $voter, 'created_at' => '2026-12-01 10:00:00']);
            }

            foreach (glob($all . '/0043_*.sql') ?: [] as $file) {
                copy($file, $folder . '/' . basename($file));
            }
            $this->assertSame(1, count((new Migrator($db, $folder))->migrate()));
            $this->assertSame(
                [1 => 2, 2 => 0, 3 => 1],
                array_map('intval', array_column($db->fetchAll('SELECT id, vote_count FROM photos ORDER BY id'), 'vote_count', 'id'))
            );
        } finally {
            array_map('unlink', glob($folder . '/*') ?: []);
            rmdir($folder);
        }
    }

    /**
     * Each photo's stored number is the one given, and equals its vote rows.
     *
     * @param array<int, int> $expected photo id => number of votes
     */
    private function assertCounts(array $expected): void
    {
        foreach ($expected as $photoId => $votes) {
            $stored = (int) $this->db->fetchValue('SELECT vote_count FROM photos WHERE id = ?', [$photoId]);
            $rows = (int) $this->db->fetchValue('SELECT COUNT(*) FROM photo_votes WHERE photo_id = ?', [$photoId]);
            $this->assertSame($votes, $stored, "Photo $photoId: the stored number.");
            $this->assertSame($votes, $rows, "Photo $photoId: its vote rows.");
        }
    }
}
