<?php
/**
 * Import a spreadsheet, step 4: what will be made, and the button that makes it.
 *
 * @var \SarrSelectReg\Core\View                $this
 * @var \SarrSelectReg\GrowerSheets\SheetDraft  $draft
 * @var \SarrSelectReg\GrowerSheets\SheetPlan   $plan
 */
use SarrSelectReg\Core\Text;
use SarrSelectReg\GrowerSheets\SheetImportController;
use SarrSelectReg\Reports\ReportVisibility;

$toImport = $plan->toImport();
$leftOut = count($plan->rows) - count($toImport);
?>
<?= $this->partial('imports/step', ['step' => 4, 'draft' => $draft]) ?>

<section class="card">
    <?php if ($toImport === []): ?>
        <h2>Nothing to import</h2>
        <p>Every row is left out. Go back and choose what to do with the rows you want.</p>
    <?php else: ?>
        <h2>This will be added</h2>
        <ul>
            <li><strong><?= $this->e($plan->inWords()) ?></strong></li>
            <li>The notes are <?= $draft->answers?->noteVisibility === ReportVisibility::Public ? 'public: everyone can read them' : 'private: only you, Moderators and Admins can read them' ?>.</li>
            <li><?= $this->e(Text::number($leftOut)) ?> <?= $leftOut === 1 ? 'row is' : 'rows are' ?> left out.</li>
        </ul>
        <p>
            The plants are public and are added in your name. Each can be edited afterwards, but
            <strong>plants cannot be deleted all at once</strong>.
        </p>
        <details class="form-help-more">
            <summary>The names</summary>
            <ul>
                <?php foreach ($toImport as $row): ?>
                    <li><?= $this->e($row->row->name) ?></li>
                <?php endforeach; ?>
            </ul>
        </details>
    <?php endif; ?>

    <form method="post" action="<?= $this->e($this->url(SheetImportController::CONFIRM)) ?>">
        <?= $this->csrfField() ?>
        <input type="hidden" name="mark" value="<?= $this->e($plan->mark()) ?>">
        <div class="button-row">
            <?php if ($toImport !== []): ?>
                <button type="submit" class="btn">Import <?= $this->e(Text::number(count($toImport))) ?> <?= count($toImport) === 1 ? 'plant' : 'plants' ?></button>
            <?php endif; ?>
            <a class="btn btn--outline" href="<?= $this->e($this->url(SheetImportController::CHECK)) ?>">Back to the rows</a>
        </div>
    </form>
</section>
