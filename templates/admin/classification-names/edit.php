<?php
/**
 * Admin > Dropdown lists > Other names > one name (D228).
 *
 * @var \SarrSelectReg\Core\View                         $this
 * @var \SarrSelectReg\Plants\ClassificationName         $name    as it is on record
 * @var list<\SarrSelectReg\Plants\ClassificationItem>   $choices each species followed by its varieties
 * @var array<string, string>                            $old
 * @var array<string, string>                            $errors
 */
?>
<?= $this->partial('partials/admin-nav') ?>
<?= $this->partial('partials/breadcrumb', ['crumbs' => [
    ['label' => 'Dropdown lists', 'path' => '/admin/lists'],
    ['label' => 'Other names of species and hybrids', 'path' => '/admin/classification-names'],
]]) ?>
<h1>Change <?= $this->e($name->name) ?></h1>

<section class="card">
    <?= $this->partial('partials/form-message', ['message' => $errors === [] ? null : 'Please fix the problems marked below.']) ?>
    <form method="post" action="<?= $this->e($this->url('/admin/classification-names/' . $name->id)) ?>" class="form-stack">
        <?= $this->csrfField() ?>
        <?= $this->partial('admin/classification-names/fields', ['choices' => $choices, 'old' => $old, 'errors' => $errors]) ?>
        <div class="button-row">
            <button type="submit" class="btn">Save</button>
            <a class="btn btn--outline" href="<?= $this->e($this->url('/admin/classification-names')) ?>">Cancel</a>
        </div>
    </form>
</section>
