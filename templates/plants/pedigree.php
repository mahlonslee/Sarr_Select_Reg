<?php
/**
 * The Pedigree page of a plant (D236): its parents, their parents and so on,
 * as lists inside lists, so it reads in order on a screen reader and needs no
 * JavaScript.
 *
 * @var \SarrSelectReg\Core\View       $this
 * @var \SarrSelectReg\Plants\Pedigree $pedigree
 * @var int                            $generations how many generations are shown at most
 * @var array<int, \SarrSelectReg\Plants\PlantMakeup> $makeups the makeup of each ancestor, by plant ID
 * @var array<int, list<\SarrSelectReg\Plants\PlantOtherName>> $otherNames the other names of the ancestors that have any
 * @var list<int>                      $editableIds the plants on the page this viewer may edit
 */
use SarrSelectReg\Plants\PedigreeReader;

$plant = $pedigree->plant;
$canEdit = in_array($plant->id, $editableIds, true);
?>
<?= $this->partial('partials/breadcrumb', ['crumbs' => [
    ['label' => 'Plants', 'path' => '/plants'],
    ['label' => $plant->code(), 'path' => $plant->path()],
]]) ?>
<h1 id="<?= $this->e($plant->code()) ?>">Pedigree of <?= $this->e($plant->code()) ?> <?= $this->e($plant->name ?? '') ?></h1>

<section class="card">
    <?php if ($pedigree->parents === []): ?>
        <p>The parents of this plant are not recorded.</p>
        <?php if ($canEdit): ?>
            <p>
                To record them, <a href="<?= $this->e($this->url($plant->path() . '/edit')) ?>">edit the plant</a>,
                untick “Not from a recorded cross” and type both parents. Then link each parent to its plant record on the plant’s page.
            </p>
        <?php endif; ?>
    <?php else: ?>
        <p class="muted">Its parents, their parents and so on, as far as they are recorded. The pod parent comes first.</p>
        <ul class="pedigree">
            <?= $this->partial('plants/pedigree-entries', [
                'child' => $plant, 'entries' => $pedigree->parents,
                'makeups' => $makeups, 'otherNames' => $otherNames, 'editableIds' => $editableIds,
            ]) ?>
        </ul>
        <?php if ($generations < PedigreeReader::MAX_GENERATIONS && $pedigree->goesFurther()): ?>
            <p class="show-more">
                <a class="btn btn--small btn--outline"
                   href="<?= $this->e($this->url($plant->path() . '/pedigree', ['generations' => PedigreeReader::MAX_GENERATIONS])) ?>">Show more generations</a>
                <span class="muted">Showing <?= $generations ?>. The most is <?= PedigreeReader::MAX_GENERATIONS ?>.</span>
            </p>
        <?php endif; ?>
    <?php endif; ?>
</section>
