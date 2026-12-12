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
 * Rules for building dropdown lists (Admin > Dropdown lists).
 *
 * - Only Admins may change lists.
 * - List names are unique (case ignored). Within a list, an item's label is
 *   unique among items with the same parent.
 * - A dependent list (e.g. Variety depends on Species) needs a parent item
 *   for every item. Its parent list can be changed only while it is empty
 *   and no field uses it.
 * - A choice that records have chosen keeps its parent item.
 * - Something that is in use is retired, not deleted, so old records keep their
 *   meaning. Delete is allowed only for things nothing uses.
 * - A list the site itself uses (OptionList::isSystem(), such as the species
 *   list) cannot be deleted or retired, and its choices are retired, never
 *   deleted. It can be renamed, added to and reordered like any list.
 * - Every choice of the trait list has an inheritance type (TraitInheritance),
 *   chosen when it is added and changed when it is saved.
 * - Every change is written to the change log, in the same transaction as the
 *   change and the checks that allowed it.
 *
 * This class holds the actions on the lists themselves; those on a list's
 * choices (add, rename, move, sort, retire, delete) are in OptionItemService,
 * which asks requireAdmin() here, so the rule has one copy.
 */
final class OptionListService
{
    public const NAME_MAX = 60;
    private const DESCRIPTION_MAX = 300;

    public function __construct(
        private readonly Database $db,
        private readonly OptionListRepository $lists,
        private readonly FieldRepository $fields,
        private readonly ChangeLog $changeLog
    ) {
    }

    public function createList(User $actor, string $name, string $description, ?int $parentListId): OptionList
    {
        self::requireAdmin($actor);
        $name = Text::oneLine($name);
        $description = Text::oneLine($description);

        return $this->db->transaction(function () use ($actor, $name, $description, $parentListId): OptionList {
            $this->checkList($name, $description, $parentListId, null);

            $id = $this->lists->createList([
                'name'           => $name,
                'description'    => $description === '' ? null : $description,
                'parent_list_id' => $parentListId,
            ]);
            $this->changeLog->record($actor->id, 'create', 'option_list', $id, 'name', null, $name);

            return $this->lists->findList($id);
        });
    }

    public function updateList(User $actor, int $listId, string $name, string $description, ?int $parentListId): OptionList
    {
        self::requireAdmin($actor);
        $name = Text::oneLine($name);
        $description = Text::oneLine($description);

        return $this->db->transaction(function () use ($actor, $listId, $name, $description, $parentListId): OptionList {
            $list = $this->existingList($listId);
            $this->checkList($name, $description, $parentListId, $list);

            $before = ['name' => $list->name, 'description' => $list->description, 'parent_list_id' => $list->parentListId];
            $after = ['name' => $name, 'description' => $description === '' ? null : $description, 'parent_list_id' => $parentListId];
            $changes = array_filter(
                $after,
                static fn (mixed $value, string $column): bool => $value !== $before[$column],
                ARRAY_FILTER_USE_BOTH
            );

            if ($changes !== []) {
                $this->lists->updateList($list->id, $changes);
                foreach ($changes as $column => $value) {
                    $this->changeLog->record($actor->id, 'edit', 'option_list', $list->id, $column, self::str($before[$column]), self::str($value));
                }
            }

            return $this->lists->findList($list->id);
        });
    }

    public function setListActive(User $actor, int $listId, bool $active): void
    {
        self::requireAdmin($actor);

        $this->db->transaction(function () use ($actor, $listId, $active): void {
            $list = $this->existingList($listId);
            if ($list->isActive === $active) {
                return;
            }
            if ($list->isSystem() && !$active) {
                throw new ValidationException(['form' => "The site itself uses the list \"{$list->name}\", so it cannot be retired. Retire single choices instead."]);
            }
            $this->lists->updateList($list->id, ['is_active' => $active]);
            $this->changeLog->record($actor->id, $active ? 'restore' : 'retire', 'option_list', $list->id);
        });
    }

    /** Delete a list nothing uses (no fields, no dependent lists), with its items. */
    public function deleteList(User $actor, int $listId): void
    {
        self::requireAdmin($actor);

        $this->db->transaction(function () use ($actor, $listId): void {
            $list = $this->existingList($listId);

            if ($list->isSystem()) {
                throw new ValidationException(['form' => "The site itself uses the list \"{$list->name}\", so it cannot be deleted."]);
            }
            if ($this->fields->usingList($list->id) !== []) {
                throw new ValidationException(['form' => "The list \"{$list->name}\" is used by a field. Retire it instead, or remove it from the field first."]);
            }
            if ($this->lists->childLists($list->id) !== []) {
                throw new ValidationException(['form' => "Another list depends on \"{$list->name}\". Change or delete that list first."]);
            }

            foreach ($this->lists->items($list->id, false) as $item) {
                $this->lists->deleteItem($item->id);
            }
            $this->lists->deleteList($list->id);
            $this->changeLog->record($actor->id, 'delete', 'option_list', $list->id, 'name', $list->name, null);
        });
    }

    // ---- Checks -----------------------------------------------------------------

    private function checkList(string $name, string $description, ?int $parentListId, ?OptionList $existing): void
    {
        $errors = [];
        if ($name === '' || mb_strlen($name) > self::NAME_MAX) {
            $errors['name'] = 'A list needs a name of 1 to ' . self::NAME_MAX . ' characters.';
        } elseif ($this->lists->listNameTaken($name, $existing?->id)) {
            $errors['name'] = "There is already a list called \"$name\".";
        }
        if (mb_strlen($description) > self::DESCRIPTION_MAX) {
            $errors['description'] = 'The description can be at most ' . self::DESCRIPTION_MAX . ' characters.';
        }

        if ($parentListId !== null) {
            $parent = $this->lists->findList($parentListId);
            if ($parent === null) {
                $errors['parent_list_id'] = 'Choose a valid parent list.';
            } elseif ($existing !== null && ($parent->id === $existing->id || $parent->parentListId === $existing->id)) {
                $errors['parent_list_id'] = 'A list cannot depend on itself or on a list that depends on it.';
            }
        }
        if ($existing !== null && $parentListId !== $existing->parentListId) {
            // A field using this list was set up for the parent it has now (its
            // "Depends on" field uses that parent list), so the parent stays.
            if ($this->lists->items($existing->id, false) !== []) {
                $errors['parent_list_id'] = 'The parent list can only be changed while this list has no choices.';
            } elseif ($this->fields->usingList($existing->id) !== []) {
                $errors['parent_list_id'] = 'The parent list can only be changed while no field uses this list.';
            }
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }
    }

    private function existingList(int $id): OptionList
    {
        return $this->lists->findList($id) ?? throw HttpException::notFound('That list does not exist.');
    }

    /** @throws HttpException 403 unless the actor is an Admin; OptionItemService asks it too */
    public static function requireAdmin(User $actor): void
    {
        if (!$actor->isAdmin()) {
            throw HttpException::forbidden('Only Admins can change dropdown lists.');
        }
    }

    private static function str(mixed $value): ?string
    {
        return $value === null ? null : (string) $value;
    }
}
