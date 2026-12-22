<?php
/**
 * The Origin card of a plant's page: its parents with the links to their own
 * records, its generation when recorded (D230), the Growout it was picked from, the date it was picked out or
 * acquired, and the custom fields of the section "Origin". Whoever may edit
 * the plant also gets the forms that link a parent to its plant record.
 *
 * A parent linked to a plant record shows that record's main photo as a
 * thumbnail beside its name, as on the cross pages (D173, D183): only a
 * photo every visitor may see. The "create this parent's record" link is
 * not offered here; the cross page is its place (D183).
 *
 * A plant with parents has the link to its Pedigree page (D236).
 *
 * Always shown: "Not from a recorded cross" is itself a fact.
 *
 * @var \SarrSelectReg\Core\View         $this
 * @var \SarrSelectReg\Plants\Plant      $plant
 * @var \SarrSelectReg\Plants\Plant|null $podParentPlant    the plant record the pod parent is linked to
 * @var \SarrSelectReg\Plants\Plant|null $pollenParentPlant the same for the pollen parent
 * @var array<int, \SarrSelectReg\Photos\Photo> $parentThumbs the main photos of those two records, by plant ID (PhotoReader::mainOfPlants())
 * @var list<array{section: ?string, label: string, value: string, is_public: bool}> $rows custom fields of the section "Origin" (Plants\PlantCards)
 * @var bool                             $canEdit
 * @var bool                             $needsReason true for a Moderator or Admin on someone else's plant (D61)
 */

use SarrSelectReg\Photos\Photo;
use SarrSelectReg\Plants\Plant;

// The thumbnail beside a parent: its linked record's main photo, if it has one everyone may see.
$thumbOf = static fn (?Plant $linked): ?Photo => $linked === null ? null : ($parentThumbs[$linked->id] ?? null);
?>
<section class="card" id="origin">
    <h2>Origin</h2>
    <dl class="facts">
        <?php if ($plant->hasParents()): ?>
            <dt>Pod parent</dt>
            <dd class="cross-parent">
                <?= $this->partial('partials/list-thumb', ['photo' => $thumbOf($podParentPlant)]) ?>
                <span class="cross-parent__text">
                    <?= $this->e($plant->podParent()) ?>
                    <?= $this->partial('partials/parent-plant-link', ['linked' => $podParentPlant]) ?>
                </span>
            </dd>
            <dt>Pollen parent</dt>
            <?php if ($plant->isFromSelf): // "Self" names no second plant: the pod parent's link above is the one (D98) ?>
                <dd><?= $this->e($plant->pollenParent()) ?></dd>
            <?php else: ?>
                <dd class="cross-parent">
                    <?= $this->partial('partials/list-thumb', ['photo' => $thumbOf($pollenParentPlant)]) ?>
                    <span class="cross-parent__text">
                        <?= $this->e($plant->pollenParent()) ?>
                        <?= $this->partial('partials/parent-plant-link', ['linked' => $pollenParentPlant]) ?>
                    </span>
                </dd>
            <?php endif; ?>
        <?php else: ?>
            <dt>Parents</dt>
            <dd><span class="muted">Not from a recorded cross</span></dd>
        <?php endif; ?>
        <?php if ($plant->generation !== null): ?>
            <dt>Generation</dt>
            <dd><?= $this->e($plant->generationLine()) ?></dd>
        <?php endif; ?>
        <?php if ($plant->hasParents()): ?>
            <dt>Pedigree</dt>
            <dd><a href="<?= $this->e($this->url($plant->path() . '/pedigree')) ?>">Its parents, their parents and so on</a></dd>
        <?php endif; ?>
        <dt>From</dt>
        <dd>
            <?php if ($plant->isFromGrowout()): ?>
                Picked out of <a href="<?= $this->e($this->url('/growouts/' . $plant->growoutCode())) ?>"><?= $this->e($plant->growoutCode()) ?></a>
                (<a href="<?= $this->e($this->url('/seed-crosses/' . $plant->seedCrossCode())) ?>"><?= $this->e($plant->seedCrossCode()) ?></a>,
                <a href="<?= $this->e($this->url('/crosses/' . $plant->directionalCrossCode())) ?>"><?= $this->e($plant->directionalCrossCode()) ?></a>)
            <?php else: ?>
                Entered directly, with no Growout
            <?php endif; ?>
        </dd>
        <dt><?= $plant->isFromGrowout() ? 'Picked out' : 'Picked out or acquired' ?></dt>
        <dd><?= $plant->pickedDate !== null ? $this->e($plant->pickedDate->format()) : '<span class="muted">Not recorded</span>' ?></dd>
        <?= $this->partial('partials/custom-field-rows', ['rows' => $rows]) ?>
    </dl>

    <?php if ($canEdit && $plant->hasParents()): ?>
        <h3>Parent plant records</h3>
        <?php if ($plant->isFromGrowout()): ?>
            <p class="muted">
                This plant takes its parents from
                <a href="<?= $this->e($this->url('/crosses/' . $plant->directionalCrossCode())) ?>"><?= $this->e($plant->directionalCrossCode()) ?></a>.
                To link a parent to its plant record, do it on that cross's page.
            </p>
        <?php else: ?>
            <p class="muted">
                When a parent has its own plant record, type that record's ID to link it. Save the box empty to remove a link.
            </p>
            <?= $this->partial('partials/parent-link-form', [
                'action' => $plant->path() . '/parents', 'side' => 'pod',
                'name' => (string) $plant->podParent(), 'code' => $plant->podParentPlantCode(),
                'needsReason' => $needsReason,
            ]) ?>
            <?= $this->partial('partials/parent-link-form', [
                'action' => $plant->path() . '/parents', 'side' => 'pollen',
                'name' => (string) $plant->pollenParent(), 'code' => $plant->pollenParentPlantCode(),
                'needsReason' => $needsReason,
            ]) ?>
        <?php endif; ?>
    <?php endif; ?>
</section>
