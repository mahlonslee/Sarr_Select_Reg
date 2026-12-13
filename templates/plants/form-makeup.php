<?php
/**
 * The "Makeup" group of the plant form: the hybrid class, and a small number
 * box for each species (D159). Everything is optional.
 *
 * Not drawn when there is no species to offer, which is how the pick-out form
 * leaves the group out (PlantFormController::formPage()).
 *
 * @var \SarrSelectReg\Core\View              $this
 * @var list<\SarrSelectReg\Plants\Species>   $species the species offered, in list order
 * @var array<string, mixed>                  $input   class, share[species id], as typed or as stored
 * @var array<string, string>                 $errors  keys makeup.class, makeup.share.<species id>, makeup.total
 */

use SarrSelectReg\Plants\HybridClass;

if ($species === []) {
    return;
}
$chosen = is_string($input['class'] ?? null) ? $input['class'] : '';
$typed = is_array($input['share'] ?? null) ? $input['share'] : [];
$classError = $errors['makeup.class'] ?? null;
$totalError = $errors['makeup.total'] ?? null;
$hasError = $totalError !== null || array_filter(array_keys($errors), static fn (string $key): bool => str_starts_with($key, 'makeup.')) !== [];
?>
<fieldset class="form-field form-field__group<?= $hasError ? ' has-error' : '' ?>">
    <legend>Makeup (optional)</legend>

    <div class="form-field<?= $classError !== null ? ' has-error' : '' ?>">
        <label for="field-makeup-class">Hybrid class</label>
        <div class="form-field__help" id="field-makeup-class-help">
            Pure Species: one species; Primary Hybrid: two; Complex Hybrid: three or more.
        </div>
        <select id="field-makeup-class" name="makeup[class]"
                aria-describedby="field-makeup-class-help<?= $classError !== null ? ' field-makeup-class-error' : '' ?>"
                <?= $classError !== null ? 'aria-invalid="true"' : '' ?>>
            <option value="">Not recorded</option>
            <?php foreach (HybridClass::cases() as $class): ?>
                <option value="<?= $this->e($class->value) ?>" <?= $chosen === $class->value ? 'selected' : '' ?>><?= $this->e($class->label()) ?></option>
            <?php endforeach; ?>
        </select>
        <?php if ($classError !== null): ?>
            <div class="form-field__error" id="field-makeup-class-error"><?= $this->e($classError) ?></div>
        <?php endif; ?>
        <details class="form-help-more">
            <summary>More about makeup</summary>
            <div class="form-field__help">
                <p>
                    Pure Species: one species only. Primary Hybrid: made from two species only, in any proportion;
                    (flava × leucophylla) × leucophylla is still a primary hybrid (× moorei), at 75% leucophylla and
                    25% flava. Complex Hybrid: three or more species. Choose what you know it to be; it is not
                    worked out from the shares below.
                </p>
                <p>
                    Shares: 100 for a pure species; 50 and 50 for a first cross of two species; 75 and 25 for a
                    backcross such as (flava × leucophylla) × leucophylla. Decimals are fine (12.5). The shares may add
                    up to less than 100, and the rest then shows as "Unknown"; they cannot add up to more.
                </p>
            </div>
        </details>
    </div>

    <fieldset class="form-field form-field__group<?= $totalError !== null ? ' has-error' : '' ?>">
        <legend>Species shares, in percent</legend>
        <div class="form-field__help" id="field-makeup-shares-help">
            Each species' share, as far as you know; leave a box empty for none.
        </div>
        <div class="makeup-shares">
            <?php foreach ($species as $one): ?>
                <?php
                $id = 'field-makeup-share-' . $one->id;
                $error = $errors['makeup.share.' . $one->id] ?? null;
                $describedBy = 'field-makeup-shares-help' . ($error !== null ? ' ' . $id . '-error' : '');
                ?>
                <div class="makeup-shares__one<?= $error !== null ? ' has-error' : '' ?>">
                    <label for="<?= $this->e($id) ?>">
                        <?= $this->e($one->name) ?><?= $one->isActive ? '' : ' <span class="muted small">(retired)</span>' ?>
                    </label>
                    <input type="text" inputmode="decimal" size="6" maxlength="7"
                           id="<?= $this->e($id) ?>" name="makeup[share][<?= $one->id ?>]"
                           value="<?= $this->e(is_string($typed[$one->id] ?? null) ? $typed[$one->id] : '') ?>"
                           aria-describedby="<?= $this->e($describedBy) ?>"
                           <?= $error !== null ? 'aria-invalid="true"' : '' ?>>
                    <?php if ($error !== null): ?>
                        <div class="form-field__error" id="<?= $this->e($id) ?>-error"><?= $this->e($error) ?></div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <?php if ($totalError !== null): ?>
            <div class="form-field__error"><?= $this->e($totalError) ?></div>
        <?php endif; ?>
    </fieldset>
</fieldset>
