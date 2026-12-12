<?php
/**
 * Choose a new password: where a member is sent after signing in with a
 * temporary password an Admin issued (D146). Nothing else on the site opens
 * until this form is saved.
 *
 * @var \SarrSelectReg\Core\View $this
 * @var array<string, string>    $errors
 * @var int                      $minPasswordLength
 */
?>
<h1>Choose a new password</h1>

<section class="card card--narrow">
    <p>
        You signed in with a temporary password. Choose a password of your own to carry on;
        the temporary one stops working when you save.
    </p>

    <?= $this->partial('partials/form-message', ['message' => $errors['form'] ?? null]) ?>

    <form method="post" action="<?= $this->e($this->url('/account/new-password')) ?>" class="form-stack">
        <?= $this->csrfField() ?>

        <?= $this->partial('partials/form-field', [
            'name' => 'new_password', 'label' => 'New password', 'type' => 'password',
            'help' => 'At least ' . $minPasswordLength . ' characters.',
            'error' => $errors['new_password'] ?? null,
            'autocomplete' => 'new-password', 'required' => true,
        ]) ?>
        <?= $this->partial('partials/form-field', [
            'name' => 'new_password_confirm', 'label' => 'New password again', 'type' => 'password',
            'error' => $errors['new_password_confirm'] ?? null,
            'autocomplete' => 'new-password', 'required' => true,
        ]) ?>

        <button type="submit" class="btn">Save new password</button>
    </form>
</section>
