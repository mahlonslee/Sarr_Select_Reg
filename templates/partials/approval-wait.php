<?php
/**
 * Shared by the registration form and the receipt while approval is required.
 * How long to wait ("a few days") is written only here, and may be changed freely (D250).
 *
 * @var \SarrSelectReg\Core\View $this
 */
?>
<p>
    <strong>No email is sent.</strong> Please try to
    <a href="<?= $this->e($this->url('/sign-in')) ?>">sign in</a> after a few days.
    If you are still waiting, <a href="<?= $this->e($this->url('/privacy')) ?>#admin-contact">contact a site Admin</a>.
</p>
