<?php
/**
 * Import a spreadsheet, step 1: choose the file.
 *
 * @var \SarrSelectReg\Core\View                    $this
 * @var \SarrSelectReg\GrowerSheets\SheetDraft|null $draft   an import the member has not finished
 * @var int                                         $maxRows
 * @var int                                         $maxMb
 * @var array<string, string>                       $errors
 */
use SarrSelectReg\GrowerSheets\SheetImportController;
?>
<?= $this->partial('imports/step', ['step' => 1, 'draft' => null]) ?>

<?php if ($draft !== null): ?>
    <section class="card">
        <h2>An import you have not finished</h2>
        <p>
            You were importing <strong><?= $this->e($draft->source->fileName) ?></strong>.
            Choosing another file below takes its place.
        </p>
        <p>
            <a class="btn" href="<?= $this->e($this->url($draft->answers === null ? SheetImportController::COLUMNS : SheetImportController::CHECK)) ?>">Go on with it</a>
        </p>
    </section>
<?php endif; ?>

<section class="card">
    <h2>Your file</h2>
    <p>
        Use a list of <strong>plants you grow</strong>, one plant to a row, with a row of headings above them.
        The columns can have any names and any order; you say what each one is in the next step.
        Each plant becomes an Individual Plant Record in your collection, which everyone can see.
    </p>
    <form method="post" action="<?= $this->e($this->url(SheetImportController::START)) ?>" enctype="multipart/form-data" class="form-stack">
        <?= $this->csrfField() ?>
        <div class="form-field<?= isset($errors['sheet']) ? ' has-error' : '' ?>">
            <label for="field-sheet">Spreadsheet</label>
            <div class="form-field__help" id="field-sheet-help">
                An Excel workbook (.xlsx) or a CSV file, up to <?= $maxMb ?> MB and <?= $maxRows ?> rows.
                From Google Sheets, Numbers or LibreOffice, download or export it as one of the two.
            </div>
            <input type="file" name="sheet" id="field-sheet" required accept=".xlsx,.csv,.tsv,.txt"
                   <?= $this->fieldState('field-sheet', $errors['sheet'] ?? null, hasHelp: true) ?>>
            <?= $this->partial('partials/field-error', ['id' => 'field-sheet', 'error' => $errors['sheet'] ?? null]) ?>
        </div>
        <div class="button-row">
            <button type="submit" class="btn">Next: match the columns</button>
            <a class="btn btn--outline" href="<?= $this->e($this->url('/my/collection')) ?>">Back to My collection</a>
        </div>
    </form>
</section>
