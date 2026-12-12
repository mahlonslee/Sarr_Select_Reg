<?php
/**
 * Add or edit a Growout: who grew it, when it was sown, how many seeds and
 * seedlings, then the owner's custom fields.
 *
 * @var \SarrSelectReg\Core\View                             $this
 * @var \SarrSelectReg\Crosses\DirectionalCross              $directionalCross
 * @var \SarrSelectReg\Crosses\SeedCross                     $seedCross
 * @var \SarrSelectReg\Crosses\Growout|null                  $growout     null when adding
 * @var string                                               $memberName  who "grower member" means
 * @var array<string, mixed>                                 $old         built-in values in form shape
 * @var list<\SarrSelectReg\Fields\FieldDefinition>          $fields
 * @var array<int, list<\SarrSelectReg\Fields\OptionItem>>   $options
 * @var array<string, mixed>                                 $custom
 * @var array<string, string>                                $errors
 * @var bool                                                 $needsReason true for a Moderator or Admin changing someone else's record (D61)
 * @var \SarrSelectReg\Corrections\CorrectionSuggestion|null $correction optional: the suggested correction being made ("Make this change", D162)
 */

use SarrSelectReg\Crosses\GrowoutService;

$action = $growout === null ? $seedCross->path() . '/growouts/new' : $growout->path() . '/edit';
$cancel = $growout === null ? $seedCross->path() : $growout->path();
$byOther = ($old['grower'] ?? '') === GrowoutService::GROWER_OTHER;
?>
<p class="breadcrumb">
    <a href="<?= $this->e($this->url('/crosses')) ?>">Crosses</a> ›
    <a href="<?= $this->e($this->url($directionalCross->path())) ?>"><?= $this->e($directionalCross->code()) ?></a> ›
    <a href="<?= $this->e($this->url($seedCross->path())) ?>"><?= $this->e($seedCross->code()) ?></a> ›
    <?php if ($growout !== null): ?>
        <a href="<?= $this->e($this->url($growout->path())) ?>"><?= $this->e($growout->code()) ?></a> ›
    <?php endif; ?>
</p>
<h1><?= $growout === null ? 'Add a Growout' : 'Edit ' . $this->e($growout->code()) ?></h1>
<?= $this->partial('partials/correction-banner', ['suggestion' => $correction ?? null]) ?>
<p class="muted">
    Under <?= $this->e($seedCross->code()) ?>: <?= $this->e($directionalCross->title()) ?>.
    One Growout is one person's sowing of this seed; sowing it again in another year is a new Growout.
</p>

<section class="card">
    <?= $this->partial('partials/form-message', [
        'message' => $errors === [] ? null : 'Please fix the problems marked below.',
    ]) ?>
    <form method="post" action="<?= $this->e($this->url($action, isset($correction) ? ['suggestion' => $correction->id] : [])) ?>" class="form-stack">
        <?= $this->csrfField() ?>

        <fieldset class="form-field form-field__group<?= isset($errors['grower_name']) ? ' has-error' : '' ?>">
            <legend>Grower</legend>
            <label class="form-field__check">
                <input type="radio" name="grower" value="<?= GrowoutService::GROWER_MEMBER ?>" <?= $byOther ? '' : 'checked' ?>>
                <?= $this->e($memberName) ?><?= $growout === null ? ' (you)' : '' ?>
            </label>
            <label class="form-field__check">
                <input type="radio" name="grower" value="<?= GrowoutService::GROWER_OTHER ?>" <?= $byOther ? 'checked' : '' ?>>
                Someone else:
            </label>
            <label class="visually-hidden" for="field-grower_name">Name of the person who grew the seed</label>
            <input type="text" id="field-grower_name" name="grower_name" value="<?= $this->e((string) ($old['grower_name'] ?? '')) ?>"
                   maxlength="<?= GrowoutService::GROWER_NAME_MAX ?>" placeholder="Their name">
            <?php if (isset($errors['grower_name'])): ?>
                <div class="form-field__error"><?= $this->e($errors['grower_name']) ?></div>
            <?php endif; ?>
        </fieldset>

        <fieldset class="form-field form-field__group<?= isset($errors['sown_date']) ? ' has-error' : '' ?>">
            <legend>Sown date (required)</legend>
            <?= $this->partial('partials/partial-date-input', [
                'name' => 'sown_date', 'id' => 'field-sown_date', 'value' => (array) ($old['sown_date'] ?? []),
            ]) ?>
            <?php if (isset($errors['sown_date'])): ?>
                <div class="form-field__error"><?= $this->e($errors['sown_date']) ?></div>
            <?php endif; ?>
        </fieldset>

        <?= $this->partial('partials/form-field', [
            'name' => 'seeds_sown', 'label' => 'Seeds sown', 'value' => (string) ($old['seeds_sown'] ?? ''),
            'help' => 'Leave empty if not counted.', 'error' => $errors['seeds_sown'] ?? null, 'maxlength' => 7,
        ]) ?>

        <?= $this->partial('partials/form-field', [
            'name' => 'germinated', 'label' => 'Germinated', 'value' => (string) ($old['germinated'] ?? ''),
            'help' => 'How many seedlings came up. Leave empty if not counted.', 'error' => $errors['germinated'] ?? null, 'maxlength' => 7,
        ]) ?>

        <?= $this->partial('partials/custom-fields-form', [
            'fields' => $fields, 'options' => $options, 'input' => $custom, 'errors' => $errors,
        ]) ?>

        <?= $this->partial('partials/moderator-reason', [
            'needed' => $needsReason, 'value' => (string) ($old['reason'] ?? ''), 'error' => $errors['reason'] ?? null,
        ]) ?>

        <div class="button-row">
            <button type="submit" class="btn"><?= $growout === null ? 'Add growout' : 'Save' ?></button>
            <a class="btn btn--outline" href="<?= $this->e($this->url($cancel)) ?>">Cancel</a>
        </div>
    </form>
</section>
