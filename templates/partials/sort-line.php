<?php
/**
 * The line above a list that can be sorted by its headings (D178, as the
 * Plants list's, D175): in its own order, how to sort it; sorted another way,
 * that order in words and a link back to the list's own order, which keeps
 * the list's other values (search, filters).
 *
 * On a phone the headings are hidden and partials/sort-select.php sorts the
 * list instead, so the words about clicking a heading are hidden there
 * (.sort-line__hint, site.css).
 *
 * The headings themselves are partials/sort-heading.php.
 *
 * @var \SarrSelectReg\Core\View      $this
 * @var \SarrSelectReg\Core\SortOrder $sort
 * @var string                        $path         the list's address ('/crosses')
 * @var array<string, scalar>         $query        the list's other values in the address, without the sort
 * @var string                        $defaultWords the list's own order in words ('Newest first')
 */
?>
<p class="muted">
    <?php if ($sort->isDefault()): ?>
        <?= $this->e($defaultWords) ?>.
        <span class="sort-line__hint">Click a column heading to sort by it, and again to reverse it.</span>
    <?php else: ?>
        Sorted by <?= $this->e(implode(', then ', $sort->describe())) ?>.
        <a href="<?= $this->e($this->url($path, $query)) ?>"><?= $this->e($defaultWords) ?></a>
    <?php endif; ?>
</p>
