<?php
/**
 * Add or change a later receipt of a plant already in a collection (D159,
 * question f): more of the same plant arriving after the first. Every box is
 * optional, but at least one must be filled.
 *
 * @var \SarrSelectReg\Core\View                       $this
 * @var \SarrSelectReg\Collections\GrowerCopy          $copy
 * @var \SarrSelectReg\Collections\LaterReceipt|null   $receipt  the receipt being changed, or null for a new one
 * @var list<\SarrSelectReg\Users\User>                $members  members it can have come from
 * @var bool                                           $isHolder true when the holder is the one editing
 * @var bool                                           $needsReason true for a Moderator or Admin on someone else's copy (D61)
 * @var array<string, mixed>                           $old      the values in form shape
 * @var array<string, string>                          $errors
 * @var array<string, string>                          $receivedAsChoices the "Received as" choices, key => label
 */

$action = $receipt === null ? $copy->path() . '/receipts/new' : $receipt->path() . '/edit';
?>
<p class="breadcrumb">
    <a href="<?= $this->e($this->url('/plants')) ?>">Plants</a> ›
    <a href="<?= $this->e($this->url($copy->plantPath())) ?>"><?= $this->e($copy->plantCode()) ?></a> ›
    <a href="<?= $this->e($this->url($copy->path())) ?>">Collection record</a> ›
</p>
<h1>
    <?= $receipt === null ? 'Add a later receipt' : 'Change a later receipt' ?>:
    <?= $this->e($copy->plantCode()) ?><?= $copy->plantName !== null ? ' · ' . $this->e($copy->plantName) : '' ?>
    in <?= $isHolder ? 'my collection' : $this->e($copy->holderName) . '’s collection' ?>
</h1>

<section class="card">
    <p class="muted">
        For more of the same plant arriving later, such as a second division from another grower. The date and
        source on the collection record itself stay the first receipt. Fill in what you know.
    </p>
    <?= $this->partial('partials/form-message', [
        'message' => $errors === [] ? null : ($errors['form'] ?? 'Please fix the problems marked below.'),
    ]) ?>
    <form method="post" action="<?= $this->e($this->url($action)) ?>" class="form-stack">
        <?= $this->csrfField() ?>

        <fieldset class="form-field form-field__group<?= isset($errors['received_date']) ? ' has-error' : '' ?>">
            <legend>Date received (optional)</legend>
            <?= $this->partial('partials/partial-date-input', [
                'name' => 'received_date', 'id' => 'field-received_date', 'value' => (array) ($old['received_date'] ?? []),
            ]) ?>
            <?php if (isset($errors['received_date'])): ?>
                <div class="form-field__error"><?= $this->e($errors['received_date']) ?></div>
            <?php endif; ?>
        </fieldset>

        <?= $this->partial('collections/receipt-fields', [
            'members' => $members, 'isHolder' => $isHolder, 'old' => $old, 'errors' => $errors,
            'receivedAsChoices' => $receivedAsChoices,
        ]) ?>

        <?= $this->partial('partials/moderator-reason', [
            'needed' => $needsReason, 'value' => (string) ($old['reason'] ?? ''), 'error' => $errors['reason'] ?? null,
        ]) ?>

        <div class="button-row">
            <button type="submit" class="btn"><?= $receipt === null ? 'Add receipt' : 'Save' ?></button>
            <a class="btn btn--outline" href="<?= $this->e($this->url($copy->path() . '#receipts')) ?>">Cancel</a>
        </div>
    </form>
</section>
