<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Fields;

use SarrSelectReg\Core\PartialDate;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Fields\FieldValueService;
use SarrSelectReg\Fields\RecordType;

final class FieldValueServiceTest extends FieldsTestCase
{
    public function testEveryInputTypeIsReadSavedAndLoaded(): void
    {
        [$colours, $colourItems] = $this->makeList('Colour', ['red', 'green', 'yellow']);
        $this->makeField(RecordType::Plant, 'Nickname', 'short_text');
        $this->makeField(RecordType::Plant, 'Notes', 'long_text');
        $this->makeField(RecordType::Plant, 'Pitchers', 'whole_number');
        $this->makeField(RecordType::Plant, 'Height', 'decimal');
        $this->makeField(RecordType::Plant, 'Fragrant', 'yes_no');
        $this->makeField(RecordType::Plant, 'Sown', 'partial_date');
        $this->makeField(RecordType::Plant, 'Main colour', 'dropdown', ['option_list_id' => $colours->id]);
        $this->makeField(RecordType::Plant, 'Colours', 'multi_select', ['option_list_id' => $colours->id]);

        $values = $this->values->readInput(RecordType::Plant, [
            'nickname'    => '  Big Red ',
            'notes'       => '',
            'pitchers'    => '12',
            'height'      => '45,5',
            'fragrant'    => 'no',
            'sown'        => ['year' => '2021', 'month' => '3', 'day' => '', 'approx' => '1'],
            'main_colour' => (string) $colourItems['red']->id,
            'colours'     => [(string) $colourItems['yellow']->id, (string) $colourItems['red']->id],
        ]);

        $this->assertSame('Big Red', $values['nickname']);
        $this->assertFalse(isset($values['notes']), 'empty values are left out');
        $this->assertSame(12, $values['pitchers']);
        $this->assertSame(45.5, $values['height']);
        $this->assertSame(false, $values['fragrant']);
        $this->assertSame([$colourItems['red']->id, $colourItems['yellow']->id], $values['colours']);

        $this->values->save(RecordType::Plant, 7, $values, $this->grower->id);
        $loaded = $this->values->load(RecordType::Plant, 7);

        $this->assertSame(12, $loaded['pitchers']);
        $this->assertSame(false, $loaded['fragrant']);
        $this->assertTrue($loaded['sown'] instanceof PartialDate);
        $this->assertSame('c. Mar 2021', $loaded['sown']->format());
        $this->assertSame($colourItems['red']->id, $loaded['main_colour']);
        $this->assertSame([$colourItems['red']->id, $colourItems['yellow']->id], $loaded['colours']);

        $shown = [];
        foreach ($this->values->displayRows(RecordType::Plant, $loaded, false) as $row) {
            $shown[$row['label']] = $row['value'];
        }
        $this->assertSame([
            'Nickname' => 'Big Red', 'Pitchers' => '12', 'Height' => '45.5', 'Fragrant' => 'No',
            'Sown' => 'c. Mar 2021', 'Main colour' => 'red', 'Colours' => 'red, yellow',
        ], $shown);

        // And back into form shape for an edit form.
        $form = FieldValueService::toFormInput($this->values->formFields(RecordType::Plant), $loaded);
        $this->assertSame(['year' => '2021', 'month' => '3', 'day' => '', 'approx' => '1'], $form['sown']);
        $this->assertSame('no', $form['fragrant']);
    }

    public function testBadValuesGiveMessagesPerField(): void
    {
        [$colours] = $this->makeList('Colour', ['red']);
        [$other, $otherItems] = $this->makeList('Other', ['x']);
        $this->makeField(RecordType::Plant, 'Pitchers', 'whole_number');
        $this->makeField(RecordType::Plant, 'Height', 'decimal');
        $this->makeField(RecordType::Plant, 'Fragrant', 'yes_no');
        $this->makeField(RecordType::Plant, 'Sown', 'partial_date');
        $this->makeField(RecordType::Plant, 'Colour', 'dropdown', ['option_list_id' => $colours->id]);
        $this->makeField(RecordType::Plant, 'Name', 'short_text', ['is_required' => true]);

        $error = $this->assertThrows(ValidationException::class, fn () => $this->values->readInput(RecordType::Plant, [
            'pitchers' => '1.5',
            'height'   => 'tall',
            'fragrant' => 'maybe',
            'sown'     => ['year' => '2021', 'month' => '', 'day' => '4'],
            'colour'   => (string) $otherItems['x']->id, // a choice from another list
        ]));

        $this->assertSame(
            ['custom.pitchers', 'custom.height', 'custom.fragrant', 'custom.sown', 'custom.colour', 'custom.name'],
            array_keys($error->errors())
        );
    }

    public function testDatePartSentAsAListGivesAMessageNotACrash(): void
    {
        $this->makeField(RecordType::Plant, 'Sown', 'partial_date');

        $error = $this->assertThrows(ValidationException::class, fn () => $this->values->readInput(RecordType::Plant, [
            'sown' => ['year' => ['2021'], 'month' => '', 'day' => ''],
        ]));

        $this->assertSame(['custom.sown'], array_keys($error->errors()));
    }

    public function testDependentChoiceMustBelongToTheParentChoice(): void
    {
        [$species, $speciesItems] = $this->makeList('Species', ['flava', 'rubra']);
        [$variety] = $this->makeList('Variety', [], $species);
        $this->listItems->addItems($this->admin, $variety->id, 'rugelii', $speciesItems['flava']->id);
        $this->listItems->addItems($this->admin, $variety->id, 'gulfensis', $speciesItems['rubra']->id);
        $varieties = $this->itemsByLabel($variety);

        $speciesField = $this->makeField(RecordType::Plant, 'Species', 'dropdown', ['option_list_id' => $species->id]);
        $this->makeField(RecordType::Plant, 'Variety', 'dropdown', [
            'option_list_id' => $variety->id, 'depends_on_field_id' => $speciesField->id,
        ]);

        $error = $this->assertThrows(ValidationException::class, fn () => $this->values->readInput(RecordType::Plant, [
            'species' => (string) $speciesItems['flava']->id,
            'variety' => (string) $varieties['gulfensis']->id,
        ]));
        $this->assertTrue(isset($error->errors()['custom.variety']));

        $values = $this->values->readInput(RecordType::Plant, [
            'species' => (string) $speciesItems['flava']->id,
            'variety' => (string) $varieties['rugelii']->id,
        ]);
        $this->assertSame($varieties['rugelii']->id, $values['variety']);
    }

    public function testRetiredChoiceIsKeptOnlyWhenTheRecordAlreadyHasIt(): void
    {
        [$colours, $items] = $this->makeList('Colour', ['red', 'old pink']);
        $this->makeField(RecordType::Plant, 'Colour', 'dropdown', ['option_list_id' => $colours->id]);
        $this->listItems->setItemActive($this->admin, $items['old pink']->id, false);
        $input = ['colour' => (string) $items['old pink']->id];

        $this->assertThrows(ValidationException::class, fn () => $this->values->readInput(RecordType::Plant, $input));

        $values = $this->values->readInput(RecordType::Plant, $input, ['colour' => $items['old pink']->id]);
        $this->assertSame($items['old pink']->id, $values['colour']);
    }

    public function testSavingLogsOnlyChangesAndClearingRemovesTheValue(): void
    {
        $this->makeField(RecordType::Growout, 'Seeds sown', 'whole_number');
        $this->makeField(RecordType::Growout, 'Notes', 'long_text');

        $this->values->save(RecordType::Growout, 3, ['seeds_sown' => 50, 'notes' => 'cold stratified'], $this->grower->id);
        $this->values->save(RecordType::Growout, 3, ['seeds_sown' => 50], $this->grower->id);

        $this->assertSame(['seeds_sown' => 50], $this->values->load(RecordType::Growout, 3));
        $log = $this->db->fetchAll("SELECT field, old_value, new_value FROM change_log WHERE entity_type = 'growout' ORDER BY id");
        $this->assertSame([
            ['field' => 'custom:seeds_sown', 'old_value' => null, 'new_value' => '50'],
            ['field' => 'custom:notes', 'old_value' => null, 'new_value' => 'cold stratified'],
            ['field' => 'custom:notes', 'old_value' => 'cold stratified', 'new_value' => null],
        ], $log);
    }

    public function testPrivateValuesAreHiddenFromOtherViewers(): void
    {
        $this->makeField(RecordType::Plant, 'Where bought', 'short_text', ['is_public' => false]);
        $values = ['where_bought' => 'Local nursery'];

        $this->assertSame([], $this->values->displayRows(RecordType::Plant, $values, false));
        $this->assertSame(1, count($this->values->displayRows(RecordType::Plant, $values, true)));
    }
}
