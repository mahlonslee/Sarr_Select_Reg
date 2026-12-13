<?php
/**
 * The "Sort by" dropdown of a list that can be sorted (Core\SortOrder): shown
 * on a phone only, where the list's column headings are hidden (D180, D187).
 * It offers every column the list can be sorted by, each way round, with the
 * main column of the order in use selected. A choice sorts by its column
 * alone; the tie-breakers of the headings are for a wider screen.
 *
 * A GET form, so it works without JavaScript; it keeps the list's other
 * values (search, filters) and goes back to page 1, as a heading's link does
 * (partials/sort-heading.php). The table it sorts takes the class
 * table--sort-select, which hides its headings on a phone (site.css).
 *
 * @var \SarrSelectReg\Core\View      $this
 * @var \SarrSelectReg\Core\SortOrder $sort
 * @var string                        $path  the list's address ('/plants')
 * @var array<string, scalar>         $query the list's other values in the address, without the sort
 * @var string                        $id    the dropdown's id, unique on the page ('plants-sort')
 */
use SarrSelectReg\Core\SortDirection;

$order = $sort->columns();
$main = array_key_first($order);
?>
<form method="get" action="<?= $this->e($this->url($path)) ?>" class="sort-select">
    <?php foreach ($query as $name => $value): ?>
        <input type="hidden" name="<?= $this->e($name) ?>" value="<?= $this->e($value) ?>">
    <?php endforeach; ?>
    <label for="<?= $this->e($id) ?>">Sort by</label>
    <select name="sort" id="<?= $this->e($id) ?>">
        <?php foreach ($sort->offered() as $column): ?>
            <?php // Each column its first way round, then reversed: "Stage (highest first)", "Stage (lowest first)". ?>
            <?php foreach ([$column->firstDirection, $column->firstDirection->flipped()] as $direction): ?>
                <?php
                $value = ($direction === SortDirection::Descending ? '-' : '') . $column->name;
                $isSelected = $column->name === $main && $order[$main] === $direction;
                ?>
                <option value="<?= $this->e($value) ?>"<?= $isSelected ? ' selected' : '' ?>><?= $this->e($column->describe($direction)) ?></option>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </select>
    <button type="submit" class="btn btn--small btn--outline">Sort</button>
</form>
