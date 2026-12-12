<?php
/**
 * Link one parent (of a cross, or of a plant entered directly) to the plant
 * record of that parent, or remove the link by saving the box empty.
 *
 * @var \SarrSelectReg\Core\View $this
 * @var string      $action  where the form posts, e.g. '/crosses/DC-000004/parents'
 * @var string      $side    'pod' or 'pollen'
 * @var string      $name    the parent's typed name
 * @var string|null $code    the plant ID linked now, or null
 * @var bool        $needsReason optional: true for a Moderator or Admin on someone else's record (D61)
 */
$needsReason ??= false;
$inputId = 'parent-link-' . $side;
?>
<form method="post" action="<?= $this->e($this->url($action)) ?>" class="<?= $needsReason ? 'form-stack' : 'inline-form' ?>">
    <?= $this->csrfField() ?>
    <input type="hidden" name="side" value="<?= $this->e($side) ?>">
    <label for="<?= $this->e($inputId) ?>"><?= $side === 'pod' ? 'Pod parent' : 'Pollen parent' ?> (<?= $this->e($name) ?>) is plant</label>
    <input type="text" name="plant_code" id="<?= $this->e($inputId) ?>" class="input--short" maxlength="20"
           value="<?= $this->e((string) $code) ?>" placeholder="SARR-000012">
    <?= $this->partial('partials/moderator-reason', ['needed' => $needsReason, 'id' => 'parent-link-reason-' . $side]) ?>
    <button type="submit" class="btn btn--small btn--outline">Save link</button>
</form>
