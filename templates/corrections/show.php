<?php
/**
 * One suggested correction: the field, its value when suggested and now,
 * what was suggested and why, and what became of it (D162 (9a)). Seen only
 * by the suggester, the record's creator, Moderators and Admins (D162 (4a)).
 *
 * The record's creator and the Moderators decide here (D162 (5a)): "Make
 * this change" opens the record's own edit form with ?suggestion=<id>, and
 * saving a change there accepts it (AppliesCorrections), "Already corrected" accepts
 * it without a change, "Decline" needs a note. Only a Moderator or Admin
 * closes one as "not a correction".
 *
 * @var \SarrSelectReg\Core\View                        $this
 * @var \SarrSelectReg\Corrections\CorrectionSuggestion $suggestion
 * @var \SarrSelectReg\Corrections\CorrectionRecord     $record
 * @var string|null                                     $valueNow     the field's value now; null when the record no longer offers the field
 * @var array{name: string, at: string}|null            $changedSince who changed the record after the suggestion was made, and when
 * @var bool                                            $canWithdraw  the suggester, while it is open
 * @var bool                                            $canAccept    the creator or a Moderator who may decide it now
 * @var bool                                            $asModerator  true when this person decides as a Moderator or Admin
 * @var string                                          $failed       which form was refused ('accept', 'decline', 'close'), or ''
 * @var array{note: string}                             $old
 * @var array<string, string>                           $errors
 */
use SarrSelectReg\Corrections\CorrectionFields;
use SarrSelectReg\Corrections\CorrectionService;
use SarrSelectReg\Stages\RequestStatus;

$isOther = $suggestion->fieldKey === CorrectionFields::OTHER;
// The note box of each decision form: its own id, and the note and error kept only on the form that was refused.
$noteBox = function (string $form, string $label, string $help, bool $required) use ($failed, $old, $errors): string {
    $id = 'field-' . $form . '-note';
    $error = $failed === $form ? ($errors['note'] ?? null) : null;

    return '<div class="form-field' . ($error !== null ? ' has-error' : '') . '">'
        . '<label for="' . $id . '">' . $this->e($label) . '</label>'
        . '<div class="form-field__help" id="' . $id . '-help">' . $this->e($help) . '</div>'
        . '<textarea id="' . $id . '" name="note" rows="3" aria-describedby="' . $id . '-help"'
        . ' maxlength="' . CorrectionService::NOTE_MAX . '"' . ($required ? ' required' : '') . '>'
        . $this->e($failed === $form ? $old['note'] : '') . '</textarea>'
        . ($error !== null ? '<div class="form-field__error">' . $this->e($error) . '</div>' : '')
        . '</div>';
};
?>
<?php /* The list it was opened from, then this page (W3-31): a Moderator deciding it comes from Reviews. */ ?>
<p class="breadcrumb">
    <?php if ($asModerator): ?>
        <a href="<?= $this->e($this->url('/reviews')) ?>">Reviews</a> ›
    <?php else: ?>
        <a href="<?= $this->e($this->url('/my/suggestions')) ?>">My suggestions</a> ›
    <?php endif; ?>
    <span aria-current="page">Suggestion <?= $this->e((string) $suggestion->id) ?></span>
</p>
<h1>Suggested correction <?= $this->e((string) $suggestion->id) ?>: <?= $this->e($record->code()) ?></h1>

<section class="card">
    <dl class="facts">
        <dt>Record</dt>
        <dd>
            <a href="<?= $this->e($this->url($record->path())) ?>"><?= $this->e($record->label()) ?></a>
            <?php if ($record->isRemoved): ?><span class="muted">(this record has been removed)</span><?php endif; ?>
        </dd>
        <dt>Field</dt>
        <dd><?= $this->e($suggestion->fieldLabel) ?></dd>
        <?php if (!$isOther): ?>
            <dt>Was (when suggested)</dt>
            <dd class="preserve-lines"><?= $this->e($suggestion->valueThen === '' ? '(empty)' : $suggestion->valueThen) ?></dd>
            <dt>Is now</dt>
            <dd>
                <?php if ($valueNow === null): ?>
                    <span class="muted">The record no longer shows this field.</span>
                <?php else: ?>
                    <span class="preserve-lines"><?= $this->e($valueNow === '' ? '(empty)' : $valueNow) ?></span>
                <?php endif; ?>
            </dd>
        <?php endif; ?>
        <dt>Suggested</dt>
        <dd class="preserve-lines"><strong><?= $this->e($suggestion->suggestedValue) ?></strong></dd>
        <dt>Why</dt>
        <dd class="preserve-lines"><?= $this->e($suggestion->reason) ?></dd>
        <dt>Suggested by</dt>
        <dd><?= $this->e($suggestion->suggestedByName) ?>, <?= $this->e($this->localDate($suggestion->createdAt)) ?></dd>
        <dt>Status</dt>
        <dd>
            <strong><?= $this->e($suggestion->statusLabel()) ?></strong><?php if ($suggestion->decidedAt !== null): ?>,
                <?= $this->e($this->localDate($suggestion->decidedAt)) ?>
                <?php if ($suggestion->decidedByName !== null && $suggestion->status !== RequestStatus::Withdrawn): ?>
                    by <?= $this->e($suggestion->decidedByName) ?>
                <?php endif; ?>
            <?php endif; ?>
        </dd>
    </dl>
    <?php if ($changedSince !== null): ?>
        <p class="muted">
            The record was changed since this was suggested, by <?= $this->e($changedSince['name']) ?>,
            <?= $this->e($this->localDate($changedSince['at'])) ?>.
        </p>
    <?php endif; ?>

    <?php if ($suggestion->isCreatorDeclined()): ?>
        <h2>The record's creator declined it</h2>
        <p>
            <?= $this->e((string) $suggestion->creatorDeclinedByName) ?>, <?= $this->e($this->localDate($suggestion->creatorDeclinedAt)) ?>.
            <?php if ($suggestion->isOpen()): ?>
                <span class="muted">A Moderator may still make the change until <?= $this->e($this->localDate($suggestion->moderatorWindowEndsAt())) ?>; after that the decline stands.</span>
            <?php endif; ?>
        </p>
        <p class="preserve-lines"><?= $this->e((string) $suggestion->creatorNote) ?></p>
    <?php endif; ?>

    <?php if ($suggestion->decisionNote !== null && $suggestion->decisionNote !== ''): ?>
        <h2><?= $suggestion->status === RequestStatus::Closed ? 'Why it was closed' : 'The decision' ?></h2>
        <p class="preserve-lines"><?= $this->e($suggestion->decisionNote) ?></p>
    <?php endif; ?>

    <?php if ($canWithdraw): ?>
        <form method="post" action="<?= $this->e($this->url($suggestion->path() . '/withdraw')) ?>">
            <?= $this->csrfField() ?>
            <button type="submit" class="btn btn--outline">Withdraw my suggestion</button>
        </form>
    <?php endif; ?>
</section>

<?= $this->partial('partials/form-message', ['message' => $errors['form'] ?? null]) ?>
<?php if ($canAccept): ?>
    <section class="card">
        <h2>Decide</h2>
        <p class="muted">
            <?php if ($asModerator): ?>
                As a Moderator your decision is final. Your name and note are shown to the member who suggested it
                and to the record's creator.
            <?php else: ?>
                You added this record, so you may decide. If you decline, the Moderators may still make the change
                within <?= \SarrSelectReg\Corrections\CorrectionSuggestion::MODERATOR_WINDOW_DAYS ?> days.
            <?php endif; ?>
        </p>

        <h3>Make this change</h3>
        <p>
            <a class="btn" href="<?= $this->e($this->url($record->target->editPathOf($record->id), ['suggestion' => $suggestion->id])) ?>">Make this change</a>
            <span class="muted">Opens the record's own edit form, where every check of the record applies.</span>
        </p>

        <h3>Already corrected</h3>
        <form method="post" action="<?= $this->e($this->url($suggestion->path() . '/accept')) ?>" class="form-stack">
            <?= $this->csrfField() ?>
            <?= $noteBox('accept', 'Note (optional)', 'For when the record already says what was suggested.', false) ?>
            <button type="submit" class="btn btn--outline">Accept: already corrected</button>
        </form>

        <h3>Decline</h3>
        <form method="post" action="<?= $this->e($this->url($suggestion->path() . '/decline')) ?>" class="form-stack">
            <?= $this->csrfField() ?>
            <?= $noteBox('decline', 'Note (required)', 'Why the record is right as it is.', true) ?>
            <button type="submit" class="btn btn--outline">Decline</button>
        </form>

        <?php if ($asModerator): ?>
            <h3>Not a correction</h3>
            <form method="post" action="<?= $this->e($this->url($suggestion->path() . '/close')) ?>" class="form-stack">
                <?= $this->csrfField() ?>
                <?= $noteBox('close', 'Note (required)', 'For spam or misuse. The closing is logged.', true) ?>
                <button type="submit" class="btn btn--outline">Close as not a correction</button>
            </form>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?= $this->partial('partials/history-link', ['kind' => \SarrSelectReg\Audit\LoggedKind::CorrectionSuggestion, 'id' => $suggestion->id]) ?>
