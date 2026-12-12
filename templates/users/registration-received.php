<?php
/**
 * Shown after registering while new accounts wait for an Admin's approval
 * (the setting "New accounts wait for an Admin's approval", D148). It names
 * nobody and is the same for everyone.
 *
 * @var \SarrSelectReg\Core\View $this
 */
?>
<h1>Your account is waiting for approval</h1>

<section class="card card--narrow">
    <p>
        Thank you for registering. A site Admin looks at each new account before it can be used,
        so you are not signed in yet.
    </p>
    <p>
        <strong>No email is sent.</strong> Please come back later and try to
        <a href="<?= $this->e($this->url('/sign-in')) ?>">sign in</a> with the email address and
        password you just chose. Until the account is approved, the sign-in page will tell you it
        is still waiting.
    </p>
    <p class="form-footer"><a href="<?= $this->e($this->url('/')) ?>">Back to the Home page</a></p>
</section>
