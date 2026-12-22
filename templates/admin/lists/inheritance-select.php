<?php
/**
 * The "Inheritance" dropdown of the trait list's Admin page (0046): how a
 * trait passes from parents to seedlings, one of TraitInheritance. Drawn in
 * the form that adds traits and in each trait's Edit form; required in both
 * (OptionListService checks it again).
 *
 * @var \SarrSelectReg\Core\View $this
 * @var string                   $id       the select's id
 * @var string                   $selected the chosen TraitInheritance value, or '' for none yet
 * @var string|null              $error
 */

use SarrSelectReg\Plants\TraitInheritance;
?>
<div class="form-field<?= $error !== null ? ' has-error' : '' ?>">
    <label for="<?= $this->e($id) ?>">Inheritance</label>
    <select id="<?= $this->e($id) ?>" name="<?= TraitInheritance::FIELD ?>" required
            <?= $this->fieldState($id, $error) ?>>
        <option value="">Choose…</option>
        <?php foreach (TraitInheritance::cases() as $type): ?>
            <option value="<?= $this->e($type->value) ?>" <?= $selected === $type->value ? 'selected' : '' ?>><?= $this->e($type->label()) ?></option>
        <?php endforeach; ?>
    </select>
    <?= $this->partial('partials/field-error', ['id' => $id, 'error' => $error]) ?>
</div>
