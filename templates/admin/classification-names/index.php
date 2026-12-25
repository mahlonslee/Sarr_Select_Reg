<?php
/**
 * Admin > Dropdown lists > Other names of species and hybrids (D228): every
 * name, who uses it, and a form to add one.
 *
 * @var \SarrSelectReg\Core\View                         $this
 * @var list<\SarrSelectReg\Plants\ClassificationName>   $names
 * @var list<\SarrSelectReg\Plants\ClassificationItem>   $choices each species followed by its varieties
 * @var array<string, string>                            $old
 * @var array<string, string>                            $errors
 */
?>
<?= $this->partial('partials/admin-nav') ?>
<?= $this->partial('partials/breadcrumb', ['crumbs' => [['label' => 'Dropdown lists', 'path' => '/admin/lists']]]) ?>
<h1>Other names of species and hybrids</h1>

<section class="card">
    <p>
        What others call the species, varieties and hybrids of this site. Sources do not agree, so each name says
        who uses it.
    </p>
    <p class="muted small">
        They are shown on Classification and About, and on a plant whose makeup is a named hybrid. A search on Plants for one
        of them leads to the plants it means. Nothing here changes a plant's name, class or makeup.
    </p>
</section>

<section class="card">
    <h2>Names</h2>
    <?php if ($names === []): ?>
        <p class="muted">No names yet. Add the first one below.</p>
    <?php else: ?>
        <div class="table-scroll">
            <table class="table list-blocks">
                <thead>
                    <tr>
                        <th scope="col">Name</th><th scope="col">On this site</th><th scope="col">Who uses it</th>
                        <th scope="col">What they take it for</th><th scope="col"><span class="visually-hidden">Remove</span></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($names as $name): ?>
                    <tr>
                        <td class="list-blocks__title"><a href="<?= $this->e($this->url('/admin/classification-names/' . $name->id)) ?>"><?= $this->e($name->name) ?></a></td>
                        <td data-label="On this site"><?= $this->e($name->meaning()) ?></td>
                        <td data-label="Who uses it"><?= $this->e($name->source) ?></td>
                        <td<?= $name->note === null ? ' class="list-blocks__empty"' : ' data-label="They take it for"' ?>><?= $this->e($name->note ?? '—') ?></td>
                        <td>
                            <form method="post" action="<?= $this->e($this->url('/admin/classification-names/' . $name->id . '/remove')) ?>">
                                <?= $this->csrfField() ?>
                                <button type="submit" class="btn btn--small btn--outline">Remove<span class="visually-hidden"> <?= $this->e($name->name . ' (' . $name->shortSource() . ')') ?></span></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="card">
    <h2>Add a name</h2>
    <?= $this->partial('partials/form-message', ['message' => $errors === [] ? null : 'Please fix the problems marked below.']) ?>
    <form method="post" action="<?= $this->e($this->url('/admin/classification-names')) ?>" class="form-stack">
        <?= $this->csrfField() ?>
        <?= $this->partial('admin/classification-names/fields', ['choices' => $choices, 'old' => $old, 'errors' => $errors]) ?>
        <button type="submit" class="btn">Add name</button>
    </form>
</section>
