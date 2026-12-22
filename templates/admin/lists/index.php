<?php
/**
 * Admin > Dropdown lists: every list, and a form to add one.
 *
 * @var \SarrSelectReg\Core\View                       $this
 * @var list<\SarrSelectReg\Fields\OptionList>         $lists
 * @var array<int, \SarrSelectReg\Fields\OptionList>   $listsById
 * @var array<int, int>                                $itemCounts  list id => active choices
 * @var array<int, int>                                $usedBy      list id => number of fields using it
 * @var array<string, string>                          $old
 * @var array<string, string>                          $errors
 */
?>
<?= $this->partial('partials/admin-nav') ?>
<h1>Dropdown lists</h1>

<section class="card">
    <p>
        A dropdown list holds the choices for <em>Dropdown</em> and <em>Tick boxes</em> fields.
        One list can be used by fields on several kinds of record (for example a Species list
        used on both Plants and Directional Crosses).
    </p>
    <p class="muted small">
        A list can <strong>depend on</strong> another: each choice in a Variety list belongs to one
        choice in the Species list, and the form only offers the varieties of the chosen species.
    </p>
    <p>
        What others call the species, varieties and hybrids, such as Sarracenia × moorei, is kept under
        <a href="<?= $this->e($this->url('/admin/classification-names')) ?>">Other names of species and hybrids</a>.
    </p>
</section>

<section class="card">
    <h2>Lists</h2>
    <?php if ($lists === []): ?>
        <p class="muted">No lists yet. Add the first one below.</p>
    <?php else: ?>
        <div class="table-scroll">
            <table class="table">
                <thead>
                    <tr><th scope="col">Name</th><th scope="col">Depends on</th><th scope="col">Choices</th><th scope="col">Used by</th><th scope="col">Status</th></tr>
                </thead>
                <tbody>
                <?php foreach ($lists as $list): ?>
                    <tr class="<?= $list->isActive ? '' : 'is-retired' ?>">
                        <td>
                            <a href="<?= $this->e($this->url('/admin/lists/' . $list->id)) ?>"><?= $this->e($list->name) ?></a>
                            <?php if ($list->description !== null): ?>
                                <div class="muted small"><?= $this->e($list->description) ?></div>
                            <?php endif; ?>
                        </td>
                        <td><?= $this->e($list->parentListId !== null ? ($listsById[$list->parentListId]->name ?? '?') : '—') ?></td>
                        <td><?= (int) ($itemCounts[$list->id] ?? 0) ?></td>
                        <td>
                            <?= $list->isSystem() ? 'The site itself' . ($usedBy[$list->id] > 0 ? ', ' : '') : '' ?>
                            <?php if (!$list->isSystem() || $usedBy[$list->id] > 0): ?>
                                <?= $usedBy[$list->id] === 1 ? '1 field' : (int) $usedBy[$list->id] . ' fields' ?>
                            <?php endif; ?>
                        </td>
                        <td><?= $list->isActive ? 'In use' : 'Retired' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="card">
    <h2>Add a list</h2>
    <?= $this->partial('partials/form-message', ['message' => $errors['form'] ?? null]) ?>
    <form method="post" action="<?= $this->e($this->url('/admin/lists')) ?>" class="form-stack">
        <?= $this->csrfField() ?>
        <?= $this->partial('partials/form-field', [
            'name' => 'name', 'label' => 'Name', 'value' => $old['name'], 'error' => $errors['name'] ?? null,
            'required' => true, 'maxlength' => 60, 'help' => 'For example "Species" or "Pitcher colour".',
        ]) ?>
        <?= $this->partial('partials/form-field', [
            'name' => 'description', 'label' => 'Description (optional)', 'value' => $old['description'],
            'error' => $errors['description'] ?? null, 'maxlength' => 300,
            'help' => 'A note for Admins about what the list is for.',
        ]) ?>
        <?= $this->partial('partials/list-parent-select', [
            'lists' => $lists, 'selected' => $old['parent_list_id'], 'error' => $errors['parent_list_id'] ?? null,
        ]) ?>
        <button type="submit" class="btn">Add list</button>
    </form>
</section>
