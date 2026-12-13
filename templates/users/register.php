<?php
/**
 * Registration page: creates a Grower account. A line above the button
 * links to the Privacy page (D198).
 *
 * @var \SarrSelectReg\Core\View $this
 * @var array<string, string>    $errors
 * @var array<string, string>    $old            values typed last time
 * @var string                   $honeypotField  hidden anti-spam field name
 * @var int                      $minPasswordLength
 * @var bool                     $needsApproval  true while new accounts wait for an Admin's approval
 */
?>
<h1>Create an account</h1>

<section class="card card--narrow">
    <?= $this->partial('partials/form-message', ['message' => $errors['form'] ?? null]) ?>

    <?php if ($needsApproval): ?>
        <p class="muted">
            A site Admin looks at each new account before it can be used. After you register you
            will not be signed in straight away.
        </p>
    <?php endif; ?>

    <form method="post" action="<?= $this->e($this->url('/register')) ?>">
        <?= $this->csrfField() ?>

        <?= $this->partial('partials/form-field', [
            'name' => 'display_name', 'label' => 'Your name', 'value' => $old['display_name'],
            'help' => 'Shown on your records and plants, so other growers know who you are.',
            'error' => $errors['display_name'] ?? null, 'autocomplete' => 'name',
            'required' => true, 'maxlength' => 60,
        ]) ?>
        <?= $this->partial('partials/form-field', [
            'name' => 'email', 'label' => 'Email', 'type' => 'email', 'value' => $old['email'],
            'help' => 'Used to sign in. Never shown to other people.',
            'error' => $errors['email'] ?? null, 'autocomplete' => 'email', 'required' => true,
        ]) ?>
        <?= $this->partial('partials/form-field', [
            'name' => 'password', 'label' => 'Password', 'type' => 'password',
            'help' => 'At least ' . $minPasswordLength . ' characters.',
            'error' => $errors['password'] ?? null, 'autocomplete' => 'new-password', 'required' => true,
        ]) ?>
        <?= $this->partial('partials/form-field', [
            'name' => 'password_confirm', 'label' => 'Password again', 'type' => 'password',
            'error' => $errors['password_confirm'] ?? null, 'autocomplete' => 'new-password', 'required' => true,
        ]) ?>

        <!-- Anti-spam: hidden from people (CSS), but robots fill it in. -->
        <div class="visually-hidden" aria-hidden="true">
            <label for="field-<?= $this->e($honeypotField) ?>">Leave this empty</label>
            <input type="text" id="field-<?= $this->e($honeypotField) ?>" name="<?= $this->e($honeypotField) ?>" tabindex="-1" autocomplete="off">
        </div>

        <?php // Linked here as well as in the footer, before anything is sent (D198). ?>
        <p class="muted">
            What the site keeps about you, and who sees it:
            <a href="<?= $this->e($this->url('/privacy')) ?>">Privacy</a>.
        </p>

        <button type="submit" class="btn">Create account</button>
    </form>

    <p class="form-footer">Already have an account? <a href="<?= $this->e($this->url('/sign-in')) ?>">Sign in</a>.</p>
</section>
