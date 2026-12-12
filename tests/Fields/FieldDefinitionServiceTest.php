<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Fields;

use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Fields\InputType;
use SarrSelectReg\Fields\RecordType;
use SarrSelectReg\Fields\Reorder;

final class FieldDefinitionServiceTest extends FieldsTestCase
{
    public function testKeysAreMadeFromTheLabelAndKeptUnique(): void
    {
        $first = $this->makeField(RecordType::Plant, 'Pitcher colour!', 'short_text');
        $second = $this->makeField(RecordType::Plant, 'Pitcher Colour', 'short_text');
        $otherType = $this->makeField(RecordType::Growout, 'Pitcher colour', 'short_text');

        $this->assertSame('pitcher_colour', $first->key);
        $this->assertSame('pitcher_colour_2', $second->key);
        $this->assertSame('pitcher_colour', $otherType->key);
    }

    public function testOnlyAdminsCanAddFields(): void
    {
        $error = $this->assertThrows(HttpException::class, fn () => $this->fields->create($this->grower, RecordType::Plant, [
            'label' => 'X', 'help_text' => '', 'input_type' => 'short_text', 'option_list_id' => null,
            'depends_on_field_id' => null, 'section' => '', 'is_required' => false, 'is_public' => true,
        ]));
        $this->assertSame(403, $error->status());
    }

    public function testDropdownNeedsAList(): void
    {
        $error = $this->assertThrows(ValidationException::class, fn () => $this->makeField(RecordType::Plant, 'Species', 'dropdown'));
        $this->assertTrue(isset($error->errors()['option_list_id']));
    }

    public function testPlainInputsDropAnyListGiven(): void
    {
        [$list] = $this->makeList('Species', ['flava']);

        $field = $this->makeField(RecordType::Plant, 'Notes', 'long_text', ['option_list_id' => $list->id]);

        $this->assertSame(null, $field->optionListId);
    }

    public function testDependentListNeedsTheParentDropdown(): void
    {
        [$species] = $this->makeList('Species', ['flava']);
        [$variety] = $this->makeList('Variety', [], $species);

        $this->assertThrows(ValidationException::class, fn () => $this->makeField(RecordType::Plant, 'Variety', 'dropdown', ['option_list_id' => $variety->id]));

        $speciesField = $this->makeField(RecordType::Plant, 'Species', 'dropdown', ['option_list_id' => $species->id]);
        $otherTypeField = $this->makeField(RecordType::Growout, 'Species', 'dropdown', ['option_list_id' => $species->id]);

        // The parent field must be on the same kind of record.
        $this->assertThrows(ValidationException::class, fn () => $this->makeField(RecordType::Plant, 'Variety', 'dropdown', [
            'option_list_id' => $variety->id, 'depends_on_field_id' => $otherTypeField->id,
        ]));

        $varietyField = $this->makeField(RecordType::Plant, 'Variety', 'multi_select', [
            'option_list_id' => $variety->id, 'depends_on_field_id' => $speciesField->id,
        ]);
        $this->assertSame($speciesField->id, $varietyField->dependsOnFieldId);

        // The parent cannot be retired while the dependent field is in use.
        $this->assertThrows(ValidationException::class, fn () => $this->fields->setActive($this->admin, $speciesField->id, false));
    }

    public function testUpdateLogsChangesAndLocksTypeOnceUsed(): void
    {
        $field = $this->makeField(RecordType::Plant, 'Height', 'whole_number');
        $input = [
            'label' => 'Height (cm)', 'help_text' => '', 'input_type' => 'whole_number', 'option_list_id' => null,
            'depends_on_field_id' => null, 'section' => 'Pitchers', 'is_required' => false, 'is_public' => true,
        ];

        $updated = $this->fields->update($this->admin, $field->id, $input);
        $this->assertSame('Height (cm)', $updated->label);
        $this->assertSame('height', $updated->key, 'the key never changes');
        $this->assertSame(2, (int) $this->db->fetchValue("SELECT COUNT(*) FROM change_log WHERE entity_type = 'field_definition' AND action = 'edit'"));

        $this->values->save(RecordType::Plant, 1, ['height' => 40], $this->admin->id);

        $this->assertThrows(ValidationException::class, fn () => $this->fields->update($this->admin, $field->id, ['input_type' => 'decimal'] + $input));
        $this->assertThrows(ValidationException::class, fn () => $this->fields->delete($this->admin, $field->id));

        $this->fields->setActive($this->admin, $field->id, false);
        $this->assertFalse($this->fieldRepository->find($field->id)->isActive);
    }

    public function testMoveChangesFormOrder(): void
    {
        $a = $this->makeField(RecordType::Plant, 'A', 'short_text');
        $b = $this->makeField(RecordType::Plant, 'B', 'short_text');
        $c = $this->makeField(RecordType::Plant, 'C', 'short_text');

        $this->fields->move($this->admin, $c->id, Reorder::UP);

        $labels = array_map(static fn ($f) => $f->label, $this->fieldRepository->forRecordType(RecordType::Plant, false));
        $this->assertSame(['A', 'C', 'B'], $labels);
        $this->assertSame(InputType::ShortText, $this->fieldRepository->find($a->id)->inputType);
        $this->assertSame($b->id, $this->fieldRepository->find($b->id)->id);
    }

    public function testUnusedFieldCanBeDeleted(): void
    {
        $field = $this->makeField(RecordType::Report, 'Weather', 'short_text');

        $this->fields->delete($this->admin, $field->id);

        $this->assertSame(null, $this->fieldRepository->find($field->id));
    }

    public function testDependentFieldCannotBeRestoredWhileItsParentIsRetired(): void
    {
        [$speciesField, $varietyField] = $this->speciesAndVarietyFields();
        $this->fields->setActive($this->admin, $varietyField->id, false);
        $this->fields->setActive($this->admin, $speciesField->id, false);

        // Restoring the child first would put it on the form with nothing to check it against.
        $error = $this->assertThrows(ValidationException::class, fn () => $this->fields->setActive($this->admin, $varietyField->id, true));
        $this->assertTrue(isset($error->errors()['form']));
        $this->assertFalse($this->fieldRepository->find($varietyField->id)->isActive);

        $this->fields->setActive($this->admin, $speciesField->id, true);
        $this->fields->setActive($this->admin, $varietyField->id, true);
        $this->assertTrue($this->fieldRepository->find($varietyField->id)->isActive);
    }

    public function testActiveFieldCannotDependOnARetiredField(): void
    {
        [$speciesField, $varietyField] = $this->speciesAndVarietyFields();
        $retired = $this->makeField(RecordType::Plant, 'Old species', 'dropdown', ['option_list_id' => $speciesField->optionListId]);
        $this->fields->setActive($this->admin, $retired->id, false);

        $error = $this->assertThrows(ValidationException::class, fn () => $this->makeField(RecordType::Plant, 'Form', 'dropdown', [
            'option_list_id' => $varietyField->optionListId, 'depends_on_field_id' => $retired->id,
        ]));
        $this->assertTrue(isset($error->errors()['depends_on_field_id']));

        $error = $this->assertThrows(ValidationException::class, fn () => $this->fields->update(
            $this->admin,
            $varietyField->id,
            $this->varietyInput($varietyField->optionListId, $retired->id)
        ));
        $this->assertTrue(isset($error->errors()['depends_on_field_id']));
    }

    public function testParentFieldIsLockedOnceRecordsUseTheField(): void
    {
        [$speciesField, $varietyField, $flava, $rugelii] = $this->speciesAndVarietyFields();
        $second = $this->makeField(RecordType::Plant, 'Pollen species', 'dropdown', ['option_list_id' => $speciesField->optionListId]);
        $input = $this->varietyInput($varietyField->optionListId, $second->id);

        // Unused: the parent field may still change, and change back.
        $this->assertSame($second->id, $this->fields->update($this->admin, $varietyField->id, $input)->dependsOnFieldId);
        $this->fields->update($this->admin, $varietyField->id, ['depends_on_field_id' => $speciesField->id] + $input);

        $this->values->save(RecordType::Plant, 1, $this->values->readInput(RecordType::Plant, [
            'species' => (string) $flava, 'variety' => (string) $rugelii,
        ]), $this->admin->id);

        $error = $this->assertThrows(ValidationException::class, fn () => $this->fields->update($this->admin, $varietyField->id, $input));
        $this->assertSame(['depends_on_field_id'], array_keys($error->errors()));
        $this->assertSame($speciesField->id, $this->fieldRepository->find($varietyField->id)->dependsOnFieldId);

        // Other columns can still change.
        $renamed = $this->fields->update($this->admin, $varietyField->id, ['label' => 'Variety or form', 'depends_on_field_id' => $speciesField->id] + $input);
        $this->assertSame('Variety or form', $renamed->label);
    }

    public function testAFieldChangeIsUndoneWhenItsLogEntryCannotBeWritten(): void
    {
        $field = $this->makeField(RecordType::Plant, 'Height', 'whole_number');
        $input = [
            'label' => 'Height (cm)', 'help_text' => '', 'input_type' => 'whole_number', 'option_list_id' => null,
            'depends_on_field_id' => null, 'section' => '', 'is_required' => false, 'is_public' => true,
        ];
        // Without its table the change log fails, which stands in for any failure part-way through.
        $this->db->run('DROP TABLE change_log');

        $this->assertThrows(\PDOException::class, fn () => $this->fields->update($this->admin, $field->id, $input));
        $this->assertThrows(\PDOException::class, fn () => $this->fields->setActive($this->admin, $field->id, false));
        $this->assertThrows(\PDOException::class, fn () => $this->fields->create($this->admin, RecordType::Plant, $input));
        $this->assertThrows(\PDOException::class, fn () => $this->fields->delete($this->admin, $field->id));

        $after = $this->fieldRepository->find($field->id);
        $this->assertSame('Height', $after->label);
        $this->assertTrue($after->isActive);
        $this->assertSame(1, count($this->fieldRepository->forRecordType(RecordType::Plant, false)));
    }

    /**
     * A Species dropdown and a Variety dropdown that depends on it, with one
     * choice each (rugelii belongs to flava).
     *
     * @return array{0: \SarrSelectReg\Fields\FieldDefinition, 1: \SarrSelectReg\Fields\FieldDefinition, 2: int, 3: int}
     *         the two fields, then the item ids of flava and rugelii
     */
    private function speciesAndVarietyFields(): array
    {
        [$species, $speciesItems] = $this->makeList('Species', ['flava']);
        [$variety, $varietyItems] = $this->makeList('Variety', ['rugelii'], $species, $speciesItems['flava']);

        $speciesField = $this->makeField(RecordType::Plant, 'Species', 'dropdown', ['option_list_id' => $species->id]);
        $varietyField = $this->makeField(RecordType::Plant, 'Variety', 'dropdown', [
            'option_list_id' => $variety->id, 'depends_on_field_id' => $speciesField->id,
        ]);

        return [$speciesField, $varietyField, $speciesItems['flava']->id, $varietyItems['rugelii']->id];
    }

    /** @return array<string, mixed> update() input for the Variety field with the given parent field */
    private function varietyInput(?int $listId, int $dependsOnFieldId): array
    {
        return [
            'label' => 'Variety', 'help_text' => '', 'input_type' => 'dropdown', 'option_list_id' => $listId,
            'depends_on_field_id' => $dependsOnFieldId, 'section' => '', 'is_required' => false, 'is_public' => true,
        ];
    }
}
