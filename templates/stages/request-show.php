<?php
/**
 * One request to move a plant up a stage, or one suggestion about its ICPS
 * designation: who asked and why, the evidence, and what became of it. Open to everyone (D90).
 *
 * @var \SarrSelectReg\Core\View                 $this
 * @var \SarrSelectReg\Stages\StageRequest       $stageRequest
 * @var \SarrSelectReg\Plants\Plant              $plant
 * @var array<string, mixed>|null                $evidenceNow  today's evidence summary while the request is open, else null
 * @var list<\SarrSelectReg\Plants\Plant>         $sameNamed    while it is open, other plants with the plant's name
 * @var list<\SarrSelectReg\Plants\PlantNameClash> $nameClashes while it is open, plants that share a name with it through an other name (D227)
 * @var array{cultivar: ?\SarrSelectReg\Cultivars\Cultivar, plants: list<\SarrSelectReg\Plants\Plant>, label: ?\SarrSelectReg\Cultivars\Cultivar}|null $cultivarNote CultivarReader::aboutProposal()
 * @var list<\SarrSelectReg\Stages\StageRequest> $others       the plant's other requests, newest first
 * @var bool                                     $canWithdraw  true for the member who asked, while it is open
 * @var bool                                     $canDecide    true for a Moderator or Admin who may decide it (D83), while it is open
 * @var bool                                     $approvalSettles false when this reviewer's approval would be the first of two (D86)
 * @var bool                                     $canTakeBack  true for whoever gave the first approval, while the second is not given (D110)
 * @var string|null                              $whyNotDeciding for a Moderator or Admin kept out of the decision: why
 * @var array{decision: string, note: string}    $old          what the reviewer chose and typed, after a refused decision
 * @var array<string, string>                    $errors
 */
use SarrSelectReg\Plants\IcpsService;
use SarrSelectReg\Plants\Stage;
use SarrSelectReg\Stages\EvidenceService;
use SarrSelectReg\Stages\RequestStatus;
use SarrSelectReg\Stages\StageRequestService;

// While it is open and nothing has changed since it was asked, the evidence is shown once (W3-30).
$unchanged = $evidenceNow !== null && EvidenceService::sameNumbers($evidenceNow, $stageRequest->evidenceAsked);
?>
<?= $this->partial('partials/breadcrumb', ['crumbs' => [
    ['label' => 'Plants', 'path' => '/plants'],
    ['label' => $plant->code(), 'path' => $plant->path()],
]]) ?>
<h1>
    Request <?= $this->e((string) $stageRequest->id) ?>:
    <?= $this->e($plant->code()) ?><?= $plant->name !== null && !$plant->isRemoved() ? ' · ' . $this->e($plant->name) : '' ?>
</h1>

<section class="card">
    <dl class="facts facts--compact">
        <dt>Plant</dt>
        <dd>
            <a href="<?= $this->e($this->url($plant->path())) ?>"><?= $this->e($plant->code()) ?></a>
            <?php if ($plant->isRemoved()): ?><span class="muted">(this record has been removed)</span><?php endif; ?>
        </dd>
        <dt>Asked for</dt>
        <dd>
            <?php if (!$stageRequest->isIcps()): ?>
                <span class="stage-pill stage-pill--<?= $stageRequest->to->rank() ?>"><?= $this->e($stageRequest->to->label()) ?></span>
                <span class="muted">from <?= $this->e($stageRequest->from->label()) ?></span>
            <?php elseif ($stageRequest->icpsAction === IcpsService::CLEAR): ?>
                <strong>Clear the ICPS designation</strong>
                <span class="muted">(a suggestion; an Admin decides)</span>
            <?php else: ?>
                <strong>The ICPS designation</strong>, registered as <strong><?= $this->e((string) $stageRequest->icpsName) ?></strong>
                <span class="muted">(a suggestion; an Admin decides)</span>
                <?php if ($stageRequest->icpsNote !== null): ?>
                    <br>Published: <?= $this->e($stageRequest->icpsNote) ?>
                <?php endif; ?>
            <?php endif; ?>
        </dd>
        <dt>Asked by</dt>
        <dd><?= $this->e($stageRequest->requestedByName) ?>, <?= $this->e($this->localDate($stageRequest->createdAt)) ?></dd>
        <dt>Status</dt>
        <dd>
            <?php /* The colon follows the status with no space (W3-30), so no line break between them. */ ?>
            <strong><?= $this->e($stageRequest->status->label()) ?></strong><?php if ($stageRequest->awaitsSecondApproval()): ?><span class="muted">: approved once, waiting for another Moderator or an Admin to confirm</span>
            <?php elseif ($stageRequest->isOpen()): ?><span class="muted">: waiting for <?= $stageRequest->isIcps() ? 'an Admin' : 'a Moderator or Admin' ?> to decide</span>
            <?php elseif ($stageRequest->status === RequestStatus::Withdrawn): ?>
                by <?= $this->e((string) $stageRequest->decidedByName) ?>, <?= $this->e($this->localDate($stageRequest->decidedAt)) ?>
            <?php elseif ($stageRequest->status === RequestStatus::Closed): ?>
                <?= $this->e($this->localDate($stageRequest->decidedAt)) ?>
            <?php else: ?>
                by <?= $this->e((string) $stageRequest->decidedByName) ?>, <?= $this->e($this->localDate($stageRequest->decidedAt)) ?>
            <?php endif; ?>
        </dd>
    </dl>

    <h2>The reason given</h2>
    <p class="preserve-lines"><?= $this->e($stageRequest->reason) ?></p>
    <?php if ($stageRequest->changedSince !== null): ?>
        <h3>What has changed since the earlier request was declined</h3>
        <p class="preserve-lines"><?= $this->e($stageRequest->changedSince) ?></p>
    <?php endif; ?>

    <?php if ($stageRequest->firstApprovedBy !== null): ?>
        <h2>The first approval</h2>
        <p class="muted">
            By <?= $this->e((string) $stageRequest->firstApprovedByName) ?>, <?= $this->e($this->localDate($stageRequest->firstApprovedAt)) ?>.
            <?php if ($stageRequest->status === RequestStatus::Approved): ?>
                Confirmed by the decision below.
            <?php elseif (!$stageRequest->isOpen()): ?>
                It lapsed when the request ended without a second.
            <?php endif; ?>
        </p>
        <p class="preserve-lines"><?= $this->e((string) $stageRequest->firstNote) ?></p>
        <?php if ($canTakeBack): ?>
            <form method="post" action="<?= $this->e($this->url($stageRequest->path() . '/take-back')) ?>">
                <?= $this->csrfField() ?>
                <button type="submit" class="btn btn--outline">Take back my approval</button>
            </form>
        <?php endif; ?>
    <?php endif; ?>

    <?php if ($stageRequest->decisionNote !== null): ?>
        <h2><?= $stageRequest->status === RequestStatus::Closed ? 'Why it was closed' : 'The decision' ?></h2>
        <p class="preserve-lines"><?= $this->e((string) $stageRequest->decisionNoteShown()) ?></p>
    <?php endif; ?>

    <?php if ($canWithdraw): ?>
        <form method="post" action="<?= $this->e($this->url($stageRequest->path() . '/withdraw')) ?>">
            <?= $this->csrfField() ?>
            <button type="submit" class="btn btn--outline">Withdraw my request</button>
        </form>
    <?php endif; ?>
</section>

<?php // Above the Decide card, so it is also shown when the request was decided meanwhile and the form is gone. ?>
<?= $this->partial('partials/form-message', ['message' => $errors['form'] ?? null]) ?>
<?php if ($whyNotDeciding !== null): ?>
    <section class="card">
        <h2>Decide</h2>
        <p class="muted"><?= $this->e($whyNotDeciding) ?></p>
    </section>
<?php elseif ($canDecide): ?>
    <section class="card">
        <h2>Decide</h2>
        <p class="muted">
            Read the reason and the evidence below first.
            <?php if ($stageRequest->isIcps()): ?>
                Approving changes the ICPS designation of <?= $this->e($plant->code()) ?> as suggested, at once.
                <?php if ($stageRequest->icpsAction !== IcpsService::CLEAR && $plant->stage !== $stageRequest->to): ?>
                    It also makes the plant a <?= $this->e($stageRequest->to->label()) ?>.
                <?php endif; ?>
            <?php elseif ($approvalSettles): ?>
                Approving makes <?= $this->e($plant->code()) ?> a <?= $this->e(($cultivarNote['cultivar'] ?? null)?->icpsRegistered ? Stage::RegisteredCultivar->label() : $stageRequest->to->label()) ?> at once.
            <?php else: ?>
                A <?= $this->e($stageRequest->to->label()) ?> needs two approvals. Yours would be the first:
                <?= $this->e($plant->code()) ?> stays a <?= $this->e($stageRequest->from->label()) ?> until another
                Moderator or an Admin confirms it, and you can take your approval back until then.
            <?php endif; ?>
            Your name and your note are shown to everyone.
        </p>
        <form method="post" action="<?= $this->e($this->url($stageRequest->path() . '/decide')) ?>" class="form-stack">
            <?= $this->csrfField() ?>
            <fieldset class="form-field form-field__group<?= isset($errors['decision']) ? ' has-error' : '' ?>" <?= $this->groupState('field-decision', $errors['decision'] ?? null) ?>>
                <legend>Your decision (required)</legend>
                <label class="form-field__check">
                    <input type="radio" name="decision" value="<?= StageRequestService::APPROVE ?>" required
                        <?= $old['decision'] === StageRequestService::APPROVE ? 'checked' : '' ?>>
                    <?php if ($stageRequest->isIcps()): ?>
                        Approve: change the ICPS designation as suggested
                    <?php elseif (!$approvalSettles): ?>
                        Approve: the first of two approvals
                    <?php elseif ($stageRequest->awaitsSecondApproval()): ?>
                        Approve: confirm the first approval and make it a <?= $this->e($stageRequest->to->label()) ?>
                    <?php else: ?>
                        Approve: make it a <?= $this->e($stageRequest->to->label()) ?>
                    <?php endif; ?>
                </label>
                <label class="form-field__check">
                    <input type="radio" name="decision" value="<?= StageRequestService::DECLINE ?>" required
                        <?= $old['decision'] === StageRequestService::DECLINE ? 'checked' : '' ?>>
                    <?= $stageRequest->isIcps() ? 'Decline: the designation stays as it is' : 'Decline: it stays a ' . $this->e($stageRequest->from->label()) ?>
                </label>
                <?= $this->partial('partials/field-error', ['id' => 'field-decision', 'error' => $errors['decision'] ?? null]) ?>
            </fieldset>
            <div class="form-field<?= isset($errors['note']) ? ' has-error' : '' ?>">
                <label for="field-note">Note (required)</label>
                <div class="form-field__help" id="field-note-help">
                    Why you decided this way. After a decline it tells the next person what the plant still needs.
                </div>
                <textarea id="field-note" name="note" rows="5" required <?= $this->fieldState('field-note', $errors['note'] ?? null, hasHelp: true) ?>
                          maxlength="<?= StageRequestService::REASON_MAX ?>"><?= $this->e($old['note']) ?></textarea>
                <?= $this->partial('partials/field-error', ['id' => 'field-note', 'error' => $errors['note'] ?? null]) ?>
            </div>
            <button type="submit" class="btn">Record the decision</button>
        </form>
    </section>
<?php endif; ?>

<?php if ($evidenceNow !== null): ?>
    <section class="card">
        <h2>Evidence today</h2>
        <p class="muted">
            Only what everyone may see is counted.
            <?php if ($unchanged): ?>Unchanged since it was asked on <?= $this->e($this->localDate($stageRequest->createdAt)) ?>.<?php endif; ?>
        </p>
        <?= $this->partial('partials/evidence-summary', ['evidence' => $evidenceNow]) ?>
    </section>
<?php endif; ?>

<?= $this->partial('stages/cultivar-note', ['plant' => $plant, 'note' => $cultivarNote]) ?>

<?php if ($sameNamed !== [] || $nameClashes !== []): ?>
    <section class="card">
        <h2>Other plants with this name</h2>
        <p class="muted">
            From Cultivar upward no two plants may have the same name or the same clone name. An other name is not held to that, so look
            whether these are the same plant, or whether the name would confuse growers.
        </p>
        <?php foreach ($sameNamed as $other): ?>
            <p><a href="<?= $this->e($this->url($other->path())) ?>"><?= $this->e($other->code()) ?></a> has the same name; it is at the stage <?= $this->e($other->stage->label()) ?>.</p>
        <?php endforeach; ?>
        <?= $this->partial('plants/name-clashes', ['clashes' => $nameClashes]) ?>
    </section>
<?php endif; ?>

<?php if (!$unchanged): ?>
    <section class="card">
        <h2>Evidence when it was asked</h2>
        <p class="muted">As it stood on <?= $this->e($this->localDate($stageRequest->createdAt)) ?>.</p>
        <?= $this->partial('partials/evidence-summary', ['evidence' => $stageRequest->evidenceAsked, 'kept' => true]) ?>
    </section>
<?php endif; ?>

<?php if ($stageRequest->evidenceDecided !== null): ?>
    <section class="card">
        <h2>Evidence when it was decided</h2>
        <p class="muted">As it stood on <?= $this->e($this->localDate($stageRequest->decidedAt)) ?>.</p>
        <?= $this->partial('partials/evidence-summary', ['evidence' => $stageRequest->evidenceDecided, 'kept' => true]) ?>
    </section>
<?php endif; ?>

<?php if ($others !== []): ?>
    <section class="card">
        <h2>Other requests for this plant</h2>
        <?= $this->partial('partials/request-table', ['requests' => $others]) ?>
    </section>
<?php endif; ?>

<?= $this->partial('partials/history-link', ['kind' => \SarrSelectReg\Audit\LoggedKind::StageRequest, 'id' => $stageRequest->id]) ?>
