<?php
/**
 * The history of one record: every change-log entry about it, newest first.
 * For Moderators and Admins (some kinds of record: Admins only).
 *
 * @var \SarrSelectReg\Core\View                       $this
 * @var list<\SarrSelectReg\Audit\ChangeLogEntry>      $entries     this page's entries
 * @var \SarrSelectReg\Core\Pagination                 $pagination
 * @var string                                         $kindLabel   'Plant', 'Member account', ...
 * @var string                                         $recordName  'SARR-000017', a member's name, 'Photo 12', ...
 * @var string|null                                    $recordPath  the record's own page, when it has one
 * @var string                                         $historyPath this page's address
 * @var bool                                           $canBrowse   may open the whole change log (Admins)
 */
?>
<p class="breadcrumb">
    <?php if ($canBrowse): ?>
        <a href="<?= $this->e($this->url('/admin/change-log')) ?>">Change log</a> ›
    <?php endif; ?>
    <?php if ($recordPath !== null): ?>
        <a href="<?= $this->e($this->url($recordPath)) ?>"><?= $this->e($recordName) ?></a> ›
    <?php endif; ?>
</p>
<h1>History of <?= $this->e($recordName) ?></h1>
<p class="muted">
    <?= $this->e($kindLabel) ?>. Every recorded change to this record, newest first. Times are in your time zone.
</p>

<section class="card">
    <?php if ($entries === []): ?>
        <p class="muted">No change to this record has been logged.</p>
    <?php else: ?>
        <?= $this->partial('partials/change-log-table', ['entries' => $entries, 'showRecord' => false]) ?>
        <?= $this->partial('partials/pagination', ['pagination' => $pagination, 'path' => $historyPath, 'query' => []]) ?>
    <?php endif; ?>
</section>
