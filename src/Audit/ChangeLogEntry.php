<?php

declare(strict_types=1);

namespace SarrSelectReg\Audit;

/**
 * One entry of the change log, ready to show: who changed what, and when.
 */
final class ChangeLogEntry
{
    /** Shown as "who" when no member made the change. */
    public const TOOL_NAME = 'command-line tool';

    /** Shown in place of a draft's old or new value to anyone but its author (D58). */
    public const DRAFT_VALUE = '(draft: only its author can read this)';

    /**
     * @param string          $createdAt   stored UTC time
     * @param string|null     $userName    null when a command-line tool made the change
     * @param string          $kindLabel   'Plant', 'Member account', ...
     * @param string          $recordName  'SARR-000017', a member's name, 'Photo 12', ...
     * @param string|null     $recordPath  the record's own page, when it has one and still exists
     * @param string|null     $historyPath the page listing every change to this record
     */
    public function __construct(
        public readonly int $id,
        public readonly string $createdAt,
        public readonly ?int $userId,
        public readonly ?string $userName,
        public readonly string $action,
        public readonly string $kindLabel,
        public readonly string $recordName,
        public readonly ?string $recordPath,
        public readonly ?string $historyPath,
        public readonly ?string $field,
        public readonly ?string $oldValue,
        public readonly ?string $newValue,
        public readonly ?string $note
    ) {
    }

    /**
     * @param array<string, mixed> $row      a row of ChangeLogRepository::find()
     * @param int|null             $viewerId who will read it, or null for nobody in particular
     */
    public static function fromRow(array $row, ?int $viewerId): self
    {
        $entityId = (int) $row['entity_id'];
        // A kind this code does not know (written by newer code, say) is still
        // shown, by the word in the table, without links.
        $kind = LoggedKind::tryFrom((string) $row['entity_type']);
        $ownName = $row['record_name'] === null ? null : (string) $row['record_name'];
        // Fields, lists and choices can be deleted for real; then no name was found.
        $isGone = $ownName === null && in_array(
            $kind,
            [LoggedKind::FieldDefinition, LoggedKind::OptionList, LoggedKind::OptionItem],
            true
        );
        $isOthersDraft = $row['draft_author_id'] !== null && (int) $row['draft_author_id'] !== $viewerId;

        return new self(
            id: (int) $row['id'],
            createdAt: (string) $row['created_at'],
            userId: $row['user_id'] === null ? null : (int) $row['user_id'],
            userName: $row['user_name'] === null ? null : (string) $row['user_name'],
            action: (string) $row['action'],
            kindLabel: $kind?->label() ?? (string) $row['entity_type'],
            recordName: $ownName ?? $kind?->nameOf($entityId) ?? $row['entity_type'] . ' ' . $entityId,
            recordPath: $isGone ? null : $kind?->pathOf($entityId),
            historyPath: $kind?->historyPathOf($entityId),
            field: self::textOrNull($row['field']),
            oldValue: self::valueOf($row['old_value'], $isOthersDraft),
            newValue: self::valueOf($row['new_value'], $isOthersDraft),
            note: self::textOrNull($row['note'])
        );
    }

    /** Who made the change, as the pages say it. */
    public function who(): string
    {
        return $this->userName ?? self::TOOL_NAME;
    }

    /** The field in plain words ("Flava share" for "species_share:Flava"), or '' for a change to the whole record. */
    public function fieldLabel(): string
    {
        return $this->field === null ? '' : FieldWords::of($this->field);
    }

    /** The action in plain words: 'moderator_edit' is shown as 'moderator edit'. */
    public function actionLabel(): string
    {
        return self::actionInWords($this->action);
    }

    public static function actionInWords(string $action): string
    {
        return str_replace('_', ' ', $action);
    }

    /** An old or new value. One that was empty is still shown as empty. */
    private static function valueOf(mixed $value, bool $isOthersDraft): ?string
    {
        return $value !== null && $isOthersDraft ? self::DRAFT_VALUE : self::textOrNull($value);
    }

    private static function textOrNull(mixed $value): ?string
    {
        return $value === null ? null : (string) $value;
    }
}
