<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Collections;

use SarrSelectReg\Collections\GrowerCopy;
use SarrSelectReg\Collections\GrowerCopyDetails;
use SarrSelectReg\Collections\GrowerCopyReader;
use SarrSelectReg\Collections\GrowerCopyService;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Fields\RecordType;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;
use SarrSelectReg\Users\Role;
use SarrSelectReg\Users\UserRepository;

/**
 * The rules for grower copies (DECISIONS D36-D41, D52). The sample chain comes
 * from ControllerTestCase: DC-1 > SC-1 > GO-1, all added by $grower.
 *
 * $plant is SARR-000001, entered directly by $grower without "I grow this
 * plant", so it starts with no copies.
 */
final class GrowerCopyServiceTest extends ControllerTestCase
{
    private GrowerCopyService $copies;
    private GrowerCopyReader $reader;
    private Plant $plant;

    public function setUp(): void
    {
        parent::setUp();
        $this->copies = $this->app()->growerCopyService();
        $this->reader = $this->app()->growerCopyReader();
        $this->plant = $this->app()->plantService()->createDirect($this->grower, ['no_cross' => true, 'name' => 'Old clone'], []);
    }

    public function testAnyMemberAddsACopyForThemselvesWithNoApproval(): void
    {
        // Olive did not add the plant; she may still record that she holds it (D36, D52).
        $copy = $this->copies->add($this->otherGrower, $this->plant->id);

        $this->assertSame($this->otherGrower->id, $copy->userId);
        $this->assertSame('SARR-000001', $copy->plantCode());
        $this->assertTrue($copy->isGrowing());
        $this->assertTrue($copy->showHolder, 'The name is shown unless the holder turns it off (D40).');
        $this->assertSame(null, $copy->receivedFrom());
        $this->assertSame(
            'SARR-000001',
            $this->db->fetchValue("SELECT note FROM change_log WHERE entity_type = 'grower_copy' AND action = 'create' AND user_id = ?", [$this->otherGrower->id])
        );
    }

    public function testAMemberHasOneCopyOfEachPlant(): void
    {
        $copy = $this->copies->add($this->grower, $this->plant->id);

        $error = $this->assertThrows(ValidationException::class, fn () => $this->copies->add($this->grower, $this->plant->id));
        $this->assertTrue(str_contains($error->errors()['form'], 'already in your collection'));

        // An ended copy is re-opened, not replaced by a second one (D38, D39).
        $this->copies->end($this->grower, $copy->id, ['ended_date' => ['year' => '2026']]);
        $error = $this->assertThrows(ValidationException::class, fn () => $this->copies->add($this->grower, $this->plant->id));
        $this->assertTrue(str_contains($error->errors()['form'], 'Re-open'));
        $this->assertSame(1, (int) $this->db->fetchValue('SELECT COUNT(*) FROM grower_copies'));

        // Another member's copy of the same plant is a separate record.
        $this->assertSame($this->otherGrower->id, $this->copies->add($this->otherGrower, $this->plant->id)->userId);
    }

    public function testARemovedOrUnknownPlantCannotBeAdded(): void
    {
        $this->app()->plantRemovalService()->remove($this->moderator, $this->plant->id, 'Made by mistake');

        $this->assertSame(403, $this->assertThrows(HttpException::class, fn () => $this->copies->add($this->grower, $this->plant->id))->status());
        $this->assertSame(404, $this->assertThrows(HttpException::class, fn () => $this->copies->add($this->grower, 99))->status());
        $this->assertSame(0, (int) $this->db->fetchValue('SELECT COUNT(*) FROM grower_copies'));
    }

    public function testPickingOutGivesThePersonPickingACopy(): void
    {
        $plants = $this->app()->plantService();
        $picked = $plants->pickOut($this->grower, $this->growout->id, ['name' => 'Big Red'], []);
        $this->assertTrue($this->copyOf($picked, $this->grower->id)?->isGrowing() ?? false, 'The grower who picked it out holds it (D37).');

        $this->assertSame(1, (int) $this->db->fetchValue('SELECT COUNT(*) FROM grower_copies'), 'One copy, for the picker only.');
    }

    public function testDirectEntryGivesACopyOnlyWhenIGrowThisPlantIsTicked(): void
    {
        $plants = $this->app()->plantService();

        $ticked = $plants->createDirect($this->grower, ['no_cross' => true, 'grows_it' => true], []);
        $this->assertTrue($this->copyOf($ticked, $this->grower->id) !== null);

        $unticked = $plants->createDirect($this->grower, ['no_cross' => true, 'grows_it' => false], []);
        $this->assertSame(null, $this->copyOf($unticked, $this->grower->id));
    }

    public function testAPickOutWhoseCopyFailsIsRolledBackWhole(): void
    {
        // Make the copy impossible to save, as a fault at that point would.
        $this->db->run("CREATE TRIGGER fail_copy BEFORE INSERT ON grower_copies BEGIN SELECT RAISE(ABORT, 'no copy'); END");
        $plantsBefore = (int) $this->db->fetchValue('SELECT COUNT(*) FROM plants');
        $logBefore = (int) $this->db->fetchValue('SELECT COUNT(*) FROM change_log');

        $this->assertThrows(\Throwable::class, fn () => $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Half saved'], []));

        $this->assertSame($plantsBefore, (int) $this->db->fetchValue('SELECT COUNT(*) FROM plants'), 'No plant without its copy.');
        $this->assertSame($logBefore, (int) $this->db->fetchValue('SELECT COUNT(*) FROM change_log'));
    }

    public function testTheDetailsAreOptionalAndLogged(): void
    {
        $copy = $this->copies->add($this->grower, $this->plant->id);
        $this->assertFalse($this->copies->update($this->grower, $copy->id, ['show_holder' => true], []), 'Nothing typed, nothing changed.');

        $this->assertTrue($this->copies->update($this->grower, $copy->id, [
            'acquired_date' => ['year' => '2024', 'month' => '4', 'approx' => '1'],
            'from_user_id'  => (string) $this->otherGrower->id,
            'show_holder'   => true,
        ], []));
        $saved = $this->find($copy);
        $this->assertSame('c. Apr 2024', $saved->acquiredDate->format());
        $this->assertSame('Olive Other', $saved->receivedFrom());

        // A typed name replaces the member (D41).
        $this->copies->update($this->grower, $copy->id, [
            'acquired_date' => ['year' => '2024', 'month' => '4', 'approx' => '1'], 'from_name' => '  Bog   Nursery ', 'show_holder' => true,
        ], []);
        $saved = $this->find($copy);
        $this->assertSame('Bog Nursery', $saved->receivedFrom());
        $this->assertSame(null, $saved->fromUserId);

        $this->assertSame(1, (int) $this->db->fetchValue(
            "SELECT COUNT(*) FROM change_log WHERE entity_type = 'grower_copy' AND action = 'edit' AND field = 'from_name' AND new_value = 'Bog Nursery'"
        ));
    }

    public function testReceivedFromIsAMemberOrANameNeverBothAndNeverTheHolder(): void
    {
        $copy = $this->copies->add($this->grower, $this->plant->id);
        $errorsFor = fn (array $input): array => $this->assertThrows(
            ValidationException::class,
            fn () => $this->copies->update($this->grower, $copy->id, $input + ['show_holder' => true], [])
        )->errors();

        $this->assertTrue(isset($errorsFor(['from_user_id' => (string) $this->otherGrower->id, 'from_name' => 'Bog Nursery'])['from_name']));
        $this->assertTrue(isset($errorsFor(['from_user_id' => (string) $this->grower->id])['from_user_id']), 'Not from the holder.');
        $this->assertTrue(isset($errorsFor(['from_user_id' => '999'])['from_user_id']));
        $this->assertTrue(isset($errorsFor(['from_user_id' => 'x'])['from_user_id']));
        $this->assertTrue(isset($errorsFor(['from_name' => str_repeat('n', GrowerCopyDetails::FROM_NAME_MAX + 1)])['from_name']));
        $this->assertTrue(isset($errorsFor(['acquired_date' => ['month' => '4']])['acquired_date']));
        $this->assertSame(null, $this->find($copy)->receivedFrom(), 'A refused save changes nothing.');
    }

    public function testOnlyTheHolderChoosesWhetherTheirNameIsShown(): void
    {
        $copy = $this->copies->add($this->grower, $this->plant->id);

        // A Moderator's correction leaves the choice as it is, whatever the form sent (D40).
        $this->copies->update($this->moderator, $copy->id, ['from_name' => 'Bog Nursery', 'show_holder' => false, 'reason' => 'Source corrected'], []);
        $this->assertTrue($this->find($copy)->showHolder);

        $this->copies->update($this->grower, $copy->id, ['from_name' => 'Bog Nursery', 'show_holder' => false], []);
        $this->assertFalse($this->find($copy)->showHolder);
    }

    public function testASourceWhoKeepsTheirNameOffThePlantIsNotNamedAsTheSource(): void
    {
        $mine = $this->copies->add($this->grower, $this->plant->id);
        $theirs = $this->copies->add($this->otherGrower, $this->plant->id);
        // Olive shows who she received it from (D159; the unticked box is CopyReceiptTest's).
        $this->copies->update($this->otherGrower, $theirs->id, ['from_user_id' => (string) $this->grower->id, 'show_holder' => true, 'show_source' => true], []);
        $theirs = $this->app()->growerCopyRepository()->find($theirs->id);
        $this->assertSame('Gus Grower', $this->reader->sourceShownTo(null, $theirs));

        // "Received from Gus" would say Gus holds it (D40).
        $this->copies->update($this->grower, $mine->id, ['show_holder' => false], []);
        $this->assertSame('a member who does not show their name', $this->reader->sourceShownTo(null, $theirs));
        foreach ([$this->grower, $this->otherGrower, $this->moderator] as $viewer) {
            $this->assertSame('Gus Grower', $this->reader->sourceShownTo($viewer, $theirs), $viewer->displayName);
        }
        $this->assertSame(null, $this->reader->sourceShownTo(null, $this->app()->growerCopyRepository()->find($mine->id)));
    }

    public function testTheViewersOwnCopyComesFirstNeverBehindMoreHolders(): void
    {
        $users = new UserRepository($this->db);
        for ($i = 1; $i <= GrowerCopyReader::HOLDERS_SHOWN; $i++) {
            $holder = $users->findById($users->create("Holder $i", "holder$i@example.org", self::unusedPasswordHash(), Role::Grower));
            $this->copies->add($holder, $this->plant->id);
        }
        // Gus adds his copy last and hides his name; there are now more holders than one batch shows.
        $mine = $this->copies->add($this->grower, $this->plant->id);
        $this->copies->update($this->grower, $mine->id, ['show_holder' => false], []);
        $firstName = static fn (array $holders): string => $holders['named'][0]->holderName;

        $this->assertSame('Gus Grower', $firstName($this->reader->holdersOf($this->plant, $this->grower)));
        $this->assertSame(GrowerCopyReader::HOLDERS_SHOWN, count($this->reader->holdersOf($this->plant, $this->grower)['named']));
        // Everyone else: oldest first, as before.
        foreach ([null, $this->otherGrower, $this->moderator] as $viewer) {
            $this->assertSame('Holder 1', $firstName($this->reader->holdersOf($this->plant, $viewer)));
        }
    }

    public function testACopyIsEndedWithADateAndCanBeReopened(): void
    {
        $copy = $this->copies->add($this->grower, $this->plant->id);
        $this->copies->update($this->grower, $copy->id, ['acquired_date' => ['year' => '2024'], 'show_holder' => true], []);

        $endWith = fn (array $input): array => $this->assertThrows(
            ValidationException::class,
            fn () => $this->copies->end($this->grower, $copy->id, $input)
        )->errors();
        $this->assertTrue(isset($endWith([])['ended_date']), 'The date is required.');
        $this->assertTrue(isset($endWith(['ended_date' => ['year' => '2023']])['ended_date']), 'Not before it was acquired.');
        $this->assertTrue(isset($endWith(['ended_date' => ['year' => '2026'], 'ended_note' => str_repeat('n', GrowerCopyDetails::ENDED_NOTE_MAX + 1)])['ended_note']));
        $this->assertTrue($this->find($copy)->isGrowing());

        $this->copies->end($this->grower, $copy->id, ['ended_date' => ['year' => '2026', 'month' => '2'], 'ended_note' => ' died over  winter ']);
        $ended = $this->find($copy);
        $this->assertFalse($ended->isGrowing());
        $this->assertSame('Feb 2026', $ended->endedDate->format());
        $this->assertSame('died over winter', $ended->endedNote);
        $this->assertSame(0, $this->reader->holdersOf($this->plant)['count'], 'An ended copy is not counted (D39).');

        $this->assertTrue(isset($this->assertThrows(ValidationException::class, fn () => $this->copies->end($this->grower, $copy->id, ['ended_date' => ['year' => '2026']]))->errors()['form']));
        $late = $this->assertThrows(ValidationException::class, fn () => $this->copies->update($this->grower, $copy->id, ['acquired_date' => ['year' => '2027'], 'show_holder' => true], []));
        $this->assertTrue(isset($late->errors()['acquired_date']), 'Not acquired after it was no longer held.');

        $this->copies->reopen($this->grower, $copy->id);
        $reopened = $this->find($copy);
        $this->assertTrue($reopened->isGrowing());
        $this->assertSame(null, $reopened->endedNote);
        $this->assertSame(1, $this->reader->holdersOf($this->plant)['count']);
        $this->assertTrue(isset($this->assertThrows(ValidationException::class, fn () => $this->copies->reopen($this->grower, $copy->id))->errors()['form']));

        // Both steps are in the change log; the re-opening keeps the old date and note.
        $this->assertSame('died over winter', $this->db->fetchValue("SELECT note FROM change_log WHERE entity_type = 'grower_copy' AND action = 'end' AND new_value = '2026-02'"));
        $this->assertSame('died over winter', $this->db->fetchValue("SELECT note FROM change_log WHERE entity_type = 'grower_copy' AND action = 'reopen' AND old_value = '2026-02'"));
    }

    public function testTheHolderModeratorsAndAdminsMayChangeACopyAndNobodyElse(): void
    {
        $copy = $this->copies->add($this->grower, $this->plant->id);
        $ended = ['ended_date' => ['year' => '2026']];

        foreach ([
            fn () => $this->copies->update($this->otherGrower, $copy->id, ['from_name' => 'Mine now'], []),
            fn () => $this->copies->end($this->otherGrower, $copy->id, $ended),
            fn () => $this->copies->reopen($this->otherGrower, $copy->id),
        ] as $attempt) {
            $this->assertSame(403, $this->assertThrows(HttpException::class, $attempt)->status());
        }
        $this->assertFalse($this->reader->canManage(null, $copy));
        $this->assertTrue($this->find($copy)->isGrowing());

        // Moderators and Admins may, and must say why each time (D61).
        foreach ([
            fn () => $this->copies->end($this->moderator, $copy->id, $ended),
            fn () => $this->copies->update($this->admin, $copy->id, ['from_name' => 'Corrected'], []),
        ] as $attempt) {
            $this->assertTrue(isset($this->assertThrows(ValidationException::class, $attempt)->errors()['reason']));
        }
        $this->assertTrue($this->find($copy)->isGrowing());

        $this->copies->end($this->moderator, $copy->id, $ended + ['reason' => 'Holder left the site']);
        $noReason = $this->assertThrows(ValidationException::class, fn () => $this->copies->reopen($this->admin, $copy->id));
        $this->assertTrue(isset($noReason->errors()['reason']));
        $this->copies->reopen($this->admin, $copy->id, 'Ended by mistake');
        $this->assertTrue($this->copies->update($this->admin, $copy->id, ['from_name' => 'Corrected', 'reason' => 'Wrong source'], []));
        $this->assertSame('Corrected', $this->find($copy)->receivedFrom());
        $this->assertSame(
            ['Holder left the site', 'Ended by mistake', 'Wrong source'],
            array_column($this->db->fetchAll("SELECT note FROM change_log WHERE entity_type = 'grower_copy' AND action = 'moderator_edit' ORDER BY id"), 'note')
        );

        // The holder never needs one.
        $this->assertTrue($this->copies->update($this->grower, $copy->id, ['from_name' => 'My own', 'show_holder' => true], []));
    }

    public function testHeldInCountsGrowingCopiesAndNamesOnlyHoldersWhoAllowIt(): void
    {
        $mine = $this->copies->add($this->grower, $this->plant->id);
        $this->copies->add($this->otherGrower, $this->plant->id);
        $gone = $this->copies->add($this->moderator, $this->plant->id);
        $this->copies->update($this->grower, $mine->id, ['show_holder' => false], []);
        $this->copies->end($this->moderator, $gone->id, ['ended_date' => ['year' => '2026']]);

        $names = static fn (array $holders): array => array_map(static fn (GrowerCopy $copy): string => $copy->holderName, $holders['named']);
        $holders = $this->reader->holdersOf($this->plant);
        $this->assertSame(2, $holders['count']);
        $this->assertSame(['Olive Other'], $names($holders));
        $this->assertSame(['Olive Other'], $names($this->reader->holdersOf($this->plant, $this->otherGrower)));

        // Moderators and Admins are told every holder (D62).
        foreach ([$this->moderator, $this->admin] as $staff) {
            $all = $this->reader->holdersOf($this->plant, $staff);
            $this->assertSame(2, $all['count']);
            $this->assertSame(['Gus Grower', 'Olive Other'], $names($all));
        }
    }

    public function testCopiesOfARemovedPlantAreHiddenAndLockedUntilItIsRestored(): void
    {
        $copy = $this->copies->add($this->grower, $this->plant->id);
        $removal = $this->app()->plantRemovalService();
        $removal->remove($this->moderator, $this->plant->id, 'Made by mistake');

        $this->assertSame([], $this->app()->growerCopyRepository()->forUser($this->grower->id, 50, 0), 'Hidden with its plant.');
        $this->assertSame(0, $this->reader->holdersOf($this->plant)['count']);
        foreach ([$this->grower, $this->moderator] as $user) {
            $refused = $this->assertThrows(HttpException::class, fn () => $this->copies->end($user, $copy->id, ['ended_date' => ['year' => '2026']]));
            $this->assertSame(403, $refused->status());
        }

        $removal->restore($this->moderator, $this->plant->id);
        $this->assertSame(1, count($this->app()->growerCopyRepository()->forUser($this->grower->id, 50, 0)), 'Back with its plant.');
        $this->assertSame(1, $this->reader->holdersOf($this->plant)['count']);
    }

    public function testAMergeLeavesTheCopiesWithTheMergedRecord(): void
    {
        $kept = $this->app()->plantService()->createDirect($this->grower, ['no_cross' => true, 'name' => 'Old clone again'], []);
        $copy = $this->copies->add($this->otherGrower, $this->plant->id);

        $this->app()->plantRemovalService()->merge($this->moderator, $this->plant->id, $kept->code(), 'Same plant, entered twice');

        $this->assertSame($this->plant->id, $this->find($copy)->plantId, 'Not moved to the kept record.');
        $this->assertSame(0, $this->reader->holdersOf($kept)['count']);
        $this->assertSame([], $this->app()->growerCopyRepository()->forUser($this->otherGrower->id, 50, 0));
    }

    public function testCustomFieldsAreSavedWithTheCopy(): void
    {
        $this->makeField(RecordType::GrowerCopy, 'Setup', 'short_text');
        $this->makeField(RecordType::GrowerCopy, 'Pot size', 'whole_number', ['is_required' => true]);
        $copy = $this->copies->add($this->grower, $this->plant->id);

        $missing = $this->assertThrows(ValidationException::class, fn () => $this->copies->update($this->grower, $copy->id, ['from_name' => 'Bog Nursery', 'show_holder' => true], ['setup' => 'bog bed']));
        $this->assertTrue(isset($missing->errors()['custom.pot_size']));
        $this->assertSame(null, $this->find($copy)->receivedFrom(), 'Built-in and custom fields are saved together or not at all.');

        $this->assertTrue($this->copies->update($this->grower, $copy->id, ['show_holder' => true], ['setup' => 'bog bed', 'pot_size' => '12']));
        $this->assertSame('bog bed', $this->app()->fieldValueService()->load(RecordType::GrowerCopy, $copy->id)['setup']);
    }

    private function find(GrowerCopy $copy): GrowerCopy
    {
        return $this->app()->growerCopyRepository()->find($copy->id);
    }

    private function copyOf(Plant $plant, int $userId): ?GrowerCopy
    {
        return $this->app()->growerCopyRepository()->findFor($plant->id, $userId);
    }
}
