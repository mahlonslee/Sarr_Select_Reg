<?php
/**
 * The page at the address of a plant record that was removed (DECISIONS D27).
 * It says what happened; nothing else about the record is shown, except its
 * photos to Moderators and Admins. A record
 * that was merged never gets here: its address forwards to the kept record.
 *
 * @var \SarrSelectReg\Core\View    $this
 * @var \SarrSelectReg\Plants\Plant $plant
 * @var bool                        $canModerate  may restore it (Moderators, Admins)
 * @var bool                        $showDetails  who removed it, when and why: signed-in members only (D161 point 9)
 * @var list<array<string, mixed>>  $photos       its photos, for Moderators and Admins; empty for anyone else (D71)
 */
?>
<?= $this->partial('partials/breadcrumb', ['crumbs' => [
    ['label' => 'Plants', 'path' => '/plants'],
]]) ?>
<h1><?= $this->e($plant->code()) ?></h1>

<section class="card">
    <h2>This plant record was removed</h2>
    <?php if ($showDetails): ?>
        <dl class="facts">
            <dt>Removed by</dt>
            <dd><?= $this->e((string) $plant->removedByName) ?>, <?= $this->e($this->localDate($plant->removedAt)) ?></dd>
            <dt>Reason</dt>
            <dd><?= $this->e((string) $plant->removeReason) ?></dd>
        </dl>
    <?php endif; ?>
    <p class="muted">The record is kept, and its ID will not be used for another plant.</p>

    <?php if ($canModerate): ?>
        <form method="post" action="<?= $this->e($this->url($plant->path() . '/restore')) ?>">
            <?= $this->csrfField() ?>
            <button type="submit" class="btn btn--outline">Restore this record</button>
        </form>
    <?php endif; ?>
</section>

<?php if ($photos !== []): ?>
    <?= $this->partial('partials/photo-strip', [
        'items' => $photos, 'heading' => 'Photos',
        'intro' => 'Seen by Moderators and Admins only while the record is removed. They cannot be changed or taken down until it is restored.',
    ]) ?>
<?php endif; ?>
