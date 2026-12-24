<?php
/**
 * Admin home: one card per admin area.
 *
 * @var \SarrSelectReg\Core\View $this
 * @var int                      $userCount
 * @var int                      $waitingCount new accounts waiting for an Admin's decision
 * @var int                      $fieldCount  active custom fields, all record types
 * @var int                      $listCount
 * @var int                      $logCount    entries in the change log
 * @var int                      $backupCount backups kept
 * @var string|null              $lastBackup  when the newest backup was made (stored UTC time), or null
 * @var bool                     $lastBackupVerified
 * @var int                      $settingsChanged settings an Admin has changed from their default
 * @var bool                     $adminContactUnset "How to reach an Admin" still has its default (R3-6)
 */
use SarrSelectReg\Settings\Setting;

?>
<?= $this->partial('partials/admin-nav') ?>
<h1>Admin</h1>

<?php if ($adminContactUnset): ?>
    <?php // Until an Admin writes it, the Privacy page tells visitors only "Ask any Moderator or Admin". ?>
    <p class="flash flash--warning" role="note">
        The Privacy page does not yet say how to reach an Admin.
        <a href="<?= $this->e($this->url('/admin/settings') . '#setting-' . Setting::AdminContact->number()) ?>">Write it under Settings, "How to reach an Admin"</a>.
    </p>
<?php endif; ?>

<div class="card-grid">
    <section class="card">
        <h2><a href="<?= $this->e($this->url('/admin/users')) ?>">Users</a></h2>
        <p>Accounts, roles (Grower, Moderator, Admin) and blocking.</p>
        <p class="muted small"><?= (int) $userCount ?> account<?= $userCount === 1 ? '' : 's' ?></p>
        <?php if ($waitingCount > 0): ?>
            <p><strong><?= (int) $waitingCount ?> new account<?= $waitingCount === 1 ? ' waits' : 's wait' ?> for your approval</strong></p>
        <?php endif; ?>
    </section>

    <section class="card">
        <h2><a href="<?= $this->e($this->url('/admin/fields')) ?>">Fields</a></h2>
        <p>The text boxes, dropdowns and tick boxes on each kind of record, on top of the built-in ones.</p>
        <p class="muted small"><?= (int) $fieldCount ?> custom field<?= $fieldCount === 1 ? '' : 's' ?> in use</p>
    </section>

    <section class="card">
        <h2><a href="<?= $this->e($this->url('/admin/lists')) ?>">Dropdown lists</a></h2>
        <p>The choices that dropdown and tick-box fields offer, such as Species or Pitcher colour.</p>
        <p class="muted small"><?= (int) $listCount ?> list<?= $listCount === 1 ? '' : 's' ?></p>
    </section>

    <section class="card">
        <h2><a href="<?= $this->e($this->url('/admin/variety-matches')) ?>">Varieties from names</a></h2>
        <p>The variety each plant's name names, for the species shares recorded without one: set or strike each.</p>
    </section>

    <section class="card">
        <h2><a href="<?= $this->e($this->url('/admin/change-log')) ?>">Change log</a></h2>
        <p>Who changed what, and when: every change to an account or a shared record, with filters.</p>
        <p class="muted small"><?= (int) $logCount ?> entr<?= $logCount === 1 ? 'y' : 'ies' ?></p>
    </section>

    <section class="card">
        <h2><a href="<?= $this->e($this->url('/admin/backups')) ?>">Backups</a></h2>
        <p>Copies of the database and the photos: make one now, see the ones kept, and check that one is sound.</p>
        <p class="muted small">
            <?php if ($lastBackup === null): ?>
                No backup yet
            <?php else: ?>
                <?= (int) $backupCount ?> kept, the newest from <?= $this->e($this->localDateTime($lastBackup)) ?><?= $lastBackupVerified ? '' : ' (not verified)' ?>
            <?php endif; ?>
        </p>
    </section>

    <section class="card">
        <h2><a href="<?= $this->e($this->url('/admin/settings')) ?>">Settings</a></h2>
        <p>
            The site name, the guidelines for a Cultivar and a Registered Cultivar, who approves a Registered
            Cultivar, whether new accounts wait for approval, and how to reach an Admin.
        </p>
        <p class="muted small">
            <?= $settingsChanged === 0 ? 'All at their defaults' : (int) $settingsChanged . ' changed from the default' ?>
        </p>
    </section>
</div>
