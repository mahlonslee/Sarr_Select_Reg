<?php
/**
 * Admin > Dropdown lists > one list: its choices (add, rename, reorder,
 * retire, delete), what uses it, and its own details.
 *
 * For a dependent list (Variety on Species) the choices are grouped under
 * their parent choice, and reordering moves a choice only within its group.
 *
 * A list the site itself uses (the species list) is said to be one, and the
 * buttons that OptionListService would refuse are not drawn: delete a choice,
 * retire the list, delete the list.
 *
 * The trait list also asks, for each trait, how it is inherited
 * (admin/lists/inheritance-select), and shows it beside the trait's name.
 *
 * @var \SarrSelectReg\Core\View                        $this
 * @var \SarrSelectReg\Fields\OptionList                $list
 * @var \SarrSelectReg\Fields\OptionList|null           $parentList
 * @var array<int, \SarrSelectReg\Fields\OptionItem>    $parentItems  id => parent choice (dependent lists only)
 * @var list<\SarrSelectReg\Fields\OptionItem>          $species      the trait list only: every species, retired ones included
 * @var array<int, list<int>>                           $traitSpecies the trait list only: trait id => the species it occurs in (none: every species)
 * @var list<\SarrSelectReg\Fields\OptionItem>          $items        all choices, retired included, in order
 * @var list<\SarrSelectReg\Fields\OptionList>          $otherLists   lists this one could depend on
 * @var list<\SarrSelectReg\Fields\FieldDefinition>     $fields       fields using this list
 * @var list<\SarrSelectReg\Fields\OptionList>          $childLists   lists depending on this one
 * @var array<string, string>                           $old
 * @var array<string, string>                           $errors
 */

use SarrSelectReg\Fields\OptionList;
use SarrSelectReg\Plants\TraitInheritance;

$itemUrl = fn (int $id, string $action = ''): string => $this->url('/admin/list-items/' . $id . ($action === '' ? '' : '/' . $action));
$isTraitList = $list->systemKey === OptionList::TRAITS;
$speciesNames = [];
foreach ($species as $one) {
    $speciesNames[$one->id] = $one->label;
}

// Group the choices by parent choice (one group, keyed 0, for a plain list).
$groups = [];
foreach ($items as $item) {
    $groups[$item->parentItemId ?? 0][] = $item;
}
?>
<?= $this->partial('partials/admin-nav') ?>
<?= $this->partial('partials/breadcrumb', ['crumbs' => [
    ['label' => 'Dropdown lists', 'path' => '/admin/lists'],
]]) ?>
<h1><?= $this->e($list->name) ?><?= $list->isActive ? '' : ' <span class="muted">(retired)</span>' ?></h1>
<?php if ($list->description !== null): ?>
    <p class="muted"><?= $this->e($list->description) ?></p>
<?php endif; ?>
<?php if ($parentList !== null): ?>
    <p>Each choice belongs to a choice in
        <a href="<?= $this->e($this->url('/admin/lists/' . $parentList->id)) ?>"><?= $this->e($parentList->name) ?></a>.</p>
<?php endif; ?>

<?php if ($list->isSystem()): ?>
    <p class="muted">
        The site itself uses this list, so it cannot be deleted or retired. Add choices, rename them and put them in order as you like.
        A choice that should no longer be offered is retired, never deleted, so the records that have it keep their meaning.
    </p>
<?php endif; ?>

<?= $this->partial('partials/form-message', ['message' => $errors['form'] ?? null]) ?>

<section class="card">
    <h2>Add choices</h2>
    <?php if ($parentList !== null && $parentItems === []): ?>
        <p class="muted">Add choices to <?= $this->e($parentList->name) ?> first: every choice here belongs to one of them.</p>
    <?php else: ?>
        <form method="post" action="<?= $this->e($this->url('/admin/lists/' . $list->id . '/items')) ?>" class="form-stack">
            <?= $this->csrfField() ?>
            <?php if ($parentList !== null): ?>
                <div class="form-field<?= isset($errors['parent_item_id']) ? ' has-error' : '' ?>">
                    <label for="add-parent">Under which <?= $this->e($parentList->name) ?></label>
                    <select id="add-parent" name="parent_item_id" required>
                        <option value="">Choose…</option>
                        <?php foreach ($parentItems as $parentItem): ?>
                            <option value="<?= $parentItem->id ?>" <?= $old['parent_item_id'] === (string) $parentItem->id ? 'selected' : '' ?>>
                                <?= $this->e($parentItem->label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (isset($errors['parent_item_id'])): ?>
                        <div class="form-field__error"><?= $this->e($errors['parent_item_id']) ?></div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <div class="form-field<?= isset($errors['labels']) ? ' has-error' : '' ?>">
                <label for="add-labels">Choices, one per line</label>
                <div class="form-field__help" id="add-labels-help">Paste or type as many as you like. Ones already in the list are skipped.</div>
                <textarea id="add-labels" name="labels" rows="5" required aria-describedby="add-labels-help"><?= $this->e($old['labels']) ?></textarea>
                <?php if (isset($errors['labels'])): ?>
                    <div class="form-field__error"><?= $this->e($errors['labels']) ?></div>
                <?php endif; ?>
            </div>
            <?php if ($isTraitList): ?>
                <?= $this->partial('admin/lists/inheritance-select', [
                    'id' => 'add-inheritance', 'selected' => $old['inheritance'], 'error' => $errors['inheritance'] ?? null,
                ]) ?>
            <?php endif; ?>
            <button type="submit" class="btn">Add</button>
        </form>
    <?php endif; ?>
</section>

<section class="card">
    <div class="card__header">
        <h2>Choices</h2>
        <?php if (count($items) > 1): ?>
            <form method="post" action="<?= $this->e($this->url('/admin/lists/' . $list->id . '/sort-alpha')) ?>" class="inline-form">
                <?= $this->csrfField() ?>
                <button type="submit" class="btn btn--small btn--outline">Sort A–Z</button>
            </form>
        <?php endif; ?>
    </div>

    <?php if ($items === []): ?>
        <p class="muted">No choices yet.</p>
    <?php else: ?>
        <p class="muted small">Choices are offered in this order. A retired choice is no longer offered, but records that chose it keep it.</p>
        <?php foreach ($groups as $parentId => $groupItems): ?>
            <?php if ($parentList !== null): ?>
                <h3><?= $this->e($parentId === 0 ? 'Not under any ' . $parentList->name : ($parentItems[$parentId]->label ?? '?')) ?></h3>
            <?php endif; ?>
            <div class="table-scroll">
                <table class="table">
                    <tbody>
                    <?php $last = count($groupItems) - 1; ?>
                    <?php foreach ($groupItems as $index => $item): ?>
                        <tr class="<?= $item->isActive ? '' : 'is-retired' ?>">
                            <td class="nowrap order-cell">
                                <?php foreach ([['up', '↑', $index > 0], ['down', '↓', $index < $last]] as [$direction, $arrow, $possible]): ?>
                                    <?php if ($possible): ?>
                                        <form method="post" action="<?= $this->e($itemUrl($item->id, 'move')) ?>" class="inline-form">
                                            <?= $this->csrfField() ?>
                                            <input type="hidden" name="direction" value="<?= $direction ?>">
                                            <button type="submit" class="btn btn--small btn--outline"
                                                    aria-label="Move <?= $this->e($item->label) ?> <?= $direction ?>"><?= $arrow ?></button>
                                        </form>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </td>
                            <td>
                                <?= $this->e($item->label) ?><?= $item->isActive ? '' : ' <span class="muted small">(retired)</span>' ?>
                                <?php if ($isTraitList): ?>
                                    <span class="muted small">· <?= $this->e(TraitInheritance::tryFrom((string) $item->inheritance)?->label() ?? 'Inheritance not set') ?></span>
                                    <?php $ticked = $traitSpecies[$item->id] ?? []; ?>
                                    <span class="muted small">· <?= $this->e($ticked === [] ? 'Every species' : implode(', ', array_map(static fn (int $id): string => $speciesNames[$id] ?? '?', $ticked))) ?></span>
                                    <?php if ($item->description !== null): ?>
                                        <br><span class="small"><?= $this->e($item->description) ?></span>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td class="nowrap">
                                <details class="block-form">
                                    <summary>Edit…</summary>
                                    <form method="post" action="<?= $this->e($itemUrl($item->id)) ?>">
                                        <?= $this->csrfField() ?>
                                        <label for="item-label-<?= $item->id ?>">Name</label>
                                        <input type="text" id="item-label-<?= $item->id ?>" name="label"
                                               value="<?= $this->e($item->label) ?>" maxlength="80" required>
                                        <?php if ($parentList !== null): ?>
                                            <label for="item-parent-<?= $item->id ?>">Under</label>
                                            <select id="item-parent-<?= $item->id ?>" name="parent_item_id" required>
                                                <?php foreach ($parentItems as $parentItem): ?>
                                                    <option value="<?= $parentItem->id ?>" <?= $parentItem->id === $item->parentItemId ? 'selected' : '' ?>>
                                                        <?= $this->e($parentItem->label) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        <?php endif; ?>
                                        <?php if ($isTraitList): ?>
                                            <?= $this->partial('admin/lists/inheritance-select', [
                                                'id' => 'item-inheritance-' . $item->id, 'selected' => (string) $item->inheritance, 'error' => null,
                                            ]) ?>
                                            <input type="hidden" name="trait_details" value="1">
                                            <fieldset class="trait-species">
                                                <legend>Occurs in (none ticked: every species)</legend>
                                                <?php foreach ($species as $one): ?>
                                                    <?php if ($one->isActive || in_array($one->id, $traitSpecies[$item->id] ?? [], true)): ?>
                                                        <label class="form-field__check">
                                                            <input type="checkbox" name="species[]" value="<?= $one->id ?>" <?= in_array($one->id, $traitSpecies[$item->id] ?? [], true) ? 'checked' : '' ?>>
                                                            <?= $this->e($one->label) ?>
                                                        </label>
                                                    <?php endif; ?>
                                                <?php endforeach; ?>
                                            </fieldset>
                                            <label for="item-description-<?= $item->id ?>">Description (optional)</label>
                                            <input type="text" id="item-description-<?= $item->id ?>" name="description"
                                                   value="<?= $this->e((string) $item->description) ?>" maxlength="300">
                                        <?php endif; ?>
                                        <button type="submit" class="btn btn--small">Save</button>
                                    </form>
                                </details>
                            </td>
                            <td class="nowrap">
                                <form method="post" action="<?= $this->e($itemUrl($item->id, $item->isActive ? 'retire' : 'restore')) ?>" class="inline-form">
                                    <?= $this->csrfField() ?>
                                    <button type="submit" class="btn btn--small btn--outline"><?= $item->isActive ? 'Retire' : 'Restore' ?></button>
                                </form>
                                <?php if (!$list->isSystem()): ?>
                                <details class="block-form">
                                    <summary>Delete…</summary>
                                    <form method="post" action="<?= $this->e($itemUrl($item->id, 'delete')) ?>">
                                        <?= $this->csrfField() ?>
                                        <span class="small">Only possible while no record has chosen it.</span>
                                        <button type="submit" class="btn btn--small btn--danger">Yes, delete “<?= $this->e($item->label) ?>”</button>
                                    </form>
                                </details>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</section>

<section class="card">
    <h2>Used by</h2>
    <?php if ($list->isSystem()): ?>
        <p>The site itself: <?= $this->e((string) $list->systemUse()) ?></p>
    <?php endif; ?>
    <?php if ($list->isSystem() && $fields === [] && $childLists === []): ?>
        <?php // Nothing more to say. ?>
    <?php elseif ($fields === [] && $childLists === []): ?>
        <p class="muted">No field uses this list yet. Add a <em>Dropdown</em> or <em>Tick boxes</em> field on the
            <a href="<?= $this->e($this->url('/admin/fields')) ?>">Fields</a> page and choose this list.</p>
    <?php else: ?>
        <ul>
            <?php foreach ($fields as $field): ?>
                <li>
                    <a href="<?= $this->e($this->url('/admin/field/' . $field->id)) ?>"><?= $this->e($field->label) ?></a>
                    on <?= $this->e($field->recordType->label()) ?><?= $field->isActive ? '' : ' (retired field)' ?>
                </li>
            <?php endforeach; ?>
            <?php foreach ($childLists as $childList): ?>
                <li>The list <a href="<?= $this->e($this->url('/admin/lists/' . $childList->id)) ?>"><?= $this->e($childList->name) ?></a> depends on this one</li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>

<section class="card">
    <h2>List details</h2>
    <form method="post" action="<?= $this->e($this->url('/admin/lists/' . $list->id)) ?>" class="form-stack">
        <?= $this->csrfField() ?>
        <?= $this->partial('partials/form-field', [
            'name' => 'name', 'label' => 'Name', 'value' => $old['name'], 'error' => $errors['name'] ?? null,
            'required' => true, 'maxlength' => 60,
        ]) ?>
        <?= $this->partial('partials/form-field', [
            'name' => 'description', 'label' => 'Description (optional)', 'value' => $old['description'],
            'error' => $errors['description'] ?? null, 'maxlength' => 300,
        ]) ?>
        <?= $this->partial('partials/list-parent-select', [
            'lists' => $otherLists, 'selected' => $old['parent_list_id'], 'error' => $errors['parent_list_id'] ?? null,
        ]) ?>
        <button type="submit" class="btn">Save list</button>
    </form>
</section>

<?php if (!$list->isSystem()): ?>
<section class="card">
    <h2>Retire or delete this list</h2>
    <p class="muted small">
        A retired list can no longer be chosen for new fields; fields already using it keep working.
        A list can be deleted only while no field uses it and no other list depends on it.
    </p>
    <div class="button-row">
        <form method="post" action="<?= $this->e($this->url('/admin/lists/' . $list->id . ($list->isActive ? '/retire' : '/restore'))) ?>" class="inline-form">
            <?= $this->csrfField() ?>
            <button type="submit" class="btn btn--outline"><?= $list->isActive ? 'Retire list' : 'Restore list' ?></button>
        </form>
        <details class="block-form">
            <summary>Delete…</summary>
            <form method="post" action="<?= $this->e($this->url('/admin/lists/' . $list->id . '/delete')) ?>">
                <?= $this->csrfField() ?>
                <span class="small">Deletes the list and all its choices.</span>
                <button type="submit" class="btn btn--danger">Yes, delete “<?= $this->e($list->name) ?>”</button>
            </form>
        </details>
    </div>
</section>
<?php endif; ?>
