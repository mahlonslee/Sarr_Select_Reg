<?php
/**
 * Admin > Fields > one kind of record: its built-in fields, then its custom
 * fields grouped by section, with buttons to reorder, edit and retire them.
 *
 * @var \SarrSelectReg\Core\View                       $this
 * @var \SarrSelectReg\Fields\RecordType               $type
 * @var list<\SarrSelectReg\Fields\FieldDefinition>    $fields  all, retired included, in form order
 * @var array<int, \SarrSelectReg\Fields\OptionList>   $lists   id => list
 */
$fieldUrl = fn (int $id, string $action = ''): string => $this->url('/admin/field/' . $id . ($action === '' ? '' : '/' . $action));
$lastIndex = count($fields) - 1;
?>
<?= $this->partial('partials/admin-nav') ?>
<?= $this->partial('partials/breadcrumb', ['crumbs' => [
    ['label' => 'Fields', 'path' => '/admin/fields'],
]]) ?>
<h1><?= $this->e($type->label()) ?> fields</h1>
<p class="muted"><?= $this->e($type->description()) ?></p>

<section class="card">
    <h2>Built-in fields</h2>
    <p class="muted small">Provided by the site and always on the form. They cannot be changed here.</p>
    <ul>
        <?php foreach ($type->builtInFields() as $builtIn): ?>
            <li><?= $this->e($builtIn) ?></li>
        <?php endforeach; ?>
    </ul>
</section>

<section class="card">
    <div class="card__header">
        <h2>Custom fields</h2>
        <div class="button-row">
            <a class="btn" href="<?= $this->e($this->url('/admin/fields/' . $type->slug() . '/new')) ?>">Add a field</a>
            <?php if ($fields !== []): ?>
                <a class="btn btn--outline" href="<?= $this->e($this->url('/admin/fields/' . $type->slug() . '/preview')) ?>">Preview the form</a>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($fields === []): ?>
        <p class="muted">No custom fields yet. Use <strong>Add a field</strong> to make the first one.</p>
    <?php else: ?>
        <p class="muted small">
            Fields show on the form in this order, under their section heading. A retired field is
            hidden from forms but its values are kept and still shown on records.
        </p>
        <div class="table-scroll">
            <table class="table">
                <thead>
                    <tr>
                        <th scope="col">Order</th>
                        <th scope="col">Label</th>
                        <th scope="col">Section</th>
                        <th scope="col">Input</th>
                        <th scope="col">Required</th>
                        <th scope="col">Shown to</th>
                        <th scope="col">Status</th>
                        <th scope="col"><span class="visually-hidden">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($fields as $index => $field): ?>
                    <tr class="<?= $field->isActive ? '' : 'is-retired' ?>">
                        <td class="nowrap">
                            <?php foreach ([['up', '↑', $index > 0], ['down', '↓', $index < $lastIndex]] as [$direction, $arrow, $possible]): ?>
                                <?php if ($possible): ?>
                                    <form method="post" action="<?= $this->e($fieldUrl($field->id, 'move')) ?>" class="inline-form">
                                        <?= $this->csrfField() ?>
                                        <input type="hidden" name="direction" value="<?= $direction ?>">
                                        <button type="submit" class="btn btn--small btn--outline"
                                                aria-label="Move <?= $this->e($field->label) ?> <?= $direction ?>"><?= $arrow ?></button>
                                    </form>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </td>
                        <td>
                            <strong><?= $this->e($field->label) ?></strong>
                            <?php if ($field->helpText !== null): ?>
                                <div class="muted small"><?= $this->e($field->helpText) ?></div>
                            <?php endif; ?>
                        </td>
                        <td><?= $this->e($field->section ?? '—') ?></td>
                        <td>
                            <?= $this->e($field->inputType->label()) ?>
                            <?php if ($field->optionListId !== null && isset($lists[$field->optionListId])): ?>
                                <div class="small">list:
                                    <a href="<?= $this->e($this->url('/admin/lists/' . $field->optionListId)) ?>"><?= $this->e($lists[$field->optionListId]->name) ?></a>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td><?= $field->isRequired ? 'Yes' : 'No' ?></td>
                        <td><?= $field->isPublic ? 'Everyone' : 'Owner &amp; staff' ?></td>
                        <td><?= $field->isActive ? 'In use' : 'Retired' ?></td>
                        <td class="nowrap">
                            <a class="btn btn--small btn--outline" href="<?= $this->e($fieldUrl($field->id)) ?>">Edit</a>
                            <form method="post" action="<?= $this->e($fieldUrl($field->id, $field->isActive ? 'retire' : 'restore')) ?>" class="inline-form">
                                <?= $this->csrfField() ?>
                                <button type="submit" class="btn btn--small btn--outline"><?= $field->isActive ? 'Retire' : 'Restore' ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
