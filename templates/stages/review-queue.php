<?php
/**
 * The review queue for Moderators and Admins: the stage requests and the
 * suggested corrections waiting for a decision, oldest first. Nothing is decided here; each request is decided
 * on its own page, with a note.
 *
 * @var \SarrSelectReg\Core\View                 $this
 * @var list<\SarrSelectReg\Stages\StageRequest> $requests   this page of the open requests, oldest first
 * @var \SarrSelectReg\Core\Pagination           $pagination
 * @var array<int, string>                       $notMine    request id => why this reviewer does not decide it (D83, D86)
 * @var list<\SarrSelectReg\Corrections\CorrectionSuggestion> $corrections this page of the open suggested corrections, oldest first (D162 (6a))
 * @var \SarrSelectReg\Core\Pagination           $correctionPagination
 */
?>
<h1>Reviews</h1>
<?php /* Names both cards below, and so what the menu's count adds up (W3-28). */ ?>
<p class="muted">
    What is waiting for a decision, the oldest first, in two lists: stage requests (a request for a higher
    stage, or a suggestion about the ICPS designation) and members' suggested corrections to a record. The
    count beside Reviews in the menu adds up both. Open one to read the reason and the evidence, then decide
    it with a note; opening it decides nothing.
</p>

<section class="card">
    <h2>Stage requests</h2>
    <?php if ($requests === []): ?>
        <p class="muted">No request is waiting for a decision.</p>
    <?php else: ?>
        <div class="table-scroll">
            <?php // .list-blocks: on a phone each request is a block, as in the other lists (D188, D226). ?>
            <table class="table list-blocks">
                <thead>
                    <tr><th scope="col">Request</th><th scope="col">Plant</th><th scope="col">Asked</th><th scope="col">For</th><th scope="col">By</th><th scope="col"><span class="visually-hidden">Notes</span></th></tr>
                </thead>
                <tbody>
                <?php foreach ($requests as $item): ?>
                    <tr>
                        <td class="list-blocks__title"><a href="<?= $this->e($this->url($item->path())) ?>">Request <?= $this->e((string) $item->id) ?></a></td>
                        <td data-label="Plant">
                            <a href="<?= $this->e($this->url('/plants/' . $item->plantCode())) ?>"><?= $this->e($item->plantCode()) ?></a>
                            <?= $this->e((string) $item->plantName) ?>
                        </td>
                        <td class="nowrap" data-label="Asked"><?= $this->e($this->localDate($item->createdAt)) ?></td>
                        <td data-label="For">
                            <?= $this->e($item->asksFor()) ?>
                            <?php if ($item->isIcps()): ?>
                                <span class="muted">(suggested; an Admin decides)</span>
                            <?php else: ?>
                                <span class="muted">from <?= $this->e($item->from->label()) ?></span>
                            <?php endif; ?>
                        </td>
                        <td data-label="By"><?= $this->e($item->requestedByName) ?></td>
                        <td class="muted<?= !$item->awaitsSecondApproval() && ($notMine[$item->id] ?? '') === '' ? ' list-blocks__empty' : '' ?>">
                            <?php if ($item->awaitsSecondApproval()): ?>
                                Approved once, by <?= $this->e((string) $item->firstApprovedByName) ?>; needs a second.
                            <?php endif; ?>
                            <?= $this->e($notMine[$item->id] ?? '') ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= $this->partial('partials/pagination', [
            'pagination' => $pagination, 'path' => '/reviews', 'label' => 'Pages of stage requests',
            'query' => $correctionPagination->page > 1 ? ['cpage' => $correctionPagination->page] : [],
        ]) ?>
    <?php endif; ?>
</section>

<section class="card">
    <h2>Suggested corrections</h2>
    <p class="muted">
        Members' suggestions to correct a record they cannot edit, the oldest first. The member who added the record
        may decide them too; whoever acts first settles it. One the creator declined stays here for
        <?= \SarrSelectReg\Corrections\CorrectionSuggestion::MODERATOR_WINDOW_DAYS ?> days, in case a Moderator should still make the change.
    </p>
    <?php if ($corrections === []): ?>
        <p class="muted">No suggested correction is waiting for a decision.</p>
    <?php else: ?>
        <?= $this->partial('partials/correction-table', ['suggestions' => $corrections, 'showBy' => true, 'showNote' => false]) ?>
        <?= $this->partial('partials/pagination', [
            'pagination' => $correctionPagination, 'path' => '/reviews', 'param' => 'cpage', 'label' => 'Pages of suggested corrections',
            'query' => $pagination->page > 1 ? ['page' => $pagination->page] : [],
        ]) ?>
    <?php endif; ?>
</section>
