<?php
/**
 * The boxes of a name of a species, variety or hybrid (D228), for adding one
 * and for changing one.
 *
 * @var \SarrSelectReg\Core\View                         $this
 * @var list<\SarrSelectReg\Plants\ClassificationItem>   $choices each species followed by its varieties
 * @var array<string, string>                            $old     name, item, with, source, note
 * @var array<string, string>                            $errors  keyed the same
 */

use SarrSelectReg\Plants\ClassificationNameService;

$select = function (string $name, string $label, string $empty, string $help) use ($choices, $old, $errors): void {
    $id = 'field-' . $name;
    $error = $errors[$name] ?? null;
    ?>
    <div class="form-field<?= $error !== null ? ' has-error' : '' ?>">
        <label for="<?= $this->e($id) ?>"><?= $this->e($label) ?></label>
        <div class="form-field__help" id="<?= $this->e($id) ?>-help"><?= $this->e($help) ?></div>
        <select id="<?= $this->e($id) ?>" name="<?= $this->e($name) ?>" <?= $this->fieldState($id, $error, hasHelp: true) ?>>
            <option value=""><?= $this->e($empty) ?></option>
            <?php foreach ($choices as $choice): ?>
                <?php $retired = $choice->species->isActive && ($choice->variety?->isActive ?? true) ? '' : ' (retired)'; ?>
                <option value="<?= $choice->id() ?>" <?= $old[$name] === (string) $choice->id() ? 'selected' : '' ?>><?= $this->e($choice->name() . $retired) ?></option>
            <?php endforeach; ?>
        </select>
        <?= $this->partial('partials/field-error', ['id' => $id, 'error' => $error]) ?>
    </div>
    <?php
};
?>
<?= $this->partial('partials/form-field', [
    'name' => 'name', 'label' => 'Name', 'value' => $old['name'], 'error' => $errors['name'] ?? null,
    'required' => true, 'maxlength' => ClassificationNameService::NAME_MAX,
    'help' => 'As the source writes it: "Sarracenia jonesii" or "Sarracenia × moorei".',
]) ?>
<?php $select('item', 'What it is a name of', 'Choose…', 'The species or variety on this site.'); ?>
<?php $select('with', 'Crossed with (for a hybrid)', 'Not a hybrid', 'The other parent, in either order. Leave it for the name of a species or variety.'); ?>
<?= $this->partial('partials/form-field', [
    'name' => 'source', 'label' => 'Who uses it', 'value' => $old['source'], 'error' => $errors['source'] ?? null,
    'required' => true, 'maxlength' => ClassificationNameService::SOURCE_MAX,
    'help' => 'The pages show the part before the first comma: "Kew, Plants of the World Online, 2026-12-22".',
]) ?>
<?= $this->partial('partials/form-field', [
    'name' => 'note', 'label' => 'What they take it for (optional)', 'value' => $old['note'], 'error' => $errors['note'] ?? null,
    'maxlength' => ClassificationNameService::NOTE_MAX, 'help' => 'Such as "a species" or "a subspecies".',
]) ?>
