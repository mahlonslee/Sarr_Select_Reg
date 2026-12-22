<?php

declare(strict_types=1);

namespace SarrSelectReg\Fields;

use SarrSelectReg\Core\Controller;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\Request;
use SarrSelectReg\Core\Response;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Users\User;

/**
 * Admin > Dropdown lists: the lists of choices that dropdown and tick-box
 * fields offer (for example Species, or Pitcher colour).
 *
 * Pages:
 *   /admin/lists        every list, and a form to add one
 *   /admin/lists/{id}   one list: its details and its choices
 *
 * POST routes (Admins only):
 *   /admin/lists                        add a list
 *   /admin/lists/{id}                   save a list's details
 *   /admin/lists/{id}/items             add choices
 *   /admin/lists/{id}/sort-alpha        sort the choices alphabetically
 *   /admin/lists/{id}/retire            retire a list
 *   /admin/lists/{id}/restore           bring a retired list back
 *   /admin/lists/{id}/delete            delete an unused list
 *   /admin/list-items/{id}              save a choice
 *   /admin/list-items/{id}/move         move a choice up or down
 *   /admin/list-items/{id}/retire       retire a choice
 *   /admin/list-items/{id}/restore      bring a retired choice back
 *   /admin/list-items/{id}/delete       delete an unused choice
 *
 * The rules live in OptionListService (the lists) and OptionItemService (their choices).
 */
final class OptionListAdminController extends Controller
{
    /** @param array<string, string> $params */
    public function index(Request $request, array $params): Response
    {
        $this->requireAdmin($request);

        return $this->indexPage(['name' => '', 'description' => '', 'parent_list_id' => ''], []);
    }

    /** @param array<string, string> $params */
    public function create(Request $request, array $params): Response
    {
        $admin = $this->requireAdmin($request);

        try {
            $list = $this->app->optionListService()->createList(
                $admin,
                $request->post('name'),
                $request->post('description'),
                self::optionalId($request->post('parent_list_id'))
            );
        } catch (ValidationException $error) {
            return $this->indexPage([
                'name'           => $request->post('name'),
                'description'    => $request->post('description'),
                'parent_list_id' => $request->post('parent_list_id'),
            ], $error->errors());
        }

        $this->flash()->success("Added the list \"{$list->name}\". Now add its choices.");

        return $this->redirect('/admin/lists/' . $list->id);
    }

    /** @param array<string, string> $params */
    public function show(Request $request, array $params): Response
    {
        $this->requireAdmin($request);
        $list = $this->existingList($params);

        return $this->showPage($list, self::listOld($list), []);
    }

    /** @param array<string, string> $params */
    public function update(Request $request, array $params): Response
    {
        $admin = $this->requireAdmin($request);
        $list = $this->existingList($params);

        try {
            $list = $this->app->optionListService()->updateList(
                $admin,
                $list->id,
                $request->post('name'),
                $request->post('description'),
                self::optionalId($request->post('parent_list_id'))
            );
        } catch (ValidationException $error) {
            return $this->showPage($list, [
                'name'           => $request->post('name'),
                'description'    => $request->post('description'),
                'parent_list_id' => $request->post('parent_list_id'),
            ], $error->errors());
        }

        $this->flash()->success("Saved the list \"{$list->name}\".");

        return $this->redirect('/admin/lists/' . $list->id);
    }

    /**
     * Add choices, one per line.
     *
     * @param array<string, string> $params
     */
    public function addItems(Request $request, array $params): Response
    {
        $admin = $this->requireAdmin($request);
        $list = $this->existingList($params);

        try {
            $result = $this->app->optionItemService()->addItems(
                $admin,
                $list->id,
                $request->post('labels'),
                self::optionalId($request->post('parent_item_id')),
                $request->post('inheritance')
            );
        } catch (ValidationException $error) {
            $old = self::listOld($list) + [
                'labels'         => $request->post('labels'),
                'parent_item_id' => $request->post('parent_item_id'),
                'inheritance'    => $request->post('inheritance'),
            ];

            return $this->showPage($list, $old, $error->errors());
        }

        $message = $result['added'] === 1 ? 'Added 1 choice.' : "Added {$result['added']} choices.";
        if ($result['skipped'] !== []) {
            $message .= ' Already in the list, so skipped: ' . implode(', ', $result['skipped']) . '.';
        }
        if ($result['added'] > 0) {
            $this->flash()->success($message);
        } else {
            $this->flash()->warning($message);
        }

        return $this->redirect('/admin/lists/' . $list->id);
    }

    /** @param array<string, string> $params */
    public function sortAlphabetically(Request $request, array $params): Response
    {
        return $this->listAction($request, $params, function (User $admin, OptionList $list): string {
            $this->app->optionItemService()->sortAlphabetically($admin, $list->id);

            return 'The choices are now in alphabetical order.';
        });
    }

    /** @param array<string, string> $params */
    public function retire(Request $request, array $params): Response
    {
        return $this->listAction($request, $params, function (User $admin, OptionList $list): string {
            $this->app->optionListService()->setListActive($admin, $list->id, false);

            return "\"{$list->name}\" is retired: it can no longer be chosen for new fields. Fields already using it keep working.";
        });
    }

    /** @param array<string, string> $params */
    public function restore(Request $request, array $params): Response
    {
        return $this->listAction($request, $params, function (User $admin, OptionList $list): string {
            $this->app->optionListService()->setListActive($admin, $list->id, true);

            return "\"{$list->name}\" is active again.";
        });
    }

    /** @param array<string, string> $params */
    public function delete(Request $request, array $params): Response
    {
        $admin = $this->requireAdmin($request);
        $list = $this->existingList($params);

        try {
            $this->app->optionListService()->deleteList($admin, $list->id);
        } catch (ValidationException $error) {
            $this->flash()->error(implode(' ', $error->errors()));

            return $this->redirect('/admin/lists/' . $list->id);
        }

        $this->flash()->success("Deleted the list \"{$list->name}\".");

        return $this->redirect('/admin/lists');
    }

    // ---- Single choices -----------------------------------------------------

    /**
     * Rename a choice, or move it under another parent.
     *
     * @param array<string, string> $params
     */
    public function updateItem(Request $request, array $params): Response
    {
        return $this->itemAction($request, $params, function (User $admin, OptionItem $item) use ($request): string {
            // A trait's form sends its species and description (D193), marked so
            // that no box ticked reads as "every species", not as "not sent".
            $traitDetails = $request->post('trait_details') === '1';
            $species = $request->postValue('species');
            $this->app->optionItemService()->updateItem(
                $admin,
                $item->id,
                $request->post('label'),
                self::optionalId($request->post('parent_item_id')),
                $request->post('inheritance'),
                $traitDetails ? array_map('intval', array_values(array_filter(is_array($species) ? $species : [], 'is_string'))) : null,
                $traitDetails ? $request->post('description') : null
            );

            return 'Saved the choice "' . $request->post('label') . '".';
        });
    }

    /** @param array<string, string> $params */
    public function moveItem(Request $request, array $params): Response
    {
        $direction = $request->post('direction') === Reorder::UP ? Reorder::UP : Reorder::DOWN;

        return $this->itemAction($request, $params, function (User $admin, OptionItem $item) use ($direction): ?string {
            $this->app->optionItemService()->moveItem($admin, $item->id, $direction);

            return null;
        });
    }

    /** @param array<string, string> $params */
    public function retireItem(Request $request, array $params): Response
    {
        return $this->itemAction($request, $params, function (User $admin, OptionItem $item): string {
            $this->app->optionItemService()->setItemActive($admin, $item->id, false);

            return "\"{$item->label}\" is retired: it is no longer offered, and records that chose it keep it.";
        });
    }

    /** @param array<string, string> $params */
    public function restoreItem(Request $request, array $params): Response
    {
        return $this->itemAction($request, $params, function (User $admin, OptionItem $item): string {
            $this->app->optionItemService()->setItemActive($admin, $item->id, true);

            return "\"{$item->label}\" is offered again.";
        });
    }

    /** @param array<string, string> $params */
    public function deleteItem(Request $request, array $params): Response
    {
        return $this->itemAction($request, $params, function (User $admin, OptionItem $item): string {
            $this->app->optionItemService()->deleteItem($admin, $item->id);

            return "Deleted the choice \"{$item->label}\".";
        });
    }

    // ---- Helpers ------------------------------------------------------------

    /**
     * @param array<string, string> $old
     * @param array<string, string> $errors
     */
    private function indexPage(array $old, array $errors): Response
    {
        $lists = $this->app->optionListRepository()->allLists();
        $byId = [];
        foreach ($lists as $list) {
            $byId[$list->id] = $list;
        }

        $usedBy = [];
        foreach ($lists as $list) {
            $usedBy[$list->id] = count($this->app->fieldRepository()->usingList($list->id));
        }

        return $this->render('admin/lists/index', [
            'lists'      => $lists,
            'listsById'  => $byId,
            'itemCounts' => $this->app->optionListRepository()->activeItemCounts(),
            'usedBy'     => $usedBy,
            'old'        => $old,
            'errors'     => $errors,
        ], 'Dropdown lists', $errors === [] ? 200 : 422);
    }

    /**
     * @param array<string, string> $old
     * @param array<string, string> $errors
     */
    private function showPage(OptionList $list, array $old, array $errors): Response
    {
        $repository = $this->app->optionListRepository();
        $parentList = $list->parentListId === null ? null : $repository->findList($list->parentListId);

        // Parent choices, for a dependent list (Variety -> Species).
        $parentItems = [];
        if ($parentList !== null) {
            foreach ($repository->items($parentList->id, false) as $item) {
                $parentItems[$item->id] = $item;
            }
        }

        // For the trait list: the species a trait may be ticked for, and those it has (D193).
        $isTraitList = $list->systemKey === OptionList::TRAITS;

        return $this->render('admin/lists/show', [
            'list'        => $list,
            'species'     => $isTraitList ? $repository->itemsOfSystemList(OptionList::SPECIES) : [],
            'traitSpecies' => $isTraitList ? $repository->traitSpecies() : [],
            'parentList'  => $parentList,
            'parentItems' => $parentItems,
            'items'       => $repository->items($list->id, false),
            'otherLists'  => array_values(array_filter($repository->allLists(), static fn (OptionList $l): bool => $l->id !== $list->id)),
            'fields'      => $this->app->fieldRepository()->usingList($list->id),
            'childLists'  => $repository->childLists($list->id),
            'old'         => $old + ['labels' => '', 'parent_item_id' => '', 'inheritance' => ''],
            'errors'      => $errors,
        ], $list->name, $errors === [] ? 200 : 422);
    }

    /**
     * @param array<string, string>                  $params
     * @param callable(User, OptionList): string     $action returns the success message
     */
    private function listAction(Request $request, array $params, callable $action): Response
    {
        $admin = $this->requireAdmin($request);
        $list = $this->existingList($params);

        try {
            $this->flash()->success($action($admin, $list));
        } catch (ValidationException $error) {
            $this->flash()->error(implode(' ', $error->errors()));
        }

        return $this->redirect('/admin/lists/' . $list->id);
    }

    /**
     * @param array<string, string>                  $params
     * @param callable(User, OptionItem): ?string    $action returns the success message
     */
    private function itemAction(Request $request, array $params, callable $action): Response
    {
        $admin = $this->requireAdmin($request);
        $id = $params['id'] ?? '';
        $item = ctype_digit($id) ? $this->app->optionListRepository()->findItem((int) $id) : null;
        if ($item === null) {
            throw HttpException::notFound('That choice does not exist.');
        }

        try {
            $message = $action($admin, $item);
            if ($message !== null) {
                $this->flash()->success($message);
            }
        } catch (ValidationException $error) {
            $this->flash()->error(implode(' ', $error->errors()));
        }

        return $this->redirect('/admin/lists/' . $item->listId);
    }

    /** @return array<string, string> */
    private static function listOld(OptionList $list): array
    {
        return [
            'name'           => $list->name,
            'description'    => (string) $list->description,
            'parent_list_id' => (string) $list->parentListId,
        ];
    }

    private static function optionalId(string $value): ?int
    {
        return ctype_digit($value) ? (int) $value : null;
    }

    /** @param array<string, string> $params */
    private function existingList(array $params): OptionList
    {
        $id = $params['id'] ?? '';
        $list = ctype_digit($id) ? $this->app->optionListRepository()->findList((int) $id) : null;

        return $list ?? throw HttpException::notFound('That list does not exist.');
    }
}
