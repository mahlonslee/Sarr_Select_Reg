<?php
/**
 * Edit a grower copy: when, from whom and as what the plant was acquired,
 * whether the holder's name and the source are shown, and the owner's custom
 * fields. Everything is optional.
 *
 * @var \SarrSelectReg\Core\View                             $this
 * @var \SarrSelectReg\Collections\GrowerCopy                $copy
 * @var list<\SarrSelectReg\Users\User>                      $members  members it can have come from
 * @var bool                                                 $isHolder true when the holder is the one editing
 * @var array<string, mixed>                                 $old      built-in values in form shape
 * @var list<\SarrSelectReg\Fields\FieldDefinition>          $fields
 * @var array<int, list<\SarrSelectReg\Fields\OptionItem>>   $options
 * @var array<string, mixed>                                 $custom
 * @var array<string, string>                                $errors
 * @var bool                                                 $needsReason true for a Moderator or Admin on someone else's copy (D61)
 * @var array<string, string>                                $receivedAsChoices the "Received as" choices, key => label
 */

?>
<p class="breadcrumb">
    <a href="<?= $this->e($this->url('/plants')) ?>">Plants</a> ›
    <a href="<?= $this->e($this->url($copy->plantPath())) ?>"><?= $this->e($copy->plantCode()) ?></a> ›
    <a href="<?= $this->e($this->url($copy->path())) ?>">Collection record</a> ›
</p>
<h1>Edit: <?= $this->e($copy->plantCode()) ?><?= $copy->plantName !== null ? ' · ' . $this->e($copy->plantName) : '' ?> in <?= $isHolder ? 'my collection' : $this->e($copy->holderName) . '’s collection' ?></h1>

<section class="card">
    <?= $this->partial('partials/form-message', [
        'message' => $errors === [] ? null : ($errors['form'] ?? 'Please fix the problems marked below.'),
    ]) ?>
    <form method="post" action="<?= $this->e($this->url($copy->path() . '/edit')) ?>" class="form-stack">
        <?= $this->csrfField() ?>

        <fieldset class="form-field form-field__group<?= isset($errors['acquired_date']) ? ' has-error' : '' ?>">
            <legend>Date acquired (optional)</legend>
            <?= $this->partial('partials/partial-date-input', [
                'name' => 'acquired_date', 'id' => 'field-acquired_date', 'value' => (array) ($old['acquired_date'] ?? []),
            ]) ?>
            <?php if (isset($errors['acquired_date'])): ?>
                <div class="form-field__error"><?= $this->e($errors['acquired_date']) ?></div>
            <?php endif; ?>
        </fieldset>

        <?= $this->partial('collections/receipt-fields', [
            'members' => $members, 'isHolder' => $isHolder, 'old' => $old, 'errors' => $errors,
            'receivedAsChoices' => $receivedAsChoices,
        ]) ?>

        <?php if ($isHolder): ?>
            <div class="form-field">
                <label class="form-field__check">
                    <input type="checkbox" name="show_holder" value="1" <?= !empty($old['show_holder']) ? 'checked' : '' ?>>
                    Show my name on this plant's page
                </label>
                <div class="form-field__help">
                    Unticked, the plant is still counted in "Held in N collections", but you are not named.
                </div>
            </div>
        <?php endif; ?>

        <?= $this->partial('partials/custom-fields-form', [
            'fields' => $fields, 'options' => $options, 'input' => $custom, 'errors' => $errors,
        ]) ?>

        <?= $this->partial('partials/moderator-reason', [
            'needed' => $needsReason, 'value' => (string) ($old['reason'] ?? ''), 'error' => $errors['reason'] ?? null,
        ]) ?>

        <div class="button-row">
            <button type="submit" class="btn">Save</button>
            <a class="btn btn--outline" href="<?= $this->e($this->url($copy->path())) ?>">Cancel</a>
        </div>
    </form>
</section>
