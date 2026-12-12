<?php
/**
 * The plant record a parent is linked to, shown after the parent's typed
 * name: "(SARR-000004)". Shows nothing when no record is linked. A link to a
 * record that has since been removed is kept and marked (DECISIONS D35).
 *
 * @var \SarrSelectReg\Core\View         $this
 * @var \SarrSelectReg\Plants\Plant|null $linked
 */
if ($linked === null) {
    return;
}
?>
(<a href="<?= $this->e($this->url($linked->path())) ?>"><?= $this->e($linked->code()) ?></a><?= $linked->isRemoved() ? ', <span class="muted">removed</span>' : '' ?>)
