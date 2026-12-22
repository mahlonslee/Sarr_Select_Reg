<?php
/**
 * One Growout: its parents, who grew it, when, the counts and custom
 * fields; then its photos and those of its plants, the plants picked out,
 * its losses and its reports. Photos come second, as on the other two cross
 * pages (D173).
 *
 * @var \SarrSelectReg\Core\View                    $this
 * @var \SarrSelectReg\Crosses\Growout              $growout
 * @var \SarrSelectReg\Crosses\SeedCross            $seedCross
 * @var \SarrSelectReg\Crosses\DirectionalCross     $directionalCross
 * @var array{0: \SarrSelectReg\Crosses\CrossParent, 1: \SarrSelectReg\Crosses\CrossParent} $parents its Directional Cross's parents (CrossParentReader::of())
 * @var list<\SarrSelectReg\Crosses\GrowoutLoss>    $losses      its first loss entries, earliest date first
 * @var \SarrSelectReg\Core\ShowMore                $moreLosses  how many of them are shown, and how many there are
 * @var list<array{section: ?string, label: string, value: string, is_public: bool}> $customRows
 * @var bool                                        $canEdit     also means "may record losses"
 * @var array{canSuggest: bool, open: list<\SarrSelectReg\Corrections\CorrectionSuggestion>, seesAll: bool} $correctionLink CorrectionReader::linkFor()
 * @var bool                                        $needsReason true for a Moderator or Admin on someone else's Growout (D61)
 * @var bool                                        $canStrike   may strike out loss entries (Moderators, Admins)
 * @var list<\SarrSelectReg\Plants\Plant>           $plants      the first plants picked out of this growout, oldest first
 * @var array<int, \SarrSelectReg\Photos\Photo>    $plantThumbs plant id => its main photo (PhotoReader::mainOfPlants())
 * @var \SarrSelectReg\Core\ShowMore                $morePlants  how many of those plants are shown, and how many there are
 * @var bool                                        $canPickOut  may pick out another plant now
 * @var list<array<string, mixed>>                  $reports       its newest notes and grow reports (ReportReader::latestForGrowout())
 * @var \SarrSelectReg\Core\ShowMore                $moreReports   how many of them are shown
 * @var list<array<string, mixed>>                  $photos        the first photos of the batch itself (PhotoSectionReader::topOfGrowout())
 * @var \SarrSelectReg\Core\ShowMore                $morePhotos
 * @var list<array<string, mixed>>                  $plantPhotos   the first photos of its plants (PhotoSectionReader::topOfGrowoutPlants())
 * @var \SarrSelectReg\Core\ShowMore                $morePlantPhotos
 * @var string|null                                 $photoAddPath  where the viewer adds photos, or null
 * @var array{path: string, query: array<string, scalar>} $moreLink what the "Show more" links start from (partials/show-more.php)
 * @var string|null                                 $reportAddPath where the viewer adds one, or null
 */

use SarrSelectReg\Core\Text;

$alive = $growout->aliveNow();
$noteMax = \SarrSelectReg\Crosses\GrowoutLossService::LOSS_NOTE_MAX;
?>
<?= $this->partial('partials/breadcrumb', ['crumbs' => [
    ['label' => 'Crosses', 'path' => '/crosses'],
    ['label' => $directionalCross->code(), 'path' => $directionalCross->path()],
    ['label' => $seedCross->code(), 'path' => $seedCross->path()],
]]) ?>
<div class="card__header">
    <h1><?= $this->e($growout->code()) ?></h1>
    <?php if ($canEdit): ?>
        <a class="btn btn--outline" href="<?= $this->e($this->url($growout->path() . '/edit')) ?>">Edit</a>
    <?php endif; ?>
</div>

<section class="card">
    <h2><?= $this->e($directionalCross->title()) ?></h2>
    <dl class="facts">
        <dt>Seed Cross</dt>
        <dd><a href="<?= $this->e($this->url($seedCross->path())) ?>"><?= $this->e($seedCross->code()) ?></a></dd>
        <?= $this->partial('partials/cross-parents', ['cross' => $directionalCross, 'parents' => $parents]) ?>
        <dt>Grower</dt>
        <dd><?= $this->partial('partials/grower-name', ['id' => $growout->growerUserId, 'name' => $growout->grower()]) ?></dd>
        <dt>Sown</dt>
        <dd><?= $this->e($growout->sownDate->format()) ?></dd>
        <dt>Seeds sown</dt>
        <dd><?= $growout->seedsSown !== null ? $this->e(Text::number($growout->seedsSown)) : '<span class="muted">Not counted</span>' ?></dd>
        <dt>Germinated</dt>
        <dd><?= $growout->germinated !== null ? $this->e(Text::number($growout->germinated)) : '<span class="muted">Not counted</span>' ?></dd>
        <dt>Lost</dt>
        <dd><?= $this->e(Text::number($growout->totalLost)) ?></dd>
        <?php if ($alive !== null): ?>
            <dt>Alive now</dt>
            <dd><?= $this->e(Text::number($alive)) ?></dd>
        <?php endif; ?>
        <dt>Added by</dt>
        <dd><?= $this->partial('partials/grower-name', ['id' => $growout->createdBy, 'name' => $growout->createdByName]) ?>, <?= $this->e($this->localDate($growout->createdAt)) ?></dd>
        <?php if ($growout->updatedAt !== null): ?>
            <dt>Last changed</dt>
            <dd><?= $this->e((string) $growout->updatedByName) ?>, <?= $this->e($this->localDate($growout->updatedAt)) ?></dd>
        <?php endif; ?>
    </dl>

    <?php if ($customRows !== []): ?>
        <?= $this->partial('partials/custom-fields-display', ['rows' => $customRows]) ?>
    <?php endif; ?>
</section>

<?= $this->partial('partials/photo-strip', [
    'items' => $photos, 'addPath' => $photoAddPath, 'heading' => 'Photos', 'more' => $morePhotos, 'moreLink' => $moreLink,
    'intro' => 'Of the batch. Photos that belong to a note or grow report are shown with it, below.',
]) ?>

<?php if ($plantPhotos !== []): ?>
    <?= $this->partial('partials/photo-strip', [
        'items' => $plantPhotos, 'heading' => 'Photos of its plants', 'linkSubject' => true,
        'more' => $morePlantPhotos, 'moreLink' => $moreLink,
        'intro' => 'Of the Individual Plant Records picked out of this Growout, the most voted first.',
    ]) ?>
<?php endif; ?>

<section class="card" id="<?= $this->e($morePlants->name) ?>">
    <div class="card__header">
        <h2>Plants picked out</h2>
        <?php if ($canPickOut): ?>
            <a class="btn" href="<?= $this->e($this->url($growout->path() . '/plants/new')) ?>">Pick out a plant</a>
        <?php endif; ?>
    </div>
    <p class="muted">
        A seedling worth following gets its own Individual Plant Record, with a permanent SARR- ID.
        <?php if ($growout->germinated !== null): ?>
            <?= $this->e(Text::number($morePlants->total)) ?> of the <?= $this->e(Text::number($growout->germinated)) ?> that germinated
            <?= $morePlants->total === 1 ? 'has' : 'have' ?> a record.
        <?php endif; ?>
    </p>
    <?php if ($plants === []): ?>
        <p class="muted">None yet.</p>
    <?php else: ?>
        <div class="table-scroll">
            <?php // .list-blocks: on a phone each plant is a block (R2-7, D188); who added it is on its own page. ?>
            <table class="table list-blocks list-blocks--thumb">
                <thead>
                    <tr>
                        <th scope="col" class="table__thumb"><span class="visually-hidden">Photo</span></th>
                        <th scope="col">ID</th><th scope="col">Name</th><th scope="col">Stage</th><th scope="col">Picked out</th><th scope="col" class="list-blocks__lesser">Added by</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($plants as $plant): ?>
                    <tr>
                        <td class="table__thumb"><?= $this->partial('partials/list-thumb', ['photo' => $plantThumbs[$plant->id] ?? null]) ?></td>
                        <td class="nowrap list-blocks__title"><a href="<?= $this->e($this->url($plant->path())) ?>"><?= $this->e($plant->code()) ?></a></td>
                        <td<?= $plant->name === null ? ' class="list-blocks__empty"' : '' ?>><?= $plant->name !== null ? $this->e($plant->name) : '<span class="muted">—</span>' ?></td>
                        <td><span class="stage-pill stage-pill--<?= $plant->stage->rank() ?>"><?= $this->e($plant->stage->label()) ?></span></td>
                        <?php if ($plant->pickedDate !== null): ?>
                            <td class="nowrap" data-label="Picked out"><?= $this->e($plant->pickedDate->format()) ?></td>
                        <?php else: ?>
                            <td class="list-blocks__empty"><span class="muted">—</span></td>
                        <?php endif; ?>
                        <td class="list-blocks__lesser"><?= $this->partial('partials/grower-name', ['id' => $plant->createdBy, 'name' => $plant->createdByName]) ?>, <?= $this->e($this->localDate($plant->createdAt)) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= $this->partial('partials/show-more', ['more' => $morePlants, 'moreLink' => $moreLink]) ?>
    <?php endif; ?>
</section>

<section class="card" id="<?= $this->e($moreLosses->name) ?>">
    <h2>Losses</h2>
    <p class="muted">
        Each entry is seedlings lost on a date, the earliest first. Entries cannot be changed once added.
        A Moderator can strike out a wrong entry: it stays listed, crossed out, and no longer counts.
    </p>
    <?php if ($losses === []): ?>
        <p class="muted">None recorded.</p>
    <?php else: ?>
        <div class="table-scroll">
            <?php // .list-blocks: on a phone each entry is a block, the strike-out form across its width (R2-7, D188). ?>
            <table class="table list-blocks">
                <thead>
                    <tr><th scope="col">Date</th><th scope="col">Lost</th><th scope="col">Note</th><th scope="col">Added by</th><th scope="col">Struck out</th></tr>
                </thead>
                <tbody>
                <?php foreach ($losses as $loss): ?>
                    <tr class="loss-row<?= $loss->isStruck() ? ' loss-row--struck' : '' ?>">
                        <td class="nowrap loss-row__value list-blocks__title"><?= $this->e($loss->date->format()) ?></td>
                        <td class="loss-row__value list-blocks__count" data-label="Lost"><?= $this->e(Text::number($loss->lost)) ?></td>
                        <td class="loss-row__value<?= $loss->note === null ? ' list-blocks__empty' : '' ?>"><?= $loss->note !== null ? $this->e($loss->note) : '<span class="muted">—</span>' ?></td>
                        <td data-label="Added by"><?= $this->e($loss->createdByName) ?>, <?= $this->e($this->localDate($loss->createdAt)) ?></td>
                        <?php // On a phone: the label only before a strike-out, the form alone, a dash left out. ?>
                        <td<?= $loss->isStruck() ? ' data-label="Struck out"' : (!$canStrike ? ' class="list-blocks__empty"' : '') ?>>
                            <?php if ($loss->isStruck()): ?>
                                <?= $this->e((string) $loss->struckByName) ?>, <?= $this->e($this->localDate($loss->struckAt)) ?>:
                                <?= $this->e((string) $loss->struckReason) ?>
                            <?php elseif ($canStrike): ?>
                                <form method="post" class="inline-form"
                                      action="<?= $this->e($this->url($growout->path() . '/losses/' . $loss->id . '/strike')) ?>">
                                    <?= $this->csrfField() ?>
                                    <label class="visually-hidden" for="strike-reason-<?= $this->e((string) $loss->id) ?>">Reason</label>
                                    <input type="text" name="reason" id="strike-reason-<?= $this->e((string) $loss->id) ?>"
                                           maxlength="<?= $noteMax ?>" required placeholder="Reason">
                                    <button type="submit" class="btn btn--outline">Strike out</button>
                                </form>
                            <?php else: ?>
                                <span class="muted">—</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= $this->partial('partials/show-more', ['more' => $moreLosses, 'moreLink' => $moreLink]) ?>
    <?php endif; ?>

    <?php if ($canEdit): ?>
        <h3>Record a loss</h3>
        <form method="post" action="<?= $this->e($this->url($growout->path() . '/losses')) ?>" class="form-stack">
            <?= $this->csrfField() ?>
            <fieldset class="form-field form-field__group">
                <legend>Date (required)</legend>
                <?= $this->partial('partials/partial-date-input', [
                    'name' => 'loss_date', 'id' => 'field-loss_date', 'value' => [],
                ]) ?>
            </fieldset>
            <?= $this->partial('partials/form-field', [
                'name' => 'lost', 'label' => 'Number lost', 'maxlength' => 7, 'required' => true,
            ]) ?>
            <?= $this->partial('partials/form-field', [
                'name' => 'note', 'label' => 'Note', 'help' => 'Optional, for example "damping off".', 'maxlength' => $noteMax,
            ]) ?>
            <?= $this->partial('partials/moderator-reason', ['needed' => $needsReason, 'id' => 'field-loss-reason']) ?>
            <button type="submit" class="btn">Record loss</button>
        </form>
    <?php endif; ?>
</section>

<?= $this->partial('partials/report-list', [
    'items' => $reports, 'addPath' => $reportAddPath, 'heading' => 'Notes and grow reports', 'more' => $moreReports, 'moreLink' => $moreLink,
    'intro' => 'How the batch is doing.',
]) ?>

<?= $this->partial('partials/correction-link', ['target' => \SarrSelectReg\Corrections\CorrectionTarget::Growout, 'id' => $growout->id, 'link' => $correctionLink]) ?>

<?= $this->partial('partials/history-link', ['kind' => \SarrSelectReg\Audit\LoggedKind::Growout, 'id' => $growout->id]) ?>
