<?php
/**
 * Add or edit a Seed Cross: who made it, when, the harvest and seed count,
 * then the owner's custom fields.
 *
 * @var \SarrSelectReg\Core\View                             $this
 * @var \SarrSelectReg\Crosses\DirectionalCross              $directionalCross
 * @var \SarrSelectReg\Crosses\SeedCross|null                $seedCross   null when adding
 * @var string                                               $memberName  who "made by member" means
 * @var array<string, mixed>                                 $old         built-in values in form shape
 * @var list<\SarrSelectReg\Fields\FieldDefinition>          $fields
 * @var array<int, list<\SarrSelectReg\Fields\OptionItem>>   $options
 * @var array<string, mixed>                                 $custom
 * @var array<string, string>                                $errors
 * @var bool                                                 $needsReason true for a Moderator or Admin changing someone else's record (D61)
 * @var \SarrSelectReg\Corrections\CorrectionSuggestion|null $correction optional: the suggested correction being made ("Make this change", D162)
 */

use SarrSelectReg\Crosses\SeedCrossService;

$action = $seedCross === null ? $directionalCross->path() . '/seed-crosses/new' : $seedCross->path() . '/edit';
$cancel = $seedCross === null ? $directionalCross->path() : $seedCross->path();
$byOther = ($old['made_by'] ?? '') === SeedCrossService::MADE_BY_OTHER;
?>
<p class="breadcrumb">
    <a href="<?= $this->e($this->url('/crosses')) ?>">Crosses</a> ›
    <a href="<?= $this->e($this->url($directionalCross->path())) ?>"><?= $this->e($directionalCross->code()) ?></a> ›
    <?php if ($seedCross !== null): ?>
        <a href="<?= $this->e($this->url($seedCross->path())) ?>"><?= $this->e($seedCross->code()) ?></a> ›
    <?php endif; ?>
</p>
<h1><?= $seedCross === null ? 'Add a Seed Cross' : 'Edit ' . $this->e($seedCross->code()) ?></h1>
<?= $this->partial('partials/correction-banner', ['suggestion' => $correction ?? null]) ?>
<p class="muted">
    Under <?= $this->e($directionalCross->code()) ?>: <?= $this->e($directionalCross->title()) ?>.
    One Seed Cross is one person's cross on one occasion; the same cross made again in another year is a new Seed Cross.
</p>

<section class="card">
    <?= $this->partial('partials/form-message', [
        'message' => $errors === [] ? null : 'Please fix the problems marked below.',
    ]) ?>
    <form method="post" action="<?= $this->e($this->url($action, isset($correction) ? ['suggestion' => $correction->id] : [])) ?>" class="form-stack">
        <?= $this->csrfField() ?>

        <fieldset class="form-field form-field__group<?= isset($errors['made_by_name']) || isset($errors['made_by']) ? ' has-error' : '' ?>">
            <legend>Made by</legend>
            <?php if (isset($errors['made_by'])): ?>
                <div class="form-field__error"><?= $this->e($errors['made_by']) ?></div>
            <?php endif; ?>
            <label class="form-field__check">
                <input type="radio" name="made_by" value="<?= SeedCrossService::MADE_BY_MEMBER ?>" <?= $byOther ? '' : 'checked' ?>>
                <?= $this->e($memberName) ?><?= $seedCross === null ? ' (you)' : '' ?>
            </label>
            <label class="form-field__check">
                <input type="radio" name="made_by" value="<?= SeedCrossService::MADE_BY_OTHER ?>" <?= $byOther ? 'checked' : '' ?>>
                Someone else:
            </label>
            <label class="visually-hidden" for="field-made_by_name">Name of the person who made the cross</label>
            <input type="text" id="field-made_by_name" name="made_by_name" value="<?= $this->e((string) ($old['made_by_name'] ?? '')) ?>"
                   maxlength="<?= SeedCrossService::MAKER_NAME_MAX ?>" placeholder="Their name">
            <?php if (isset($errors['made_by_name'])): ?>
                <div class="form-field__error"><?= $this->e($errors['made_by_name']) ?></div>
            <?php endif; ?>
        </fieldset>

        <fieldset class="form-field form-field__group<?= isset($errors['cross_date']) ? ' has-error' : '' ?>">
            <legend>Cross date (required)</legend>
            <?= $this->partial('partials/partial-date-input', [
                'name' => 'cross_date', 'id' => 'field-cross_date', 'value' => (array) ($old['cross_date'] ?? []),
            ]) ?>
            <?php if (isset($errors['cross_date'])): ?>
                <div class="form-field__error"><?= $this->e($errors['cross_date']) ?></div>
            <?php endif; ?>
        </fieldset>

        <fieldset class="form-field form-field__group<?= isset($errors['harvest_date']) ? ' has-error' : '' ?>">
            <legend>Seed harvest date</legend>
            <?= $this->partial('partials/partial-date-input', [
                'name' => 'harvest_date', 'id' => 'field-harvest_date', 'value' => (array) ($old['harvest_date'] ?? []),
            ]) ?>
            <?php if (isset($errors['harvest_date'])): ?>
                <div class="form-field__error"><?= $this->e($errors['harvest_date']) ?></div>
            <?php endif; ?>
        </fieldset>

        <?= $this->partial('partials/form-field', [
            'name' => 'seed_count', 'label' => 'Seeds harvested', 'value' => (string) ($old['seed_count'] ?? ''),
            'help' => 'Leave empty if not counted.', 'error' => $errors['seed_count'] ?? null, 'maxlength' => 7,
        ]) ?>

        <?= $this->partial('partials/custom-fields-form', [
            'fields' => $fields, 'options' => $options, 'input' => $custom, 'errors' => $errors,
        ]) ?>

        <?= $this->partial('partials/moderator-reason', [
            'needed' => $needsReason, 'value' => (string) ($old['reason'] ?? ''), 'error' => $errors['reason'] ?? null,
        ]) ?>

        <div class="button-row">
            <button type="submit" class="btn"><?= $seedCross === null ? 'Add seed cross' : 'Save' ?></button>
            <a class="btn btn--outline" href="<?= $this->e($this->url($cancel)) ?>">Cancel</a>
        </div>
    </form>
</section>
