<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Crosses;

use SarrSelectReg\Audit\ChangeLog;
use SarrSelectReg\Audit\ChangeLogFilter;
use SarrSelectReg\Audit\ChangeLogRepository;
use SarrSelectReg\Audit\LoggedKind;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Crosses\DirectionalCross;
use SarrSelectReg\Crosses\DirectionalCrossRepository;
use SarrSelectReg\Crosses\DirectionalCrossService;
use SarrSelectReg\Crosses\DuplicateCrossException;
use SarrSelectReg\Crosses\ReciprocalLinkService;
use SarrSelectReg\Fields\RecordType;
use SarrSelectReg\Tests\Fields\FieldsTestCase;
use SarrSelectReg\Users\Role;
use SarrSelectReg\Users\User;
use SarrSelectReg\Users\UserRepository;

final class DirectionalCrossServiceTest extends FieldsTestCase
{
    private DirectionalCrossRepository $crosses;
    private DirectionalCrossService $service;
    private ReciprocalLinkService $reciprocals;
    private User $otherGrower;
    private User $moderator;

    public function setUp(): void
    {
        parent::setUp();
        $this->crosses = new DirectionalCrossRepository($this->db);
        $changeLog = new ChangeLog($this->db);
        $this->reciprocals = new ReciprocalLinkService($this->db, $this->crosses, $changeLog);
        $this->service = new DirectionalCrossService($this->db, $this->crosses, $this->reciprocals, $this->values, $changeLog);

        $users = new UserRepository($this->db);
        $this->otherGrower = $users->findById($users->create('Olive Other', 'olive@example.org', self::unusedPasswordHash(), Role::Grower));
        $this->moderator = $users->findById($users->create('Mo Moderator', 'mo@example.org', self::unusedPasswordHash(), Role::Moderator));
    }

    public function testCreateStoresTidiedParentsAndCode(): void
    {
        $cross = $this->record('  S. flava ', 'S.  purpurea');

        $this->assertSame('S. flava', $cross->podParent);
        $this->assertSame('S. purpurea', $cross->pollenParent);
        $this->assertSame('DC-000001', $cross->code());
        $this->assertSame('Gus Grower', $cross->createdByName);
    }

    public function testParentsAreRequired(): void
    {
        $error = $this->assertThrows(ValidationException::class, fn () => $this->record('', '   '));

        $this->assertSame(['pod_parent', 'pollen_parent'], array_keys($error->errors()));
    }

    public function testSameCrossCannotBeRecordedTwiceEvenWithDifferentTyping(): void
    {
        $first = $this->record('S. flava', 'S. purpurea');

        $duplicate = $this->assertThrows(DuplicateCrossException::class, fn () => $this->record('s. FLAVA', ' s. purpurea'));

        $this->assertSame($first->id, $duplicate->existing->id);
    }

    public function testReverseCrossIsSeparateAndLinkedBothWays(): void
    {
        $ab = $this->record('S. flava', 'S. purpurea');
        $ba = $this->record('S. purpurea', 'S. flava');

        $this->assertSame($ab->id, $ba->reciprocalId);
        $this->assertSame($ba->id, $this->crosses->find($ab->id)->reciprocalId);
    }

    public function testSelfCrossHasNoReciprocal(): void
    {
        $cross = $this->record('S. flava', 'S. flava');

        $this->assertSame(null, $cross->reciprocalId);
    }

    public function testChangingParentsMovesTheReciprocalLink(): void
    {
        $ab = $this->record('S. flava', 'S. purpurea');
        $ba = $this->record('S. purpurea', 'S. flava');
        $ca = $this->record('S. minor', 'S. flava');

        // B × A becomes A × C: the old link goes, and C × A (already recorded) matches.
        $this->assertTrue($this->service->update($this->grower, $ba->id, ['pod_parent' => 'S. flava', 'pollen_parent' => 'S. minor'], []));
        $changed = $this->crosses->find($ba->id);

        $this->assertSame($ca->id, $changed->reciprocalId);
        $this->assertFalse($changed->reciprocalByHand, 'A link the site made is not marked as by hand.');
        $this->assertSame(null, $this->crosses->find($ab->id)->reciprocalId);
        $this->assertSame($changed->id, $this->crosses->find($ca->id)->reciprocalId);
    }

    public function testFixingCapitalsKeepsTheReciprocalLink(): void
    {
        $ab = $this->record('s. flava', 'S. purpurea');
        $ba = $this->record('S. purpurea', 'S. flava');

        $this->service->update($this->grower, $ab->id, ['pod_parent' => 'S. flava', 'pollen_parent' => 'S. purpurea'], []);

        $this->assertSame('S. flava', $this->crosses->find($ab->id)->podParent);
        $this->assertSame($ba->id, $this->crosses->find($ab->id)->reciprocalId);
    }

    public function testEditingIntoAnExistingCrossIsRefused(): void
    {
        $this->record('S. flava', 'S. purpurea');
        $other = $this->record('S. minor', 'S. purpurea');

        $this->assertThrows(DuplicateCrossException::class, fn () => $this->service->update(
            $this->grower,
            $other->id,
            ['pod_parent' => 'S. flava', 'pollen_parent' => 'S. purpurea'],
            []
        ));
    }

    public function testOnlyCreatorAndModeratorsMayEdit(): void
    {
        $cross = $this->record('S. flava', 'S. purpurea');
        $input = ['pod_parent' => 'S. flava', 'pollen_parent' => 'S. alata'];

        $this->assertFalse($this->service->canEdit(null, $cross));
        $this->assertFalse($this->service->canEdit($this->otherGrower, $cross));
        $this->assertTrue($this->service->canEdit($this->moderator, $cross));
        $this->assertThrows(HttpException::class, fn () => $this->service->update($this->otherGrower, $cross->id, $input, []));

        $this->service->update($this->moderator, $cross->id, $input + ['reason' => 'Parent name corrected'], []);
        $this->assertSame('S. alata', $this->crosses->find($cross->id)->pollenParent);
    }

    public function testModeratorCanLinkAndUnlinkByHand(): void
    {
        $ab = $this->record('S. flava var. rubricaulis', 'S. purpurea');
        $ba = $this->record('S. purpurea', 'S. flava rubricaulis'); // typed differently: no automatic link
        $this->assertSame(null, $ba->reciprocalId);

        $this->assertThrows(HttpException::class, fn () => $this->reciprocals->linkReciprocal($this->grower, $ab->id, $ba->code()));

        // Linking by hand always needs a reason, kept in the change log (D63).
        $noReason = $this->assertThrows(ValidationException::class, fn () => $this->reciprocals->linkReciprocal($this->moderator, $ab->id, $ba->code()));
        $this->assertTrue(isset($noReason->errors()['reason']));
        $this->assertSame(null, $this->crosses->find($ab->id)->reciprocalId);

        $this->reciprocals->linkReciprocal($this->moderator, $ab->id, 'dc-' . $ba->id, 'Typed differently');
        $this->assertSame(1, (int) $this->db->fetchValue("SELECT COUNT(*) FROM change_log WHERE entity_type = 'directional_cross' AND action = 'moderator_edit' AND note = 'Typed differently'"));
        $this->assertThrows(ValidationException::class, fn () => $this->reciprocals->unlinkReciprocal($this->moderator, $ba->id));
        $this->assertSame($ba->id, $this->crosses->find($ab->id)->reciprocalId);
        $this->assertSame($ab->id, $this->crosses->find($ba->id)->reciprocalId);

        $this->assertTrue($this->reciprocals->unlinkReciprocal($this->moderator, $ba->id, 'Linked by mistake'));
        $this->assertSame(null, $this->crosses->find($ab->id)->reciprocalId);
        $this->assertSame(null, $this->crosses->find($ba->id)->reciprocalId);
        $this->assertFalse($this->crosses->find($ab->id)->reciprocalByHand, 'Unlinking clears the by-hand mark.');

        // Unlinking again reports that there was nothing to remove.
        $this->assertFalse($this->reciprocals->unlinkReciprocal($this->moderator, $ba->id, 'Checking'));
    }

    public function testHandMadeLinkSurvivesAParentNameEdit(): void
    {
        // D16: a Moderator's link is kept when a parent name is corrected.
        $ab = $this->record('S. flava var. rubricaulis', 'S. purpurea');
        $ba = $this->record('S. purpurea', 'S. flava rubricaulis');
        $this->reciprocals->linkReciprocal($this->moderator, $ab->id, $ba->code(), 'Typed differently');
        $this->assertTrue($this->crosses->find($ab->id)->reciprocalByHand);

        $this->service->update($this->grower, $ba->id, ['pod_parent' => 'S. purpurea', 'pollen_parent' => 'S. flava var. rubricaulis'], []);

        $this->assertSame($ab->id, $this->crosses->find($ba->id)->reciprocalId);
        $this->assertSame($ba->id, $this->crosses->find($ab->id)->reciprocalId);
        $this->assertTrue($this->crosses->find($ba->id)->reciprocalByHand);
    }

    public function testSavingWithoutChangesReportsNoChange(): void
    {
        $cross = $this->record('S. flava', 'S. purpurea');

        $this->assertFalse($this->service->update($this->grower, $cross->id, ['pod_parent' => 'S. flava', 'pollen_parent' => 'S. purpurea'], []));
        $this->assertSame(null, $this->crosses->find($cross->id)->updatedAt);
    }

    public function testHandLinkRefusesBadTargets(): void
    {
        $ab = $this->record('S. flava', 'S. purpurea');
        $ba = $this->record('S. purpurea', 'S. flava');   // linked to $ab automatically
        $cd = $this->record('S. minor', 'S. alata');

        // Not an ID, no such cross, itself, a cross already linked to another.
        foreach (['nonsense', 'DC-000099', $cd->code(), $ba->code()] as $target) {
            $this->assertThrows(ValidationException::class, fn () => $this->reciprocals->linkReciprocal($this->moderator, $cd->id, $target, 'Trying'));
        }
        // This cross is already linked itself.
        $this->assertThrows(ValidationException::class, fn () => $this->reciprocals->linkReciprocal($this->moderator, $ab->id, $cd->code(), 'Trying'));
    }

    public function testCustomFieldsAreCheckedAndSavedWithTheCross(): void
    {
        $this->makeField(RecordType::DirectionalCross, 'Purpose', 'short_text', ['is_required' => true]);

        $error = $this->assertThrows(ValidationException::class, fn () => $this->record('', 'S. flava'));
        $this->assertSame(['pod_parent', 'custom.purpose'], array_keys($error->errors()), 'every problem is reported at once');

        $cross = $this->service->create($this->grower, ['pod_parent' => 'S. alata', 'pollen_parent' => 'S. flava'], ['purpose' => 'Red tubes']);
        $this->assertSame(['purpose' => 'Red tubes'], $this->values->load(RecordType::DirectionalCross, $cross->id));
    }

    public function testChangesAreLogged(): void
    {
        $cross = $this->record('S. flava', 'S. purpurea');
        $this->service->update($this->grower, $cross->id, ['pod_parent' => 'S. flava', 'pollen_parent' => 'S. alata'], []);

        $fields = array_column((new ChangeLogRepository($this->db))->find(ChangeLogFilter::ofRecord(LoggedKind::from('directional_cross'), $cross->id), 100), 'field');

        $this->assertSame(['pollen_parent', null], $fields, 'newest first: the edit, then the create');
    }

    private function record(string $pod, string $pollen): DirectionalCross
    {
        return $this->service->create($this->grower, ['pod_parent' => $pod, 'pollen_parent' => $pollen], []);
    }
}
