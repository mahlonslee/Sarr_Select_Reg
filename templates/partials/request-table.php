<?php
/**
 * A table of requests (for a higher stage, or a suggestion about the ICPS
 * designation), each linked to its own page: on a
 * plant's page, beside another request of the same plant, and on "My
 * requests" (D90, D92, D93).
 *
 * @var \SarrSelectReg\Core\View                 $this
 * @var list<\SarrSelectReg\Stages\StageRequest> $requests  newest first
 * @var bool                                     $showPlant optional: true adds a column naming each request's plant
 * @var bool                                     $showBy    optional (default true): the column "By", who asked; "My requests"
 *                                                          leaves it out, as it would always name the member
 */
use SarrSelectReg\Stages\RequestStatus;

$showPlant = $showPlant ?? false;
$showBy ??= true;
?>
<div class="table-scroll">
    <table class="table">
        <thead>
            <tr><th scope="col">Request</th><?= $showPlant ? '<th scope="col">Plant</th>' : '' ?><th scope="col">Asked</th><th scope="col">For</th><?= $showBy ? '<th scope="col">By</th>' : '' ?><th scope="col">Status</th><th scope="col">Note</th></tr>
        </thead>
        <tbody>
        <?php foreach ($requests as $item): ?>
            <tr>
                <td><a href="<?= $this->e($this->url($item->path())) ?>">Request <?= $this->e((string) $item->id) ?></a></td>
                <?php if ($showPlant): ?>
                    <td>
                        <a href="<?= $this->e($this->url('/plants/' . $item->plantCode())) ?>"><?= $this->e($item->plantCode()) ?></a>
                        <?= $this->e((string) $item->plantName) ?>
                    </td>
                <?php endif; ?>
                <td class="nowrap"><?= $this->e($this->localDate($item->createdAt)) ?></td>
                <td><?= $this->e($item->asksFor()) ?></td>
                <?php if ($showBy): ?><td><?= $this->e($item->requestedByName) ?></td><?php endif; ?>
                <td>
                    <?= $this->e($item->status->label()) ?><?php if ($item->decidedAt !== null): ?>,
                    <span class="nowrap"><?= $this->e($this->localDate($item->decidedAt)) ?></span><?php endif; ?>
                    <?php if ($item->decidedByName !== null && in_array($item->status, [RequestStatus::Approved, RequestStatus::Declined], true)): ?>
                        by <?= $this->e($item->decidedByName) ?>
                    <?php endif; ?>
                </td>
                <td><?= $this->e((string) $item->decisionNoteShown()) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
