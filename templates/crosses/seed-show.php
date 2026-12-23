<?php
/**
 * One Seed Cross: its parents, who made it, when, the harvest, and its
 * custom fields; then its photos, its Growouts and the plants from it, in
 * that order (D173: the three cross pages read alike).
 *
 * @var \SarrSelectReg\Core\View                  $this
 * @var \SarrSelectReg\Crosses\SeedCross          $seedCross
 * @var \SarrSelectReg\Crosses\DirectionalCross   $directionalCross
 * @var list<array{section: ?string, label: string, value: string, is_public: bool}> $customRows
 * @var list<\SarrSelectReg\Crosses\Growout>      $growouts    its first Growouts, earliest sown first
 * @var array<int, \SarrSelectReg\Photos\Photo>  $growoutThumbs Growout id => the photo that stands for it (PhotoReader::topOfGrowouts())
 * @var array{0: \SarrSelectReg\Crosses\CrossParent, 1: \SarrSelectReg\Crosses\CrossParent} $parents its Directional Cross's parents (CrossParentReader::of())
 * @var \SarrSelectReg\Core\ShowMore              $moreGrowouts how many of them are shown, and how many there are
 * @var list<\SarrSelectReg\Plants\Plant>          $plants      the first plant records from this seed cross, oldest first
 * @var array<int, \SarrSelectReg\Photos\Photo>  $plantThumbs plant id => its main photo (PhotoReader::mainOfPlants())
 * @var \SarrSelectReg\Core\ShowMore              $morePlants
 * @var list<array<string, mixed>>                $photos      the first photos that descend from it (PhotoSectionReader::topOfSeedCross())
 * @var \SarrSelectReg\Core\ShowMore              $morePhotos
 * @var array{path: string, query: array<string, scalar>} $moreLink what the "Show more" links start from (partials/show-more.php)
 * @var bool                                      $canAdd      true when someone is signed in
 * @var bool                                      $canEdit
 * @var array{canSuggest: bool, open: list<\SarrSelectReg\Corrections\CorrectionSuggestion>, seesAll: bool} $correctionLink CorrectionReader::linkFor()
 */

use SarrSelectReg\Core\Text;
?>
<?= $this->partial('partials/breadcrumb', ['crumbs' => [
    ['label' => 'Crosses', 'path' => '/crosses'],
    ['label' => $directionalCross->code(), 'path' => $directionalCross->path()],
]]) ?>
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
        <?= $this->partial('partials/cross-parents', ['cross' => $directionalCross, 'parents' => $parents]) ?>
        <dt>Made by</dt>
        <dd><?= $this->partial('partials/grower-name', ['id' => $seedCross->madeByUserId, 'name' => $seedCross->madeBy()]) ?></dd>
        <dt>Cross date</dt>
        <dd><?= $this->e($seedCross->crossDate->format()) ?></dd>
        <dt>Seed harvested</dt>
        <dd><?= $seedCross->harvestDate !== null ? $this->e($seedCross->harvestDate->format()) : '<span class="muted">—</span>' ?></dd>
        <dt>Seeds harvested</dt>
        <dd><?= $seedCross->seedCount !== null ? $this->e(Text::number($seedCross->seedCount)) : '<span class="muted">Not counted</span>' ?></dd>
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

<?= $this->partial('partials/photo-strip', [
    'items' => $photos, 'heading' => 'Photos', 'linkSubject' => true, 'more' => $morePhotos, 'moreLink' => $moreLink,
    'intro' => 'Of this Seed Cross’s Growouts and the plants picked out of them, the most voted first. Photos are added on those records.',
]) ?>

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
            <?php // .list-blocks: on a phone each Growout is a block (R2-7, D188). ?>
            <table class="table list-blocks list-blocks--thumb">
                <thead>
                    <tr>
                        <th scope="col" class="table__thumb"><span class="visually-hidden">Photo</span></th>
                        <th scope="col">ID</th><th scope="col">Grower</th><th scope="col">Sown</th><th scope="col">Germinated</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($growouts as $growout): ?>
                    <tr>
                        <td class="table__thumb"><?= $this->partial('partials/list-thumb', ['photo' => $growoutThumbs[$growout->id] ?? null]) ?></td>
                        <td class="nowrap list-blocks__title"><a href="<?= $this->e($this->url($growout->path())) ?>"><?= $this->e($growout->code()) ?></a></td>
                        <td data-label="Grower"><?= $this->partial('partials/grower-name', ['id' => $growout->growerUserId, 'name' => $growout->grower()]) ?></td>
                        <td class="nowrap list-blocks__count" data-label="Sown"><?= $this->e($growout->sownDate->format()) ?></td>
                        <?php if ($growout->germinated !== null): ?>
                            <td class="list-blocks__count" data-label="Germinated"><?= $this->e(Text::number($growout->germinated)) ?></td>
                        <?php else: ?>
                            <td class="list-blocks__empty"><span class="muted">—</span></td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= $this->partial('partials/show-more', ['more' => $moreGrowouts, 'moreLink' => $moreLink]) ?>
    <?php endif; ?>
</section>

<?= $this->partial('partials/plants-from-cross', ['plants' => $plants, 'plantThumbs' => $plantThumbs, 'more' => $morePlants, 'moreLink' => $moreLink]) ?>

<?= $this->partial('partials/correction-link', ['target' => \SarrSelectReg\Corrections\CorrectionTarget::SeedCross, 'id' => $seedCross->id, 'link' => $correctionLink]) ?>

<?= $this->partial('partials/history-link', ['kind' => \SarrSelectReg\Audit\LoggedKind::SeedCross, 'id' => $seedCross->id]) ?>
