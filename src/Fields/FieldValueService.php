<?php

declare(strict_types=1);

namespace SarrSelectReg\Fields;

use SarrSelectReg\Audit\ChangeLog;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\ValidationException;

/**
 * Reads, checks, saves and displays the values of custom fields on a record.
 *
 * Forms send custom fields as custom[<field key>]. Values are handled in PHP
 * in one "normalised" shape per input type:
 *   short_text, long_text  string
 *   whole_number           int
 *   decimal                float
 *   yes_no                 bool
 *   partial_date           PartialDate
 *   dropdown               int  (option item id)
 *   multi_select           list<int>  (option item ids)
 * A field with no value is null (absent from the array).
 *
 * Error keys are 'custom.<field key>', so they never clash with the built-in
 * fields of the same form.
 *
 * How one value of each input type is checked and turned into its form,
 * database and normalised shapes is in FieldValueConverter; this class works
 * on a record's whole set of fields.
 */
final class FieldValueService
{
    public function __construct(
        private readonly Database $db,
        private readonly FieldRepository $fields,
        private readonly OptionListRepository $lists,
        private readonly FieldValueRepository $values,
        private readonly ChangeLog $changeLog
    ) {
    }

    /** @return list<FieldDefinition> the active fields of a record type, in form order */
    public function formFields(RecordType $type): array
    {
        return $this->fields->forRecordType($type, true);
    }

    /**
     * The choices each dropdown/tick-box field offers: active items, plus any
     * retired item a record already has (so editing never silently drops it).
     *
     * @param list<FieldDefinition>  $fields
     * @param array<string, mixed>   $current normalised values the record has now
     * @return array<int, list<OptionItem>> field id => items
     */
    public function formOptions(array $fields, array $current = []): array
    {
        $options = [];
        foreach ($fields as $field) {
            if (!$field->inputType->usesOptionList()) {
                continue;
            }
            $chosen = (array) ($current[$field->key] ?? []);
            $options[$field->id] = array_values(array_filter(
                $this->lists->items((int) $field->optionListId, false),
                static fn (OptionItem $item): bool => $item->isActive || in_array($item->id, $chosen, true)
            ));
        }

        return $options;
    }

    /**
     * Turn submitted form input into normalised values, checking every rule.
     *
     * @param array<string, mixed> $raw     the submitted custom[...] array
     * @param array<string, mixed> $current normalised values the record has now (for retired choices)
     * @return array<string, mixed> field key => normalised value (missing = no value)
     * @throws ValidationException
     */
    public function readInput(RecordType $type, array $raw, array $current = []): array
    {
        $fields = $this->formFields($type);
        $options = $this->formOptions($fields, $current);
        $values = [];
        $errors = [];

        foreach ($fields as $field) {
            try {
                $value = FieldValueConverter::fromForm($field, $raw[$field->key] ?? null, $options[$field->id] ?? []);
            } catch (\InvalidArgumentException $error) {
                $errors['custom.' . $field->key] = $error->getMessage();
                continue;
            }

            if ($value === null) {
                if ($field->isRequired) {
                    $errors['custom.' . $field->key] = $field->label . ' is required.';
                }
                continue;
            }
            $values[$field->key] = $value;
        }

        $errors += $this->checkDependentChoices($fields, $options, $values);

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return $values;
    }

    /**
     * Save normalised values for one record, logging every field that changed.
     *
     * @param array<string, mixed> $values from readInput()
     * @return bool true when any value changed
     */
    public function save(RecordType $type, int $recordId, array $values, int $userId): bool
    {
        $fields = $this->formFields($type);
        $before = $this->load($type, $recordId);

        return $this->db->transaction(function () use ($fields, $before, $values, $type, $recordId, $userId): bool {
            $changed = false;
            foreach ($fields as $field) {
                $old = $before[$field->key] ?? null;
                $new = $values[$field->key] ?? null;
                if (FieldValueConverter::same($old, $new)) {
                    continue;
                }
                $changed = true;

                if ($new === null) {
                    $this->values->delete($field->id, $recordId);
                } else {
                    $this->values->save($field->id, $recordId, FieldValueConverter::toColumns($field, $new), $field->inputType === InputType::MultiSelect ? $new : [], $userId);
                }

                $this->changeLog->record(
                    $userId,
                    'edit',
                    $type->value,
                    $recordId,
                    'custom:' . $field->key,
                    $old === null ? null : $this->format($field, $old),
                    $new === null ? null : $this->format($field, $new)
                );
            }

            return $changed;
        });
    }

    /**
     * Fill the fields one record leaves empty with another record's values,
     * logging each. A value the record has is never changed. A choice that
     * depends on another field (Variety under Species) is filled only when
     * that field then holds the same choice on both records.
     */
    public function fillEmpty(RecordType $type, int $recordId, int $fromRecordId, int $userId): void
    {
        $from = $this->load($type, $fromRecordId);
        $values = $this->load($type, $recordId);
        $filled = $values + $from;

        $keys = [];
        foreach ($this->formFields($type) as $field) {
            $keys[$field->id] = $field->key;
        }
        foreach ($this->formFields($type) as $field) {
            $parent = $field->dependsOnFieldId === null ? null : ($keys[$field->dependsOnFieldId] ?? null);
            if ($parent !== null && !isset($values[$field->key]) && ($filled[$parent] ?? null) !== ($from[$parent] ?? null)) {
                unset($filled[$field->key]);
            }
        }

        $this->save($type, $recordId, $filled, $userId);
    }

    /**
     * The normalised values stored for one record (retired fields included,
     * so their values still show on the record).
     *
     * @return array<string, mixed> field key => value
     */
    public function load(RecordType $type, int $recordId): array
    {
        $fields = $this->fields->forRecordType($type, false);
        $rows = $this->values->forRecord(array_map(static fn (FieldDefinition $f): int => $f->id, $fields), $recordId);

        $values = [];
        foreach ($fields as $field) {
            if (isset($rows[$field->id])) {
                $values[$field->key] = FieldValueConverter::fromRow($field, $rows[$field->id]);
            }
        }

        return $values;
    }

    /**
     * Values ready to show on a record page, in form order and grouped by section.
     *
     * @param array<string, mixed> $values      normalised values
     * @param bool                 $seePrivate  true for the record's owner, Moderators and Admins
     * @return list<array{section: ?string, label: string, value: string, is_public: bool}>
     */
    public function displayRows(RecordType $type, array $values, bool $seePrivate): array
    {
        $rows = [];
        foreach ($this->fields->forRecordType($type, false) as $field) {
            if (!isset($values[$field->key]) || (!$field->isPublic && !$seePrivate)) {
                continue;
            }
            $rows[] = [
                'section'   => $field->section,
                'label'     => $field->label,
                'value'     => $this->format($field, $values[$field->key]),
                'is_public' => $field->isPublic,
            ];
        }

        return $rows;
    }

    /**
     * Normalised values in the shape a form submits them, to fill in an edit
     * form (the opposite of readInput()).
     *
     * @param list<FieldDefinition> $fields
     * @param array<string, mixed>  $values normalised values
     * @return array<string, mixed> field key => form value
     */
    public static function toFormInput(array $fields, array $values): array
    {
        $input = [];
        foreach ($fields as $field) {
            if (!isset($values[$field->key])) {
                continue;
            }
            $input[$field->key] = FieldValueConverter::toForm($field, $values[$field->key]);
        }

        return $input;
    }

    /** One normalised value as text for people. */
    public function format(FieldDefinition $field, mixed $value): string
    {
        return match ($field->inputType) {
            InputType::YesNo       => $value ? 'Yes' : 'No',
            InputType::PartialDate => $value->format(),
            InputType::Decimal     => rtrim(rtrim(number_format((float) $value, 6, '.', ''), '0'), '.'),
            InputType::Dropdown, InputType::MultiSelect => implode(', ', array_map(
                static fn (OptionItem $item): string => $item->label,
                array_values($this->lists->itemsByIds((array) $value))
            )),
            default => (string) $value,
        };
    }

    /**
     * For fields using a dependent list (Variety under Species): every chosen
     * item must belong to the item chosen in the field it depends on.
     *
     * @param list<FieldDefinition>         $fields
     * @param array<int, list<OptionItem>>  $options
     * @param array<string, mixed>          $values
     * @return array<string, string> errors
     */
    private function checkDependentChoices(array $fields, array $options, array $values): array
    {
        $byId = [];
        foreach ($fields as $field) {
            $byId[$field->id] = $field;
        }

        $errors = [];
        foreach ($fields as $field) {
            if ($field->dependsOnFieldId === null || !isset($values[$field->key], $byId[$field->dependsOnFieldId])) {
                continue;
            }
            $parentField = $byId[$field->dependsOnFieldId];
            $parentChoice = $values[$parentField->key] ?? null;

            $itemsById = [];
            foreach ($options[$field->id] ?? [] as $item) {
                $itemsById[$item->id] = $item;
            }

            foreach ((array) $values[$field->key] as $itemId) {
                if ($parentChoice === null || ($itemsById[$itemId]->parentItemId ?? null) !== $parentChoice) {
                    $errors['custom.' . $field->key] = $parentChoice === null
                        ? "Choose {$parentField->label} before {$field->label}."
                        : "That {$field->label} does not belong to the chosen {$parentField->label}.";
                    break;
                }
            }
        }

        return $errors;
    }
}
