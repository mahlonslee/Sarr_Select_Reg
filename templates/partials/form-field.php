<?php
/**
 * One labelled text input, with optional help text and an error message.
 * Use this for every simple input, so all forms look and behave the same.
 *
 * Usage:
 *   <?= $this->partial('partials/form-field', [
 *       'name' => 'email', 'label' => 'Email', 'type' => 'email',
 *       'value' => $old['email'], 'error' => $errors['email'] ?? null,
 *   ]) ?>
 *
 * @var \SarrSelectReg\Core\View $this
 * @var string      $name          form field name
 * @var string      $label
 * @var string      $type          optional: text (default), email, password, number
 * @var string      $value         optional: current value (never pass a password back)
 * @var string|null $error         optional: message shown under the field
 * @var string|null $help          optional: hint shown under the label
 * @var string|null $autocomplete  optional: browser autofill hint, e.g. 'email', 'current-password'
 * @var bool        $required      optional
 * @var int|null    $maxlength     optional
 * @var string|null $id            optional: element id when the same name appears twice on a page
 * @var list<string>|null $suggestions optional: texts the browser offers while typing (a <datalist>); any other text is still accepted
 */
$type ??= 'text';
$value ??= '';
$error ??= null;
$help ??= null;
$autocomplete ??= null;
$required ??= false;
$maxlength ??= null;
$id ??= 'field-' . $name;
$suggestions ??= [];

// What a screen reader reads after the label when the field takes the focus:
// the hint, and the error when there is one.
$describedBy = trim(($help !== null ? $id . '-help ' : '') . ($error !== null ? $id . '-error' : ''));
?>
<div class="form-field<?= $error !== null ? ' has-error' : '' ?>">
    <label for="<?= $this->e($id) ?>"><?= $this->e($label) ?></label>
    <?php if ($help !== null): ?>
        <div class="form-field__help" id="<?= $this->e($id) ?>-help"><?= $this->e($help) ?></div>
    <?php endif; ?>
    <input type="<?= $this->e($type) ?>"
           id="<?= $this->e($id) ?>"
           name="<?= $this->e($name) ?>"
           value="<?= $this->e($type === 'password' ? '' : $value) ?>"
           <?= $autocomplete !== null ? 'autocomplete="' . $this->e($autocomplete) . '"' : '' ?>
           <?= $maxlength !== null ? 'maxlength="' . (int) $maxlength . '"' : '' ?>
           <?= $suggestions !== [] ? 'list="' . $this->e($id) . '-suggestions"' : '' ?>
           <?= $required ? 'required' : '' ?>
           <?= $describedBy !== '' ? 'aria-describedby="' . $this->e($describedBy) . '"' : '' ?>
           <?= $error !== null ? 'aria-invalid="true"' : '' ?>>
    <?php if ($suggestions !== []): ?>
        <datalist id="<?= $this->e($id) ?>-suggestions">
            <?php foreach ($suggestions as $suggestion): ?>
                <option value="<?= $this->e($suggestion) ?>"></option>
            <?php endforeach; ?>
        </datalist>
    <?php endif; ?>
    <?php if ($error !== null): ?>
        <div class="form-field__error" id="<?= $this->e($id) ?>-error"><?= $this->e($error) ?></div>
    <?php endif; ?>
</div>
