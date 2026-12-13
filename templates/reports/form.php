<?php
/**
 * Add or edit a note or grow report, about a grower copy or a Growout.
 * A grow report also shows the owner's custom fields; a note does not.
 *
 * @var \SarrSelectReg\Core\View                             $this
 * @var \SarrSelectReg\Reports\Report|null                   $report     the one being edited, or null when adding
 * @var \SarrSelectReg\Reports\ReportKind                    $kind
 * @var string                                               $action     where the form is sent
 * @var string                                               $parentPath the page of the copy or Growout it is about
 * @var string                                               $about      what it is about, e.g. "GO-000004"
 * @var \SarrSelectReg\Collections\GrowerCopy|null           $copy       the collection record it is about, or null for a Growout
 * @var \SarrSelectReg\Users\User|null                        $currentUser (shared) the signed-in member, or null
 * @var array<string, mixed>                                 $old        built-in values in form shape
 * @var list<\SarrSelectReg\Fields\FieldDefinition>          $fields     empty for a note
 * @var array<int, list<\SarrSelectReg\Fields\OptionItem>>   $options
 * @var array<string, mixed>                                 $custom
 * @var array<string, string>                                $errors
 * @var string                                               $heading
 * @var bool                                                 $needsReason true when a Moderator or Admin edits someone else's entry
 */

use SarrSelectReg\Reports\ReportDetails;
use SarrSelectReg\Reports\ReportKind;
use SarrSelectReg\Reports\ReportService;
use SarrSelectReg\Reports\ReportVisibility;

$visibility = ReportVisibility::fromInput($old['visibility'] ?? null);

$isGrowReport = $kind === ReportKind::GrowReport;
?>
<?php // About a collection record: the trail of its other pages (R2-19). ?>
<?= $this->partial('partials/breadcrumb', ['crumbs' => $copy !== null
    ? \SarrSelectReg\Collections\CopyBreadcrumb::throughRecord($copy, $currentUser?->id)
    : [['label' => $about, 'path' => $parentPath]],
]) ?>
<h1><?= $this->e($heading) ?></h1>
<p class="muted">
    <?= $isGrowReport
        ? 'A grow report sums up how the plant or batch did over a season.'
        : 'A note is anything worth writing down, at any time.' ?>
</p>

<section class="card">
    <?= $this->partial('partials/form-message', [
        'message' => $errors === [] ? null : ($errors['form'] ?? 'Please fix the problems marked below.'),
    ]) ?>
    <form method="post" action="<?= $this->e($this->url($action)) ?>" class="form-stack">
        <?= $this->csrfField() ?>
        <?php if ($report === null): ?>
            <input type="hidden" name="kind" value="<?= $this->e($kind->slug()) ?>">
        <?php endif; ?>

        <fieldset class="form-field form-field__group<?= isset($errors['report_date']) ? ' has-error' : '' ?>">
            <legend><?= $isGrowReport ? 'Period it covers: from (required)' : 'Date it is about (required)' ?></legend>
            <?= $this->partial('partials/partial-date-input', [
                'name' => 'report_date', 'id' => 'field-report_date', 'value' => (array) ($old['report_date'] ?? []),
            ]) ?>
            <?php if (isset($errors['report_date'])): ?>
                <div class="form-field__error"><?= $this->e($errors['report_date']) ?></div>
            <?php endif; ?>
        </fieldset>

        <?php if ($isGrowReport): ?>
            <fieldset class="form-field form-field__group<?= isset($errors['report_end_date']) ? ' has-error' : '' ?>">
                <legend>To (optional)</legend>
                <div class="form-field__help">
                    Leave this empty when the date above says it all: "2026" alone means the whole of 2026,
                    "Jun 2026" the whole of June.
                </div>
                <?= $this->partial('partials/partial-date-input', [
                    'name' => 'report_end_date', 'id' => 'field-report_end_date', 'value' => (array) ($old['report_end_date'] ?? []),
                ]) ?>
                <?php if (isset($errors['report_end_date'])): ?>
                    <div class="form-field__error"><?= $this->e($errors['report_end_date']) ?></div>
                <?php endif; ?>
            </fieldset>
        <?php endif; ?>

        <div class="form-field<?= isset($errors['body']) ? ' has-error' : '' ?>">
            <label for="field-body"><?= $isGrowReport ? 'Text' : 'Note' ?></label>
            <?php if ($isGrowReport && $fields !== []): ?>
                <div class="form-field__help">Optional when the fields below say it all.</div>
            <?php endif; ?>
            <textarea id="field-body" name="body" rows="8" maxlength="<?= ReportDetails::BODY_MAX ?>"><?= $this->e((string) ($old['body'] ?? '')) ?></textarea>
            <?php if (isset($errors['body'])): ?>
                <div class="form-field__error"><?= $this->e($errors['body']) ?></div>
            <?php endif; ?>
        </div>

        <?= $this->partial('partials/custom-fields-form', [
            'fields' => $fields, 'options' => $options, 'input' => $custom, 'errors' => $errors,
        ]) ?>

        <fieldset class="form-field form-field__group<?= isset($errors['visibility']) ? ' has-error' : '' ?>">
            <legend>Who can read it</legend>
            <?php foreach (ReportVisibility::cases() as $choice): ?>
                <?php if ($needsReason && $choice === ReportVisibility::Draft) {
                    // A draft is its author's own choice (D58).
                    continue;
                } ?>
                <label class="form-field__check">
                    <input type="radio" name="visibility" value="<?= $this->e($choice->value) ?>" <?= $visibility === $choice ? 'checked' : '' ?>>
                    <?= $this->e($choice->label()) ?>:
                    <?= $this->e($needsReason ? str_replace(['Only you', 'you '], ['Only the author', 'the author '], $choice->description()) : $choice->description()) ?>
                </label>
            <?php endforeach; ?>
            <?php if (isset($errors['visibility'])): ?>
                <div class="form-field__error"><?= $this->e($errors['visibility']) ?></div>
            <?php endif; ?>
        </fieldset>

        <?php if ($needsReason): ?>
            <?= $this->partial('partials/form-field', [
                'name' => 'reason', 'label' => 'Reason for the change (required)', 'value' => (string) ($old['reason'] ?? ''),
                'help' => 'You are changing someone else\'s entry. The reason is kept in the change log.',
                'error' => $errors['reason'] ?? null, 'required' => true, 'maxlength' => ReportService::REASON_MAX,
            ]) ?>
        <?php endif; ?>

        <div class="button-row">
            <button type="submit" class="btn"><?= $report === null ? 'Add' : 'Save' ?></button>
            <a class="btn btn--outline" href="<?= $this->e($this->url($parentPath)) ?>">Cancel</a>
        </div>
    </form>
</section>

<?php if ($report !== null): ?>
<section class="card">
    <h2>Change the label</h2>
    <p class="muted">
        This is a <?= $this->e(strtolower($kind->label())) ?>. It can be made a <?= $this->e(strtolower($kind->other()->label())) ?> instead.
        <?= $isGrowReport
            ? 'A note is about one date and shows no extra fields: the "To" date is dropped, and the fields are hidden but kept.'
            : 'A grow report covers a period and shows the extra fields.' ?>
        Save any changes above first.
    </p>
    <form method="post" action="<?= $this->e($this->url('/reports/' . $report->id . '/kind')) ?>" class="form-stack">
        <?= $this->csrfField() ?>
        <input type="hidden" name="to" value="<?= $this->e($kind->other()->slug()) ?>">
        <?= $this->partial('partials/form-field', [
            'name' => 'note', 'label' => 'Why (required)', 'required' => true, 'maxlength' => ReportService::REASON_MAX,
            'help' => 'Kept in the change log.',
        ]) ?>
        <button type="submit" class="btn btn--outline">Make it a <?= $this->e(strtolower($kind->other()->label())) ?></button>
    </form>
</section>
<?php endif; ?>
