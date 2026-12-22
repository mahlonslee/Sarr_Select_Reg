<?php
/**
 * The top of each page of an import: the way back, the heading, which step
 * this is, and once a file is chosen its name with a button to cancel.
 *
 * @var \SarrSelectReg\Core\View                      $this
 * @var int                                           $step  1 to 4
 * @var \SarrSelectReg\GrowerSheets\SheetDraft|null   $draft the import in progress, null on the first page
 */
use SarrSelectReg\GrowerSheets\SheetImportController;

$steps = [1 => 'Choose the file', 2 => 'Match the columns', 3 => 'Check the rows', 4 => 'Confirm'];
$paths = [1 => SheetImportController::START, 2 => SheetImportController::COLUMNS, 3 => SheetImportController::CHECK];
$crumbs = [['label' => 'My collection', 'path' => '/my/collection']];
foreach ($paths as $number => $path) {
    if ($number < $step) {
        $crumbs[] = ['label' => $steps[$number], 'path' => $path];
    }
}
?>
<?= $this->partial('partials/breadcrumb', ['crumbs' => $crumbs]) ?>
<h1>Import a spreadsheet: <?= $this->e(lcfirst($steps[$step])) ?></h1>
<p class="muted">Step <?= $step ?> of <?= count($steps) ?>. Nothing is added to the registry before you confirm in the last step.</p>
<?php if ($draft !== null): ?>
    <form method="post" action="<?= $this->e($this->url(SheetImportController::START . '/cancel')) ?>" class="sheet-import__file">
        <?= $this->csrfField() ?>
        <span>File: <strong><?= $this->e($draft->source->fileName) ?></strong></span>
        <button type="submit" class="btn btn--small btn--outline">Cancel this import</button>
    </form>
<?php endif; ?>
