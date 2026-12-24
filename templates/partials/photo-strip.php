<?php
/**
 * Photos as a card section, in the order PhotoReader::visibleTo() gives
 * them. Used on the grower copy, Growout, plant and cross pages.
 *
 * @var \SarrSelectReg\Core\View $this
 * @var list<array<string, mixed>> $items from PhotoReader::visibleTo()
 * @var string      $heading   the section's heading
 * @var string|null $intro     optional line under the heading
 * @var string|null $addPath   where the viewer adds photos (".../photos/new"), or null when they may not
 * @var bool        $linkCopy    optional: see partials/photo-thumbs.php
 * @var bool        $linkSubject optional: see partials/photo-thumbs.php
 * @var \SarrSelectReg\Core\ShowMore|null $more optional: for a section that shows its first photos only;
 *      $items then holds those, and $moreLink is needed too
 * @var array{path: string, query: array<string, scalar>} $moreLink with $more only: see partials/show-more.php
 */
$more ??= null;
$linkSubject ??= false;
$intro ??= null;
$addPath ??= null;
$linkCopy ??= false;
?>
<section class="card"<?= $more !== null ? ' id="' . $this->e($more->name) . '"' : '' ?>>
    <div class="card__header">
        <h2><?= $this->e($heading) ?></h2>
        <?php if ($addPath !== null): ?>
            <a class="btn btn--small" href="<?= $this->e($this->url($addPath)) ?>">Add photos</a>
        <?php endif; ?>
    </div>
    <?php if ($intro !== null): ?>
        <p class="muted"><?= $this->e($intro) ?></p>
    <?php endif; ?>
    <?php if ($items === []): ?>
        <p class="muted">No photos yet.</p>
    <?php endif; ?>
    <?= $this->partial('partials/photo-thumbs', ['items' => $items, 'linkCopy' => $linkCopy, 'linkSubject' => $linkSubject]) ?>
    <?php if ($more !== null): ?>
        <?= $this->partial('partials/show-more', ['more' => $more, 'moreLink' => $moreLink]) ?>
    <?php endif; ?>
</section>
