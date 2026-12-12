<?php
/**
 * The boxes for a photo's details, shared by the upload form and the edit
 * form: caption, the date it was taken, which clone it shows, and privacy.
 *
 * @var \SarrSelectReg\Core\View $this
 * @var array<string, mixed>     $input   caption, taken_date[], clone_id, is_private
 * @var array<string, string>    $errors
 * @var list<\SarrSelectReg\Collections\GrowerCopyClone> $clones the clones listed in the grower copy; empty for none, or for a report or Growout
 * @var bool                     $several true on the upload form, where the details go on every photo sent
 */

use SarrSelectReg\Photos\PhotoDetails;

$several ??= false;
?>
<?= $this->partial('partials/form-field', [
    'name' => 'caption', 'label' => 'Caption (optional)', 'value' => (string) ($input['caption'] ?? ''),
    'maxlength' => PhotoDetails::CAPTION_MAX, 'error' => $errors['caption'] ?? null,
    'help' => $several ? 'Put on every photo you add now. You can change each one afterwards.' : null,
]) ?>

<fieldset class="form-field form-field__group<?= isset($errors['taken_date']) ? ' has-error' : '' ?>">
    <legend><?= $several ? 'When taken, for photos without a date of their own (optional)' : 'When taken (optional)' ?></legend>
    <div class="form-field__help">
        <?= $several
            ? 'For every photo whose own date box, under the file box above, is empty. The year alone, or the year and month, is enough. You can change each photo’s date afterwards.'
            : 'The year alone, or the year and month, is enough.' ?>
    </div>
    <?= $this->partial('partials/partial-date-input', [
        'name' => 'taken_date', 'id' => 'field-taken_date', 'value' => (array) ($input['taken_date'] ?? []),
    ]) ?>
    <?php if (isset($errors['taken_date'])): ?>
        <div class="form-field__error"><?= $this->e($errors['taken_date']) ?></div>
    <?php endif; ?>
</fieldset>

<?php if ($clones !== []): ?>
    <div class="form-field<?= isset($errors['clone_id']) ? ' has-error' : '' ?>">
        <label for="field-clone_id">Which clone it shows (optional)</label>
        <select name="clone_id" id="field-clone_id">
            <option value="">Not one clone in particular</option>
            <?php foreach ($clones as $clone): ?>
                <option value="<?= $clone->id ?>" <?= (string) ($input['clone_id'] ?? '') === (string) $clone->id ? 'selected' : '' ?>>
                    <?= $this->e($clone->label) ?><?= $clone->isGrowing() ? '' : ' (no longer held)' ?>
                </option>
            <?php endforeach; ?>
        </select>
        <?php if (isset($errors['clone_id'])): ?>
            <div class="form-field__error"><?= $this->e($errors['clone_id']) ?></div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<div class="form-field">
    <label class="form-field__check">
        <input type="checkbox" name="is_private" value="1" <?= !empty($input['is_private']) ? 'checked' : '' ?>>
        Private: only I, Moderators and Admins can see <?= $several ? 'these photos' : 'this photo' ?>
    </label>
</div>
