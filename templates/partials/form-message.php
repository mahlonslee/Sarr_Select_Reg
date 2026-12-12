<?php
/**
 * A problem with a whole form (not one field), shown above the form.
 *
 * @var \SarrSelectReg\Core\View $this
 * @var string|null              $message
 */
?>
<?php if (($message ?? null) !== null): ?>
    <div class="flash flash--error" role="alert"><?= $this->e($message) ?></div>
<?php endif; ?>
