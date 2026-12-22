<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Fields;

use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Fields\RecordType;
use SarrSelectReg\Fields\Reorder;

final class OptionListServiceTest extends FieldsTestCase
{
    public function testReorderSwapsNeighboursAndIgnoresEnds(): void
    {
        $this->assertSame([2, 1, 3], Reorder::move([1, 2, 3], 2, Reorder::UP));
        $this->assertSame([1, 3, 2], Reorder::move([1, 2, 3], 2, Reorder::DOWN));
        $this->assertSame([1, 2, 3], Reorder::move([1, 2, 3], 1, Reorder::UP));
        $this->assertSame([1, 2, 3], Reorder::move([1, 2, 3], 9, Reorder::UP));
    }

    public function testOnlyAdminsCanChangeLists(): void
    {
        $error = $this->assertThrows(HttpException::class, fn () => $this->lists->createList($this->grower, 'Species', '', null));
        $this->assertSame(403, $error->status());
    }

    public function testListNamesAreUniqueIgnoringCase(): void
    {
        $this->makeList('Species', []);

        $error = $this->assertThrows(ValidationException::class, fn () => $this->lists->createList($this->admin, 'species', '', null));
        $this->assertTrue(isset($error->errors()['name']));
    }

    public function testBulkAddSkipsBlanksAndDuplicates(): void
    {
        [$list] = $this->makeList('Species', ['flava']);

        $result = $this->listItems->addItems($this->admin, $list->id, "leucophylla\n\n  purpurea  \nFLAVA\npurpurea", null);

        $this->assertSame(2, $result['added']);
        $this->assertSame(['FLAVA', 'purpurea'], $result['skipped']);
        $this->assertSame(['flava', 'leucophylla', 'purpurea'], array_keys($this->itemsByLabel($list)));
    }

    public function testAChoiceOfJustZeroIsAdded(): void
    {
        [$list] = $this->makeList('Traps lost', []);

        $this->assertSame(1, $this->listItems->addItems($this->admin, $list->id, " \n0\n", null)['added']);
        $this->assertTrue(isset($this->itemsByLabel($list)['0']));
    }

    public function testMoveAndAlphabeticalSort(): void
    {
        [$list, $items] = $this->makeList('Colour', ['red', 'Green', 'yellow 10', 'yellow 9']);

        $this->listItems->moveItem($this->admin, $items['Green']->id, Reorder::UP);
        $this->assertSame(['Green', 'red', 'yellow 10', 'yellow 9'], array_keys($this->itemsByLabel($list)));

        $this->listItems->sortAlphabetically($this->admin, $list->id);
        $this->assertSame(['Green', 'red', 'yellow 9', 'yellow 10'], array_keys($this->itemsByLabel($list)));
    }

    public function testDependentListItemsNeedAParentFromTheParentList(): void
    {
        [$species, $speciesItems] = $this->makeList('Species', ['flava', 'rubra']);
        [$variety] = $this->makeList('Variety', [], $species);

        $error = $this->assertThrows(ValidationException::class, fn () => $this->listItems->addItems($this->admin, $variety->id, 'rugelii', null));
        $this->assertTrue(isset($error->errors()['parent_item_id']));

        $this->listItems->addItems($this->admin, $variety->id, "rugelii\nornata", $speciesItems['flava']->id);
        $this->listItems->addItems($this->admin, $variety->id, 'gulfensis', $speciesItems['rubra']->id);
        $items = $this->itemsByLabel($variety);
        $this->assertSame($speciesItems['flava']->id, $items['rugelii']->parentItemId);

        // Moving only swaps within the same parent: gulfensis (rubra) stays put.
        $this->listItems->moveItem($this->admin, $items['gulfensis']->id, Reorder::UP);
        $this->assertSame(['rugelii', 'ornata', 'gulfensis'], array_keys($this->itemsByLabel($variety)));
    }

    public function testListInUseCannotBeDeleted(): void
    {
        [$list] = $this->makeList('Species', ['flava']);
        $this->makeField(RecordType::Plant, 'Species', 'dropdown', ['option_list_id' => $list->id]);

        $this->assertThrows(ValidationException::class, fn () => $this->lists->deleteList($this->admin, $list->id));
    }

    public function testUnusedListIsDeletedWithItsItems(): void
    {
        [$list] = $this->makeList('Species', ['flava', 'rubra']);

        $this->lists->deleteList($this->admin, $list->id);

        $this->assertSame(null, $this->listRepository->findList($list->id));
        $this->assertSame(0, (int) $this->db->fetchValue('SELECT COUNT(*) FROM option_items WHERE list_id = ?', [$list->id]));
    }

    public function testChosenItemCanOnlyBeRetired(): void
    {
        [$list, $items] = $this->makeList('Species', ['flava']);
        $this->makeField(RecordType::Plant, 'Species', 'dropdown', ['option_list_id' => $list->id]);
        $this->values->save(RecordType::Plant, 1, $this->values->readInput(RecordType::Plant, ['species' => (string) $items['flava']->id]), $this->admin->id);

        $this->assertThrows(ValidationException::class, fn () => $this->listItems->deleteItem($this->admin, $items['flava']->id));
        $this->listItems->setItemActive($this->admin, $items['flava']->id, false);
        $this->assertFalse($this->listRepository->findItem($items['flava']->id)->isActive);
    }

    public function testChosenItemCannotMoveToAnotherParent(): void
    {
        [$species, $speciesItems] = $this->makeList('Species', ['flava', 'rubra']);
        [$variety, $varieties] = $this->makeList('Variety', ['rugelii', 'ornata'], $species, $speciesItems['flava']);
        $speciesField = $this->makeField(RecordType::Plant, 'Species', 'dropdown', ['option_list_id' => $species->id]);
        $this->makeField(RecordType::Plant, 'Variety', 'dropdown', ['option_list_id' => $variety->id, 'depends_on_field_id' => $speciesField->id]);
        $this->values->save(RecordType::Plant, 1, $this->values->readInput(RecordType::Plant, [
            'species' => (string) $speciesItems['flava']->id, 'variety' => (string) $varieties['rugelii']->id,
        ]), $this->admin->id);

        // A record holds flava + rugelii; moving rugelii under rubra would make that pair disagree.
        $error = $this->assertThrows(ValidationException::class, fn () => $this->listItems->updateItem(
            $this->admin,
            $varieties['rugelii']->id,
            'rugelii',
            $speciesItems['rubra']->id
        ));
        $this->assertTrue(isset($error->errors()['parent_item_id']));
        $this->assertSame($speciesItems['flava']->id, $this->listRepository->findItem($varieties['rugelii']->id)->parentItemId);

        // It can still be renamed, and a choice nobody has chosen can still move.
        $this->listItems->updateItem($this->admin, $varieties['rugelii']->id, 'var. rugelii', $speciesItems['flava']->id);
        $this->listItems->updateItem($this->admin, $varieties['ornata']->id, 'ornata', $speciesItems['rubra']->id);
        $this->assertSame('var. rugelii', $this->listRepository->findItem($varieties['rugelii']->id)->label);
        $this->assertSame($speciesItems['rubra']->id, $this->listRepository->findItem($varieties['ornata']->id)->parentItemId);
    }

    public function testParentListCannotChangeWhileAFieldUsesTheList(): void
    {
        [$species] = $this->makeList('Species', ['flava']);
        [$used] = $this->makeList('Colour', []);
        [$unused] = $this->makeList('Shape', []);
        $this->makeField(RecordType::Plant, 'Colour', 'dropdown', ['option_list_id' => $used->id]);

        // The Colour field has no "Depends on" field, so its list cannot become a dependent list.
        $error = $this->assertThrows(ValidationException::class, fn () => $this->lists->updateList($this->admin, $used->id, 'Colour', '', $species->id));
        $this->assertTrue(isset($error->errors()['parent_list_id']));
        $this->assertSame(null, $this->listRepository->findList($used->id)->parentListId);

        $this->assertSame($species->id, $this->lists->updateList($this->admin, $unused->id, 'Shape', '', $species->id)->parentListId);
    }

    public function testAListChangeIsUndoneWhenItsLogEntryCannotBeWritten(): void
    {
        [$list, $items] = $this->makeList('Colour', ['red', 'green']);
        // Without its table the change log fails, which stands in for any failure part-way through.
        $this->db->run('DROP TABLE change_log');

        $this->assertThrows(\PDOException::class, fn () => $this->lists->updateList($this->admin, $list->id, 'Colours', '', null));
        $this->assertThrows(\PDOException::class, fn () => $this->lists->setListActive($this->admin, $list->id, false));
        $this->assertThrows(\PDOException::class, fn () => $this->lists->createList($this->admin, 'Shape', '', null));
        $this->assertThrows(\PDOException::class, fn () => $this->listItems->updateItem($this->admin, $items['red']->id, 'crimson', null));
        $this->assertThrows(\PDOException::class, fn () => $this->listItems->moveItem($this->admin, $items['green']->id, Reorder::UP));
        $this->assertThrows(\PDOException::class, fn () => $this->listItems->sortAlphabetically($this->admin, $list->id));
        $this->assertThrows(\PDOException::class, fn () => $this->listItems->setItemActive($this->admin, $items['red']->id, false));
        $this->assertThrows(\PDOException::class, fn () => $this->listItems->deleteItem($this->admin, $items['green']->id));

        $after = $this->listRepository->findList($list->id);
        $this->assertSame('Colour', $after->name);
        $this->assertTrue($after->isActive);
        // The list made here and the site's own species, variety, trait and "Received as" lists: "Shape" was not added.
        $this->assertSame(5, count($this->listRepository->allLists()));
        $this->assertSame(['red', 'green'], array_keys($this->itemsByLabel($list)));
        $this->assertTrue($this->listRepository->findItem($items['red']->id)->isActive);
    }
}
