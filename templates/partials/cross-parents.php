<?php
/**
 * The two parent rows of a cross's facts list (inside a <dl class="facts">),
 * the same on the Directional Cross, Seed Cross and Growout pages (D173):
 * each parent's name, the plant record it is linked to with that plant's
 * thumbnail, and for a signed-in member a link to create the record of a
 * parent that has none. After them, the cross's generation when it is
 * recorded (D230): it is that of every plant from the cross.
 *
 * @var \SarrSelectReg\Core\View                       $this
 * @var \SarrSelectReg\Crosses\DirectionalCross        $cross
 * @var array{0: \SarrSelectReg\Crosses\CrossParent, 1: \SarrSelectReg\Crosses\CrossParent} $parents CrossParentReader::of()
 */
?>
<?php foreach ($parents as $parent): ?>
    <dt><?= $this->e($parent->label()) ?></dt>
    <dd class="cross-parent">
        <?= $this->partial('partials/list-thumb', ['photo' => $parent->photo]) ?>
        <span class="cross-parent__text">
            <?php if ($parent->isSelf): ?>
                <?php // A self: no pollen parent of its own and no reciprocal (D98). ?>
                <?= $this->e($parent->name) ?> <span class="muted">(self-pollinated)</span>
            <?php else: ?>
                <?= $this->e($parent->name) ?>
                <?= $this->partial('partials/parent-plant-link', ['linked' => $parent->plant]) ?>
            <?php endif; ?>
            <?php if ($parent->mayCreate): ?>
                <a class="cross-parent__create" href="<?= $this->e($this->url('/plants/new', ['parent_of' => $cross->code(), 'side' => $parent->side])) ?>">Create this parent’s record</a>
            <?php endif; ?>
        </span>
    </dd>
<?php endforeach; ?>
<?php if ($cross->generation !== null): ?>
    <dt>Generation</dt>
    <dd><?= $this->e($cross->generationLine()) ?></dd>
<?php endif; ?>
