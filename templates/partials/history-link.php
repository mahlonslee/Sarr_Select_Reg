<?php
/**
 * The "History" link on a record's page, to the list of every logged change
 * to it. Shown to those who may open it (Moderators and Admins); the history
 * page checks again.
 *
 * @var \SarrSelectReg\Core\View              $this
 * @var \SarrSelectReg\Audit\LoggedKind       $kind
 * @var int                                   $id          the record's row id
 * @var \SarrSelectReg\Users\User|null        $currentUser (shared)
 */
if (!$kind->historyIsOpenTo($currentUser)) {
    return;
}
?>
<p class="history-link muted small">
    <a href="<?= $this->e($this->url($kind->historyPathOf($id))) ?>">History of changes</a>
    (Moderators and Admins)
</p>
