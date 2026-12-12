<?php
/**
 * Try out a record type's custom fields. "Check" runs the same checks as a
 * real form and shows how the values would be displayed. Nothing is saved.
 *
 * @var \SarrSelectReg\Core\View                             $this
 * @var \SarrSelectReg\Fields\RecordType                     $type
 * @var list<\SarrSelectReg\Fields\FieldDefinition>          $fields
 * @var array<int, list<\SarrSelectReg\Fields\OptionItem>>   $options
 * @var array<string, mixed>                                 $input
 * @var array<string, string>                                $errors
 * @var list<array{section: ?string, label: string, value: string, is_public: bool}>|null $result
 */
?>
<?= $this->partial('partials/admin-nav') ?>
<p class="breadcrumb">
    <a href="<?= $this->e($this->url('/admin/fields')) ?>">Fields</a> ›
    <a href="<?= $this->e($this->url('/admin/fields/' . $type->slug())) ?>"><?= $this->e($type->label()) ?></a> ›
</p>
<h1><?= $this->e($type->label()) ?> form preview</h1>
<p class="muted">
    The custom fields as growers will see them (the built-in fields will sit above them on the real form).
    Fill them in and press <strong>Check</strong> to test the rules. Nothing is saved.
</p>

<?php if ($result !== null): ?>
    <section class="card">
        <h2>All good. This is how the record would show it</h2>
        <?php if ($result === []): ?>
            <p class="muted">Nothing was filled in.</p>
        <?php else: ?>
            <?= $this->partial('partials/custom-fields-display', ['rows' => $result]) ?>
        <?php endif; ?>
    </section>
<?php endif; ?>

<section class="card">
    <?php if ($fields === []): ?>
        <p class="muted">This kind of record has no custom fields in use.</p>
    <?php else: ?>
        <?= $this->partial('partials/form-message', [
            'message' => $errors === [] ? null : 'Please fix the problems marked below.',
        ]) ?>
        <form method="post" action="<?= $this->e($this->url('/admin/fields/' . $type->slug() . '/preview')) ?>" class="form-stack" novalidate>
            <?= $this->csrfField() ?>
            <?= $this->partial('partials/custom-fields-form', [
                'fields' => $fields, 'options' => $options, 'input' => $input, 'errors' => $errors,
            ]) ?>
            <div class="button-row">
                <button type="submit" class="btn">Check</button>
                <a class="btn btn--outline" href="<?= $this->e($this->url('/admin/fields/' . $type->slug() . '/preview')) ?>">Clear</a>
            </div>
        </form>
        <p class="muted small">The preview form skips the browser's own checks (so you can see the site's messages).</p>
    <?php endif; ?>
</section>
