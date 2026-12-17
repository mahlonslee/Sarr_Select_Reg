<?php
/**
 * Sign-in page.
 *
 * @var \SarrSelectReg\Core\View $this
 * @var array<string, string>    $errors
 * @var string                   $email  the email typed last time, if the form failed
 * @var string                   $next   where to go after signing in
 */
?>
<h1>Sign in</h1>

<section class="card card--narrow">
    <?= $this->partial('partials/form-message', ['message' => $errors['form'] ?? null]) ?>

    <form method="post" action="<?= $this->e($this->url('/sign-in')) ?>">
        <?= $this->csrfField() ?>
        <input type="hidden" name="next" value="<?= $this->e($next) ?>">

        <?= $this->partial('partials/form-field', [
            'name' => 'email', 'label' => 'Email', 'type' => 'email', 'value' => $email,
            'autocomplete' => 'email', 'required' => true,
        ]) ?>
        <?= $this->partial('partials/form-field', [
            'name' => 'password', 'label' => 'Password', 'type' => 'password',
            'autocomplete' => 'current-password', 'required' => true,
        ]) ?>

        <button type="submit" class="btn">Sign in</button>
    </form>

    <p class="form-footer">
        New here? <a href="<?= $this->e($this->url('/register')) ?>">Create an account</a>.
    </p>
    <p class="form-footer">
        Forgotten your password?
        <a href="<?= $this->e($this->url('/privacy')) ?>#admin-contact">Ask a site Admin for a temporary one</a>.
        You choose a new password when you sign in with it.
    </p>
</section>
