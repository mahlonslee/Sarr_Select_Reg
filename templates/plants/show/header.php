<?php
/**
 * The header card of a plant's page: its main photo as a thumbnail, its ID,
 * its name, its stage and (when recorded) its hybrid class and the traits
 * it shows or carries, with the Edit button for whoever may change it.
 *
 * The page's one <h1> is here. It holds the ID and the name together, so a
 * screen reader announces "SARR-000017 Big Red" and a plant with no name
 * still has a heading that says which record this is.
 *
 * @var \SarrSelectReg\Core\View         $this
 * @var \SarrSelectReg\Plants\Plant      $plant
 * @var \SarrSelectReg\Photos\Photo|null $mainPhoto its main photo (D48), always one everyone may see, or null
 * @var \SarrSelectReg\Plants\HybridClass|null $hybridClass its class (D159), or null when not recorded
 * @var list<string>                     $traitPills the words of its trait pills, in list order (PlantTraits::pills()): "Anthocyanin-free", "Lidless Het."
 * @var bool                             $canEdit
 */
?>
<section class="card plant-header">
    <?php if ($mainPhoto !== null): ?>
        <?php // The thumbnail opens the photo's own page: the picture large, with its caption and the vote button. ?>
        <a class="plant-header__photo" href="<?= $this->e($this->url($mainPhoto->viewPath())) ?>">
            <img src="<?= $this->e($this->url($mainPhoto->thumbPath(), $mainPhoto->thumbQuery())) ?>"
                 alt="<?= $this->e($mainPhoto->altText()) ?>" width="140" height="140">
        </a>
    <?php else: ?>
        <div class="plant-header__photo plant-header__photo--none">
            <span class="visually-hidden">No photo yet</span>
        </div>
    <?php endif; ?>

    <div class="plant-header__text">
        <h1>
            <span class="plant-header__code"><?= $this->e($plant->code()) ?></span>
            <?= $plant->name !== null ? $this->e($plant->name) : '<span class="muted">Not named</span>' ?>
        </h1>
        <?php // The pills wrap onto further lines on a narrow screen. ?>
        <p class="plant-header__pills">
            <?= $this->partial('partials/stage-pill', ['plant' => $plant]) ?>
            <?php if ($hybridClass !== null): ?>
                <span class="class-pill"><?= $this->e($hybridClass->label()) ?></span>
            <?php endif; ?>
            <?php foreach ($traitPills as $pill): ?>
                <span class="trait-pill"><?= $this->e($pill) ?></span>
            <?php endforeach; ?>
        </p>
    </div>

    <?php if ($canEdit): ?>
        <a class="btn btn--outline" href="<?= $this->e($this->url($plant->path() . '/edit')) ?>">Edit</a>
    <?php endif; ?>
</section>
