<?php
/**
 * The "Makeup" group of the plant form: the hybrid class, and rows of species
 * shares (D159), each a species, a variety of it (D193) and a share in
 * percent. Everything is optional.
 *
 * The variety dropdown follows its row's species (js/dependent-select.js),
 * offers that species' varieties by their names alone ("Venosa", from each
 * option's data-short-label, D198), and is hidden for a species with no
 * varieties; its column stays, so the Share boxes of every row line up
 * (site.css, .makeup-row). Without JavaScript every variety is listed with
 * its species' name, "Venosa (Purpurea)", and the server refuses a variety
 * of another species (PlantMakeupService::read()). The form shows the
 * plant's shares and two empty rows, at least four
 * (PlantMakeupService::rowCount()).
 *
 * Under the rows a "Total" line adds up the shares as they are typed and
 * says when they come to less or more than 100 (js/makeup-total.js, D198).
 * It is hidden without JavaScript; the server's check of the total stays.
 *
 * Not drawn when there is no species to offer, which is how the pick-out form
 * leaves the group out (PlantFormController::formPage()).
 *
 * @var \SarrSelectReg\Core\View              $this
 * @var list<\SarrSelectReg\Plants\Species>   $species   the species offered, in list order
 * @var list<\SarrSelectReg\Plants\Variety>   $varieties the varieties offered, in list order
 * @var array<string, mixed>                  $input     class, rows[n][species|variety|percent], as typed or as stored
 * @var string|null                           $warning   how the class and shares on record contradict each other (PlantMakeup::classContradiction()), or null
 * @var array<string, string>                 $errors    keys makeup.class, makeup.row.<n>.species|variety|percent, makeup.total
 */

use SarrSelectReg\Plants\HybridClass;
use SarrSelectReg\Plants\PlantMakeupService;

if ($species === []) {
    return;
}
$chosen = is_string($input['class'] ?? null) ? $input['class'] : '';
$typed = is_array($input['rows'] ?? null) ? array_values(array_filter($input['rows'], 'is_array')) : [];
$filled = count(array_filter($typed, static fn (array $row): bool => implode('', array_map('strval', array_filter($row, 'is_string'))) !== ''));
$rowCount = max(PlantMakeupService::rowCount($filled), count($typed));
$speciesNames = [];
foreach ($species as $one) {
    $speciesNames[$one->id] = $one->name;
}
$value = static fn (array $row, string $name): string => is_string($row[$name] ?? null) ? $row[$name] : '';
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
                aria-describedby="field-makeup-class-help<?= $warning !== null ? ' field-makeup-class-warning' : '' ?><?= $classError !== null ? ' field-makeup-class-error' : '' ?>"
                <?= $classError !== null ? 'aria-invalid="true"' : '' ?>>
            <option value="">Not recorded</option>
            <?php foreach (HybridClass::cases() as $class): ?>
                <option value="<?= $this->e($class->value) ?>" <?= $chosen === $class->value ? 'selected' : '' ?>><?= $this->e($class->label()) ?></option>
            <?php endforeach; ?>
        </select>
        <?php if ($warning !== null): ?>
            <?php // A warning, not an error: the plant can be saved as it is (D205). ?>
            <div class="form-field__warning" id="field-makeup-class-warning">On record now: <?= $this->e($warning) ?> It can stay so; change either if it is a slip.</div>
        <?php endif; ?>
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

    <fieldset class="form-field form-field__group<?= $totalError !== null ? ' has-error' : '' ?>" <?= $this->groupState('field-makeup-total', $totalError) ?>>
        <legend>Species shares, in percent</legend>
        <div class="form-field__help" id="field-makeup-shares-help">
            One row per species and variety; leave a row empty for none.
        </div>
        <div class="makeup-rows">
            <?php for ($n = 0; $n < $rowCount; $n++): ?>
                <?php
                $row = $typed[$n] ?? [];
                $id = 'field-makeup-row-' . $n;
                $rowErrors = [];
                foreach (['species', 'variety', 'percent'] as $part) {
                    if (isset($errors['makeup.row.' . $n . '.' . $part])) {
                        $rowErrors[$part] = $errors['makeup.row.' . $n . '.' . $part];
                    }
                }
                $describedBy = static fn (string $part): string => 'field-makeup-shares-help' . (isset($rowErrors[$part]) ? ' ' . $id . '-' . $part . '-error' : '');
                $chosenSpecies = $value($row, 'species');
                $chosenVariety = $value($row, 'variety');
                ?>
                <div class="makeup-row<?= $rowErrors !== [] ? ' has-error' : '' ?>">
                    <div class="makeup-row__part makeup-row__species">
                        <label for="<?= $this->e($id) ?>-species">Species <?= $n + 1 ?></label>
                        <select id="<?= $this->e($id) ?>-species" name="makeup[rows][<?= $n ?>][species]"
                                aria-describedby="<?= $this->e($describedBy('species')) ?>"
                                <?= isset($rowErrors['species']) ? 'aria-invalid="true"' : '' ?>>
                            <option value="">None</option>
                            <?php foreach ($species as $one): ?>
                                <option value="<?= $one->id ?>" <?= $chosenSpecies === (string) $one->id ? 'selected' : '' ?>><?= $this->e($one->name) ?><?= $one->isActive ? '' : ' (retired)' ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="makeup-row__part makeup-row__variety" data-hide-when-empty>
                        <label for="<?= $this->e($id) ?>-variety">Variety</label>
                        <select id="<?= $this->e($id) ?>-variety" name="makeup[rows][<?= $n ?>][variety]"
                                data-depends-on="<?= $this->e($id) ?>-species"
                                aria-describedby="<?= $this->e($describedBy('variety')) ?>"
                                <?= isset($rowErrors['variety']) ? 'aria-invalid="true"' : '' ?>>
                            <option value="">No variety recorded</option>
                            <?php foreach ($varieties as $variety): ?>
                                <?php $retired = $variety->isActive ? '' : ' (retired)'; ?>
                                <option value="<?= $variety->id ?>" data-parent="<?= $variety->speciesId ?>" data-short-label="<?= $this->e($variety->name . $retired) ?>" <?= $chosenVariety === (string) $variety->id ? 'selected' : '' ?>><?= $this->e($variety->name) ?> (<?= $this->e($speciesNames[$variety->speciesId] ?? '') ?>)<?= $this->e($retired) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="makeup-row__part makeup-row__percent">
                        <label for="<?= $this->e($id) ?>-percent">Share (%)</label>
                        <input type="text" inputmode="decimal" size="6" maxlength="7" data-makeup-share
                               id="<?= $this->e($id) ?>-percent" name="makeup[rows][<?= $n ?>][percent]"
                               value="<?= $this->e($value($row, 'percent')) ?>"
                               aria-describedby="<?= $this->e($describedBy('percent')) ?>"
                               <?= isset($rowErrors['percent']) ? 'aria-invalid="true"' : '' ?>>
                    </div>
                    <?php foreach ($rowErrors as $part => $error): ?>
                        <div class="form-field__error" id="<?= $this->e($id . '-' . $part) ?>-error"><?= $this->e($error) ?></div>
                    <?php endforeach; ?>
                </div>
            <?php endfor; ?>
        </div>
        <?php // Filled in and shown by makeup-total.js as the shares are typed; read out when it changes. ?>
        <p class="makeup-total" id="field-makeup-total" role="status" hidden></p>
        <?= $this->partial('partials/field-error', ['id' => 'field-makeup-total', 'error' => $totalError]) ?>
    </fieldset>
</fieldset>
<script src="<?= $this->e($this->asset('js/makeup-total.js')) ?>" defer></script>
