<?php
/**
 * The "Other names" group of a plant's Edit form (D227): the names the plant
 * is also known by, one to a row with its kind and an optional note, and two
 * empty rows. Emptying a name takes it off.
 *
 * Above them, for a plant that has a name, the box that keeps the old name
 * when the name is changed in the same form. It starts ticked and does
 * nothing while the name stays.
 *
 * @var \SarrSelectReg\Core\View $this
 * @var string|null              $plantName the name the plant has now, without quotation marks, or null
 * @var array<int, mixed>        $rows      rows[n][name|kind|note], as typed or as stored
 * @var bool                     $keepOld   true when the box is ticked
 * @var array<string, string>    $errors    keys other_names.row.<n>.name|kind|note, other_names
 */

use SarrSelectReg\Plants\OtherNameKind;
use SarrSelectReg\Plants\PlantOtherNameService;
use SarrSelectReg\Plants\PlantService;

$rows = array_values(array_filter($rows, 'is_array'));
$value = static fn (array $row, string $part): string => is_string($row[$part] ?? null) ? $row[$part] : '';
$filled = count(array_filter($rows, static fn (array $row): bool => $value($row, 'name') . $value($row, 'note') !== ''));
$rowCount = max(PlantOtherNameService::rowCount($filled), count($rows));
$groupError = $errors['other_names'] ?? null;
$hasError = array_filter(array_keys($errors), static fn (string $key): bool => str_starts_with($key, 'other_names')) !== [];
?>
<fieldset class="form-field form-field__group<?= $hasError ? ' has-error' : '' ?>" <?= $this->groupState('field-other-names', $groupError, true) ?>>
    <legend>Other names (optional)</legend>
    <div class="form-field__help" id="field-other-names-help">
        Names this plant is also known by; the search finds it by them. Empty a name to take it off.
    </div>
    <?php if ($plantName !== null): ?>
        <label class="form-field__check">
            <input type="checkbox" name="keep_old_name" value="1" <?= $keepOld ? 'checked' : '' ?>>
            If I change the name above, keep “<?= $this->e($plantName) ?>” as an earlier name
        </label>
    <?php endif; ?>
    <div class="other-name-rows">
        <?php for ($n = 0; $n < $rowCount; $n++): ?>
            <?php
            $row = $rows[$n] ?? [];
            $id = 'field-other-name-' . $n;
            $error = static fn (string $part): ?string => $errors["other_names.row.$n.$part"] ?? null;
            $rowHasError = $error('name') !== null || $error('kind') !== null || $error('note') !== null;
            ?>
            <div class="other-name-row<?= $rowHasError ? ' has-error' : '' ?>">
                <div>
                    <label for="<?= $this->e($id) ?>">Other name <?= $n + 1 ?></label>
                    <input type="text" id="<?= $this->e($id) ?>" name="other_names[<?= $n ?>][name]" maxlength="<?= PlantService::NAME_MAX ?>"
                           value="<?= $this->e($value($row, 'name')) ?>" <?= $this->fieldState($id, $error('name')) ?>>
                    <?= $this->partial('partials/field-error', ['id' => $id, 'error' => $error('name')]) ?>
                </div>
                <div>
                    <label for="<?= $this->e($id) ?>-kind">Kind</label>
                    <select id="<?= $this->e($id) ?>-kind" name="other_names[<?= $n ?>][kind]" <?= $this->fieldState("$id-kind", $error('kind')) ?>>
                        <option value="">Choose…</option>
                        <?php foreach (OtherNameKind::cases() as $kind): ?>
                            <option value="<?= $this->e($kind->value) ?>" <?= $value($row, 'kind') === $kind->value ? 'selected' : '' ?>><?= $this->e($kind->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= $this->partial('partials/field-error', ['id' => "$id-kind", 'error' => $error('kind')]) ?>
                </div>
                <div>
                    <label for="<?= $this->e($id) ?>-note">Note</label>
                    <input type="text" id="<?= $this->e($id) ?>-note" name="other_names[<?= $n ?>][note]" maxlength="<?= PlantOtherNameService::NOTE_MAX ?>"
                           value="<?= $this->e($value($row, 'note')) ?>" <?= $this->fieldState("$id-note", $error('note')) ?>>
                    <?= $this->partial('partials/field-error', ['id' => "$id-note", 'error' => $error('note')]) ?>
                </div>
            </div>
        <?php endfor; ?>
    </div>
    <?= $this->partial('partials/field-error', ['id' => 'field-other-names', 'error' => $groupError]) ?>
</fieldset>
