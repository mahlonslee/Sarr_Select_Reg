<?php
/**
 * A date that may be only a year, or a year and month, and may be approximate
 * (see Core\PartialDate). Sends <name>[year], [month], [day] and [approx].
 *
 * @var \SarrSelectReg\Core\View $this
 * @var string                   $name   e.g. custom[sown]
 * @var string                   $id     id prefix for the inputs
 * @var array<string, string>    $value  year, month, day, approx (as submitted)
 * @var bool|null                $canBeApproximate optional: false leaves out the Approximate box, for a date that is printed somewhere
 * @var string|null              $error  optional: message shown under the boxes and tied to each of them
 */

use SarrSelectReg\Core\PartialDate;

// A hand-made request can send a box as a list (year[]=2024). The service has
// already refused that date; draw the box empty rather than fail on the form.
$text = static fn (string $part): string => is_scalar($value[$part] ?? null) ? (string) $value[$part] : '';
$year = $text('year');
$month = $text('month');
$day = $text('day');
$approx = !empty($value['approx']);
$error ??= null;
$canBeApproximate ??= true;
$state = $this->fieldState($id, $error);
?>
<div class="date-input">
    <label>
        <span class="small">Year</span>
        <input type="text" name="<?= $this->e($name) ?>[year]" id="<?= $this->e($id) ?>-year" value="<?= $this->e($year) ?>"
               inputmode="numeric" maxlength="4" size="4" placeholder="YYYY" class="date-input__year" <?= $state ?>>
    </label>
    <label>
        <span class="small">Month</span>
        <select name="<?= $this->e($name) ?>[month]" <?= $state ?>>
            <option value="">—</option>
            <?php foreach (PartialDate::monthNames() as $index => $monthName): ?>
                <option value="<?= $index + 1 ?>" <?= $month === (string) ($index + 1) ? 'selected' : '' ?>><?= $monthName ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label>
        <span class="small">Day</span>
        <select name="<?= $this->e($name) ?>[day]" <?= $state ?>>
            <option value="">—</option>
            <?php for ($d = 1; $d <= 31; $d++): ?>
                <option value="<?= $d ?>" <?= $day === (string) $d ? 'selected' : '' ?>><?= $d ?></option>
            <?php endfor; ?>
        </select>
    </label>
    <?php if ($canBeApproximate): ?>
        <label class="form-field__check">
            <input type="checkbox" name="<?= $this->e($name) ?>[approx]" value="1" <?= $approx ? 'checked' : '' ?>>
            Approximate
        </label>
    <?php endif; ?>
</div>
<div class="form-field__help">Year alone is fine.<?= $canBeApproximate ? ' Tick Approximate if you are not sure.' : '' ?></div>
<?= $this->partial('partials/field-error', ['id' => $id, 'error' => $error]) ?>
