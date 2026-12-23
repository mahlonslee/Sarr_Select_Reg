<?php
/**
 * One Directional Cross: its parents, its reciprocal, and its custom fields;
 * then its photos, its Seed Crosses and the plants from it, in that order
 * (D173: the three cross pages read alike).
 *
 * @var \SarrSelectReg\Core\View                       $this
 * @var \SarrSelectReg\Crosses\DirectionalCross        $cross
 * @var \SarrSelectReg\Crosses\DirectionalCross|null   $reciprocal  the linked B × A cross
 * @var list<array{section: ?string, label: string, value: string, is_public: bool}> $customRows
 * @var list<\SarrSelectReg\Crosses\SeedCross>        $seedCrosses  its first Seed Crosses, oldest first
 * @var array<int, \SarrSelectReg\Photos\Photo>       $seedCrossThumbs Seed Cross id => the photo that stands for it (PhotoReader::topOfSeedCrosses())
 * @var \SarrSelectReg\Core\ShowMore                   $moreSeedCrosses how many of them are shown, and how many there are
 * @var list<\SarrSelectReg\Plants\Plant>               $plants       the first plant records from this cross, oldest first
 * @var array<int, \SarrSelectReg\Photos\Photo>       $plantThumbs  plant id => its main photo (PhotoReader::mainOfPlants())
 * @var \SarrSelectReg\Core\ShowMore                   $morePlants
 * @var list<array<string, mixed>>                     $photos       the first photos that descend from it (PhotoSectionReader::topOfDirectionalCross())
 * @var \SarrSelectReg\Core\ShowMore                   $morePhotos
 * @var array{path: string, query: array<string, scalar>} $moreLink  what the "Show more" links start from (partials/show-more.php)
 * @var bool                                           $canAdd       true when someone is signed in
 * @var bool                                           $canEdit
 * @var array{canSuggest: bool, open: list<\SarrSelectReg\Corrections\CorrectionSuggestion>, seesAll: bool} $correctionLink CorrectionReader::linkFor()
 * @var bool                                           $canModerate
 * @var bool                                           $needsReason  true for a Moderator or Admin on someone else's cross (D61)
 * @var array{0: \SarrSelectReg\Crosses\CrossParent, 1: \SarrSelectReg\Crosses\CrossParent} $parents the pod and pollen parent (CrossParentReader::of())
 */

use SarrSelectReg\Core\Text;
?>
<?= $this->partial('partials/breadcrumb', ['crumbs' => [
    ['label' => 'Crosses', 'path' => '/crosses'],
]]) ?>
<div class="card__header">
    <h1><?= $this->e($cross->code()) ?></h1>
    <?php if ($canEdit): ?>
        <a class="btn btn--outline" href="<?= $this->e($this->url($cross->path() . '/edit')) ?>">Edit</a>
    <?php endif; ?>
</div>

<section class="card">
    <h2><?= $this->e($cross->title()) ?></h2>
    <dl class="facts">
        <?= $this->partial('partials/cross-parents', ['cross' => $cross, 'parents' => $parents]) ?>
        <?php if (!$cross->isSelf): ?>
            <?php // A self has no reciprocal (D98). ?>
            <dt>Reciprocal cross</dt>
            <dd>
                <?php if ($reciprocal !== null): ?>
                    <a href="<?= $this->e($this->url($reciprocal->path())) ?>"><?= $this->e($reciprocal->code()) ?></a>
                    <?= $this->e($reciprocal->title()) ?>
                <?php else: ?>
                    <span class="muted">Not recorded (<?= $this->e($cross->pollenParent . ' × ' . $cross->podParent) ?>)</span>
                <?php endif; ?>
            </dd>
        <?php endif; ?>
        <dt>Added by</dt>
        <dd><?= $this->partial('partials/grower-name', ['id' => $cross->createdBy, 'name' => $cross->createdByName]) ?>, <?= $this->e($this->localDate($cross->createdAt)) ?></dd>
        <?php if ($cross->updatedAt !== null): ?>
            <dt>Last changed</dt>
            <dd><?= $this->e((string) $cross->updatedByName) ?>, <?= $this->e($this->localDate($cross->updatedAt)) ?></dd>
        <?php endif; ?>
    </dl>

    <?php if ($customRows !== []): ?>
        <?= $this->partial('partials/custom-fields-display', ['rows' => $customRows]) ?>
    <?php endif; ?>

    <?php if ($canEdit): ?>
        <h3>Parent plant records</h3>
        <p class="muted">
            When a parent has its own plant record, type that record's ID to link it. Save the box empty to remove a link.
            Plants picked out of this cross's Growouts show the same links.
            <?php if ($cross->isSelf): ?>
                Two plants of the same name each have their own self: the link says which plant this one is of.
            <?php endif; ?>
        </p>
        <?= $this->partial('partials/parent-link-form', [
            'action' => $cross->path() . '/parents', 'side' => 'pod',
            'name' => $cross->podParent, 'code' => $cross->podParentPlantCode(),
            'needsReason' => $needsReason,
        ]) ?>
        <?php if (!$cross->isSelf): ?>
            <?= $this->partial('partials/parent-link-form', [
                'action' => $cross->path() . '/parents', 'side' => 'pollen',
                'name' => $cross->pollenParent, 'code' => $cross->pollenParentPlantCode(),
                'needsReason' => $needsReason,
            ]) ?>
        <?php endif; ?>
    <?php endif; ?>
</section>

<?= $this->partial('partials/photo-strip', [
    'items' => $photos, 'heading' => 'Photos', 'linkSubject' => true, 'more' => $morePhotos, 'moreLink' => $moreLink,
    'intro' => 'Of this cross’s Growouts and the plants picked out of them, the most voted first. Photos are added on those records.',
]) ?>

<section class="card" id="<?= $this->e($moreSeedCrosses->name) ?>">
    <div class="card__header">
        <h2>Seed Crosses</h2>
        <?php if ($canAdd): ?>
            <a class="btn btn--small" href="<?= $this->e($this->url($cross->path() . '/seed-crosses/new')) ?>">Add a Seed Cross</a>
        <?php endif; ?>
    </div>
    <p class="muted">Each time someone makes this cross, it is recorded as a Seed Cross.</p>
    <?php if ($seedCrosses === []): ?>
        <p class="muted">None recorded yet.</p>
    <?php else: ?>
        <div class="table-scroll">
            <?php // .list-blocks: on a phone each Seed Cross is a block (R2-7, D188). ?>
            <table class="table list-blocks list-blocks--thumb">
                <thead>
                    <tr>
                        <th scope="col" class="table__thumb"><span class="visually-hidden">Photo</span></th>
                        <th scope="col">ID</th><th scope="col">Made by</th><th scope="col">Cross date</th><th scope="col">Seeds</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($seedCrosses as $seedCross): ?>
                    <tr>
                        <td class="table__thumb"><?= $this->partial('partials/list-thumb', ['photo' => $seedCrossThumbs[$seedCross->id] ?? null]) ?></td>
                        <td class="nowrap list-blocks__title"><a href="<?= $this->e($this->url($seedCross->path())) ?>"><?= $this->e($seedCross->code()) ?></a></td>
                        <td data-label="Made by"><?= $this->partial('partials/grower-name', ['id' => $seedCross->madeByUserId, 'name' => $seedCross->madeBy()]) ?></td>
                        <td class="nowrap list-blocks__count" data-label="Cross date"><?= $this->e($seedCross->crossDate->format()) ?></td>
                        <?php if ($seedCross->seedCount !== null): ?>
                            <td class="list-blocks__count" data-label="Seeds"><?= $this->e(Text::number($seedCross->seedCount)) ?></td>
                        <?php else: ?>
                            <td class="list-blocks__empty"><span class="muted">—</span></td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= $this->partial('partials/show-more', ['more' => $moreSeedCrosses, 'moreLink' => $moreLink]) ?>
    <?php endif; ?>
</section>

<?= $this->partial('partials/plants-from-cross', ['plants' => $plants, 'plantThumbs' => $plantThumbs, 'more' => $morePlants, 'moreLink' => $moreLink]) ?>

<?php if ($canModerate && !$cross->isSelf): ?>
    <section class="card">
        <h2>Reciprocal link</h2>
        <?php if ($reciprocal !== null): ?>
            <p class="muted">Remove the link if these two crosses are not each other's reverse.</p>
            <form method="post" action="<?= $this->e($this->url($cross->path() . '/reciprocal/remove')) ?>" class="form-stack">
                <?= $this->csrfField() ?>
                <?= $this->partial('partials/moderator-reason', ['needed' => true, 'id' => 'field-reciprocal-reason']) ?>
                <button type="submit" class="btn btn--outline">Remove link to <?= $this->e($reciprocal->code()) ?></button>
            </form>
        <?php else: ?>
            <p class="muted">
                The site links reciprocals by itself when the parent names match. If the reverse cross was
                recorded with the names typed differently, link it here.
            </p>
            <form method="post" action="<?= $this->e($this->url($cross->path() . '/reciprocal')) ?>" class="form-stack">
                <?= $this->csrfField() ?>
                <?= $this->partial('partials/form-field', [
                    'name' => 'reciprocal_code', 'label' => 'ID of the reverse cross', 'help' => 'For example DC-000012.',
                    'maxlength' => 20, 'required' => true,
                ]) ?>
                <?= $this->partial('partials/moderator-reason', ['needed' => true, 'id' => 'field-reciprocal-reason']) ?>
                <button type="submit" class="btn">Link as reciprocal</button>
            </form>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?= $this->partial('partials/correction-link', ['target' => \SarrSelectReg\Corrections\CorrectionTarget::DirectionalCross, 'id' => $cross->id, 'link' => $correctionLink]) ?>

<?= $this->partial('partials/history-link', ['kind' => \SarrSelectReg\Audit\LoggedKind::DirectionalCross, 'id' => $cross->id]) ?>
