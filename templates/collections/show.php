<?php
/**
 * One grower copy: a plant in one member's collection, with the clones listed
 * in it. Everyone can open it; the holder is named only when they allow it.
 *
 * @var \SarrSelectReg\Core\View                          $this
 * @var \SarrSelectReg\Collections\GrowerCopy             $copy
 * @var \SarrSelectReg\Plants\Plant                       $plant
 * @var \SarrSelectReg\Collections\ReceivedAs              $receivedAs the words of each "Received as" choice
 * @var list<\SarrSelectReg\Collections\GrowerCopyClone>  $clones     in the order they were added
 * @var list<array{receipt: \SarrSelectReg\Collections\LaterReceipt, source: ?string}> $receipts its later receipts by date, each source as this viewer may read it
 * @var list<array{section: ?string, label: string, value: string, is_public: bool}> $customRows
 * @var bool                                              $canManage  the holder, a Moderator or an Admin
 * @var bool                                              $showEndedNotes the note typed when it was ended: signed-in members only (D161 point 7)
 * @var bool                                              $needsReason true for a Moderator or Admin on someone else's copy (D61)
 * @var bool                                              $showHolder false: the holder keeps their name private
 * @var string|null                                       $receivedFrom who it came from, as this viewer may read it (GrowerCopyReader::sourceShownTo())
 * @var list<array<string, mixed>>                        $reports       its newest notes and grow reports (ReportReader::latestForCopy())
 * @var \SarrSelectReg\Core\ShowMore                      $moreReports   how many of them are shown, and how many there are
 * @var string|null                                       $reportAddPath where the viewer adds one, or null
 * @var list<array<string, mixed>>                        $photos        the first of the copy's own photos (PhotoSectionReader::topOfCopy())
 * @var \SarrSelectReg\Core\ShowMore                      $morePhotos
 * @var array{path: string, query: array<string, scalar>} $moreLink      what the "Show more" links start from (partials/show-more.php)
 * @var string|null                                       $photoAddPath  where the viewer adds photos, or null
 * @var \SarrSelectReg\Users\User|null                    $currentUser   (shared) the signed-in member, or null
 */

use SarrSelectReg\Collections\CopyBreadcrumb;
use SarrSelectReg\Collections\GrowerCopyCloneService;
use SarrSelectReg\Collections\GrowerCopyDetails;
use SarrSelectReg\Core\Text;

$notRecorded = '<span class="muted">Not recorded</span>';
?>
<?php // The same trail as the pages under this record, without the record itself (R2-19). ?>
<?= $this->partial('partials/breadcrumb', ['crumbs' => CopyBreadcrumb::toRecord($copy, $currentUser?->id)]) ?>
<div class="card__header">
    <h1>
        <?= $this->e($plant->code()) ?><?= $plant->name !== null ? ' · ' . $this->e($plant->name) : '' ?>
        <span class="muted">in <?= $showHolder ? $this->e($copy->holderName) . '’s' : 'a member’s' ?> collection</span>
    </h1>
    <?php if ($canManage): ?>
        <a class="btn btn--outline" href="<?= $this->e($this->url($copy->path() . '/edit')) ?>">Edit</a>
    <?php endif; ?>
</div>

<section class="card">
    <dl class="facts">
        <dt>Plant</dt>
        <dd>
            <a href="<?= $this->e($this->url($plant->path())) ?>"><?= $this->e($plant->code()) ?></a>
            <?= $plant->name !== null ? $this->e($plant->name) : '' ?>
            <span class="stage-pill stage-pill--<?= $plant->stage->rank() ?>"><?= $this->e($plant->stage->label()) ?></span>
        </dd>
        <dt>Held by</dt>
        <dd>
            <?php if ($showHolder): ?>
                <?php // A holding that hides its name is shown to its holder and to Moderators only: it never links to the grower's page. ?>
                <?= $copy->showHolder ? $this->partial('partials/grower-name', ['id' => $copy->userId, 'name' => $copy->holderName]) : $this->e($copy->holderName) ?>
                <?= $copy->showHolder ? '' : '<span class="muted small">(name not shown to others)</span>' ?>
            <?php else: ?>
                <span class="muted">A member who does not show their name</span>
            <?php endif; ?>
        </dd>
        <dt>Status</dt>
        <dd>
            <?php if ($copy->isGrowing()): ?>
                Growing
            <?php else: ?>
                No longer held, <?= $this->e($copy->endedDate->format()) ?><?= $showEndedNotes && $copy->endedNote !== null ? ': ' . $this->e($copy->endedNote) : '' ?>
            <?php endif; ?>
        </dd>
        <dt>Acquired</dt>
        <dd><?= $copy->acquiredDate !== null ? $this->e($copy->acquiredDate->format()) : '<span class="muted">Not recorded</span>' ?></dd>
        <dt>Received from</dt>
        <dd>
            <?= $receivedFrom !== null ? $this->e($receivedFrom) : '<span class="muted">Not recorded</span>' ?>
            <?php if ($canManage && $copy->receivedFrom() !== null): ?>
                <span class="muted small">(<?= $copy->showSource && $copy->showHolder ? 'shown to everyone' : 'not shown to others' ?>)</span>
            <?php endif; ?>
        </dd>
        <dt>Received as</dt>
        <dd><?= $copy->receivedAs !== null ? $this->e($receivedAs->label($copy->receivedAs)) : '<span class="muted">Not recorded</span>' ?></dd>
        <dt>Number received</dt>
        <dd><?= $copy->numberReceived !== null ? $this->e(Text::number($copy->numberReceived)) : '<span class="muted">Not recorded</span>' ?></dd>
        <dt>Added</dt>
        <dd><?= $this->e($this->localDate($copy->createdAt)) ?></dd>
    </dl>

    <?php if ($customRows !== []): ?>
        <?= $this->partial('partials/custom-fields-display', ['rows' => $customRows]) ?>
    <?php endif; ?>
</section>

<?php if ($receipts !== [] || $canManage): ?>
<section class="card" id="receipts">
    <div class="card__header">
        <h2>Later receipts</h2>
        <?php if ($canManage): ?>
            <a class="btn btn--outline" href="<?= $this->e($this->url($copy->path() . '/receipts/new')) ?>">Add a later receipt</a>
        <?php endif; ?>
    </div>
    <p class="muted">
        More of the same plant that arrived later, such as a second division from another grower. The date and
        source above are the first receipt.
    </p>
    <?php if ($receipts === []): ?>
        <p class="muted">None recorded.</p>
    <?php else: ?>
        <div class="table-scroll">
            <?php // .table--stack: on a phone each receipt is a block, so its buttons get the full width. ?>
            <table class="table table--stack">
                <thead>
                    <tr><th scope="col">Received</th><th scope="col">Received as</th><th scope="col">Number</th><th scope="col">From</th><?= $canManage ? '<th scope="col"><span class="visually-hidden">Change</span></th>' : '' ?></tr>
                </thead>
                <tbody>
                <?php foreach ($receipts as ['receipt' => $receipt, 'source' => $source]): ?>
                    <tr>
                        <td><?= $receipt->receivedDate !== null ? $this->e($receipt->receivedDate->format()) : $notRecorded ?></td>
                        <td><?= $receipt->receivedAs !== null ? $this->e($receivedAs->label($receipt->receivedAs)) : $notRecorded ?></td>
                        <td><?= $receipt->numberReceived !== null ? $this->e(Text::number($receipt->numberReceived)) : $notRecorded ?></td>
                        <td>
                            <?= $source !== null ? $this->e($source) : $notRecorded ?>
                            <?php if ($canManage && $receipt->receivedFrom() !== null): ?>
                                <span class="muted small">(<?= $receipt->showSource && $copy->showHolder ? 'shown to everyone' : 'not shown to others' ?>)</span>
                            <?php endif; ?>
                        </td>
                        <?php if ($canManage): ?>
                            <td class="table__actions">
                                <a class="btn btn--small btn--outline" href="<?= $this->e($this->url($receipt->path() . '/edit')) ?>">Change</a>
                                <details class="block-form">
                                    <summary>Take off…</summary>
                                    <form method="post" action="<?= $this->e($this->url($receipt->path() . '/remove')) ?>">
                                        <?= $this->csrfField() ?>
                                        <p class="small">For a receipt entered by mistake. It stays in this record's history.</p>
                                        <?= $this->partial('partials/moderator-reason', ['needed' => $needsReason, 'id' => 'field-receipt-remove-reason-' . $receipt->id]) ?>
                                        <button type="submit" class="btn btn--small btn--outline">Take off this receipt</button>
                                    </form>
                                </details>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php endif; ?>

<section class="card">
    <h2>Clones</h2>
    <p class="muted">
        Divisions of this plant kept apart, such as one in the bog bed and one in a pot. Listing them is optional.
        When the last clone still growing is recorded as no longer held, so is the plant.
    </p>
    <?php if ($clones === []): ?>
        <p class="muted">None listed.</p>
    <?php else: ?>
        <div class="table-scroll">
            <?php // .table--stack: on a phone each clone is a block, so the status and its small forms get the full width. ?>
            <table class="table table--stack">
                <thead>
                    <tr><th scope="col">Label</th><th scope="col">Status</th><?= $canManage ? '<th scope="col"><span class="visually-hidden">Actions</span></th>' : '' ?></tr>
                </thead>
                <tbody>
                <?php foreach ($clones as $clone): ?>
                    <?php $clonePath = $copy->path() . '/clones/' . $clone->id; ?>
                    <tr<?= $clone->isGrowing() ? '' : ' class="is-retired"' ?>>
                        <td><?= $this->e($clone->label) ?></td>
                        <td>
                            <?php if ($clone->isGrowing()): ?>
                                Growing
                            <?php else: ?>
                                No longer held, <?= $this->e($clone->endedDate->format()) ?><?= $showEndedNotes && $clone->endedNote !== null ? ': ' . $this->e($clone->endedNote) : '' ?>
                            <?php endif; ?>
                        </td>
                        <?php if ($canManage): ?>
                            <td>
                                <?php if (!$copy->isGrowing()): ?>
                                    <span class="muted">—</span>
                                <?php elseif ($clone->isGrowing()): ?>
                                    <details class="block-form">
                                        <summary>Change label</summary>
                                        <form method="post" action="<?= $this->e($this->url($clonePath . '/edit')) ?>">
                                            <?= $this->csrfField() ?>
                                            <?= $this->partial('partials/form-field', [
                                                'name' => 'label', 'id' => 'field-clone-label-' . $clone->id, 'label' => 'Label',
                                                'value' => $clone->label, 'required' => true, 'maxlength' => GrowerCopyCloneService::LABEL_MAX,
                                            ]) ?>
                                            <?= $this->partial('partials/moderator-reason', ['needed' => $needsReason, 'id' => 'field-clone-label-reason-' . $clone->id]) ?>
                                            <button type="submit" class="btn btn--small">Save label</button>
                                        </form>
                                    </details>
                                    <details class="block-form">
                                        <summary>No longer held…</summary>
                                        <form method="post" action="<?= $this->e($this->url($clonePath . '/end')) ?>">
                                            <?= $this->csrfField() ?>
                                            <?= $this->partial('partials/partial-date-input', [
                                                'name' => 'ended_date', 'id' => 'field-clone-ended-' . $clone->id, 'value' => [],
                                            ]) ?>
                                            <?= $this->partial('partials/form-field', [
                                                'name' => 'ended_note', 'id' => 'field-clone-note-' . $clone->id, 'label' => 'Note (optional)',
                                                'maxlength' => GrowerCopyDetails::ENDED_NOTE_MAX,
                                            ]) ?>
                                            <?= $this->partial('partials/moderator-reason', ['needed' => $needsReason, 'id' => 'field-clone-end-reason-' . $clone->id]) ?>
                                            <button type="submit" class="btn btn--small btn--outline">Record</button>
                                        </form>
                                    </details>
                                <?php else: ?>
                                    <form method="post" action="<?= $this->e($this->url($clonePath . '/reopen')) ?>"<?= $needsReason ? '' : ' class="inline-form"' ?>>
                                        <?= $this->csrfField() ?>
                                        <?= $this->partial('partials/moderator-reason', ['needed' => $needsReason, 'id' => 'field-clone-reopen-reason-' . $clone->id]) ?>
                                        <button type="submit" class="btn btn--small btn--outline">Growing again</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <?php if ($canManage && $copy->isGrowing()): ?>
        <h3>List a clone</h3>
        <form method="post" action="<?= $this->e($this->url($copy->path() . '/clones')) ?>" class="form-stack">
            <?= $this->csrfField() ?>
            <?= $this->partial('partials/form-field', [
                'name' => 'label', 'label' => 'Label', 'required' => true, 'maxlength' => GrowerCopyCloneService::LABEL_MAX,
                'help' => 'Your own label, for example "bog bed" or "greenhouse pot 2".',
            ]) ?>
            <?= $this->partial('partials/moderator-reason', ['needed' => $needsReason, 'id' => 'field-clone-add-reason']) ?>
            <button type="submit" class="btn">Add clone</button>
        </form>
    <?php endif; ?>
</section>

<?= $this->partial('partials/photo-strip', [
    'items' => $photos, 'addPath' => $photoAddPath, 'heading' => 'Photos', 'more' => $morePhotos, 'moreLink' => $moreLink,
    'intro' => 'Of this plant in this collection. Photos that belong to a note or grow report are shown with it, below.',
]) ?>

<?= $this->partial('partials/report-list', [
    'items' => $reports, 'addPath' => $reportAddPath, 'heading' => 'Notes and grow reports', 'more' => $moreReports, 'moreLink' => $moreLink,
    'intro' => 'How this plant does in this collection.',
]) ?>

<?php if ($canManage): ?>
<section class="card">
    <?php if ($copy->isGrowing()): ?>
        <h2>No longer held</h2>
        <p class="muted">
            For a plant that died, was given away or sold. The record stays, with its history, but is no longer
            counted in "Held in N collections". It can be set back to growing later.
        </p>
        <form method="post" action="<?= $this->e($this->url($copy->path() . '/end')) ?>" class="form-stack">
            <?= $this->csrfField() ?>
            <fieldset class="form-field form-field__group">
                <legend>Date (required)</legend>
                <?= $this->partial('partials/partial-date-input', [
                    'name' => 'ended_date', 'id' => 'field-ended_date', 'value' => [],
                ]) ?>
            </fieldset>
            <?= $this->partial('partials/form-field', [
                'name' => 'ended_note', 'label' => 'Note (optional)', 'maxlength' => GrowerCopyDetails::ENDED_NOTE_MAX,
                'help' => 'For example "died over winter" or "given to a friend".',
            ]) ?>
            <?= $this->partial('partials/moderator-reason', ['needed' => $needsReason, 'id' => 'field-end-reason']) ?>
            <button type="submit" class="btn btn--outline">Record as no longer held</button>
        </form>
    <?php else: ?>
        <h2>Growing again</h2>
        <p class="muted">
            If this was recorded by mistake, or the plant is back in the collection, set it back to growing.
            The date and note above are kept in the site's change log.
        </p>
        <form method="post" action="<?= $this->e($this->url($copy->path() . '/reopen')) ?>" class="<?= $needsReason ? 'form-stack' : 'inline-form' ?>">
            <?= $this->csrfField() ?>
            <?= $this->partial('partials/moderator-reason', ['needed' => $needsReason, 'id' => 'field-reopen-reason']) ?>
            <button type="submit" class="btn btn--outline">Set back to growing</button>
        </form>
    <?php endif; ?>
</section>
<?php endif; ?>

<?= $this->partial('partials/history-link', ['kind' => \SarrSelectReg\Audit\LoggedKind::GrowerCopy, 'id' => $copy->id]) ?>
