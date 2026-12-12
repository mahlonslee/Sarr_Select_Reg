<?php
/**
 * My suggestions: the corrections the member suggested and what became of
 * each, then the suggestions about records they added (D162 (7a)). The site
 * sends no email (D93), so this page is where a decision is read; opening it
 * starts the menu's count again.
 *
 * @var \SarrSelectReg\Core\View                              $this
 * @var list<\SarrSelectReg\Corrections\CorrectionSuggestion> $mine             newest first
 * @var list<\SarrSelectReg\Corrections\CorrectionSuggestion> $forMyRecords     newest first
 * @var int                                                   $openForMyRecords how many of those wait for a decision
 * @var int                                                   $decidedSinceSeen how many of the member's own were decided since they last opened this page
 */
$plural = static fn (int $n, string $one, string $many): string => $n . ' ' . ($n === 1 ? $one : $many);
?>
<h1>My suggestions</h1>
<p class="muted">
    The corrections you suggested to records you cannot edit, and the suggestions other members made about records
    you added. To suggest one, open a plant, cross or growout and choose "Suggest a correction" at the foot of its page.
</p>

<section class="card">
    <h2>What I suggested</h2>
    <?php if ($decidedSinceSeen > 0): ?>
        <p><strong><?= $this->e($plural($decidedSinceSeen, 'suggestion was', 'suggestions were')) ?> decided since you last looked.</strong></p>
    <?php endif; ?>
    <?php if ($mine === []): ?>
        <p class="muted">You have not suggested a correction yet.</p>
    <?php else: ?>
        <?= $this->partial('partials/correction-table', ['suggestions' => $mine]) ?>
    <?php endif; ?>
</section>

<section class="card">
    <h2>For my records</h2>
    <?php if ($forMyRecords === []): ?>
        <p class="muted">Nobody has suggested a correction to a record you added.</p>
    <?php else: ?>
        <p>
            <?php if ($openForMyRecords > 0): ?>
                <strong><?= $this->e($plural($openForMyRecords, 'suggestion waits', 'suggestions wait')) ?> for your decision.</strong>
                Open one to accept or decline it; the Moderators may decide it too.
            <?php else: ?>
                <span class="muted">None waits for a decision.</span>
            <?php endif; ?>
        </p>
        <?= $this->partial('partials/correction-table', ['suggestions' => $forMyRecords, 'showBy' => true]) ?>
    <?php endif; ?>
</section>
