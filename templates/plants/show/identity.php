<?php
/**
 * The Identity card of a plant's page: the parts of its name that are filled
 * (Species or hybrid, Variety, Clone name, Breeder code; D159), the custom
 * fields of the section "Identity", the other records with the same name, and
 * those that share a name with it through an other name (D227).
 *
 * The "Name" row is shown for a name that was typed, and for a plant with no
 * name ("Not named"). A name put together from the parts is not repeated
 * here: the parts say it, and the page's heading shows it whole.
 *
 * "Cultivar" says that the plant is the plant of a cultivar, or was received
 * under that cultivar's name (D246, D248), and links to the cultivar's page.
 *
 * Always shown.
 *
 * @var \SarrSelectReg\Core\View              $this
 * @var \SarrSelectReg\Plants\Plant           $plant
 * @var list<\SarrSelectReg\Plants\Plant>     $sameNamed other plants with the same name
 * @var list<\SarrSelectReg\Plants\PlantNameClash> $nameClashes
 * @var list<array{section: ?string, label: string, value: string, is_public: bool}> $rows custom fields of the section "Identity" (Plants\PlantCards)
 */

use SarrSelectReg\Cultivars\Cultivar;
?>
<section class="card">
    <h2>Identity</h2>
    <dl class="facts">
        <?php if (!$plant->nameIsFromParts): ?>
            <dt>Name</dt>
            <dd><?= $plant->name !== null ? $this->e($plant->name) : '<span class="muted">Not named</span>' ?></dd>
        <?php endif; ?>
        <?php foreach ($plant->nameParts() as $label => $part): ?>
            <dt><?= $this->e($label) ?></dt>
            <dd><?= $this->e($part) ?></dd>
        <?php endforeach; ?>
        <?php if ($plant->cultivarLink !== null): ?>
            <dt><?= $this->e($plant->cultivarLink->label()) ?></dt>
            <dd>
                <a href="<?= $this->e($this->url((string) $plant->cultivarPath())) ?>"><?= $this->e(Cultivar::quoted((string) $plant->cultivarName)) ?></a>
                <span class="muted"><?= $plant->isConfirmed() ? '(the plant of this cultivar)' : '(received under this name; not confirmed as this clone)' ?></span>
            </dd>
        <?php endif; ?>
        <?= $this->partial('partials/custom-field-rows', ['rows' => $rows]) ?>
        <?php if ($sameNamed !== []): ?>
            <dt>Same name</dt>
            <dd>
                <?php foreach ($sameNamed as $index => $other): ?><?= $index > 0 ? ', ' : '' ?><a href="<?= $this->e($this->url($other->path())) ?>"><?= $this->e($other->code()) ?></a><?php endforeach; ?>
                <span class="muted">(names need not be unique)</span>
            </dd>
        <?php endif; ?>
        <?php if ($nameClashes !== []): ?>
            <dt>Shares a name with</dt>
            <dd><?= $this->partial('plants/name-clashes', ['clashes' => $nameClashes]) ?></dd>
        <?php endif; ?>
    </dl>
</section>
