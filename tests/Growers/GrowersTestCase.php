<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Growers;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;
use SarrSelectReg\Users\Role;
use SarrSelectReg\Users\User;
use SarrSelectReg\Users\UserRepository;

/**
 * What the tests of the Growers pages share: members, plants, copies,
 * reports and photos to put under a member's name.
 *
 * ControllerTestCase gives one cross, one Seed Cross and one Growout (GO-1),
 * all added by $grower ("Gus Grower"), who is therefore listed with three
 * records. $otherGrower and $moderator have added nothing. Copies, reports
 * and photos are written straight to the tables.
 */
abstract class GrowersTestCase extends ControllerTestCase
{
    /** A new approved Grower account with nothing under its name. */
    protected function member(string $name): User
    {
        $users = new UserRepository($this->db);

        return $users->findById($users->create($name, md5($name) . '@example.org', self::unusedPasswordHash(), Role::Grower));
    }

    /** The account as it is saved now (a User object does not change). */
    protected function reloaded(User $user): User
    {
        return (new UserRepository($this->db))->findById($user->id);
    }

    /** A plant picked out of GO-1 by $grower. */
    protected function plant(string $name): Plant
    {
        return $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => $name], []);
    }

    /**
     * A member's copy of a plant, with the name shown unless $overrides says otherwise.
     *
     * @param array<string, mixed> $overrides
     * @return int the copy's id
     */
    protected function copyOf(Plant $plant, User $member, array $overrides = []): int
    {
        return $this->db->insert('grower_copies', $overrides + [
            'plant_id' => $plant->id, 'user_id' => $member->id, 'show_holder' => 1, 'created_at' => Clock::now(),
        ]);
    }

    /**
     * A public note by $author on GO-1, unless $overrides says otherwise.
     *
     * @param array<string, mixed> $overrides
     * @return int the report's id
     */
    protected function report(User $author, array $overrides = []): int
    {
        return $this->db->insert('reports', $overrides + [
            'growout_id' => $this->growout->id, 'kind' => 'note', 'report_date' => '2026-05', 'body' => 'Growing well.',
            'created_by' => $author->id, 'created_at' => Clock::now(),
        ]);
    }

    /**
     * A public photo uploaded by $uploader, unless $overrides says otherwise.
     *
     * @param string               $entityType 'grower_copy', 'report' or 'growout'
     * @param array<string, mixed> $overrides
     * @return int the photo's id
     */
    protected function photo(User $uploader, string $entityType, int $entityId, array $overrides = []): int
    {
        // A file name is used once; the number keeps two photos of one record apart.
        static $made = 0;

        return $this->db->insert('photos', $overrides + [
            'entity_type' => $entityType, 'entity_id' => $entityId, 'file_name' => md5($uploader->id . $entityType . $entityId . '#' . ++$made),
            'width' => 800, 'height' => 600, 'is_public' => 1, 'uploaded_by' => $uploader->id,
            'created_at' => '2020-01-01 00:00:00',
        ]);
    }
}
