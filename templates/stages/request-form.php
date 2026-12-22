<?php
/**
 * Ask for a plant's next stage: the evidence as it stands, and a reason box.
 * When no request can be made right now, it says why and shows no form.
 *
 * @var \SarrSelectReg\Core\View                 $this
 * @var \SarrSelectReg\Plants\Plant              $plant
 * @var \SarrSelectReg\Plants\Stage|null         $target   the stage that can be asked for, or null
 * @var list<string>                             $blockers why no request can be made now; empty when one can
 * @var \SarrSelectReg\Stages\StageRequest|null  $openRequest the plant's open request, if it has one
 * @var 'edit'|'suggest'|null                    $nameFix  when the name stands in the way: the member can edit the plant,
 *                                                         or can suggest a correction; null otherwise
 * @var bool                                     $nameTaken true when that is because another plant has the name already
 * @var array{cultivar: ?\SarrSelectReg\Cultivars\Cultivar, plants: list<\SarrSelectReg\Plants\Plant>, label: ?\SarrSelectReg\Cultivars\Cultivar}|null $cultivarNote CultivarReader::aboutProposal()
 * @var \SarrSelectReg\Stages\StageRequest|null  $declined the earlier decline this request must answer (D108)
 * @var array<string, mixed>                     $evidence EvidenceService::summary()
 * @var array{reason: string, changed_since: string} $old
 * @var array<string, string>                    $errors
 */
use SarrSelectReg\Corrections\CorrectionTarget;
use SarrSelectReg\Stages\StageRequestService;

// A removed plant is called by its ID alone, as on its own page (D161 point 9).
$plantLabel = $plant->code() . ($plant->name !== null && !$plant->isRemoved() ? ' · ' . $plant->name : '');
?>
<?= $this->partial('partials/breadcrumb', ['crumbs' => [
    ['label' => 'Plants', 'path' => '/plants'],
    ['label' => $plant->code(), 'path' => $plant->path()],
]]) ?>
<h1>Ask for a stage: <?= $this->e($plantLabel) ?></h1>

<?php if ($blockers !== []): ?>
    <section class="card">
        <?php foreach ($blockers as $blocker): ?>
            <p><?= $this->e($blocker) ?></p>
        <?php endforeach; ?>
        <?php if ($openRequest !== null): ?>
            <p>
                <?= $this->e($openRequest->requestedByName) ?> asked for <?= $this->e($openRequest->asksFor()) ?>
                in request <?= $this->e((string) $openRequest->id) ?>:
                <a href="<?= $this->e($this->url($openRequest->path())) ?>">Read the open request</a>.
            </p>
        <?php elseif ($nameFix === 'edit'): ?>
            <p><a href="<?= $this->e($this->url($plant->path() . '/edit')) ?>">Edit <?= $this->e($plant->code()) ?></a> to <?= $nameTaken ? 'give it another name' : 'fill in its clone name' ?>.</p>
        <?php elseif ($nameFix === 'suggest' && $nameTaken): ?>
            <p>
                <a href="<?= $this->e($this->url('/corrections/new', ['kind' => CorrectionTarget::Plant->slug(), 'id' => $plant->id, 'field' => 'name'])) ?>">Suggest another name as a correction</a>.
                The member who added <?= $this->e($plant->code()) ?> and the Moderators see your suggestion.
            </p>
        <?php elseif ($nameFix === 'suggest'): ?>
            <p>
                <a href="<?= $this->e($this->url('/corrections/new', ['kind' => CorrectionTarget::Plant->slug(), 'id' => $plant->id, 'field' => 'name'])) ?>">Suggest the clone name as a correction</a>:
                give the full name as it should read and say in your reason which words are the clone's own.
                The member who added <?= $this->e($plant->code()) ?> and the Moderators see your suggestion.
            </p>
        <?php endif; ?>
        <p><a class="btn btn--outline" href="<?= $this->e($this->url($plant->path())) ?>">Back to <?= $this->e($plant->code()) ?></a></p>
    </section>
<?php else: ?>
    <section class="card">
        <p>
            <?= $this->e($plant->code()) ?> is now:
            <span class="stage-pill stage-pill--<?= $plant->stage->rank() ?>"><?= $this->e($plant->stage->label()) ?></span>
            You are asking for:
            <span class="stage-pill stage-pill--<?= $target->rank() ?>"><?= $this->e($target->label()) ?></span>
        </p>
        <p class="muted"><?= $this->e($target->meaning()) ?></p>
        <p class="muted">
            A Moderator or Admin decides, with the evidence below in front of them. Your name, your reason and
            the decision can be read by everyone. You can withdraw the request while it is open.
        </p>
    </section>

    <section class="card">
        <h2>Evidence</h2>
        <p class="muted">As it stands today. These numbers are kept with your request.</p>
        <?= $this->partial('partials/evidence-summary', ['evidence' => $evidence]) ?>
    </section>

    <?= $this->partial('stages/cultivar-note', ['plant' => $plant, 'note' => $cultivarNote]) ?>

    <?php if ($declined !== null): ?>
        <section class="card">
            <h2>The earlier request was declined</h2>
            <p>
                <a href="<?= $this->e($this->url($declined->path())) ?>">Request <?= $this->e((string) $declined->id) ?></a>,
                declined by <?= $this->e((string) $declined->decidedByName) ?>, <?= $this->e($this->localDate($declined->decidedAt)) ?>:
            </p>
            <p class="preserve-lines"><?= $this->e((string) $declined->decisionNote) ?></p>
        </section>
    <?php endif; ?>

    <section class="card">
        <h2>Your request</h2>
        <?= $this->partial('partials/form-message', ['message' => $errors['form'] ?? null]) ?>
        <form method="post" action="<?= $this->e($this->url($plant->path() . '/requests/new')) ?>" class="form-stack">
            <?= $this->csrfField() ?>
            <div class="form-field<?= isset($errors['reason']) ? ' has-error' : '' ?>">
                <label for="field-reason">Why should this plant be a <?= $this->e($target->label()) ?>? (required)</label>
                <div class="form-field__help" id="field-reason-help">
                    For example how it differs from similar plants, who grows it, and how it has done in their conditions.
                </div>
                <textarea id="field-reason" name="reason" rows="8" required <?= $this->fieldState('field-reason', $errors['reason'] ?? null, hasHelp: true) ?>
                          maxlength="<?= StageRequestService::REASON_MAX ?>"><?= $this->e($old['reason']) ?></textarea>
                <?= $this->partial('partials/field-error', ['id' => 'field-reason', 'error' => $errors['reason'] ?? null]) ?>
            </div>
            <?php if ($declined !== null): ?>
                <div class="form-field<?= isset($errors['changed_since']) ? ' has-error' : '' ?>">
                    <label for="field-changed_since">What has changed since the earlier request was declined? (required)</label>
                    <textarea id="field-changed_since" name="changed_since" rows="5" required <?= $this->fieldState('field-changed_since', $errors['changed_since'] ?? null) ?>
                              maxlength="<?= StageRequestService::REASON_MAX ?>"><?= $this->e($old['changed_since']) ?></textarea>
                    <?= $this->partial('partials/field-error', ['id' => 'field-changed_since', 'error' => $errors['changed_since'] ?? null]) ?>
                </div>
            <?php endif; ?>
            <div class="button-row">
                <button type="submit" class="btn">Ask for <?= $this->e($target->label()) ?></button>
                <a class="btn btn--outline" href="<?= $this->e($this->url($plant->path())) ?>">Cancel</a>
            </div>
        </form>
    </section>
<?php endif; ?>
