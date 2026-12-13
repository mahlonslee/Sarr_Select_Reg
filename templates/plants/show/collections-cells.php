<?php
/**
 * The cells after "Grower" of one line of a plant's Collections table
 * (plants/show/collections.php): one for each column that is drawn, "Not
 * recorded" where the line has nothing.
 *
 * Each value carries its column's name in data-label. On a phone, where the
 * column headings are hidden and each line is a block, the name is written
 * before the value and a "Not recorded" cell is left out (.holders-table in
 * site.css, D183).
 *
 * @var \SarrSelectReg\Core\View $this
 * @var array<string, string>    $columns the columns drawn, key => heading
 * @var array<string, ?string>   $values  this line's values by column key, null where nothing is recorded
 */
?>
<?php foreach ($columns as $key => $heading): ?>
    <?php if ($values[$key] === null): ?>
        <td><span class="holders-table__value holders-table__value--none muted" data-label="<?= $this->e($heading) ?>">Not recorded</span></td>
    <?php else: ?>
        <td><span class="holders-table__value" data-label="<?= $this->e($heading) ?>"><?= $this->e($values[$key]) ?></span></td>
    <?php endif; ?>
<?php endforeach; ?>
