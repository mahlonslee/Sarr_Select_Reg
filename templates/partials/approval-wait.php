<?php
/**
 * Shared by the registration form and the receipt while approval is required.
 *
 * @var \SarrSelectReg\Core\View $this
 */
?>
<p>
    <strong>No email is sent.</strong> Please try to
    <a href="<?= $this->e($this->url('/sign-in')) ?>">sign in</a> after [TBD].
    If you are still waiting, <a href="<?= $this->e($this->url('/privacy')) ?>#admin-contact">contact a site Admin</a>.
</p>
