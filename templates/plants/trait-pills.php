<?php
/**
 * A plant's trait pills (PlantTraits::pills()), in the header of its page and
 * under its name in the Plants list. A pill shows the trait's short name
 * ("AF Het."); where that differs from the full name, the full name is the
 * pill's title and what a screen reader says (D193).
 *
 * @var \SarrSelectReg\Core\View                         $this
 * @var list<array{short: string, full: string}>        $pills
 */
?>
<?php foreach ($pills as $pill): ?>
    <?php if ($pill['short'] === $pill['full']): ?>
        <span class="trait-pill"><?= $this->e($pill['short']) ?></span>
    <?php else: ?>
        <span class="trait-pill" title="<?= $this->e($pill['full']) ?>"><span aria-hidden="true"><?= $this->e($pill['short']) ?></span><span class="visually-hidden"><?= $this->e($pill['full']) ?></span></span>
    <?php endif; ?>
<?php endforeach; ?>
