<?php
/**
 * The Traits card of a plant's page: a row for each trait in words
 * ("Lidless (Recessive): Heterozygous (Het., 100%)"), then the custom fields
 * of the section "Traits".
 *
 * Once one trait is recorded, every trait that applies to the plant is
 * listed and the others read "Not recorded". With nothing recorded and no
 * custom field to show, a visitor does not get the card at all; whoever may
 * edit the plant sees it with "Not recorded" and a link to the edit form.
 * The card ends with a short line listing the seven choices a trait can have
 * (TraitState, in its own words), so a reader knows what the states mean
 * (D160, item 15), and a line for each inheritance type of the traits listed
 * saying what it means (TraitInheritance, 0046), and a line for each trait
 * listed that has a description (option_items.description, 0051).
 *
 * @var \SarrSelectReg\Core\View           $this
 * @var \SarrSelectReg\Plants\Plant        $plant
 * @var \SarrSelectReg\Plants\PlantTraits  $traits
 * @var list<array{section: ?string, label: string, value: string, is_public: bool}> $rows custom fields of the section "Traits" (Plants\PlantCards)
 * @var bool                               $canEdit
 */

use SarrSelectReg\Plants\TraitState;

if ($traits->isEmpty() && $rows === [] && !$canEdit) {
    return;
}
?>
<section class="card">
    <h2>Traits</h2>
    <?php if ($traits->isEmpty()): ?>
        <p class="muted">
            <?= $this->e(TraitState::NOT_RECORDED) ?><?php if ($canEdit): ?>.
                <a href="<?= $this->e($this->url($plant->path() . '/edit')) ?>#field-traits">Add its traits</a><?php endif; ?>
        </p>
    <?php endif; ?>
    <?php if (!$traits->isEmpty() || $rows !== []): ?>
        <dl class="facts<?= $traits->isEmpty() ? ' trait-facts' : '' ?>">
            <?php if (!$traits->isEmpty()): ?>
                <?php foreach ($traits->traits as $trait): ?>
                    <?php $state = $traits->stateOf($trait); ?>
                    <dt><?= $this->e($trait->name) ?><?php if ($trait->inheritance !== null): ?> <span class="muted small">(<?= $this->e($trait->inheritance->label()) ?>)</span><?php endif; ?></dt>
                    <dd<?= $state === null ? ' class="muted"' : '' ?>><?= $this->e($state?->label() ?? TraitState::NOT_RECORDED) ?></dd>
                <?php endforeach; ?>
            <?php endif; ?>
            <?= $this->partial('partials/custom-field-rows', ['rows' => $rows]) ?>
        </dl>
    <?php endif; ?>
    <p class="muted small">
        Each trait is one of: <?= $this->e(implode(', ', array_map(static fn (TraitState $state): string => $state->label(), TraitState::cases()))) ?>.
    </p>
    <?php if (!$traits->isEmpty()): ?>
        <?php foreach ($traits->inheritanceTypes() as $type): ?>
            <p class="muted small"><?= $this->e($type->label()) ?>: <?= $this->e($type->meaning()) ?></p>
        <?php endforeach; ?>
        <?php foreach ($traits->traits as $trait): ?>
            <?php if ($trait->description !== null): ?>
                <p class="muted small"><?= $this->e($trait->name) ?>: <?= $this->e($trait->description) ?></p>
            <?php endif; ?>
        <?php endforeach; ?>
    <?php endif; ?>
</section>
