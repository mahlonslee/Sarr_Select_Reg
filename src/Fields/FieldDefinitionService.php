<?php

declare(strict_types=1);

namespace SarrSelectReg\Fields;

use SarrSelectReg\Audit\ChangeLog;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\Text;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Users\User;

/**
 * Rules for building custom fields (Admin > Fields).
 *
 * - Only Admins may change fields.
 * - A field's key is made from its first label and never changes, so renaming
 *   a field never disconnects stored values.
 * - Dropdown and tick-box fields need an option list. If that list depends on
 *   another list (Variety on Species), the field must name the field on the
 *   same form that supplies the parent choice.
 * - Once any record has a value, the field's input type, list and parent field
 *   are locked; the field can be retired (hidden from forms, values kept) but
 *   not deleted.
 * - An active field never depends on a retired field.
 * - Every change is written to the change log, in the same transaction as the
 *   change and the checks that allowed it.
 */
final class FieldDefinitionService
{
    public const LABEL_MAX = 80;
    private const HELP_MAX = 300;
    private const SECTION_MAX = 60;

    public function __construct(
        private readonly Database $db,
        private readonly FieldRepository $fields,
        private readonly OptionListRepository $lists,
        private readonly ChangeLog $changeLog
    ) {
    }

    /**
     * @param array{label: string, help_text: string, input_type: string, option_list_id: ?int,
     *              depends_on_field_id: ?int, section: string, is_required: bool, is_public: bool} $input
     */
    public function create(User $actor, RecordType $type, array $input): FieldDefinition
    {
        self::requireAdmin($actor);

        return $this->db->transaction(function () use ($actor, $type, $input): FieldDefinition {
            $columns = $this->validated($type, $input, null);
            $columns['record_type'] = $type->value;
            $columns['field_key'] = $this->uniqueKey($type, $columns['label']);
            $columns['sort_order'] = $this->fields->nextSortOrder($type);

            $id = $this->fields->create($columns);
            $this->changeLog->record($actor->id, 'create', 'field_definition', $id, 'label', null, $columns['label'], $type->value);

            return $this->fields->find($id);
        });
    }

    /** @param array<string, mixed> $input same shape as create() */
    public function update(User $actor, int $fieldId, array $input): FieldDefinition
    {
        self::requireAdmin($actor);

        return $this->db->transaction(function () use ($actor, $fieldId, $input): FieldDefinition {
            $field = $this->existing($fieldId);
            $before = self::columnsOf($field);
            $changes = self::changedColumns($before, $this->validated($field->recordType, $input, $field));

            $this->checkLockedColumns($field, $changes);

            if ($changes !== []) {
                $this->fields->update($field->id, $changes);
                foreach ($changes as $column => $value) {
                    $this->changeLog->record($actor->id, 'edit', 'field_definition', $field->id, $column, self::logText($before[$column]), self::logText($value));
                }
            }

            return $this->fields->find($field->id);
        });
    }

    /** Move a field one place up or down within its record type. */
    public function move(User $actor, int $fieldId, string $direction): void
    {
        self::requireAdmin($actor);

        $this->db->transaction(function () use ($actor, $fieldId, $direction): void {
            $field = $this->existing($fieldId);
            $ids = array_map(static fn (FieldDefinition $f): int => $f->id, $this->fields->forRecordType($field->recordType, false));

            $newOrder = Reorder::move($ids, $field->id, $direction);
            if ($newOrder === $ids) {
                return;
            }

            foreach ($newOrder as $position => $id) {
                $this->fields->update($id, ['sort_order' => ($position + 1) * 10]);
            }
            $this->changeLog->record($actor->id, 'move', 'field_definition', $field->id, 'sort_order', null, $direction);
        });
    }

    /**
     * Retire (hide from forms, keep values) or restore a field.
     *
     * An active field's parent field is always active too: the parent cannot be
     * retired before its dependents, and a dependent cannot be restored before
     * its parent. Otherwise the form would offer every choice of the dependent
     * list with no parent choice to check it against.
     */
    public function setActive(User $actor, int $fieldId, bool $active): void
    {
        self::requireAdmin($actor);

        $this->db->transaction(function () use ($actor, $fieldId, $active): void {
            $field = $this->existing($fieldId);
            if ($field->isActive === $active) {
                return;
            }

            if ($active) {
                $this->checkParentFieldIsActive($field);
            } else {
                foreach ($this->fields->dependents($field->id) as $dependent) {
                    if ($dependent->isActive) {
                        throw new ValidationException(['form' => "\"{$dependent->label}\" depends on this field. Retire it first."]);
                    }
                }
            }

            $this->fields->update($field->id, ['is_active' => $active]);
            $this->changeLog->record($actor->id, $active ? 'restore' : 'retire', 'field_definition', $field->id, 'label', null, $field->label);
        });
    }

    /** Delete a field that no record has used and no other field depends on. */
    public function delete(User $actor, int $fieldId): void
    {
        self::requireAdmin($actor);

        $this->db->transaction(function () use ($actor, $fieldId): void {
            $field = $this->existing($fieldId);

            if ($this->fields->valueCount($field->id) > 0) {
                throw new ValidationException(['form' => "Records already use \"{$field->label}\", so it can only be retired."]);
            }
            if ($this->fields->dependents($field->id) !== []) {
                throw new ValidationException(['form' => "Another field depends on \"{$field->label}\". Change or delete that field first."]);
            }

            $this->fields->delete($field->id);
            $this->changeLog->record($actor->id, 'delete', 'field_definition', $field->id, 'label', $field->label, null, $field->recordType->value);
        });
    }

    /**
     * Once a record has a value, the field's input type, list and parent field
     * are locked. Stored values were checked against them; changing any of the
     * three would leave values that no longer fit (for example a Variety saved
     * under one Species field and now checked against another).
     *
     * @param array<string, mixed> $changes the columns about to change
     */
    private function checkLockedColumns(FieldDefinition $field, array $changes): void
    {
        $locked = array_intersect(['input_type', 'option_list_id', 'depends_on_field_id'], array_keys($changes));
        if ($locked === [] || $this->fields->valueCount($field->id) === 0) {
            return;
        }

        $message = 'Records already use this field, so its input type, list and "Depends on" field cannot change. Retire it and add a new field instead.';
        // Show the message beside the first locked input that was changed.
        throw new ValidationException([array_values($locked)[0] => $message]);
    }

    /** Refuse to restore a dependent field while the field it depends on is retired. */
    private function checkParentFieldIsActive(FieldDefinition $field): void
    {
        $parent = $field->dependsOnFieldId === null ? null : $this->fields->find($field->dependsOnFieldId);
        if ($parent !== null && !$parent->isActive) {
            throw new ValidationException(['form' => "\"{$field->label}\" depends on \"{$parent->label}\", which is retired. Restore \"{$parent->label}\" first."]);
        }
    }

    /**
     * The editable columns of a field as they are stored now.
     *
     * @return array<string, mixed>
     */
    private static function columnsOf(FieldDefinition $field): array
    {
        return [
            'label'               => $field->label,
            'help_text'           => $field->helpText,
            'input_type'          => $field->inputType->value,
            'option_list_id'      => $field->optionListId,
            'depends_on_field_id' => $field->dependsOnFieldId,
            'section'             => $field->section,
            'is_required'         => $field->isRequired,
            'is_public'           => $field->isPublic,
        ];
    }

    /**
     * The columns whose new value differs from the stored one.
     *
     * @param array<string, mixed> $before from columnsOf()
     * @param array<string, mixed> $after  from validated()
     * @return array<string, mixed>
     */
    private static function changedColumns(array $before, array $after): array
    {
        return array_filter(
            $after,
            static fn (mixed $value, string $column): bool => self::logText($value) !== self::logText($before[$column]),
            ARRAY_FILTER_USE_BOTH
        );
    }

    /** A column value as the change log stores it: true/false as '1'/'0', null kept. */
    private static function logText(mixed $value): ?string
    {
        return match (true) {
            $value === null => null,
            is_bool($value) => $value ? '1' : '0',
            default         => (string) $value,
        };
    }

    /**
     * Check the submitted values and return them as columns to save.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function validated(RecordType $type, array $input, ?FieldDefinition $existing): array
    {
        $label = Text::oneLine((string) $input['label']);
        $help = Text::oneLine((string) $input['help_text']);
        $section = Text::oneLine((string) $input['section']);
        $inputType = InputType::tryFrom((string) $input['input_type']);
        $listId = $input['option_list_id'];
        $dependsOnId = $input['depends_on_field_id'];
        $errors = [];

        if ($label === '' || mb_strlen($label) > self::LABEL_MAX) {
            $errors['label'] = 'A field needs a label of 1 to ' . self::LABEL_MAX . ' characters.';
        }
        if (mb_strlen($help) > self::HELP_MAX) {
            $errors['help_text'] = 'Help text can be at most ' . self::HELP_MAX . ' characters.';
        }
        if (mb_strlen($section) > self::SECTION_MAX) {
            $errors['section'] = 'A section heading can be at most ' . self::SECTION_MAX . ' characters.';
        }
        if ($inputType === null) {
            $errors['input_type'] = 'Choose what kind of input this is.';
        }

        if ($inputType !== null && $inputType->usesOptionList()) {
            $list = $listId === null ? null : $this->lists->findList((int) $listId);
            if ($list === null || (!$list->isActive && $existing?->optionListId !== $list->id)) {
                $errors['option_list_id'] = 'Choose the dropdown list this field offers.';
            } else {
                $error = $this->checkDependency($type, $list, $dependsOnId, $existing);
                if ($error !== null) {
                    $errors['depends_on_field_id'] = $error;
                }
            }
        } else {
            // Plain inputs never use a list or a parent field.
            $listId = null;
            $dependsOnId = null;
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return [
            'label'               => $label,
            'help_text'           => $help === '' ? null : $help,
            'input_type'          => $inputType->value,
            'option_list_id'      => $listId === null ? null : (int) $listId,
            'depends_on_field_id' => $dependsOnId === null ? null : (int) $dependsOnId,
            'section'             => $section === '' ? null : $section,
            'is_required'         => (bool) $input['is_required'],
            'is_public'           => (bool) $input['is_public'],
        ];
    }

    /**
     * A field using a dependent list must name a dropdown field, on the same
     * kind of record, that uses the parent list. Returns an error message or null.
     */
    private function checkDependency(RecordType $type, OptionList $list, mixed $dependsOnId, ?FieldDefinition $existing): ?string
    {
        if ($list->parentListId === null) {
            return $dependsOnId === null ? null : 'This list does not depend on another list, so leave "Depends on" empty.';
        }

        $parentList = $this->lists->findList($list->parentListId);
        $parentField = $dependsOnId === null ? null : $this->fields->find((int) $dependsOnId);

        $valid = $parentField !== null
            && $parentField->recordType === $type
            && $parentField->inputType === InputType::Dropdown
            && $parentField->optionListId === $list->parentListId
            && $parentField->id !== $existing?->id;

        // A new or active field cannot hang under a retired field: the retired
        // one is not on the form, so the choice could not be checked against it.
        if ($valid && !$parentField->isActive && ($existing === null || $existing->isActive)) {
            return '"' . $parentField->label . '" is retired. Restore it first, or choose another field.';
        }

        return $valid ? null : 'The list "' . $list->name . '" depends on "' . ($parentList?->name ?? '?')
            . '". Choose the dropdown field on this form that uses "' . ($parentList?->name ?? '?') . '".';
    }

    /** 'Pitcher colour' -> 'pitcher_colour'; adds _2, _3 ... if taken. */
    private function uniqueKey(RecordType $type, string $label): string
    {
        $base = trim((string) preg_replace('/[^a-z0-9]+/', '_', mb_strtolower($label)), '_');
        $base = $base === '' ? 'field' : substr($base, 0, 50);

        $key = $base;
        for ($n = 2; $this->fields->keyExists($type, $key); $n++) {
            $key = $base . '_' . $n;
        }

        return $key;
    }

    private function existing(int $id): FieldDefinition
    {
        return $this->fields->find($id) ?? throw HttpException::notFound('That field does not exist.');
    }

    private static function requireAdmin(User $actor): void
    {
        if (!$actor->isAdmin()) {
            throw HttpException::forbidden('Only Admins can change fields.');
        }
    }
}
