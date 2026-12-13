<?php
/**
 * The key to the trait pills (D197): each trait's pill, then what its short
 * name stands for ("AF Anthocyanin-free · VL Veinless · Lidless · WDwarf
 * Waccamaw Dwarf"). A pill whose short name is its full name stands alone.
 *
 * Read from the traits list, never typed in, so an Admin's change under
 * Admin > Lists shows here at once. Used on About ("How plants are
 * classified") and on Browse by classification, whose counts use the short
 * names. Draws nothing when there are no traits.
 *
 * The pills here are plain: the words after each one already say its full
 * name, so a screen reader would otherwise hear it twice. The dots between
 * the entries are drawn only.
 *
 * @var \SarrSelectReg\Core\View                $this
 * @var string                                  $lead   the words before the key: "The trait pills stand for:"
 * @var list<\SarrSelectReg\Plants\PlantTrait>  $traits the traits to explain, in the list's order
 */
?>
<?php if ($traits !== []): ?>
    <p class="trait-key">
        <span class="trait-key__lead"><?= $this->e($lead) ?></span>
        <?php foreach ($traits as $index => $trait): ?>
            <?= $index === 0 ? '' : '<span class="trait-key__sep" aria-hidden="true">·</span>' ?>
            <span class="trait-key__entry"><span class="trait-pill"><?= $this->e($trait->shortName()) ?></span><?php if ($trait->spelledOut() !== null): ?> <?= $this->e($trait->spelledOut()) ?><?php endif; ?></span>
        <?php endforeach; ?>
    </p>
<?php endif; ?>
