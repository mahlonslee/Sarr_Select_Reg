<?php
/**
 * The header card of a plant's page: its main photo as a thumbnail, its ID,
 * its name, the other names it is known by ("Also known as", D227), its place in the classification (when its class is recorded:
 * "Pure Species › Purpurea › var. Venosa", each step a link to the Plants
 * list narrowed to it, D194), its stage and the traits it shows or carries,
 * with the Edit button for whoever may change it.
 *
 * The page's one <h1> is here. It holds the ID and the name together, so a
 * screen reader announces "SARR-000017 Big Red" and a plant with no name
 * still has a heading that says which record this is.
 *
 * @var \SarrSelectReg\Core\View         $this
 * @var \SarrSelectReg\Plants\Plant      $plant
 * @var \SarrSelectReg\Photos\Photo|null $mainPhoto its main photo (D48), always one everyone may see, or null
 * @var list<list<array{label: string, query: array<string, string>|null}>> $classification
 *      its classification line, step by step (Plants\ClassificationLine::of()); empty when no class is recorded
 * @var list<array{short: string, full: string}> $traitPills its trait pills, in list order (PlantTraits::pills()): "AF", "Lidless Het."
 * @var bool                             $canEdit
 * @var list<\SarrSelectReg\Plants\PlantOtherName> $otherNames its other names, with their kind and note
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
        <?php if ($otherNames !== []): ?>
            <p class="also-known-as">
                <span class="muted">Also known as:</span>
                <?php foreach ($otherNames as $index => $name): ?><?= $index > 0 ? '; ' : '' ?><?= $this->e($name->name) ?> <span class="muted small">(<?= $this->e($name->about()) ?>)</span><?php endforeach; ?>
            </p>
        <?php endif; ?>
        <?php if ($classification !== []): ?>
            <?php
            // The class leads the line in its pill, as in the Plants list; the steps after it are links.
            // A step of two varieties (an intergrade) names both, with a comma.
            $step = function (array $link, bool $first): string {
                $label = $this->e($link['label']);
                $inner = $first ? '<span class="class-pill">' . $label . '</span>' : $label;

                return $link['query'] === null ? $inner : '<a href="' . $this->e($this->url('/plants', $link['query'])) . '">' . $inner . '</a>';
            };
            ?>
            <p class="classification-line">
                <span class="visually-hidden">Classification:</span>
                <?php foreach ($classification as $index => $links): ?>
                    <?= $index === 0 ? '' : '<span class="classification-line__sep" aria-hidden="true">›</span>' ?>
                    <?= implode(', ', array_map(static fn (array $link): string => $step($link, $index === 0), $links)) ?>
                <?php endforeach; ?>
            </p>
        <?php endif; ?>
        <?php // The pills wrap onto further lines on a narrow screen. ?>
        <p class="plant-header__pills">
            <?= $this->partial('partials/stage-pill', ['plant' => $plant]) ?>
            <?= $this->partial('plants/trait-pills', ['pills' => $traitPills]) ?>
        </p>
    </div>

    <?php if ($canEdit): ?>
        <a class="btn btn--outline" href="<?= $this->e($this->url($plant->path() . '/edit')) ?>">Edit</a>
    <?php endif; ?>
</section>
