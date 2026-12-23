<?php
/**
 * One column heading of a list that can be sorted (Core\SortOrder, D175): a
 * link that makes the column the main sort, or reverses it when it already
 * is. The columns sorted by show an arrow; the main one is marked with
 * aria-sort, which a screen reader announces with the heading. A tie-breaker's
 * arrow is fainter.
 *
 * The link goes back to page 1, since the rows move, and keeps the list's
 * other values (search, filters).
 *
 * @var \SarrSelectReg\Core\View      $this
 * @var \SarrSelectReg\Core\SortOrder $sort
 * @var string                        $column the column's name in the sort order ('name')
 * @var string                        $path   the list's address ('/plants')
 * @var array<string, scalar>         $query  the list's other values in the address, without the sort
 * @var string                        $label  optional: the heading, when it says more than the column's label
 * @var string                        $class  optional: more classes for the <th> ('table__lesser')
 */
use SarrSelectReg\Core\SortDirection;

$label ??= $sort->column($column)->label;
// .table__sortable marks a heading that is a link, for layouts that show only those (the Plants list on a
// phone, while a heading link has the keyboard focus: D180).
$class = trim('table__sortable ' . ($class ?? ''));
$direction = $sort->directionOf($column);
$isMain = $sort->isMain($column);
$clickedText = $sort->clicked($column)->toText();
$href = $this->url($path, $query + ($clickedText === '' ? [] : ['sort' => $clickedText]));
$arrowClass = 'sort-link__arrow' . ($isMain ? '' : ' sort-link__arrow--tie');
?>
<th scope="col" class="<?= $this->e($class) ?>"<?= $isMain ? ' aria-sort="' . $this->e($direction->value) . '"' : '' ?>>
    <a class="sort-link" href="<?= $this->e($href) ?>"><?= $this->e($label) ?><?php if ($direction !== null): ?><span class="<?= $arrowClass ?>" aria-hidden="true"><?= $direction === SortDirection::Ascending ? '▲' : '▼' ?></span><?php endif; ?></a>
</th>
