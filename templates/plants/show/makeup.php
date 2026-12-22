<?php
/**
 * The Makeup card of a plant's page: its hybrid class and species shares in
 * one line ("Two-species hybrid: Flava 50%, Leucophylla 50%"), a bar with a fixed
 * colour for each species (Species::colour()), and the custom fields of the section "Makeup".
 *
 * With nothing recorded and no custom field to show, a visitor does not get
 * the card at all; whoever may edit the plant sees it with "Not recorded" and
 * a link to the edit form.
 *
 * The bar says nothing the line does not, so it is hidden from screen
 * readers. It is an SVG drawn with attributes because the site's
 * Content-Security-Policy allows no inline styles (a width cannot be written
 * in a style attribute).
 *
 * @var \SarrSelectReg\Core\View           $this
 * @var \SarrSelectReg\Plants\Plant        $plant
 * @var \SarrSelectReg\Plants\PlantMakeup  $makeup
 * @var list<\SarrSelectReg\Plants\ClassificationName> $hybridNames what others call a hybrid of its two species; empty for most (D228)
 * @var list<array{section: ?string, label: string, value: string, is_public: bool}> $rows custom fields of the section "Makeup" (Plants\PlantCards)
 * @var bool                               $canEdit
 * @var bool                               $traitsToo true when no trait is recorded either, as for a plant just picked
 *      out of a Growout: the link then offers both, which the edit form holds together (D205)
 */
use SarrSelectReg\Plants\ClassificationNames;

if ($makeup->isEmpty() && $rows === [] && !$canEdit) {
    return;
}
?>
<section class="card">
    <h2>Makeup</h2>
    <?php if ($makeup->isEmpty()): ?>
        <p class="muted">
            Not recorded<?php if ($canEdit): ?>.
                <a href="<?= $this->e($this->url($plant->path() . '/edit')) ?>#field-makeup-class"><?= $traitsToo ? 'Add makeup and traits' : 'Add its hybrid class and species shares' ?></a><?php endif; ?>
        </p>
    <?php else: ?>
        <p class="makeup-line"><?= $this->e($makeup->line()) ?></p>
        <?php if ($makeup->shares !== []): ?>
            <svg class="makeup-bar" viewBox="0 0 100 4" preserveAspectRatio="none" aria-hidden="true" focusable="false">
                <?php foreach ($makeup->barParts() as $part): ?>
                    <rect class="makeup-bar__part makeup-bar__part--<?= $this->e($part['colour']) ?>"
                          x="<?= $this->e((string) $part['x']) ?>" y="0" width="<?= $this->e((string) $part['width']) ?>" height="4"/>
                <?php endforeach; ?>
            </svg>
        <?php endif; ?>
        <?php if ($hybridNames !== []): ?>
            <p class="muted small">
                <?= $this->e($hybridNames[0]->meaning()) ?> is also called <?= $this->e(ClassificationNames::inWords($hybridNames)) ?>.
            </p>
        <?php endif; ?>
    <?php endif; ?>
    <?php if ($rows !== []): ?>
        <dl class="facts makeup-facts">
            <?= $this->partial('partials/custom-field-rows', ['rows' => $rows]) ?>
        </dl>
    <?php endif; ?>
</section>
