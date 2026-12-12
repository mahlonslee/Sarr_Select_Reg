<?php
/**
 * Admin > Users: the temporary password just issued for a member, shown once
 * (D146). This page is the answer to the form itself; the password is kept
 * nowhere, so it cannot be shown again.
 *
 * @var \SarrSelectReg\Core\View   $this
 * @var \SarrSelectReg\Users\User  $member    whose password it is
 * @var string                     $password  the temporary password
 */
?>
<h1>Temporary password</h1>

<section class="card card--narrow">
    <p>
        Temporary password for <strong><?= $this->e($member->displayName) ?></strong>
        (<?= $this->e($member->email) ?>):
    </p>
    <p><code class="temporary-password"><?= $this->e($password) ?></code></p>
    <p>
        <strong>This is the only time it is shown.</strong> Write it down or copy it now and pass
        it to the member yourself; the site sends no email. If it is lost, issue another.
    </p>
    <ul>
        <li>Their old password no longer works, and they are signed out everywhere.</li>
        <li>When they sign in with this one, they must choose a new password before doing anything else.</li>
        <li>It has no time limit. Issuing another one replaces it.</li>
    </ul>
    <p><a class="btn" href="<?= $this->e($this->url('/admin/users')) ?>">Back to Users</a></p>
</section>
