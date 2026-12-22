<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Collections;

use SarrSelectReg\Collections\GrowerCopy;
use SarrSelectReg\Collections\GrowerCopyReader;
use SarrSelectReg\Collections\GrowerCopyService;
use SarrSelectReg\Collections\LaterReceipt;
use SarrSelectReg\Collections\LaterReceiptService;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\Migrator;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;
use SarrSelectReg\Users\Role;
use SarrSelectReg\Users\User;
use SarrSelectReg\Users\UserRepository;

/**
 * Later receipts of the same plant (D159, question f, answer (2);
 * PLANT_PAGE_PLAN.md step 6): the migration, adding, changing and taking off
 * a receipt with its history, who may, the source rule, and the lines on the
 * collection record's page and the plant's page.
 *
 * $plant is SARR-000001, entered by $grower (Gus Grower), who holds it in
 * $copy. $third is a member who neither holds the plant nor is anyone's source.
 */
final class LaterReceiptTest extends ControllerTestCase
{
    private LaterReceiptService $receipts;
    private GrowerCopyService $copies;
    private GrowerCopyReader $reader;
    private Plant $plant;
    private GrowerCopy $copy;
    private User $third;

    public function setUp(): void
    {
        parent::setUp();
        $this->receipts = $this->app()->laterReceiptService();
        $this->copies = $this->app()->growerCopyService();
        $this->reader = $this->app()->growerCopyReader();
        $this->plant = $this->app()->plantService()->createDirect($this->grower, ['no_cross' => true, 'name' => 'Old clone'], []);
        $this->copy = $this->copies->add($this->grower, $this->plant->id);
        $this->copies->update($this->grower, $this->copy->id, [
            'show_holder' => true, 'acquired_date' => ['year' => '2024', 'month' => '5'], 'from_name' => 'First Nursery',
        ], []);
        $users = new UserRepository($this->db);
        $this->third = $users->findById($users->create('Tess Third', 'tess@example.org', self::unusedPasswordHash(), Role::Grower));
    }

    // ---- The migration -------------------------------------------------------

    public function testTheMigrationAddsAnEmptyTableAndLeavesCollectionRecordsAsTheyWere(): void
    {
        $all = dirname(__DIR__, 2) . '/database/migrations';
        $folder = sys_get_temp_dir() . '/sarrreg_before_0040_' . bin2hex(random_bytes(4));
        mkdir($folder);
        try {
            foreach (glob($all . '/*.sql') ?: [] as $file) {
                if (strcmp(basename($file), '0040') < 0) {
                    copy($file, $folder . '/' . basename($file));
                }
            }
            $db = new Database(':memory:');
            (new Migrator($db, $folder))->migrate();
            $userId = (new UserRepository($db))->create('Gail Grower', 'gail@example.org', self::unusedPasswordHash(), Role::Grower);
            $db->run("INSERT INTO plants (name, name_key, created_by, created_at) VALUES ('Old clone', 'old clone', ?, '2026-12-01 10:00:00')", [$userId]);
            $db->run(
                "INSERT INTO grower_copies (plant_id, user_id, acquired_date, from_name, received_as, number_received, show_source, show_holder, created_at)
                 VALUES (1, ?, '2025-02', 'Bog Nursery', 'division', 2, 1, 1, '2026-12-01 10:00:00')",
                [$userId]
            );
            $before = $db->fetchAll('SELECT * FROM grower_copies ORDER BY id');

            copy($all . '/0040_create_copy_receipts.sql', $folder . '/0040_create_copy_receipts.sql');
            $this->assertSame(['0040_create_copy_receipts.sql'], (new Migrator($db, $folder))->migrate());
            $this->assertSame($before, $db->fetchAll('SELECT * FROM grower_copies ORDER BY id'), 'The record and its first receipt as they were.');
            $this->assertSame(0, (int) $db->fetchValue('SELECT COUNT(*) FROM copy_receipts'));

            // The table's own checks: a member or a typed name, never both; no "approximate" without a date.
            $this->assertThrows(\PDOException::class, fn () => $db->run(
                "INSERT INTO copy_receipts (grower_copy_id, from_user_id, from_name, created_at) VALUES (1, ?, 'Both', '2026-12-09')",
                [$userId]
            ));
            $this->assertThrows(\PDOException::class, fn () => $db->run(
                "INSERT INTO copy_receipts (grower_copy_id, received_date_approx, created_at) VALUES (1, 1, '2026-12-09')"
            ));
        } finally {
            array_map('unlink', glob($folder . '/*') ?: []);
            rmdir($folder);
        }
    }

    // ---- Adding, changing, taking off ---------------------------------------

    public function testTheHolderAddsAReceiptAndItIsInTheRecordsHistory(): void
    {
        $receipt = $this->receipts->add($this->grower, $this->copy->id, [
            'received_date' => ['year' => '2025', 'month' => '3', 'approx' => '1'], 'received_as' => 'seedling',
            'number_received' => '4', 'from_name' => ' Bog   Nursery ', 'show_source' => true,
        ]);

        $this->assertSame('c. Mar 2025', $receipt->receivedDate->format());
        $this->assertSame(['seedling', 4, 'Bog Nursery', true], [$receipt->receivedAs, $receipt->numberReceived, $receipt->receivedFrom(), $receipt->showSource]);
        $this->assertSame(
            [['field' => 'receipt ' . $receipt->id, 'note' => 'received c. Mar 2025; received as Seedling; number received 4; from Bog Nursery; who it came from is shown']],
            $this->db->fetchAll("SELECT field, note FROM change_log WHERE entity_type = 'grower_copy' AND entity_id = ? AND action = 'add_receipt'", [$this->copy->id])
        );
        // D38 stands: still the one collection record.
        $this->assertSame(1, (int) $this->db->fetchValue('SELECT COUNT(*) FROM grower_copies WHERE plant_id = ?', [$this->plant->id]));
    }

    public function testAReceiptWithNothingInItOrWithAWrongBoxIsRefused(): void
    {
        $errorsFor = fn (array $input): array => $this->assertThrows(
            ValidationException::class,
            fn () => $this->receipts->add($this->grower, $this->copy->id, $input)
        )->errors();

        $this->assertTrue(isset($errorsFor(['show_source' => true])['form']), 'Every box empty says nothing.');
        $this->assertTrue(isset($errorsFor(['received_as' => 'cutting'])['received_as']));
        $this->assertTrue(isset($errorsFor(['number_received' => '0'])['number_received']));
        $this->assertTrue(isset($errorsFor(['from_user_id' => (string) $this->otherGrower->id, 'from_name' => 'Both'])['from_name']));
        $this->assertTrue(isset($errorsFor(['from_user_id' => (string) $this->grower->id])['from_user_id']), 'Not from its own holder.');
        $before = $errorsFor(['received_date' => ['year' => '2023']]);
        $this->assertTrue(str_contains($before['received_date'], 'before the record\'s own date (May 2024)'));
        $this->assertSame(0, (int) $this->db->fetchValue('SELECT COUNT(*) FROM copy_receipts'));

        // The same year as the record's own month is not surely before it.
        $this->receipts->add($this->grower, $this->copy->id, ['received_date' => ['year' => '2024']]);

        // Not after the plant was no longer held.
        $this->copies->end($this->grower, $this->copy->id, ['ended_date' => ['year' => '2025', 'month' => '6']]);
        $this->assertTrue(isset($errorsFor(['received_date' => ['year' => '2026']])['received_date']));
    }

    public function testAChangeIsLoggedColumnByColumnAndTheSameAgainChangesNothing(): void
    {
        $receipt = $this->receipts->add($this->grower, $this->copy->id, ['received_as' => 'division', 'from_name' => 'Bog Nursery']);

        $this->assertTrue($this->receipts->update($this->grower, $this->copy->id, $receipt->id, [
            'received_as' => 'seed', 'number_received' => '50', 'from_user_id' => (string) $this->otherGrower->id,
        ]));
        $saved = $this->find($receipt);
        $this->assertSame(['seed', 50, $this->otherGrower->id, null, 'Olive Other'], [$saved->receivedAs, $saved->numberReceived, $saved->fromUserId, $saved->fromName, $saved->receivedFrom()]);
        $logged = $this->db->fetchAll(
            "SELECT field, old_value, new_value FROM change_log WHERE entity_type = 'grower_copy' AND entity_id = ? AND action = 'edit_receipt' ORDER BY id",
            [$this->copy->id]
        );
        $field = 'receipt ' . $receipt->id . ': ';
        $this->assertSame([
            ['field' => $field . 'received_as', 'old_value' => 'division', 'new_value' => 'seed'],
            ['field' => $field . 'number_received', 'old_value' => null, 'new_value' => '50'],
            ['field' => $field . 'from_user_id', 'old_value' => null, 'new_value' => (string) $this->otherGrower->id],
            ['field' => $field . 'from_name', 'old_value' => 'Bog Nursery', 'new_value' => null],
        ], $logged);

        $this->assertFalse($this->receipts->update($this->grower, $this->copy->id, $receipt->id, [
            'received_as' => 'seed', 'number_received' => '50', 'from_user_id' => (string) $this->otherGrower->id,
        ]));
    }

    public function testTakingOffAReceiptDeletesItAndTheHistoryKeepsWhatItSaid(): void
    {
        $receipt = $this->receipts->add($this->grower, $this->copy->id, ['received_as' => 'division', 'number_received' => '2']);
        $this->receipts->remove($this->grower, $this->copy->id, $receipt->id);

        $this->assertSame(null, $this->app()->laterReceiptRepository()->find($receipt->id));
        $this->assertSame(
            'received as Division; number received 2',
            $this->db->fetchValue("SELECT note FROM change_log WHERE entity_type = 'grower_copy' AND entity_id = ? AND action = 'remove_receipt'", [$this->copy->id])
        );
    }

    public function testTheRecordCannotEndBeforeALaterReceiptArrived(): void
    {
        $this->receipts->add($this->grower, $this->copy->id, ['received_date' => ['year' => '2025', 'month' => '6']]);
        $end = fn (array $date) => $this->copies->end($this->grower, $this->copy->id, ['ended_date' => $date]);

        $error = $this->assertThrows(ValidationException::class, fn () => $end(['year' => '2025', 'month' => '1']));
        $this->assertTrue(str_contains($error->errors()['ended_date'], 'later receipt of the plant (Jun 2025)'));

        // The last clone ends the record with it (D59), so the same holds there; an earlier one may have gone any time.
        $clones = $this->app()->growerCopyCloneService();
        [$first, $last] = [$clones->add($this->grower, $this->copy->id, 'Bog bed'), $clones->add($this->grower, $this->copy->id, 'Pot')];
        $early = ['ended_date' => ['year' => '2025', 'month' => '1']];
        $clones->end($this->grower, $this->copy->id, $first->id, $early);
        $error = $this->assertThrows(ValidationException::class, fn () => $clones->end($this->grower, $this->copy->id, $last->id, $early));
        $this->assertTrue(str_contains($error->errors()['ended_date'], 'last clone still growing'));
        $this->assertTrue($this->app()->growerCopyRepository()->findClone($last->id)->isGrowing(), 'Nothing was saved.');

        // "2025" may be after June, so it is allowed.
        $end(['year' => '2025']);
        $this->assertFalse($this->app()->growerCopyRepository()->find($this->copy->id)->isGrowing());
    }

    public function testTheHistoryNoteNamesAMemberSourceInPlainWords(): void
    {
        // Small fixes 1c: no column names or stored keys in the note, a member by their name.
        $this->receipts->add($this->grower, $this->copy->id, ['received_date' => ['year' => '2025'], 'from_user_id' => (string) $this->otherGrower->id]);

        $this->assertSame(
            'received 2025; from Olive Other',
            $this->db->fetchValue("SELECT note FROM change_log WHERE entity_type = 'grower_copy' AND entity_id = ? AND action = 'add_receipt'", [$this->copy->id])
        );
    }

    public function testOnlyThoseWhoMayChangeTheRecordMayChangeItsReceiptsAndAModeratorGivesAReason(): void
    {
        $receipt = $this->receipts->add($this->grower, $this->copy->id, ['received_as' => 'division', 'from_name' => 'Bog Nursery', 'show_source' => true]);

        foreach ([$this->otherGrower, $this->third] as $stranger) {
            $this->assertThrows(HttpException::class, fn () => $this->receipts->add($stranger, $this->copy->id, ['received_as' => 'seed']));
            $this->assertThrows(HttpException::class, fn () => $this->receipts->update($stranger, $this->copy->id, $receipt->id, ['received_as' => 'seed']));
            $this->assertThrows(HttpException::class, fn () => $this->receipts->remove($stranger, $this->copy->id, $receipt->id));
        }

        // A Moderator: a reason each time, and "show who I received this from" stays the holder's choice.
        $this->assertTrue(isset($this->assertThrows(
            ValidationException::class,
            fn () => $this->receipts->update($this->moderator, $this->copy->id, $receipt->id, ['received_as' => 'seed', 'from_name' => 'Bog Nursery'])
        )->errors()['reason']));
        $this->receipts->update($this->moderator, $this->copy->id, $receipt->id, ['received_as' => 'seed', 'from_name' => 'Bog Nursery', 'reason' => 'Fixed a typo']);
        $this->assertTrue($this->find($receipt)->showSource, 'A Moderator\'s save leaves the box as it is.');
        $added = $this->receipts->add($this->moderator, $this->copy->id, ['received_as' => 'seed', 'from_name' => 'Other Nursery', 'show_source' => true, 'reason' => 'From an email']);
        $this->assertFalse($added->showSource, 'A receipt a Moderator adds starts with its source not shown.');
        $this->assertThrows(ValidationException::class, fn () => $this->receipts->remove($this->moderator, $this->copy->id, $added->id));
        $this->receipts->remove($this->admin, $this->copy->id, $added->id, 'Entered twice');
        $this->assertSame(
            ['Fixed a typo', 'From an email', 'Entered twice'],
            array_map('strval', $this->db->fetchColumn("SELECT note FROM change_log WHERE entity_type = 'grower_copy' AND entity_id = ? AND action = 'moderator_edit' ORDER BY id", [$this->copy->id]))
        );

        // A receipt of another record is not found through this one.
        $theirs = $this->copies->add($this->otherGrower, $this->plant->id);
        $this->assertThrows(HttpException::class, fn () => $this->receipts->update($this->otherGrower, $theirs->id, $receipt->id, ['received_as' => 'seed']));
    }

    // ---- The source rule -----------------------------------------------------

    public function testAReceiptsSourceIsReadByOthersOnlyWhenTheHolderTicksItsOwnBox(): void
    {
        $typed = $this->receipts->add($this->grower, $this->copy->id, ['from_name' => 'Bog Nursery']);
        $member = $this->receipts->add($this->grower, $this->copy->id, ['from_user_id' => (string) $this->otherGrower->id, 'show_source' => true]);
        $copy = $this->app()->growerCopyRepository()->find($this->copy->id);

        $this->assertSame(GrowerCopyReader::SOURCE_NOT_SHOWN, $this->reader->sourceShownTo(null, $copy, $typed), 'Its own box, unticked.');
        foreach ([$this->grower, $this->moderator, $this->admin] as $mayRead) {
            $this->assertSame('Bog Nursery', $this->reader->sourceShownTo($mayRead, $copy, $typed), $mayRead->displayName);
        }
        $this->assertSame('Olive Other', $this->reader->sourceShownTo($this->third, $copy, $member), 'Ticked: named.');

        // A member who keeps their own holding of this plant off its page is not named by a receipt either (D40).
        $theirs = $this->copies->add($this->otherGrower, $this->plant->id);
        $this->copies->update($this->otherGrower, $theirs->id, ['show_holder' => false], []);
        $this->assertSame('a member who does not show their name', $this->reader->sourceShownTo($this->third, $copy, $member));
        $this->assertSame('Olive Other', $this->reader->sourceShownTo($this->otherGrower, $copy, $member), 'The source reads their own name.');
    }

    // ---- The pages -----------------------------------------------------------

    public function testTheRecordsPageListsTheReceiptsAndOffersTheButtonsOnlyToThoseWhoMayChangeThem(): void
    {
        $this->assertFalse(str_contains($this->send('GET', $this->copy->path(), null)->body(), 'Later receipts'), 'No card for a visitor while there are none.');
        $this->assertTrue(str_contains($this->send('GET', $this->copy->path(), $this->grower)->body(), 'None recorded.'));

        $receipt = $this->receipts->add($this->grower, $this->copy->id, [
            'received_date' => ['year' => '2025', 'month' => '3', 'day' => '9'], 'received_as' => 'division', 'number_received' => '2', 'from_name' => 'Bog Nursery',
        ]);

        $visitor = $this->send('GET', $this->copy->path(), null)->body();
        $this->assertSame([['Mar 9, 2025', 'Division', '2', GrowerCopyReader::SOURCE_NOT_SHOWN]], self::receiptLines($visitor));
        $this->assertFalse(str_contains($visitor, $receipt->path() . '/edit') || str_contains($visitor, '/receipts/new'));

        $holder = $this->send('GET', $this->copy->path(), $this->grower)->body();
        $this->assertSame('Bog Nursery (not shown to others)', self::receiptLines($holder)[0][3]);
        $this->assertTrue(str_contains($holder, $receipt->path() . '/edit') && str_contains($holder, $receipt->path() . '/remove') && str_contains($holder, '/receipts/new'));
        $this->assertFalse(str_contains($holder, 'field-receipt-remove-reason-'), 'The holder gives no reason.');
        $this->assertTrue(str_contains($this->send('GET', $this->copy->path(), $this->moderator)->body(), 'field-receipt-remove-reason-' . $receipt->id));
    }

    public function testTheFormsAddChangeAndTakeOffAReceipt(): void
    {
        $new = $this->send('GET', $this->copy->path() . '/receipts/new', $this->grower);
        $this->assertSame(200, $new->status());
        foreach (['name="received_date[year]"', 'name="received_as"', 'name="number_received"', 'name="from_user_id"', 'name="from_name"', 'Show who I received this from'] as $part) {
            $this->assertTrue(str_contains($new->body(), $part), $part);
        }
        $this->assertFalse(str_contains($new->body(), 'name="show_source" value="1" checked'), 'Unticked to start.');
        $this->assertSame(403, $this->send('GET', $this->copy->path() . '/receipts/new', $this->otherGrower)->status());
        $moderatorForm = $this->send('GET', $this->copy->path() . '/receipts/new', $this->moderator)->body();
        $this->assertTrue(str_contains($moderatorForm, 'name="reason"') && !str_contains($moderatorForm, 'name="show_source"'));

        $empty = $this->send('POST', $this->copy->path() . '/receipts/new', $this->grower, []);
        $this->assertSame(422, $empty->status());
        $this->assertTrue(str_contains($empty->body(), 'Fill in at least one box'));

        $this->assertRedirect($this->send('POST', $this->copy->path() . '/receipts/new', $this->grower, [
            'received_date' => ['year' => '2025'], 'received_as' => 'seedling', 'number_received' => '3', 'from_name' => 'Bog Nursery', 'show_source' => '1',
        ]), $this->copy->path() . '#receipts');
        $receipt = $this->app()->laterReceiptRepository()->forCopy($this->copy->id)[0];
        $this->assertSame(['2025', 'seedling', 3, true], [$receipt->receivedDate->toStored(), $receipt->receivedAs, $receipt->numberReceived, $receipt->showSource]);

        $edit = $this->send('GET', $receipt->path() . '/edit', $this->grower)->body();
        $this->assertTrue(str_contains($edit, 'value="Bog Nursery"') && str_contains($edit, 'name="show_source" value="1" checked'));
        $bad = $this->send('POST', $receipt->path() . '/edit', $this->grower, ['number_received' => 'lots']);
        $this->assertSame(422, $bad->status());
        $this->assertTrue(str_contains($bad->body(), 'value="lots"'), 'What was typed is kept.');
        $this->assertRedirect($this->send('POST', $receipt->path() . '/edit', $this->grower, ['received_as' => 'division']), $this->copy->path() . '#receipts');
        $this->assertSame('division', $this->find($receipt)->receivedAs);

        $this->assertSame(404, $this->send('GET', '/copies/' . $this->copy->id . '/receipts/999/edit', $this->grower)->status());
        $this->assertRedirect($this->send('POST', $receipt->path() . '/remove', $this->grower), $this->copy->path() . '#receipts');
        $this->assertSame([], $this->app()->laterReceiptRepository()->forCopy($this->copy->id));
    }

    public function testThePlantPageShowsEachLaterReceiptUnderItsHolderUnderTheSameRules(): void
    {
        $this->receipts->add($this->grower, $this->copy->id, [
            'received_date' => ['year' => '2025', 'month' => '3', 'day' => '9'], 'received_as' => 'division', 'number_received' => '2', 'from_name' => 'Bog Nursery',
        ]);
        $this->receipts->add($this->grower, $this->copy->id, ['received_as' => 'seed', 'from_name' => 'Seed Bank', 'show_source' => true]);
        $theirs = $this->copies->add($this->otherGrower, $this->plant->id);
        $this->copies->update($this->otherGrower, $theirs->id, ['show_holder' => false], []);
        $this->receipts->add($this->otherGrower, $theirs->id, ['received_as' => 'division', 'from_name' => 'Secret Seller', 'show_source' => true]);

        // A visitor: Gus's line, then his two receipts (by date, the undated last); Olive hides her name, so none of hers.
        $visitor = self::tableLines($this->send('GET', $this->plant->path(), null)->body());
        $this->assertSame([
            ['Gus Grower', 'May 2024', 'Not recorded', 'Not recorded', GrowerCopyReader::SOURCE_NOT_SHOWN],
            ['Later receipt, Gus Grower', 'Mar 2025', 'Division', '2', GrowerCopyReader::SOURCE_NOT_SHOWN],
            ['Later receipt, Gus Grower', 'Not recorded', 'Seed', 'Not recorded', 'Seed Bank'],
        ], $visitor);

        // Gus reads his own sources; Olive gets her own line and receipt, first (D160, item 6); a Moderator gets everything.
        $this->assertSame('Bog Nursery', self::tableLines($this->send('GET', $this->plant->path(), $this->grower)->body())[1][4]);
        $olive = self::tableLines($this->send('GET', $this->plant->path(), $this->otherGrower)->body());
        $this->assertSame(['Later receipt, Olive Other', 'Not recorded', 'Division', 'Not recorded', 'Secret Seller'], $olive[1]);
        $staff = self::tableLines($this->send('GET', $this->plant->path(), $this->moderator)->body());
        $this->assertSame(5, count($staff));
        $this->assertSame('Bog Nursery', $staff[1][4]);
    }

    // ---- Helpers -------------------------------------------------------------

    /**
     * Every line of the Collections table in a plant page, the later receipts
     * included, each as its cells' text.
     *
     * @return list<list<string>>
     */
    private static function tableLines(string $body): array
    {
        $card = explode('<section', explode('id="holders"', $body, 2)[1] ?? '', 2)[0];

        return self::rows(explode('<tbody>', $card, 2)[1] ?? '');
    }

    /** @return list<list<string>> the lines of the "Later receipts" table on a record's page, without the buttons */
    private static function receiptLines(string $body): array
    {
        $card = explode('</section>', explode('id="receipts"', $body, 2)[1] ?? '', 2)[0];

        return array_map(static fn (array $cells): array => array_slice($cells, 0, 4), self::rows(explode('<tbody>', $card, 2)[1] ?? ''));
    }

    /** @return list<list<string>> */
    private static function rows(string $html): array
    {
        preg_match_all('~<tr[^>]*>(.*?)</tr>~s', explode('</tbody>', $html, 2)[0], $rows);

        return array_map(static function (string $row): array {
            preg_match_all('~<td>(.*?)</td>~s', $row, $cells);

            return array_map(static fn (string $cell): string => trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($cell)))), $cells[1]);
        }, $rows[1]);
    }

    private function find(LaterReceipt $receipt): LaterReceipt
    {
        return $this->app()->laterReceiptRepository()->find($receipt->id);
    }
}
