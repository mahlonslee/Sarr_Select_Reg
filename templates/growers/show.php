<?php
/**
 * One listed grower's own page: what they show of themselves, and the public
 * things under their name. Open to everyone.
 *
 * The lists hold only what each record's own page already shows with this
 * member's name on it (Growers\GrowerReader), the same for everyone. Inside a
 * public report, the grower, Moderators and Admins also see its private photos
 * and details, marked "private" ($seesPrivate), and the line under the numbers
 * says so to them. A section with nothing in it is left out.
 *
 * @var \SarrSelectReg\Core\View                       $this
 * @var \SarrSelectReg\Growers\GrowerListing           $grower
 * @var list<\SarrSelectReg\Growers\AddedRecord>       $records     the newest records they added
 * @var \SarrSelectReg\Core\ShowMore                   $moreRecords how many of them are shown, and how many there are
 * @var list<\SarrSelectReg\Collections\GrowerCopy>    $plants      the first plants they hold with their name shown
 * @var \SarrSelectReg\Core\ShowMore                   $morePlants
 * @var list<array<string, mixed>>                     $reports     their newest public notes and grow reports (ReportReader::latestUnderNameOf())
 * @var \SarrSelectReg\Core\ShowMore                   $moreReports
 * @var list<array<string, mixed>>                     $photos      their first public photos (PhotoSectionReader::topUnderNameOf())
 * @var \SarrSelectReg\Core\ShowMore                   $morePhotos
 * @var array{path: string, query: array<string, scalar>} $moreLink what the "Show more" links start from (partials/show-more.php)
 * @var bool                                           $isOwnPage   the viewer is this grower
 * @var bool                                           $seesPrivate the viewer is this grower, a Moderator or an Admin
 */

use SarrSelectReg\Core\Text;
?>
<?= $this->partial('partials/breadcrumb', ['crumbs' => [
    ['label' => 'Growers', 'path' => '/growers'],
]]) ?>
<h1><?= $this->e($grower->displayName) ?></h1>

<section class="card">
    <dl class="facts">
        <?php if ($grower->growingZone !== null): ?>
            <dt>Growing zone</dt>
            <dd><?= $this->e($grower->growingZone) ?></dd>
        <?php endif; ?>
        <?php if ($grower->location !== null): ?>
            <dt>Where they grow</dt>
            <dd><?= $this->e($grower->location) ?></dd>
        <?php endif; ?>
        <dt>Joined</dt>
        <dd><?= $this->e($grower->joinedMonth()) ?></dd>
        <dt>Records added</dt>
        <dd><?= $this->e(Text::number($grower->records)) ?></dd>
        <dt>Plants held</dt>
        <dd><?= $this->e(Text::number($grower->holdings)) ?></dd>
        <dt>Reports</dt>
        <dd><?= $this->e(Text::number($grower->reports)) ?></dd>
        <dt>Photos</dt>
        <dd><?= $this->e(Text::number($grower->photos)) ?></dd>
    </dl>
    <p class="muted small">
        Counted and listed here: the crosses, Growouts and plant records this member added, the plants they hold
        with their name shown, and their public reports and photos. Reports and photos about a plant they no
        longer hold are listed but not counted.
        <?php if ($seesPrivate): ?>
            Private photos and details inside these reports are shown only to <?= $isOwnPage ? 'you' : 'this member' ?>,
            Moderators and Admins, marked "private".
        <?php else: ?>
            Nothing private is shown.
        <?php endif; ?>
    </p>
</section>

<?php if ($records !== []): ?>
    <section class="card" id="<?= $this->e($moreRecords->name) ?>">
        <h2>Records added</h2>
        <p class="muted">The crosses, Growouts and plant records this member entered, newest first.</p>
        <div class="table-scroll">
            <?php // .list-blocks: on a phone each record is a block, its ID first (R2-7, D188). ?>
            <table class="table list-blocks">
                <thead>
                    <tr><th scope="col">Kind</th><th scope="col">ID</th><th scope="col">What</th><th scope="col">Added</th></tr>
                </thead>
                <tbody>
                <?php foreach ($records as $record): ?>
                    <tr>
                        <td class="nowrap"><?= $this->e($record->kind->label()) ?></td>
                        <td class="nowrap list-blocks__title"><a href="<?= $this->e($this->url($record->path())) ?>"><?= $this->e($record->code()) ?></a></td>
                        <td<?= $record->description === null ? ' class="list-blocks__empty"' : '' ?>><?= $record->description !== null ? $this->e($record->description) : '<span class="muted">—</span>' ?></td>
                        <td class="nowrap" data-label="Added"><?= $this->e($this->localDate($record->createdAt)) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= $this->partial('partials/show-more', ['more' => $moreRecords, 'moreLink' => $moreLink]) ?>
    </section>
<?php endif; ?>

<?php if ($plants !== []): ?>
    <section class="card" id="<?= $this->e($morePlants->name) ?>">
        <h2>Plants held</h2>
        <p class="muted">The plants this member grows now and shows their name on, by plant ID.</p>
        <div class="table-scroll">
            <?php // .list-blocks: on a phone each plant is a block, "Their record" beside its ID (R2-7, D188). ?>
            <table class="table list-blocks">
                <thead>
                    <tr><th scope="col">Plant</th><th scope="col">Name</th><th scope="col">Stage</th><th scope="col">In their collection</th></tr>
                </thead>
                <tbody>
                <?php foreach ($plants as $copy): ?>
                    <tr>
                        <td class="nowrap list-blocks__title"><a href="<?= $this->e($this->url($copy->plantPath())) ?>"><?= $this->e($copy->plantCode()) ?></a></td>
                        <td<?= $copy->plantName === null ? ' class="list-blocks__empty"' : '' ?>><?= $copy->plantName !== null ? $this->e($copy->plantName) : '<span class="muted">—</span>' ?></td>
                        <td><span class="stage-pill stage-pill--<?= $copy->plantStage->rank() ?>"><?= $this->e($copy->plantStage->label()) ?></span></td>
                        <td class="nowrap list-blocks__main"><a href="<?= $this->e($this->url($copy->path())) ?>" aria-label="Their record of <?= $this->e($copy->plantCode()) ?>">Their record</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= $this->partial('partials/show-more', ['more' => $morePlants, 'moreLink' => $moreLink]) ?>
    </section>
<?php endif; ?>

<?php if ($reports !== []): ?>
    <?= $this->partial('partials/report-list', [
        'items' => $reports, 'heading' => 'Notes and grow reports', 'linkSubject' => true,
        'more' => $moreReports, 'moreLink' => $moreLink,
        'intro' => 'Their public notes and grow reports, newest first, each with the record it is about.',
    ]) ?>
<?php endif; ?>

<?php if ($photos !== []): ?>
    <?= $this->partial('partials/photo-strip', [
        'items' => $photos, 'heading' => 'Photos', 'linkSubject' => true, 'more' => $morePhotos, 'moreLink' => $moreLink,
        'intro' => 'Their public photos, the most voted first, each with the plant or Growout it shows.',
    ]) ?>
<?php endif; ?>
