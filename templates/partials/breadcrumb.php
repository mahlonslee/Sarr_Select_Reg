<?php
/**
 * The breadcrumb line above a page's heading: the pages that lead to this
 * one, separated by "›" (W3-18, DECISIONS D191). A <nav> named "Breadcrumb",
 * so a screen reader can list it and go to it. Nothing follows the last
 * item. An item with no path is the page itself, marked aria-current; most
 * pages leave it out and let the heading below name the page.
 *
 * Labels are plain text: this partial escapes them.
 *
 *     <?= $this->partial('partials/breadcrumb', ['crumbs' => [
 *         ['label' => 'Crosses', 'path' => '/crosses'],
 *         ['label' => $cross->code(), 'path' => $cross->path()],
 *     ]]) ?>
 *
 * @var \SarrSelectReg\Core\View                            $this
 * @var list<array{label: string, path?: string|null}>      $crumbs in order, the first page first
 */
if ($crumbs === []) {
    return;
}
$lastIndex = array_key_last($crumbs);
?>
<nav class="breadcrumb" aria-label="Breadcrumb">
<?php foreach ($crumbs as $index => $crumb): ?>
    <?php if (($crumb['path'] ?? null) === null): ?><span aria-current="page"><?= $this->e($crumb['label']) ?></span><?php else: ?><a href="<?= $this->e($this->url($crumb['path'])) ?>"><?= $this->e($crumb['label']) ?></a><?php endif; ?><?= $index === $lastIndex ? '' : ' ›' ?>

<?php endforeach; ?>
</nav>
