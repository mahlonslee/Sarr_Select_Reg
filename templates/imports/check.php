<?php
/**
 * Import a spreadsheet, step 3: what each row will become, what cannot be
 * imported and why, and the rows that may be a plant recorded already.
 *
 * @var \SarrSelectReg\Core\View                $this
 * @var \SarrSelectReg\GrowerSheets\SheetDraft  $draft
 * @var \SarrSelectReg\GrowerSheets\SheetPlan   $plan
 * @var array<mixed>                            $sent   the choices as sent, when they were refused
 * @var array<string, string>                   $errors
 */
use SarrSelectReg\Core\Text;
use SarrSelectReg\GrowerSheets\SheetImportController;

$toDecide = $plan->toDecide();
$problems = $plan->withProblems();
$before = $plan->importedBefore();
$ready = $plan->ready();
$rows = fn (array $rows): string => $this->partial('imports/rows', ['rows' => $rows, 'sent' => $sent, 'errors' => $errors]);
?>
<?= $this->partial('imports/step', ['step' => 3, 'draft' => $draft]) ?>
<?php if ($errors !== []): ?>
    <?= $this->partial('partials/form-message', ['message' => 'Please correct the choices marked below.']) ?>
<?php endif; ?>

<section class="card">
    <h2>What was found</h2>
    <p>Every row was tried out on the site and then undone, so this is what would really happen.</p>
    <ul>
        <li><?= $this->e(Text::number(count($ready))) ?> ready to import</li>
        <li><?= $this->e(Text::number(count($toDecide))) ?> that may be a plant recorded already, for you to decide</li>
        <li><?= $this->e(Text::number(count($problems))) ?> that cannot be imported</li>
        <?php if ($before !== []): ?>
            <li><?= $this->e(Text::number(count($before))) ?> imported before from this same file</li>
        <?php endif; ?>
    </ul>
    <p class="muted small">
        Something read wrongly? <a href="<?= $this->e($this->url(SheetImportController::COLUMNS)) ?>">Match the columns again</a>,
        or correct your file and <a href="<?= $this->e($this->url(SheetImportController::START)) ?>">choose it again</a>.
    </p>
</section>

<form method="post" action="<?= $this->e($this->url(SheetImportController::CHECK)) ?>">
    <?= $this->csrfField() ?>

    <?php if ($toDecide !== []): ?>
        <section class="card">
            <h2>For you to decide (<?= $this->e(Text::number(count($toDecide))) ?>)</h2>
            <p>
                These names are on the site already, or stand twice in your sheet. If yours is <strong>the same plant</strong>
                (a division of it, for example), add the one on the site to your collection. If it is a different plant,
                make a new record. If you are not sure, leave it out: you can import the file again later, and only the
                rows left out are offered.
            </p>
            <?= $rows($toDecide) ?>
        </section>
    <?php endif; ?>

    <?php if ($problems !== []): ?>
        <section class="card">
            <h2>Cannot be imported (<?= $this->e(Text::number(count($problems))) ?>)</h2>
            <p>These rows are left out. Correct them in your file and choose it again, or add the plants by hand.</p>
            <?= $rows($problems) ?>
        </section>
    <?php endif; ?>

    <?php if ($before !== []): ?>
        <section class="card">
            <h2>Imported before (<?= $this->e(Text::number(count($before))) ?>)</h2>
            <p>These rows of this file are on the site already and are left out.</p>
            <?= $rows($before) ?>
        </section>
    <?php endif; ?>

    <?php if ($ready !== []): ?>
        <section class="card">
            <h2>Ready to import (<?= $this->e(Text::number(count($ready))) ?>)</h2>
            <?= $rows($ready) ?>
        </section>
    <?php endif; ?>

    <div class="button-row">
        <button type="submit" class="btn">Next: confirm</button>
    </div>
</form>
