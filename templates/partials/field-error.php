<?php
/**
 * The error message under a form field. Draws nothing when there is none.
 *
 * Its id is the field's id with "-error" after it, which is what
 * View::fieldState() in the field's own tag points at: a screen reader then
 * reads the message with the field. Use the two together, or
 * partials/form-field, which does both.
 *
 * @var \SarrSelectReg\Core\View $this
 * @var string                   $id    the id of the field the message is about
 * @var string|null              $error the message, or null when there is none
 */
?>
<?php if (($error ?? null) !== null): ?>
    <div class="form-field__error" id="<?= $this->e($id) ?>-error"><?= $this->e($error) ?></div>
<?php endif; ?>
