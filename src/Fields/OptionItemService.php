<?php

declare(strict_types=1);

namespace SarrSelectReg\Fields;

use SarrSelectReg\Audit\ChangeLog;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\Text;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Plants\TraitInheritance;
use SarrSelectReg\Users\User;

/**
 * The actions on the choices (items) of a dropdown list (Admin > Dropdown
 * lists): add, rename or move under another parent, reorder, sort, retire
 * and delete. The rules for lists and their choices are listed together in
 * OptionListService's class comment; only Admins may act, as
 * OptionListService::requireAdmin() decides.
 */
final class OptionItemService
{
    public const LABEL_MAX = 80;

    /** The longest description of a trait (D193). */
    public const DESCRIPTION_MAX = 300;

    public function __construct(
        private readonly Database $db,
        private readonly OptionListRepository $lists,
        private readonly ChangeLog $changeLog
    ) {
    }

    /**
     * Add several items at once: one label per line. Blank lines are ignored,
     * and labels already in the list are skipped (and reported back).
     * Choices added to the trait list all take $inheritance, which is then
     * required (a TraitInheritance value); any other list ignores it.
     *
     * @return array{added: int, skipped: list<string>}
     */
    public function addItems(User $actor, int $listId, string $lines, ?int $parentItemId, ?string $inheritance = null): array
    {
        OptionListService::requireAdmin($actor);

        $labels = array_values(array_filter(
            array_map([Text::class, 'oneLine'], preg_split('/\R/u', $lines) ?: []),
            // Not array_filter()'s own rule, which would also drop a choice that is just "0".
            static fn (string $label): bool => $label !== ''
        ));
        foreach ($labels as $label) {
            if (mb_strlen($label) > self::LABEL_MAX) {
                throw new ValidationException(['labels' => "\"$label\" is too long: at most " . self::LABEL_MAX . ' characters.']);
            }
        }

        return $this->db->transaction(function () use ($actor, $listId, $labels, $parentItemId, $inheritance): array {
            $list = $this->existingList($listId);
            $this->checkParentItem($list, $parentItemId);
            $inheritance = TraitInheritance::forList($list, $inheritance);
            if ($labels === []) {
                throw new ValidationException(['labels' => 'Type at least one choice (one per line).']);
            }

            $added = 0;
            $skipped = [];
            $seen = [];
            foreach ($labels as $label) {
                $folded = mb_strtolower($label);
                if (isset($seen[$folded]) || $this->lists->itemLabelTaken($list->id, $label, $parentItemId, null)) {
                    $skipped[] = $label;
                    continue;
                }
                $seen[$folded] = true;
                $id = $this->lists->createItem([
                    'list_id'        => $list->id,
                    'label'          => $label,
                    'parent_item_id' => $parentItemId,
                    'sort_order'     => $this->lists->nextItemSortOrder($list->id),
                    'system_key'     => in_array($list->systemKey, OptionList::KEYED_CHOICES, true) ? $this->newKey($list->id, $label) : null,
                    'inheritance'    => $inheritance,
                ]);
                $this->changeLog->record($actor->id, 'create', 'option_item', $id, 'label', null, $label);
                if ($inheritance !== null) {
                    $this->changeLog->record($actor->id, 'create', 'option_item', $id, TraitInheritance::FIELD, null, $inheritance);
                }
                $added++;
            }

            return ['added' => $added, 'skipped' => $skipped];
        });
    }

    /**
     * Rename an item and/or move it under another parent item.
     *
     * An item some record has chosen keeps its parent: the record's choice was
     * checked against that parent (a Variety under the Species the record has),
     * and moving the item would leave the stored pair disagreeing.
     *
     * A choice of the trait list also takes its inheritance type, required,
     * and may take the species it occurs in (none ticked: every species) and
     * a description (D193). Null leaves either as it is; any other list
     * ignores both.
     *
     * @param list<int>|null $speciesIds ids of the species list
     */
    public function updateItem(
        User $actor,
        int $itemId,
        string $label,
        ?int $parentItemId,
        ?string $inheritance = null,
        ?array $speciesIds = null,
        ?string $description = null
    ): void {
        OptionListService::requireAdmin($actor);
        $label = Text::oneLine($label);
        $description = $description === null ? null : Text::oneLine($description);

        $this->db->transaction(function () use ($actor, $itemId, $label, $parentItemId, $inheritance, $speciesIds, $description): void {
            $item = $this->existingItem($itemId);
            $list = $this->existingList($item->listId);

            $this->checkParentItem($list, $parentItemId);
            $inheritance = TraitInheritance::forList($list, $inheritance);
            if ($label === '' || mb_strlen($label) > self::LABEL_MAX) {
                throw new ValidationException(['label' => 'A choice needs a name of 1 to ' . self::LABEL_MAX . ' characters.']);
            }
            if ($this->lists->itemLabelTaken($list->id, $label, $parentItemId, $item->id)) {
                throw new ValidationException(['label' => "\"$label\" is already in this list."]);
            }
            if ($parentItemId !== $item->parentItemId && $this->lists->itemUsageCount($item->id) > 0) {
                throw new ValidationException(['parent_item_id' => "\"{$item->label}\" has been chosen on records, so it cannot move to another parent. Retire it and add a new choice instead."]);
            }

            if ($label !== $item->label) {
                $this->lists->updateItem($item->id, ['label' => $label]);
                $this->changeLog->record($actor->id, 'edit', 'option_item', $item->id, 'label', $item->label, $label);
            }
            if ($parentItemId !== $item->parentItemId) {
                $this->lists->updateItem($item->id, ['parent_item_id' => $parentItemId]);
                $this->changeLog->record($actor->id, 'edit', 'option_item', $item->id, 'parent_item_id', self::str($item->parentItemId), self::str($parentItemId));
            }
            if ($inheritance !== $item->inheritance) {
                $this->lists->updateItem($item->id, [TraitInheritance::FIELD => $inheritance]);
                $this->changeLog->record($actor->id, 'edit', 'option_item', $item->id, TraitInheritance::FIELD, $item->inheritance, $inheritance);
            }
            if ($list->systemKey === OptionList::TRAITS) {
                $this->updateTraitDetails($actor, $item, $speciesIds, $description);
            }
        });
    }

    /**
     * The species and description of a trait (D193), each logged on the
     * choice when it changes: the species as their names ("Flava, Leucophylla",
     * empty for every species). Runs inside updateItem()'s transaction.
     *
     * @param list<int>|null $speciesIds null: leave as it is
     * @param string|null    $description null: leave as it is; '' takes it off
     */
    private function updateTraitDetails(User $actor, OptionItem $item, ?array $speciesIds, ?string $description): void
    {
        if ($description !== null) {
            if (mb_strlen($description) > self::DESCRIPTION_MAX) {
                throw new ValidationException(['description' => 'A description is at most ' . self::DESCRIPTION_MAX . ' characters.']);
            }
            $new = $description === '' ? null : $description;
            if ($new !== $item->description) {
                $this->lists->updateItem($item->id, ['description' => $new]);
                $this->changeLog->record($actor->id, 'edit', 'option_item', $item->id, 'description', $item->description, $new);
            }
        }
        if ($speciesIds === null) {
            return;
        }

        $names = [];
        foreach ($this->lists->itemsOfSystemList(OptionList::SPECIES) as $species) {
            $names[$species->id] = $species->label;
        }
        $speciesIds = array_values(array_unique($speciesIds));
        foreach ($speciesIds as $speciesId) {
            if (!isset($names[$speciesId])) {
                throw new ValidationException(['species' => 'Tick species of the list "Sarracenia species" only.']);
            }
        }
        sort($speciesIds);
        $old = $this->lists->traitSpecies()[$item->id] ?? [];
        sort($old);
        if ($speciesIds === $old) {
            return;
        }
        $this->lists->replaceTraitSpecies($item->id, $speciesIds);
        $words = static fn (array $ids): ?string => $ids === [] ? null : implode(', ', array_map(static fn (int $id): string => $names[$id], $ids));
        $this->changeLog->record($actor->id, 'edit', 'option_item', $item->id, 'species', $words($old), $words($speciesIds));
    }

    /**
     * Move an item one place up or down among the items that share its parent
     * (in a dependent list, a Variety moves only among its Species' varieties).
     */
    public function moveItem(User $actor, int $itemId, string $direction): void
    {
        OptionListService::requireAdmin($actor);

        $this->db->transaction(function () use ($actor, $itemId, $direction): void {
            $item = $this->existingItem($itemId);
            $siblings = array_filter(
                $this->lists->items($item->listId, false),
                static fn (OptionItem $i): bool => $i->parentItemId === $item->parentItemId
            );
            $ids = array_values(array_map(static fn (OptionItem $i): int => $i->id, $siblings));

            $newOrder = Reorder::move($ids, $item->id, $direction);
            if ($newOrder !== $ids) {
                $this->saveItemOrder($newOrder);
                $this->changeLog->record($actor->id, 'move', 'option_item', $item->id, 'sort_order', null, $direction);
            }
        });
    }

    /** Put a list's items in alphabetical order (numbers in labels sort naturally). */
    public function sortAlphabetically(User $actor, int $listId): void
    {
        OptionListService::requireAdmin($actor);

        $this->db->transaction(function () use ($actor, $listId): void {
            $list = $this->existingList($listId);
            $items = $this->lists->items($list->id, false);
            usort($items, static fn (OptionItem $a, OptionItem $b): int => strnatcasecmp($a->label, $b->label));

            $this->saveItemOrder(array_map(static fn (OptionItem $i): int => $i->id, $items));
            $this->changeLog->record($actor->id, 'edit', 'option_list', $list->id, 'sort_order', null, 'alphabetical');
        });
    }

    public function setItemActive(User $actor, int $itemId, bool $active): void
    {
        OptionListService::requireAdmin($actor);

        $this->db->transaction(function () use ($actor, $itemId, $active): void {
            $item = $this->existingItem($itemId);
            if ($item->isActive === $active) {
                return;
            }
            $this->lists->updateItem($item->id, ['is_active' => $active]);
            $this->changeLog->record($actor->id, $active ? 'restore' : 'retire', 'option_item', $item->id, 'label', null, $item->label);
        });
    }

    /** Delete an item no record has chosen and no other item hangs under. */
    public function deleteItem(User $actor, int $itemId): void
    {
        OptionListService::requireAdmin($actor);

        $this->db->transaction(function () use ($actor, $itemId): void {
            $item = $this->existingItem($itemId);

            if ($this->existingList($item->listId)->isSystem()) {
                throw new ValidationException(['form' => "\"{$item->label}\" is in a list the site itself uses, so it can only be retired."]);
            }
            if ($this->lists->itemUsageCount($item->id) > 0) {
                throw new ValidationException(['form' => "\"{$item->label}\" has been chosen on records, so it can only be retired."]);
            }
            if ($this->lists->childItemCount($item->id) > 0) {
                throw new ValidationException(['form' => "Other choices are listed under \"{$item->label}\" in a dependent list. Move or delete them first."]);
            }

            $this->lists->deleteItem($item->id);
            $this->changeLog->record($actor->id, 'delete', 'option_item', $item->id, 'label', $item->label, null);
        });
    }

    /** In a dependent list every item needs a parent from the parent list; otherwise none. */
    private function checkParentItem(OptionList $list, ?int $parentItemId): void
    {
        if ($list->parentListId === null) {
            if ($parentItemId !== null) {
                throw new ValidationException(['parent_item_id' => 'This list does not depend on another list.']);
            }

            return;
        }

        $parent = $parentItemId === null ? null : $this->lists->findItem($parentItemId);
        if ($parent === null || $parent->listId !== $list->parentListId) {
            $parentList = $this->lists->findList($list->parentListId);
            throw new ValidationException(['parent_item_id' => 'Choose which ' . ($parentList?->name ?? 'parent') . ' these choices belong to.']);
        }
    }

    /**
     * The key of a choice added to a list whose choices are stored by key
     * (OptionList::KEYED_CHOICES): its label in lower case with a "_" for
     * anything but letters and digits ("Bare root" → 'bare_root'), and "_2",
     * "_3" … when that key is taken. Made once; renaming the choice keeps it.
     */
    private function newKey(int $listId, string $label): string
    {
        $base = trim((string) preg_replace('/[^a-z0-9]+/', '_', mb_strtolower($label)), '_');
        $base = $base === '' ? 'choice' : $base;
        $key = $base;
        for ($number = 2; $this->lists->itemKeyTaken($listId, $key); $number++) {
            $key = $base . '_' . $number;
        }

        return $key;
    }

    /**
     * Callers run this inside their transaction, with the change-log entry.
     *
     * @param list<int> $orderedIds
     */
    private function saveItemOrder(array $orderedIds): void
    {
        foreach ($orderedIds as $position => $id) {
            $this->lists->updateItem($id, ['sort_order' => ($position + 1) * 10]);
        }
    }

    private function existingList(int $id): OptionList
    {
        return $this->lists->findList($id) ?? throw HttpException::notFound('That list does not exist.');
    }

    private function existingItem(int $id): OptionItem
    {
        return $this->lists->findItem($id) ?? throw HttpException::notFound('That choice does not exist.');
    }

    private static function str(mixed $value): ?string
    {
        return $value === null ? null : (string) $value;
    }
}
