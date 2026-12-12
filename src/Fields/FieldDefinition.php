<?php

declare(strict_types=1);

namespace SarrSelectReg\Fields;

/**
 * One custom field, as read from field_definitions. Read-only; changes go
 * through FieldDefinitionService.
 */
final class FieldDefinition
{
    public function __construct(
        public readonly int $id,
        public readonly RecordType $recordType,
        public readonly string $key,
        public readonly string $label,
        public readonly ?string $helpText,
        public readonly InputType $inputType,
        public readonly ?int $optionListId,
        public readonly ?int $dependsOnFieldId,
        public readonly ?string $section,
        public readonly int $sortOrder,
        public readonly bool $isRequired,
        public readonly bool $isPublic,
        public readonly bool $isActive
    ) {
    }

    /** @param array<string, mixed> $row a row from field_definitions */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['id'],
            RecordType::from((string) $row['record_type']),
            (string) $row['field_key'],
            (string) $row['label'],
            $row['help_text'] !== null ? (string) $row['help_text'] : null,
            InputType::from((string) $row['input_type']),
            $row['option_list_id'] !== null ? (int) $row['option_list_id'] : null,
            $row['depends_on_field_id'] !== null ? (int) $row['depends_on_field_id'] : null,
            $row['section'] !== null ? (string) $row['section'] : null,
            (int) $row['sort_order'],
            (bool) $row['is_required'],
            (bool) $row['is_public'],
            (bool) $row['is_active']
        );
    }
}
