<?php
/**
 * Previous / Next links under a list that is shown a page at a time.
 * Shows nothing when the whole list fits on one page.
 *
 * @var \SarrSelectReg\Core\View       $this
 * @var \SarrSelectReg\Core\Pagination $pagination
 * @var string                         $path   the list's address, e.g. '/crosses'
 * @var array<string, scalar>          $query  other values to keep in the address, e.g. ['q' => 'flava']
 * @var string                         $label  optional: the name a screen reader gives the links ('Pages')
 * @var string                         $param  optional: the name of the page number in the address ('page');
 *                                             another name when one page has two lists, as /reviews has
 */

use SarrSelectReg\Core\Text;

$param ??= 'page';
$label ??= 'Pages';
if ($pagination->pageCount < 2) {
    return;
}
// Page 1 has no ?page=, so each list has one address for its first page.
// "51–100", or just "201" when the page holds a single row.
$range = $pagination->firstItem() === $pagination->lastItem()
    ? Text::number($pagination->firstItem())
    : Text::number($pagination->firstItem()) . '–' . Text::number($pagination->lastItem());
$pageUrl = fn (int $page): string => $this->url($path, $query + ($page > 1 ? [$param => $page] : []));
?>
<nav class="pagination" aria-label="<?= $this->e($label) ?>">
    <?php if ($pagination->hasPrevious()): ?>
        <a class="pagination__link" rel="prev" href="<?= $this->e($pageUrl($pagination->page - 1)) ?>">← Previous</a>
    <?php else: ?>
        <span class="pagination__link is-disabled" aria-hidden="true">← Previous</span>
    <?php endif; ?>
    <span class="pagination__status">
        Page <?= $this->e(Text::number($pagination->page)) ?> of <?= $this->e(Text::number($pagination->pageCount)) ?>
        <span class="muted">(<?= $this->e($range) ?> of <?= $this->e(Text::number($pagination->total)) ?>)</span>
    </span>
    <?php if ($pagination->hasNext()): ?>
        <a class="pagination__link" rel="next" href="<?= $this->e($pageUrl($pagination->page + 1)) ?>">Next →</a>
    <?php else: ?>
        <span class="pagination__link is-disabled" aria-hidden="true">Next →</span>
    <?php endif; ?>
</nav>
