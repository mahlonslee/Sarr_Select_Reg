<?php
/**
 * Import a spreadsheet, step 2: say what each column is.
 *
 * @var \SarrSelectReg\Core\View                $this
 * @var \SarrSelectReg\GrowerSheets\SheetDraft  $draft
 * @var \SarrSelectReg\GrowerSheets\SheetTable  $table  the sheet being imported
 * @var array<string, list<\SarrSelectReg\GrowerSheets\ColumnTarget>> $groups what a column can be, for the dropdowns
 * @var array{match: array<string, string>, day_first: bool, notes: string} $input
 * @var array<string, string>                   $errors
 */
use SarrSelectReg\Core\Text;
use SarrSelectReg\GrowerSheets\SheetImportController;
use SarrSelectReg\Reports\ReportVisibility;

$rowCount = count($table->rows);
?>
<?= $this->partial('imports/step', ['step' => 2, 'draft' => $draft]) ?>
<?php if ($errors !== []): ?>
    <?= $this->partial('partials/form-message', ['message' => $errors['match'] ?? 'Please correct the choices marked below.']) ?>
<?php endif; ?>

<?php if (count($draft->tables) > 1): ?>
    <section class="card">
        <h2>Sheet</h2>
        <form method="post" action="<?= $this->e($this->url(SheetImportController::START . '/sheet')) ?>" class="form-stack">
            <?= $this->csrfField() ?>
            <div class="form-field">
                <label for="field-sheet_name">The sheet with your plants</label>
                <select name="sheet_name" id="field-sheet_name">
                    <?php foreach ($draft->tables as $one): ?>
                        <option value="<?= $this->e($one->name) ?>" <?= $one->name === $table->name ? 'selected' : '' ?>><?= $this->e($one->name) ?> (<?= count($one->rows) ?> rows)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn btn--small btn--outline">Use this sheet</button>
        </form>
    </section>
<?php endif; ?>

<form method="post" action="<?= $this->e($this->url(SheetImportController::COLUMNS)) ?>">
    <?= $this->csrfField() ?>
    <section class="card">
        <h2>Columns</h2>
        <p>
            The headings were read from row <?= $table->headingRow ?>, with <?= $this->e(Text::number($rowCount)) ?> <?= $rowCount === 1 ? 'row' : 'rows' ?> under it.
            The site has filled in what it recognised. <strong>Check each one</strong>, and choose what the others are.
            A column left at "Leave out" is not imported.
        </p>
        <div class="table-scroll">
            <table class="table list-blocks">
                <thead>
                    <tr><th scope="col">In your sheet</th><th scope="col">Some of what it holds</th><th scope="col">On the site</th></tr>
                </thead>
                <tbody>
                <?php foreach ($table->headings as $column => $heading): ?>
                    <?php $id = 'field-match-' . $column; $error = $errors['match.' . $column] ?? null; ?>
                    <tr>
                        <td class="list-blocks__title"><label for="<?= $this->e($id) ?>"><?= $this->e($heading) ?></label></td>
                        <td class="small"><?= $this->e(implode(' · ', array_map(static fn (string $text): string => mb_strimwidth($text, 0, 60, '…'), $table->samples($column)))) ?></td>
                        <td class="form-field sheet-import__choice<?= $error !== null ? ' has-error' : '' ?>">
                            <select name="match[<?= $this->e($column) ?>]" id="<?= $this->e($id) ?>" <?= $this->fieldState($id, $error) ?>>
                                <option value="">Leave out</option>
                                <?php foreach ($groups as $group => $targets): ?>
                                    <optgroup label="<?= $this->e($group) ?>">
                                        <?php foreach ($targets as $target): ?>
                                            <option value="<?= $this->e($target->key) ?>" <?= ($input['match'][$column] ?? '') === $target->key ? 'selected' : '' ?>><?= $this->e($target->label) ?></option>
                                        <?php endforeach; ?>
                                    </optgroup>
                                <?php endforeach; ?>
                            </select>
                            <?= $this->partial('partials/field-error', ['id' => $id, 'error' => $error]) ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="card">
        <h2>Two questions</h2>
        <div class="form-stack">
            <div class="form-field">
                <label for="field-day_first">A date written 3/4/2024 is</label>
                <select name="day_first" id="field-day_first">
                    <option value="0" <?= $input['day_first'] ? '' : 'selected' ?>>March 4, 2024 (month first)</option>
                    <option value="1" <?= $input['day_first'] ? 'selected' : '' ?>>3 April 2024 (day first)</option>
                </select>
            </div>
            <fieldset class="form-field form-field__group<?= isset($errors['notes']) ? ' has-error' : '' ?>" <?= $this->groupState('field-notes', $errors['notes'] ?? null, hasHelp: true) ?>>
                <legend>Who can read the notes</legend>
                <div class="form-field__help" id="field-notes-help">
                    A note is made from the columns you chose as "Note", and from any cell the site could not read.
                    Think of prices and of other people's names. You can change each note later on its Edit page.
                </div>
                <?php foreach ([ReportVisibility::Public, ReportVisibility::PrivateToStaff] as $choice): ?>
                    <label class="form-field__check">
                        <input type="radio" name="notes" value="<?= $this->e($choice->value) ?>" required <?= $input['notes'] === $choice->value ? 'checked' : '' ?>>
                        <?= $this->e($choice->label()) ?>: <?= $this->e($choice->description()) ?>
                    </label>
                <?php endforeach; ?>
                <?= $this->partial('partials/field-error', ['id' => 'field-notes', 'error' => $errors['notes'] ?? null]) ?>
            </fieldset>
        </div>
        <div class="button-row">
            <button type="submit" class="btn">Next: check the rows</button>
        </div>
    </section>
</form>
