<?php
/**
 * A table of suggested corrections, each linked to its own page: on "My
 * suggestions" (the member's own, and those about records they added) and
 * in the review queue's section (D162 (6a), (7a)).
 *
 * @var \SarrSelectReg\Core\View                              $this
 * @var list<\SarrSelectReg\Corrections\CorrectionSuggestion> $suggestions
 * @var bool                                                  $showBy       optional: true adds the column "By" (the suggester)
 * @var bool                                                  $showOutcome  optional (default true): the columns "Status" and "Note"
 * @var bool                                                  $showNote     optional (default true): the column "Note", with $showOutcome;
 *                                                                          the review queue leaves it out, as it is empty until a suggestion is decided
 */
use SarrSelectReg\Stages\RequestStatus;

$showBy ??= false;
$showOutcome ??= true;
$showNote ??= true;
// A long suggestion is cut here; its own page shows it whole.
$short = static fn (string $text): string => mb_strlen($text) > 80 ? mb_substr($text, 0, 77) . '…' : $text;
?>
<div class="table-scroll">
    <?php // .list-blocks: on a phone each suggestion is a block, as in the other lists (D188, D226). ?>
    <table class="table list-blocks suggestion-list">
        <thead>
            <tr>
                <th scope="col">Suggestion</th><th scope="col">Record</th><th scope="col">Field</th><th scope="col">Suggested</th><?= $showBy ? '<th scope="col">By</th>' : '' ?><th scope="col"<?= $showOutcome && $showNote ? ' class="suggestion-list__made"' : '' ?>>Made</th>
                <?php if ($showOutcome): ?><th scope="col">Status</th><?= $showNote ? '<th scope="col">Note</th>' : '' ?><?php endif; ?>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($suggestions as $item): ?>
            <tr>
                <td class="list-blocks__title"><a href="<?= $this->e($this->url($item->path())) ?>">Suggestion <?= $this->e((string) $item->id) ?></a></td>
                <td data-label="Record">
                    <a href="<?= $this->e($this->url($item->target->pathOf($item->recordId))) ?>"><?= $this->e($item->target->codeOf($item->recordId)) ?></a>
                </td>
                <td data-label="Field"><?= $this->e($item->fieldLabel) ?></td>
                <td data-label="Suggested"><?= $this->e($short($item->suggestedValue)) ?></td>
                <?php if ($showBy): ?><td data-label="By"><?= $this->e($item->suggestedByName) ?></td><?php endif; ?>
                <td class="nowrap<?= $showOutcome && $showNote ? ' suggestion-list__made' : '' ?>" data-label="Made"><?= $this->e($this->localDate($item->createdAt)) ?></td>
                <?php if ($showOutcome): ?>
                    <td data-label="Status">
                        <?= $this->e($item->statusLabel()) ?><?php if ($item->decidedAt !== null): ?>,
                        <span class="nowrap"><?= $this->e($this->localDate($item->decidedAt)) ?></span><?php endif; ?>
                        <?php if ($item->decidedByName !== null && in_array($item->status, [RequestStatus::Approved, RequestStatus::Declined], true)): ?>
                            by <?= $this->e($item->decidedByName) ?>
                        <?php endif; ?>
                    </td>
                    <?php if ($showNote): ?>
                        <?php $note = $short((string) ($item->decisionNote ?? $item->creatorNote)); ?>
                        <td<?= $note === '' ? ' class="list-blocks__empty"' : ' class="suggestion-list__note" data-label="Note"' ?>><?= $this->e($note) ?></td>
                    <?php endif; ?>
                <?php endif; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
