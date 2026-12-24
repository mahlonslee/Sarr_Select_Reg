<?php
/**
 * A list of notes and grow reports, newest first, as a card section. Used on
 * the grower copy page, the Growout page and the plant page.
 *
 * Build $items with ReportReader::visibleTo(), which already leaves out what
 * the viewer may not read. An author's name links to their own page
 * (partials/grower-name) unless the entry is about a holding that hides its
 * name, which only its author and Moderators see named; anyone else reads
 * "name hidden", as under the photos (D182, D189). Each entry's photos sit
 * in one row that scrolls sideways (partials/photo-thumbs.php, D189).
 *
 * @var \SarrSelectReg\Core\View $this
 * @var list<array{report: \SarrSelectReg\Reports\Report, customRows: list<array{section: ?string, label: string, value: string, is_public: bool}>, canEdit: bool, canStrike: bool, author: ?string, photos?: list<array<string, mixed>>, photoAddPath?: ?string}> $items
 *      'photos' and 'photoAddPath' are added by PhotoReader::withReportPhotos().
 * @var string      $heading    the section's heading
 * @var string|null $intro      optional line under the heading
 * @var string|null $addPath    where the viewer adds one (".../reports/new"), or null when they may not
 * @var bool        $linkCopy   optional: true on the plant page, to link each entry to the copy it is about
 * @var bool        $linkSubject optional: true on a grower's page, to link each entry to the record it is about
 * @var \SarrSelectReg\Core\ShowMore|null $more optional: for a section that shows its newest entries only;
 *      $items then holds those, and $moreLink is needed too
 * @var array{path: string, query: array<string, scalar>} $moreLink with $more only: see partials/show-more.php
 */

use SarrSelectReg\Reports\ReportKind;
use SarrSelectReg\Reports\ReportService;

$intro ??= null;
$addPath ??= null;
$linkCopy ??= false;
$linkSubject ??= false;
$more ??= null;
?>
<section class="card"<?= $more !== null ? ' id="' . $this->e($more->name) . '"' : '' ?>>
    <div class="card__header">
        <h2><?= $this->e($heading) ?></h2>
        <?php if ($addPath !== null): ?>
            <span class="button-row">
                <a class="btn btn--small" href="<?= $this->e($this->url($addPath)) ?>">Add a note</a>
                <a class="btn btn--small btn--outline" href="<?= $this->e($this->url($addPath, ['kind' => ReportKind::GrowReport->slug()])) ?>">Add a grow report</a>
            </span>
        <?php endif; ?>
    </div>
    <?php if ($intro !== null): ?>
        <p class="muted"><?= $this->e($intro) ?></p>
    <?php endif; ?>
    <?php if ($items === []): ?>
        <p class="muted">None yet.</p>
    <?php endif; ?>

    <?php foreach ($items as $item): ?>
        <?php $report = $item['report']; ?>
        <article class="report<?= $report->isStruck() ? ' report--struck' : '' ?>" id="report-<?= $report->id ?>">
            <p class="report__meta">
                <strong><?= $this->e($report->kind->label()) ?></strong>
                · <?= $this->e($report->period()) ?>
                · <?php if ($item['author'] === null): ?><span class="muted">name hidden</span><?php elseif ($report->holderShown): ?><?= $this->partial('partials/grower-name', ['id' => $report->createdBy, 'name' => $item['author']]) ?><?php else: ?><?= $this->e($item['author']) ?><?php endif; ?>

                <?php if ($linkSubject): ?>
                    · about <a href="<?= $this->e($this->url($report->parentPath())) ?>"><?= $this->e($report->subjectCode()) ?></a>
                <?php endif; ?>
                <?php if ($linkCopy && $report->isAboutCopy()): ?>
                    · <a href="<?= $this->e($this->url($report->parentPath())) ?>">their record of this plant</a>
                <?php endif; ?>
                <?php if (!$report->isPublic()): ?>
                    · <span class="muted"><?= $report->isDraft() ? 'draft, only you see it' : 'private' ?></span>
                <?php endif; ?>
                <?php if ($item['canEdit']): ?>
                    · <a href="<?= $this->e($this->url($report->editPath())) ?>">Edit</a>
                <?php endif; ?>
            </p>
            <?php if ($report->isStruck()): ?>
                <p class="report__struck-note">
                    Struck out by <?= $this->e((string) $report->struckByName) ?>, <?= $this->e($this->localDate($report->struckAt)) ?>:
                    <?= $this->e((string) $report->struckReason) ?>.
                    Only the author, Moderators and Admins see this entry.
                </p>
            <?php endif; ?>
            <?php if ($report->body !== null): ?>
                <p class="report__body preserve-lines"><?= $this->e($report->body) ?></p>
            <?php endif; ?>
            <?php if ($item['customRows'] !== []): ?>
                <?= $this->partial('partials/custom-fields-display', ['rows' => $item['customRows']]) ?>
            <?php endif; ?>
            <?= $this->partial('partials/photo-thumbs', ['items' => $item['photos'] ?? [], 'oneRow' => true]) ?>
            <?php if (($item['photoAddPath'] ?? null) !== null): ?>
                <p class="small"><a href="<?= $this->e($this->url($item['photoAddPath'])) ?>">Add photos to this <?= $this->e(strtolower($report->kind->label())) ?></a></p>
            <?php endif; ?>
            <?php if ($item['canStrike']): ?>
                <details class="block-form">
                    <summary>Strike out…</summary>
                    <form method="post" action="<?= $this->e($this->url('/reports/' . $report->id . '/strike')) ?>">
                        <?= $this->csrfField() ?>
                        <?= $this->partial('partials/form-field', [
                            'name' => 'reason', 'id' => 'field-strike-reason-' . $report->id, 'label' => 'Reason (required)',
                            'required' => true, 'maxlength' => ReportService::REASON_MAX,
                            'help' => 'It stays on record, hidden from everyone but its author, Moderators and Admins.',
                        ]) ?>
                        <button type="submit" class="btn btn--small btn--outline">Strike out</button>
                    </form>
                </details>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
    <?php if ($more !== null): ?>
        <?= $this->partial('partials/show-more', ['more' => $more, 'moreLink' => $moreLink]) ?>
    <?php endif; ?>
</section>
