<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Collections;

use SarrSelectReg\Collections\GrowerCopy;
use SarrSelectReg\Collections\GrowerCopyReader;
use SarrSelectReg\Collections\GrowerCopyService;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\Migrator;
use SarrSelectReg\Core\PartialDate;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;
use SarrSelectReg\Users\Role;
use SarrSelectReg\Users\User;
use SarrSelectReg\Users\UserRepository;

/**
 * How a plant was received (D159, answers e, f and g; PLANT_PAGE_PLAN.md
 * step 5): the migration, "Received as", "Number" and "Show who I received
 * this from" on the collection record, the one rule for who reads a source,
 * and the Collections table of the plant's page.
 *
 * $plant is SARR-000001, entered by $grower (Gus Grower) with no copies.
 * $third is a member who neither holds the plant nor is anyone's source.
 */
final class CopyReceiptTest extends ControllerTestCase
{
    private const HIDDEN_MEMBER = 'a member who does not show their name';

    private GrowerCopyService $copies;
    private GrowerCopyReader $reader;
    private Plant $plant;
    private User $third;

    public function setUp(): void
    {
        parent::setUp();
        $this->copies = $this->app()->growerCopyService();
        $this->reader = $this->app()->growerCopyReader();
        $this->plant = $this->app()->plantService()->createDirect($this->grower, ['no_cross' => true, 'name' => 'Old clone'], []);
        $users = new UserRepository($this->db);
        $this->third = $users->findById($users->create('Tess Third', 'tess@example.org', self::unusedPasswordHash(), Role::Grower));
    }

    // ---- The migration -------------------------------------------------------

    public function testTheMigrationLeavesCollectionRecordsAsTheyWereWithTheSourceNotShown(): void
    {
        // A database as it stood before 0039, with a collection record that has a date and a typed source.
        $all = dirname(__DIR__, 2) . '/database/migrations';
        $folder = sys_get_temp_dir() . '/sarrreg_before_0039_' . bin2hex(random_bytes(4));
        mkdir($folder);
        try {
            foreach (glob($all . '/*.sql') ?: [] as $file) {
                if (strcmp(basename($file), '0039') < 0) {
                    copy($file, $folder . '/' . basename($file));
                }
            }
            $db = new Database(':memory:');
            (new Migrator($db, $folder))->migrate();
            $userId = (new UserRepository($db))->create('Gail Grower', 'gail@example.org', self::unusedPasswordHash(), Role::Grower);
            $db->run("INSERT INTO plants (name, name_key, created_by, created_at) VALUES ('Old clone', 'old clone', ?, '2026-12-01 10:00:00')", [$userId]);
            $db->run(
                "INSERT INTO grower_copies (plant_id, user_id, acquired_date, acquired_date_approx, from_name, show_holder, created_at)
                 VALUES (1, ?, '2025-02-19', 1, 'Bog Nursery', 1, '2026-12-01 10:00:00')",
                [$userId]
            );
            $before = $db->fetchAll('SELECT * FROM grower_copies ORDER BY id');

            copy($all . '/0039_add_copy_receipt_columns.sql', $folder . '/0039_add_copy_receipt_columns.sql');
            $this->assertSame(['0039_add_copy_receipt_columns.sql'], (new Migrator($db, $folder))->migrate());
            $after = $db->fetchAll('SELECT * FROM grower_copies ORDER BY id');
        } finally {
            array_map('unlink', glob($folder . '/*') ?: []);
            rmdir($folder);
        }

        $this->assertSame(1, count($after));
        $this->assertSame(
            $before[0] + ['received_as' => null, 'number_received' => null, 'show_source' => 0],
            $after[0],
            'Every old column as it was; the new facts empty, the source not shown.'
        );
        $this->assertSame('Bog Nursery', $after[0]['from_name']);
    }

    // ---- The save ------------------------------------------------------------

    public function testTheHolderSavesTheReceiptAndEachChangeIsInTheHistory(): void
    {
        $copy = $this->copies->add($this->grower, $this->plant->id);
        $this->assertSame([null, null, false], [$copy->receivedAs, $copy->numberReceived, $copy->showSource], 'Empty, and the source not shown, to start.');

        $this->assertTrue($this->copies->update($this->grower, $copy->id, [
            'show_holder' => true, 'received_as' => 'unique_plant', 'number_received' => ' 3 ', 'show_source' => true,
        ], []));
        $saved = $this->find($copy);
        $this->assertSame(['unique_plant', 3, true], [$saved->receivedAs, $saved->numberReceived, $saved->showSource]);
        foreach (['received_as' => 'unique_plant', 'number_received' => '3', 'show_source' => '1'] as $field => $new) {
            $this->assertSame(1, (int) $this->db->fetchValue(
                "SELECT COUNT(*) FROM change_log WHERE entity_type = 'grower_copy' AND action = 'edit' AND entity_id = ? AND field = ? AND new_value = ?",
                [$copy->id, $field, $new]
            ), $field);
        }

        // The same again changes nothing; emptied boxes are stored as "not recorded".
        $this->assertFalse($this->copies->update($this->grower, $copy->id, [
            'show_holder' => true, 'received_as' => 'unique_plant', 'number_received' => '3', 'show_source' => true,
        ], []));
        $this->copies->update($this->grower, $copy->id, ['show_holder' => true, 'received_as' => '', 'number_received' => ''], []);
        $emptied = $this->find($copy);
        $this->assertSame([null, null, false], [$emptied->receivedAs, $emptied->numberReceived, $emptied->showSource]);
    }

    public function testAChoiceOffTheListOrANumberThatIsNotAWholeNumberIsRefused(): void
    {
        $copy = $this->copies->add($this->grower, $this->plant->id);
        $errorsFor = fn (array $input): array => $this->assertThrows(
            ValidationException::class,
            fn () => $this->copies->update($this->grower, $copy->id, $input + ['show_holder' => true], [])
        )->errors();

        $this->assertTrue(isset($errorsFor(['received_as' => 'cutting'])['received_as']));
        foreach (['0', '-2', '2.5', 'three', '10000'] as $number) {
            $this->assertTrue(isset($errorsFor(['number_received' => $number])['number_received']), $number);
        }
        $this->assertSame(null, $this->find($copy)->numberReceived, 'A refused save changes nothing.');
    }

    public function testShowingTheSourceIsTheHoldersOwnChoice(): void
    {
        $copy = $this->copies->add($this->grower, $this->plant->id);

        // A Moderator's correction leaves the choice as it is, whatever the form sent.
        $this->copies->update($this->moderator, $copy->id, ['from_name' => 'Bog Nursery', 'received_as' => 'division', 'show_source' => true, 'reason' => 'Source corrected'], []);
        $this->assertFalse($this->find($copy)->showSource);
        $this->assertSame('division', $this->find($copy)->receivedAs);

        $this->copies->update($this->grower, $copy->id, ['from_name' => 'Bog Nursery', 'received_as' => 'division', 'show_holder' => true, 'show_source' => true], []);
        $this->copies->update($this->moderator, $copy->id, ['from_name' => 'Bog Nursery', 'number_received' => '2', 'reason' => 'Number added'], []);
        $this->assertTrue($this->find($copy)->showSource);
    }

    // ---- Who reads a source --------------------------------------------------

    public function testATypedSourceIsReadByOthersOnlyWhenTheHolderShowsIt(): void
    {
        $copy = $this->copies->add($this->grower, $this->plant->id);
        $this->copies->update($this->grower, $copy->id, ['from_name' => 'Bog Nursery', 'show_holder' => true], []);
        $copy = $this->find($copy);

        foreach ([null, $this->otherGrower] as $viewer) {
            $this->assertSame(GrowerCopyReader::SOURCE_NOT_SHOWN, $this->reader->sourceShownTo($viewer, $copy));
        }
        foreach ([$this->grower, $this->moderator, $this->admin] as $viewer) {
            $this->assertSame('Bog Nursery', $this->reader->sourceShownTo($viewer, $copy), $viewer->displayName);
        }

        $this->copies->update($this->grower, $copy->id, ['from_name' => 'Bog Nursery', 'show_holder' => true, 'show_source' => true], []);
        foreach ([null, $this->otherGrower, $this->grower, $this->moderator, $this->admin] as $viewer) {
            $this->assertSame('Bog Nursery', $this->reader->sourceShownTo($viewer, $this->find($copy)));
        }
    }

    public function testAMemberSourceIsReadByOthersOnlyWhenShownAndNeverWhenTheyHideTheirOwnHolding(): void
    {
        $mine = $this->copies->add($this->grower, $this->plant->id);
        $theirs = $this->copies->add($this->otherGrower, $this->plant->id);
        $from = ['from_user_id' => (string) $this->grower->id, 'show_holder' => true];
        $this->copies->update($this->otherGrower, $theirs->id, $from, []);

        // Not ticked: the holder, the source himself, a Moderator and an Admin.
        foreach ([null, $this->third] as $viewer) {
            $this->assertSame(GrowerCopyReader::SOURCE_NOT_SHOWN, $this->reader->sourceShownTo($viewer, $this->find($theirs)));
        }
        foreach ([$this->otherGrower, $this->grower, $this->moderator, $this->admin] as $viewer) {
            $this->assertSame('Gus Grower', $this->reader->sourceShownTo($viewer, $this->find($theirs)), $viewer->displayName);
        }

        // Ticked: everyone.
        $this->copies->update($this->otherGrower, $theirs->id, $from + ['show_source' => true], []);
        foreach ([null, $this->third] as $viewer) {
            $this->assertSame('Gus Grower', $this->reader->sourceShownTo($viewer, $this->find($theirs)));
        }

        // Ticked, but Gus keeps his name off this plant (D40): "received from Gus" would say he holds it.
        $this->copies->update($this->grower, $mine->id, ['show_holder' => false], []);
        foreach ([null, $this->third] as $viewer) {
            $this->assertSame(self::HIDDEN_MEMBER, $this->reader->sourceShownTo($viewer, $this->find($theirs)));
        }
        foreach ([$this->otherGrower, $this->grower, $this->moderator, $this->admin] as $viewer) {
            $this->assertSame('Gus Grower', $this->reader->sourceShownTo($viewer, $this->find($theirs)), $viewer->displayName);
        }

        $this->assertSame(null, $this->reader->sourceShownTo(null, $this->find($mine)), 'No source recorded.');
    }

    public function testWhenTheHolderHidesTheirNameTheirSourcesAreHiddenFromAllButThemModeratorsAndAdmins(): void
    {
        $mine = $this->copies->add($this->grower, $this->plant->id);
        $theirs = $this->copies->add($this->otherGrower, $this->plant->id);
        // Olive hides her name but ticks "Show who I received this from": the source (Gus) and a later receipt's.
        $this->copies->update($this->otherGrower, $theirs->id, ['from_user_id' => (string) $this->grower->id, 'show_holder' => false, 'show_source' => true], []);
        $receipt = $this->app()->laterReceiptService()->add($this->otherGrower, $theirs->id, ['from_name' => 'Hidden Receipt Src', 'show_source' => true]);
        $theirs = $this->find($theirs);

        // A visitor, another member, and even Gus, the source himself: the source would say whose collection it is.
        foreach ([null, $this->third, $this->grower] as $viewer) {
            $name = $viewer?->displayName ?? 'visitor';
            $this->assertSame(GrowerCopyReader::SOURCE_NOT_SHOWN, $this->reader->sourceShownTo($viewer, $theirs), $name);
            $this->assertSame(GrowerCopyReader::SOURCE_NOT_SHOWN, $this->reader->sourceShownTo($viewer, $theirs, $receipt), $name);
            $body = $this->send('GET', $theirs->path(), $viewer)->body();
            $this->assertFalse(str_contains($body, 'Hidden Receipt Src'), $name);
            $this->assertSame(1, preg_match('~<dt>Received from</dt>\s*<dd>\s*Not shown\s~', $body), $name);
        }
        foreach ([$this->otherGrower, $this->moderator, $this->admin] as $viewer) {
            $this->assertSame('Gus Grower', $this->reader->sourceShownTo($viewer, $theirs), $viewer->displayName);
            $this->assertSame('Hidden Receipt Src', $this->reader->sourceShownTo($viewer, $theirs, $receipt), $viewer->displayName);
            $body = $this->send('GET', $theirs->path(), $viewer)->body();
            $this->assertTrue(str_contains($body, 'Hidden Receipt Src'), $viewer->displayName);
            // The note beside it says what others read: nothing while the name is hidden.
            $this->assertFalse(str_contains($body, 'shown to everyone'), $viewer->displayName);
        }

        // Once Olive shows her name again, her ticks count as before.
        $this->copies->update($this->otherGrower, $theirs->id, ['from_user_id' => (string) $this->grower->id, 'show_holder' => true, 'show_source' => true], []);
        $this->assertSame('Gus Grower', $this->reader->sourceShownTo(null, $this->find($theirs)));
        $this->assertSame('Hidden Receipt Src', $this->reader->sourceShownTo(null, $this->find($theirs), $receipt));
        $this->assertSame(null, $this->reader->sourceShownTo(null, $mine), 'No source recorded.');
    }

    // ---- The collection record's page and form -------------------------------

    public function testTheRecordsPageShowsAnUntickedSourceOnlyToThoseWhoMayReadIt(): void
    {
        $copy = $this->copies->add($this->grower, $this->plant->id);
        $this->copies->update($this->grower, $copy->id, [
            'from_name' => 'Bog Nursery', 'show_holder' => true, 'received_as' => 'division', 'number_received' => '2',
            'acquired_date' => ['year' => '2025', 'month' => '2', 'day' => '19'],
        ], []);

        foreach ([null, $this->otherGrower] as $viewer) {
            $body = $this->send('GET', $copy->path(), $viewer)->body();
            $this->assertFalse(str_contains($body, 'Bog Nursery'));
            $this->assertTrue(str_contains($body, GrowerCopyReader::SOURCE_NOT_SHOWN));
            $this->assertTrue(str_contains($body, 'Division') && str_contains($body, 'Feb 19, 2025'), 'The date as typed; what it was received as.');
        }
        foreach ([$this->grower, $this->moderator, $this->admin] as $viewer) {
            $body = $this->send('GET', $copy->path(), $viewer)->body();
            $this->assertTrue(str_contains($body, 'Bog Nursery') && str_contains($body, 'not shown to others'), $viewer->displayName);
        }

        $this->copies->update($this->grower, $copy->id, ['from_name' => 'Bog Nursery', 'show_holder' => true, 'show_source' => true], []);
        $this->assertTrue(str_contains($this->send('GET', $copy->path(), null)->body(), 'Bog Nursery'));
    }

    public function testTheFormHasTheReceiptBoxesAndSavesThem(): void
    {
        $copy = $this->copies->add($this->grower, $this->plant->id);

        $form = $this->send('GET', $copy->path() . '/edit', $this->grower)->body();
        foreach (['name="received_as"', '<option value="">Not recorded</option>', '<option value="unique_plant" >Unique Plant</option>', 'name="number_received"', 'name="show_source"', 'Show who I received this from'] as $part) {
            $this->assertTrue(str_contains($form, $part), $part);
        }
        $this->assertFalse(str_contains($form, 'name="show_source" value="1" checked'), 'Unticked to start.');
        $this->assertFalse(str_contains($this->send('GET', $copy->path() . '/edit', $this->moderator)->body(), 'name="show_source"'), 'Only the holder chooses.');

        $this->assertRedirect($this->send('POST', $copy->path() . '/edit', $this->grower, [
            'from_name' => 'Bog Nursery', 'show_holder' => '1', 'received_as' => 'seedling', 'number_received' => '5', 'show_source' => '1',
        ]), $copy->path());
        $saved = $this->find($copy);
        $this->assertSame(['seedling', 5, true], [$saved->receivedAs, $saved->numberReceived, $saved->showSource]);
        $this->assertTrue(str_contains($this->send('GET', $copy->path() . '/edit', $this->grower)->body(), 'name="show_source" value="1" checked'));

        $bad = $this->send('POST', $copy->path() . '/edit', $this->grower, ['show_holder' => '1', 'number_received' => 'lots']);
        $this->assertSame(422, $bad->status());
        $this->assertTrue(str_contains($bad->body(), 'whole number') && str_contains($bad->body(), 'value="lots"'), 'The mistake is shown and what was typed is kept.');
    }

    // ---- The table on the plant's page ---------------------------------------

    public function testThePlantPageHasALineForEachHolderThisViewerIsTold(): void
    {
        $mine = $this->copies->add($this->grower, $this->plant->id);
        $this->copies->update($this->grower, $mine->id, [
            'from_name' => 'Bog Nursery', 'show_holder' => true, 'received_as' => 'division', 'number_received' => '2',
            'acquired_date' => ['year' => '2025', 'month' => '2', 'day' => '19'],
        ], []);
        $theirs = $this->copies->add($this->otherGrower, $this->plant->id);
        $this->copies->update($this->otherGrower, $theirs->id, ['show_holder' => false, 'from_name' => 'Secret Seller'], []);

        // A visitor and another grower: Gus's line without his source; Olive is only a number.
        foreach ([null, $this->third] as $viewer) {
            $body = $this->send('GET', $this->plant->path(), $viewer)->body();
            $this->assertTrue(str_contains($body, 'Held in 2 collections'));
            foreach (['Grower', 'Received', 'Received as', 'Number', 'From'] as $heading) {
                $this->assertTrue(str_contains($body, '<th scope="col">' . $heading . '</th>'), $heading);
            }
            $this->assertSame(
                ['Gus Grower', 'Feb 2025', 'Division', '2', GrowerCopyReader::SOURCE_NOT_SHOWN],
                self::tableLines($body)[0],
                'Month and year, whatever was typed.'
            );
            $this->assertSame(1, count(self::tableLines($body)));
            $this->assertFalse(str_contains($body, 'Olive Other') || str_contains($body, 'Bog Nursery') || str_contains($body, 'Secret Seller'));
            $this->assertTrue(str_contains($body, 'Held in 2 collections: 1 shows their name, 1 does not.'), 'One sentence (D189).');
        }

        // Each holder reads their own line and source, first (D160, item 6); Olive's is marked.
        $this->assertSame('Bog Nursery', self::tableLines($this->send('GET', $this->plant->path(), $this->grower)->body())[0][4]);
        $olive = self::tableLines($this->send('GET', $this->plant->path(), $this->otherGrower)->body());
        $this->assertSame(2, count($olive));
        $this->assertSame(['Olive Other (name not shown to others)', 'Not recorded', 'Not recorded', 'Not recorded', 'Secret Seller'], $olive[0]);
        $this->assertSame(GrowerCopyReader::SOURCE_NOT_SHOWN, $olive[1][4], 'Gus has not ticked the box.');

        // Moderators and Admins: every line, the hidden one marked, every source (D62).
        foreach ([$this->moderator, $this->admin] as $staff) {
            $lines = self::tableLines($this->send('GET', $this->plant->path(), $staff)->body());
            $this->assertSame(['Bog Nursery', 'Secret Seller'], [$lines[0][4], $lines[1][4]], $staff->displayName);
            $this->assertSame('Olive Other (name not shown to others)', $lines[1][0]);
        }

        // Once Gus ticks the box, a visitor reads his source.
        $this->copies->update($this->grower, $mine->id, ['from_name' => 'Bog Nursery', 'show_holder' => true, 'show_source' => true, 'received_as' => 'division', 'number_received' => '2', 'acquired_date' => ['year' => '2025', 'month' => '2', 'day' => '19']], []);
        $this->assertSame('Bog Nursery', self::tableLines($this->send('GET', $this->plant->path(), null)->body())[0][4]);
    }

    public function testAPlantNobodyHoldsHasNoTableAndAHiddenHolderAloneHasNoLine(): void
    {
        $body = $this->send('GET', $this->plant->path(), null)->body();
        $this->assertTrue(str_contains($body, 'Not recorded in any collection yet.'));
        $this->assertSame([], self::tableLines($body));

        $copy = $this->copies->add($this->grower, $this->plant->id);
        $this->copies->update($this->grower, $copy->id, ['show_holder' => false], []);
        $body = $this->send('GET', $this->plant->path(), null)->body();
        $this->assertSame([], self::tableLines($body));
        $this->assertTrue(str_contains($body, 'Held in 1 collection, by a member who does not show their name.'));
    }

    public function testTheTableDateIsMonthAndYearWhateverWasTyped(): void
    {
        $this->assertSame('Feb 2025', PartialDate::fromStored('2025-02-19', false)->formatMonthYear());
        $this->assertSame('Feb 2025', PartialDate::fromStored('2025-02', false)->formatMonthYear());
        $this->assertSame('2025', PartialDate::fromStored('2025', false)->formatMonthYear(), 'A year alone stays a year.');
        $this->assertSame('c. Feb 2025', PartialDate::fromStored('2025-02-19', true)->formatMonthYear(), 'Approximate stays approximate.');
        $this->assertSame('c. 2025', PartialDate::fromStored('2025', true)->formatMonthYear());
    }

    // ---- Helpers -------------------------------------------------------------

    /**
     * The lines of the Collections table in a plant page, each as its cells' text.
     *
     * @return list<list<string>>
     */
    private static function tableLines(string $body): array
    {
        $card = explode('<section', explode('id="holders"', $body, 2)[1] ?? '', 2)[0];
        preg_match_all('~<tr>(.*?)</tr>~s', explode('<tbody>', $card, 2)[1] ?? '', $rows);

        return array_map(static function (string $row): array {
            preg_match_all('~<td>(.*?)</td>~s', $row, $cells);

            return array_map(static fn (string $cell): string => trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($cell)))), $cells[1]);
        }, $rows[1]);
    }

    private function find(GrowerCopy $copy): GrowerCopy
    {
        return $this->app()->growerCopyRepository()->find($copy->id);
    }
}
