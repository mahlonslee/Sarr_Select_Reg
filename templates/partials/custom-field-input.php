<?php
/**
 * One custom field as a form input. The kind of input decides the HTML.
 *
 * Dependent dropdowns (Variety under Species) carry data-depends-on with the
 * id of the parent dropdown, and each choice carries data-parent with its
 * parent choice; js/dependent-select.js then shows only matching choices.
 * Without JavaScript every choice shows and the server still checks them.
 *
 * @var \SarrSelectReg\Core\View                     $this
 * @var \SarrSelectReg\Fields\FieldDefinition        $field
 * @var list<\SarrSelectReg\Fields\OptionItem>       $choices
 * @var mixed                                        $value        submitted value (form shape) or null
 * @var string|null                                  $error
 * @var string|null                                  $dependsOnId  element id of the parent dropdown
 */

use SarrSelectReg\Fields\InputType;

$id = 'custom-' . $field->key;
$name = 'custom[' . $field->key . ']';
$text = is_string($value) ? $value : '';
$helpId = $field->helpText !== null ? $id . '-help' : null;
$isDate = $field->inputType === InputType::PartialDate;
$isGroup = $isDate || $field->inputType === InputType::MultiSelect;
$state = ' ' . ($isGroup
    // The date boxes draw their own error and are each tied to it.
    ? $this->groupState($id, $isDate ? null : $error, hasHelp: $helpId !== null)
    : $this->fieldState($id, $error, hasHelp: $helpId !== null));
$required = $field->isRequired ? ' required' : '';
$dependsAttribute = $dependsOnId !== null ? ' data-depends-on="' . $this->e($dependsOnId) . '"' : '';
$parentAttribute = static fn (\SarrSelectReg\Fields\OptionItem $choice): string =>
    $choice->parentItemId !== null ? ' data-parent="' . $choice->parentItemId . '"' : '';
$labelText = $field->label . ($field->isRequired ? ' *' : '');
?>
<div class="form-field<?= $error !== null ? ' has-error' : '' ?>">
    <?php if ($isGroup): ?>
        <?php /* Several inputs: a fieldset with a legend instead of one label. */ ?>
        <fieldset class="form-field__group" id="<?= $this->e($id) ?>"<?= $state ?><?= $dependsAttribute ?>>
            <legend><?= $this->e($labelText) ?></legend>
            <?php if ($helpId !== null): ?>
                <div class="form-field__help" id="<?= $this->e($helpId) ?>"><?= $this->e($field->helpText) ?></div>
            <?php endif; ?>

            <?php if ($isDate): ?>
                <?= $this->partial('partials/partial-date-input', [
                    'name' => $name, 'id' => $id, 'value' => is_array($value) ? $value : [], 'error' => $error,
                ]) ?>
            <?php else: ?>
                <?php $chosen = is_array($value) ? array_map('strval', $value) : []; ?>
                <div class="check-list">
                    <?php foreach ($choices as $choice): ?>
                        <label class="form-field__check"<?= $parentAttribute($choice) ?>>
                            <input type="checkbox" name="<?= $this->e($name) ?>[]" value="<?= $choice->id ?>"
                                <?= in_array((string) $choice->id, $chosen, true) ? 'checked' : '' ?>>
                            <?= $this->e($choice->label) ?><?= $choice->isActive ? '' : ' (retired)' ?>
                        </label>
                    <?php endforeach; ?>
                    <?php if ($choices === []): ?>
                        <span class="muted small">This list has no choices yet.</span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </fieldset>
    <?php else: ?>
        <label for="<?= $this->e($id) ?>"><?= $this->e($labelText) ?></label>
        <?php if ($helpId !== null): ?>
            <div class="form-field__help" id="<?= $this->e($helpId) ?>"><?= $this->e($field->helpText) ?></div>
        <?php endif; ?>

        <?php switch ($field->inputType):
            case InputType::LongText: ?>
                <textarea id="<?= $this->e($id) ?>" name="<?= $this->e($name) ?>" rows="4"
                          maxlength="<?= InputType::LONG_TEXT_MAX ?>"<?= $required ?><?= $state ?>><?= $this->e($text) ?></textarea>
                <?php break;

            case InputType::WholeNumber:
            case InputType::Decimal: ?>
                <?php /* Text with a number keyboard, not type="number": the server checks the value,
                         and browsers' number boxes change values when scrolled over. */ ?>
                <input type="text" id="<?= $this->e($id) ?>" name="<?= $this->e($name) ?>" value="<?= $this->e($text) ?>"
                       class="input--short" inputmode="<?= $field->inputType === InputType::Decimal ? 'decimal' : 'numeric' ?>"
                       maxlength="20"<?= $required ?><?= $state ?>>
                <?php break;

            case InputType::YesNo: ?>
                <select id="<?= $this->e($id) ?>" name="<?= $this->e($name) ?>" class="input--short"<?= $required ?><?= $state ?>>
                    <option value="">—</option>
                    <option value="yes" <?= $text === 'yes' ? 'selected' : '' ?>>Yes</option>
                    <option value="no" <?= $text === 'no' ? 'selected' : '' ?>>No</option>
                </select>
                <?php break;

            case InputType::Dropdown: ?>
                <select id="<?= $this->e($id) ?>" name="<?= $this->e($name) ?>"<?= $required ?><?= $state ?><?= $dependsAttribute ?>>
                    <option value="">—</option>
                    <?php foreach ($choices as $choice): ?>
                        <option value="<?= $choice->id ?>"<?= $parentAttribute($choice) ?> <?= $text === (string) $choice->id ? 'selected' : '' ?>>
                            <?= $this->e($choice->label) ?><?= $choice->isActive ? '' : ' (retired)' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php break;

            default: /* short text */ ?>
                <input type="text" id="<?= $this->e($id) ?>" name="<?= $this->e($name) ?>" value="<?= $this->e($text) ?>"
                       maxlength="<?= InputType::SHORT_TEXT_MAX ?>"<?= $required ?><?= $state ?>>
        <?php endswitch; ?>
    <?php endif; ?>

    <?= $this->partial('partials/field-error', ['id' => $id, 'error' => $isDate ? null : $error]) ?>
</div>
