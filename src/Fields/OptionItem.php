<?php

declare(strict_types=1);

namespace SarrSelectReg\Fields;

/**
 * One choice in an option list, as read from option_items.
 *
 * $systemKey is the choice's fixed key (option_items.system_key, 0041) when
 * the site itself knows it: a species ('flava') or a "Received as" choice
 * ('division'). It never changes when an Admin renames the choice.
 *
 * $inheritance is set only on a choice of the trait list: how the trait is
 * inherited, a Plants\TraitInheritance value (option_items.inheritance, 0046).
 *
 * $description is a sentence about the choice (option_items.description,
 * 0051), kept for the trait list and shown on a plant's Traits card.
 */
final class OptionItem
{
    public function __construct(
        public readonly int $id,
        public readonly int $listId,
        public readonly string $label,
        public readonly ?int $parentItemId,
        public readonly int $sortOrder,
        public readonly bool $isActive,
        public readonly ?string $systemKey = null,
        public readonly ?string $inheritance = null,
        public readonly ?string $description = null
    ) {
    }

    /** @param array<string, mixed> $row a row from option_items */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['id'],
            (int) $row['list_id'],
            (string) $row['label'],
            $row['parent_item_id'] !== null ? (int) $row['parent_item_id'] : null,
            (int) $row['sort_order'],
            (bool) $row['is_active'],
            isset($row['system_key']) ? (string) $row['system_key'] : null,
            isset($row['inheritance']) ? (string) $row['inheritance'] : null,
            isset($row['description']) && $row['description'] !== '' ? (string) $row['description'] : null
        );
    }
}
