<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Collections;

use SarrSelectReg\Collections\GrowerCopy;
use SarrSelectReg\Collections\GrowerCopyService;
use SarrSelectReg\Collections\ReceivedAs;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\Migrator;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Fields\OptionItem;
use SarrSelectReg\Fields\OptionList;
use SarrSelectReg\Fields\OptionListRepository;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;
use SarrSelectReg\Users\Role;
use SarrSelectReg\Users\UserRepository;

/**
 * "Received as" as an Admin list (D160, item 21; migration 0042): the
 * choices it starts with, a stored key that keeps its record's words up to
 * date when an Admin rewords a choice, a choice an Admin adds, and a retired
 * choice that stays on the records that have it.
 *
 * $plant is SARR-000001, entered by $grower, who holds it as $copy.
 */
final class ReceivedAsTest extends ControllerTestCase
{
    private GrowerCopyService $copies;
    private OptionListRepository $optionLists;
    private Plant $plant;
    private GrowerCopy $copy;

    public function setUp(): void
    {
        parent::setUp();
        $this->copies = $this->app()->growerCopyService();
        $this->optionLists = new OptionListRepository($this->db);
        $this->plant = $this->app()->plantService()->createDirect($this->grower, ['no_cross' => true, 'name' => 'Old clone'], []);
        $this->copy = $this->copies->add($this->grower, $this->plant->id);
    }

    public function testTheListStartsWithTheOwnersFiveChoicesEachWithAKey(): void
    {
        $this->assertSame(
            ['division' => 'Division', 'seedling' => 'Seedling', 'seed' => 'Seed', 'unique_plant' => 'Unique Plant', 'unsure' => 'Unsure'],
            (new ReceivedAs($this->optionLists))->choices()
        );
        $this->assertSame('Received as', $this->receivedAsList()->name);
    }

    public function testTheRecordStoresTheKeyAndShowsTheLabelAnAdminGivesIt(): void
    {
        $this->save($this->copy, 'seed');
        $this->assertSame('seed', $this->find($this->copy)->receivedAs);

        $this->app()->optionItemService()->updateItem($this->admin, $this->item('seed')->id, 'Seeds', null);

        $this->assertSame('seed', $this->find($this->copy)->receivedAs, 'The stored key stays.');
        $page = $this->send('GET', $this->copy->path(), $this->grower)->body();
        $this->assertTrue(str_contains($page, '<dt>Received as</dt>') && str_contains($page, '<dd>Seeds</dd>'));
        $this->assertTrue(str_contains($this->send('GET', $this->plant->path(), null)->body(), 'data-label="Received as">Seeds</span></td>'), 'On the plant page too (its cell names the column for a phone, D183).');
    }

    public function testAChoiceAnAdminAddsGetsAKeyMadeFromItsLabel(): void
    {
        $list = $this->receivedAsList();
        $this->app()->optionItemService()->addItems($this->admin, $list->id, "Bare root\nCutting!", null);
        $this->assertSame('bare_root', $this->item('bare_root')->systemKey);
        $this->assertSame('Cutting!', $this->item('cutting')->label);

        // A label whose key is taken gets the next free one; renaming keeps the key.
        $this->app()->optionItemService()->updateItem($this->admin, $this->item('bare_root')->id, 'Bare-root plant', null);
        $this->app()->optionItemService()->addItems($this->admin, $list->id, 'Bare root', null);
        $this->assertSame('Bare root', $this->item('bare_root_2')->label);

        $form = $this->send('GET', $this->copy->path() . '/edit', $this->grower)->body();
        $this->assertTrue(str_contains($form, '<option value="bare_root" >Bare-root plant</option>'));
        $this->save($this->copy, 'bare_root');
        $this->assertSame('bare_root', $this->find($this->copy)->receivedAs);
    }

    public function testAnOrdinaryListsChoicesGetNoKey(): void
    {
        $list = $this->app()->optionListService()->createList($this->admin, 'Pitcher colour', '', null);
        $this->app()->optionItemService()->addItems($this->admin, $list->id, 'Red', null);

        $this->assertSame([null], array_map(static fn (OptionItem $item): ?string => $item->systemKey, $this->optionLists->items($list->id, false)));
    }

    public function testARetiredChoiceStaysOnItsRecordButIsNotOfferedToOthers(): void
    {
        $this->save($this->copy, 'seedling');
        $this->app()->optionItemService()->setItemActive($this->admin, $this->item('seedling')->id, false);

        // The record keeps it, shows its words, and its form still offers it, marked.
        $this->assertSame('Seedling', (new ReceivedAs($this->optionLists))->label('seedling'));
        $form = $this->send('GET', $this->copy->path() . '/edit', $this->grower)->body();
        $this->assertTrue(str_contains($form, '<option value="seedling" selected>Seedling (retired)</option>'));
        $this->save($this->copy, 'seedling');

        // Another record cannot choose it.
        $other = $this->otherGrower;
        $theirs = $this->copies->add($other, $this->plant->id);
        $this->assertThrows(ValidationException::class, fn () => $this->save($theirs, 'seedling', $other->id));
        $this->assertFalse(str_contains($this->send('GET', $theirs->path() . '/edit', $other)->body(), 'value="seedling"'));
    }

    public function testAKeyNoChoiceHasIsRefusedAndAnOldOneShowsAsStored(): void
    {
        $this->assertThrows(ValidationException::class, fn () => $this->save($this->copy, 'tissue_culture'));
        $this->assertSame('tissue_culture', (new ReceivedAs($this->optionLists))->label('tissue_culture'));
        $this->assertSame(null, (new ReceivedAs($this->optionLists))->label(null));
    }

    public function testTheAdminPageSaysWhatTheSiteUsesTheListFor(): void
    {
        $page = $this->send('GET', '/admin/lists/' . $this->receivedAsList()->id, $this->admin)->body();

        $this->assertTrue(str_contains($page, 'The site itself uses this list'));
        $this->assertTrue(str_contains($page, 'the choices of &quot;Received as&quot; on a collection record'));
        $this->assertFalse(str_contains($page, 'Delete…'));
    }

    public function testTheMigrationStopsWhenARecordStillSaysTissueCulture(): void
    {
        $all = dirname(__DIR__, 2) . '/database/migrations';
        $folder = sys_get_temp_dir() . '/sarrreg_before_0042_' . bin2hex(random_bytes(4));
        mkdir($folder);
        try {
            foreach (glob($all . '/*.sql') ?: [] as $file) {
                if (strcmp(basename($file), '0042') < 0) {
                    copy($file, $folder . '/' . basename($file));
                }
            }
            $db = new Database(':memory:');
            (new Migrator($db, $folder))->migrate();
            $userId = (new UserRepository($db))->create('Gail Grower', 'gail@example.org', self::unusedPasswordHash(), Role::Grower);
            $db->run("INSERT INTO plants (name, name_key, created_by, created_at) VALUES ('Old clone', 'old clone', ?, '2026-12-01 10:00:00')", [$userId]);
            $db->run("INSERT INTO grower_copies (plant_id, user_id, received_as, created_at) VALUES (1, ?, 'tissue_culture', '2026-12-01 10:00:00')", [$userId]);

            foreach (glob($all . '/0042_*.sql') ?: [] as $file) {
                copy($file, $folder . '/' . basename($file));
            }
            $this->assertThrows(\PDOException::class, fn () => (new Migrator($db, $folder))->migrate());
            $this->assertSame(0, (int) $db->fetchValue("SELECT COUNT(*) FROM option_lists WHERE system_key = 'received_as'"), 'Nothing changed.');
            $this->assertSame(1, (int) $db->fetchValue("SELECT COUNT(*) FROM option_items WHERE label = 'Alabamensis'"));

            // With the row changed, it goes in.
            $db->run("UPDATE grower_copies SET received_as = NULL");
            $this->assertSame(1, count((new Migrator($db, $folder))->migrate()));
            $this->assertSame(1, (int) $db->fetchValue("SELECT COUNT(*) FROM option_items WHERE label = 'Rubra Alabamensis' AND system_key = 'alabamensis'"));
        } finally {
            array_map('unlink', glob($folder . '/*') ?: []);
            rmdir($folder);
        }
    }

    public function testTheMigrationKeysASpeciesAnAdminAlreadyAddedByHand(): void
    {
        $all = dirname(__DIR__, 2) . '/database/migrations';
        $folder = sys_get_temp_dir() . '/sarrreg_before_0042_' . bin2hex(random_bytes(4));
        mkdir($folder);
        try {
            foreach (glob($all . '/*.sql') ?: [] as $file) {
                if (strcmp(basename($file), '0042') < 0) {
                    copy($file, $folder . '/' . basename($file));
                }
            }
            $db = new Database(':memory:');
            (new Migrator($db, $folder))->migrate();
            $db->run(
                "INSERT INTO option_items (list_id, label, sort_order, created_at)
                 SELECT id, 'rubra jonesii', 100, '2026-12-01 10:00:00' FROM option_lists WHERE system_key = 'species'"
            );
            foreach (glob($all . '/0042_*.sql') ?: [] as $file) {
                copy($file, $folder . '/' . basename($file));
            }
            (new Migrator($db, $folder))->migrate();

            $rows = $db->fetchAll("SELECT label, system_key FROM option_items WHERE label LIKE '%jonesii%'");
            $this->assertSame([['label' => 'rubra jonesii', 'system_key' => 'rubra_jonesii']], $rows, 'Keyed, not added twice.');
            $this->assertSame(14, (int) $db->fetchValue(
                "SELECT COUNT(*) FROM option_items i JOIN option_lists l ON l.id = i.list_id WHERE l.system_key = 'species'"
            ));
        } finally {
            array_map('unlink', glob($folder . '/*') ?: []);
            rmdir($folder);
        }
    }

    // ---- Helpers -------------------------------------------------------------

    /** Save "Received as" on a record, as its holder (by default $grower). */
    private function save(GrowerCopy $copy, string $receivedAs, ?int $holderId = null): void
    {
        $holder = (new UserRepository($this->db))->findById($holderId ?? $this->grower->id);
        // A fresh service each time, as each request has: the list is read once per request.
        $this->app()->growerCopyService()->update($holder, $copy->id, ['show_holder' => true, 'received_as' => $receivedAs], []);
    }

    private function find(GrowerCopy $copy): GrowerCopy
    {
        return $this->app()->growerCopyRepository()->find($copy->id);
    }

    private function receivedAsList(): OptionList
    {
        foreach ($this->optionLists->allLists() as $list) {
            if ($list->systemKey === OptionList::RECEIVED_AS) {
                return $list;
            }
        }
        throw new \LogicException('No "Received as" list.');
    }

    private function item(string $key): OptionItem
    {
        foreach ($this->optionLists->itemsOfSystemList(OptionList::RECEIVED_AS) as $item) {
            if ($item->systemKey === $key) {
                return $item;
            }
        }
        throw new \LogicException('No choice ' . $key);
    }
}
