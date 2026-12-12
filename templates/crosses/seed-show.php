<?php
/**
 * One Seed Cross: who made it, when, the harvest, and its custom fields.
 *
 * @var \SarrSelectReg\Core\View                  $this
 * @var \SarrSelectReg\Crosses\SeedCross          $seedCross
 * @var \SarrSelectReg\Crosses\DirectionalCross   $directionalCross
 * @var list<array{section: ?string, label: string, value: string, is_public: bool}> $customRows
 * @var list<\SarrSelectReg\Crosses\Growout>      $growouts    its first Growouts, earliest sown first
 * @var \SarrSelectReg\Core\ShowMore              $moreGrowouts how many of them are shown, and how many there are
 * @var list<\SarrSelectReg\Plants\Plant>          $plants      the first plant records from this seed cross, oldest first
 * @var \SarrSelectReg\Core\ShowMore              $morePlants
 * @var list<array<string, mixed>>                $photos      the first photos that descend from it (PhotoSectionReader::topOfSeedCross())
 * @var \SarrSelectReg\Core\ShowMore              $morePhotos
 * @var array{path: string, query: array<string, scalar>} $moreLink what the "Show more" links start from (partials/show-more.php)
 * @var bool                                      $canAdd      true when someone is signed in
 * @var bool                                      $canEdit
 * @var array{canSuggest: bool, open: list<\SarrSelectReg\Corrections\CorrectionSuggestion>, seesAll: bool} $correctionLink CorrectionReader::linkFor()
 */
?>
<p class="breadcrumb">
    <a href="<?= $this->e($this->url('/crosses')) ?>">Crosses</a> ›
    <a href="<?= $this->e($this->url($directionalCross->path())) ?>"><?= $this->e($directionalCross->code()) ?></a> ›
</p>
<div class="card__header">
    <h1><?= $this->e($seedCross->code()) ?></h1>
    <?php if ($canEdit): ?>
        <a class="btn btn--outline" href="<?= $this->e($this->url($seedCross->path() . '/edit')) ?>">Edit</a>
    <?php endif; ?>
</div>

<section class="card">
    <h2><?= $this->e($directionalCross->title()) ?></h2>
    <dl class="facts">
        <dt>Directional Cross</dt>
        <dd><a href="<?= $this->e($this->url($directionalCross->path())) ?>"><?= $this->e($directionalCross->code()) ?></a></dd>
        <dt>Made by</dt>
        <dd><?= $this->partial('partials/grower-name', ['id' => $seedCross->madeByUserId, 'name' => $seedCross->madeBy()]) ?></dd>
        <dt>Cross date</dt>
        <dd><?= $this->e($seedCross->crossDate->format()) ?></dd>
        <dt>Seed harvested</dt>
        <dd><?= $seedCross->harvestDate !== null ? $this->e($seedCross->harvestDate->format()) : '<span class="muted">—</span>' ?></dd>
        <dt>Seeds harvested</dt>
        <dd><?= $seedCross->seedCount !== null ? $this->e((string) $seedCross->seedCount) : '<span class="muted">Not counted</span>' ?></dd>
        <dt>Added by</dt>
        <dd><?= $this->partial('partials/grower-name', ['id' => $seedCross->createdBy, 'name' => $seedCross->createdByName]) ?>, <?= $this->e($this->localDate($seedCross->createdAt)) ?></dd>
        <?php if ($seedCross->updatedAt !== null): ?>
            <dt>Last changed</dt>
            <dd><?= $this->e((string) $seedCross->updatedByName) ?>, <?= $this->e($this->localDate($seedCross->updatedAt)) ?></dd>
        <?php endif; ?>
    </dl>

    <?php if ($customRows !== []): ?>
        <?= $this->partial('partials/custom-fields-display', ['rows' => $customRows]) ?>
    <?php endif; ?>
</section>

<section class="card" id="<?= $this->e($moreGrowouts->name) ?>">
    <div class="card__header">
        <h2>Growouts</h2>
        <?php if ($canAdd): ?>
            <a class="btn btn--small" href="<?= $this->e($this->url($seedCross->path() . '/growouts/new')) ?>">Add a Growout</a>
        <?php endif; ?>
    </div>
    <p class="muted">Each time someone sows this seed, it is recorded as a Growout.</p>
    <?php if ($growouts === []): ?>
        <p class="muted">None recorded yet.</p>
    <?php else: ?>
        <div class="table-scroll">
            <table class="table">
                <thead>
                    <tr><th>ID</th><th>Grower</th><th>Sown</th><th>Germinated</th></tr>
                </thead>
                <tbody>
                <?php foreach ($growouts as $growout): ?>
                    <tr>
                        <td class="nowrap"><a href="<?= $this->e($this->url($growout->path())) ?>"><?= $this->e($growout->code()) ?></a></td>
                        <td><?= $this->partial('partials/grower-name', ['id' => $growout->growerUserId, 'name' => $growout->grower()]) ?></td>
                        <td class="nowrap"><?= $this->e($growout->sownDate->format()) ?></td>
                        <td><?= $growout->germinated !== null ? $this->e((string) $growout->germinated) : '<span class="muted">—</span>' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= $this->partial('partials/show-more', ['more' => $moreGrowouts, 'moreLink' => $moreLink]) ?>
    <?php endif; ?>
</section>

<?= $this->partial('partials/plants-from-cross', ['plants' => $plants, 'more' => $morePlants, 'moreLink' => $moreLink]) ?>

<?= $this->partial('partials/photo-strip', [
    'items' => $photos, 'heading' => 'Photos', 'linkSubject' => true, 'more' => $morePhotos, 'moreLink' => $moreLink,
    'intro' => 'Of this Seed Cross’s Growouts and the plants picked out of them, the most voted first. Photos are added on those records.',
]) ?>

<?= $this->partial('partials/correction-link', ['target' => \SarrSelectReg\Corrections\CorrectionTarget::SeedCross, 'id' => $seedCross->id, 'link' => $correctionLink]) ?>

<?= $this->partial('partials/history-link', ['kind' => \SarrSelectReg\Audit\LoggedKind::SeedCross, 'id' => $seedCross->id]) ?>
