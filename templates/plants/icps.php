<?php
/**
 * The ICPS designation of a plant: for an Admin, the forms that set, change
 * and clear it; for a Moderator, the form that suggests a change for an
 * Admin to decide (D100).
 *
 * @var \SarrSelectReg\Core\View                $this
 * @var \SarrSelectReg\Plants\Plant             $plant
 * @var bool                                    $canSet         true for an Admin; false for a Moderator, who suggests
 * @var string|null                             $blocker        for a Moderator: why no suggestion can be made now
 * @var \SarrSelectReg\Stages\StageRequest|null $openSuggestion the suggestion now waiting for an Admin, if any
 * @var array{action: string, icps_name: string, icps_note: string, stage: string, reason: string} $old
 * @var array<string, string>                   $errors
 */
use SarrSelectReg\Crosses\ParentName;
use SarrSelectReg\Plants\IcpsService;
use SarrSelectReg\Plants\Stage;
use SarrSelectReg\Stages\StageRequestService;

$plantLabel = $plant->code() . ($plant->name !== null ? ' · ' . $plant->name : '');
$registered = Stage::RegisteredCultivar->label();
// Shared by the Admin's form and the Moderator's: the registered name and where it is published.
$nameFields = function () use ($old, $errors): string {
    return $this->partial('partials/form-field', [
        'name' => 'icps_name', 'label' => 'Registered name', 'value' => $old['icps_name'],
        'maxlength' => ParentName::MAX_LENGTH, 'error' => $errors['icps_name'] ?? null,
        'help' => 'The cultivar name as the ICPS registered it. It may be the same as the plant\'s name here.',
    ]) . $this->partial('partials/form-field', [
        'name' => 'icps_note', 'label' => 'Where it is published (optional)', 'value' => $old['icps_note'],
        'maxlength' => IcpsService::NOTE_MAX, 'error' => $errors['icps_note'] ?? null,
        'help' => 'For example the issue of the Carnivorous Plant Newsletter, or the address of the ICPS page.',
    ]);
};
?>
<p class="breadcrumb">
    <a href="<?= $this->e($this->url('/plants')) ?>">Plants</a> ›
    <a href="<?= $this->e($this->url($plant->path())) ?>"><?= $this->e($plant->code()) ?></a> ›
</p>
<h1>ICPS designation: <?= $this->e($plantLabel) ?></h1>

<section class="card">
    <p>
        <?= $this->partial('partials/stage-pill', ['plant' => $plant]) ?>
    </p>
    <?php if ($plant->icpsRegistered): ?>
        <p>
            Registered with the ICPS as <strong><?= $this->e((string) $plant->icpsName) ?></strong>.
            <?php if ($plant->icpsNote !== null): ?>Published: <?= $this->e($plant->icpsNote) ?><?php endif; ?>
        </p>
    <?php else: ?>
        <p class="muted">This plant has no ICPS designation.</p>
    <?php endif; ?>
    <p class="muted">
        The designation marks a cultivar registered with the International Carnivorous Plant Society. A plant
        that has it is a <?= $this->e($registered) ?> here, whatever its stage was, and stays one while it has it.
        Only an Admin sets, changes or clears it; a Moderator can suggest a change.
    </p>
    <?php if ($openSuggestion !== null): ?>
        <p>
            <?= $this->e($openSuggestion->requestedByName) ?> has suggested a change, which waits for an Admin:
            <a href="<?= $this->e($this->url($openSuggestion->path())) ?>">request <?= $this->e((string) $openSuggestion->id) ?></a>.
            <?php if ($canSet): ?>Changing the designation here closes it.<?php endif; ?>
        </p>
    <?php endif; ?>
    <?= $this->partial('partials/form-message', ['message' => $errors['form'] ?? null]) ?>
</section>

<?php if ($plant->isRemoved()): ?>
    <section class="card">
        <p class="muted">This record has been removed, so its designation cannot be changed.</p>
    </section>
<?php elseif ($canSet): ?>
    <section class="card">
        <h2><?= $plant->icpsRegistered ? 'Change the registered name or publication' : 'Set the designation' ?></h2>
        <?php if (!$plant->icpsRegistered && $plant->stage !== Stage::RegisteredCultivar): ?>
            <p class="muted">
                <?= $this->e($plant->code()) ?> is now: <?= $this->e($plant->stage->label()) ?>. Setting the designation
                makes it a <?= $this->e($registered) ?> at once.
            </p>
        <?php endif; ?>
        <form method="post" action="<?= $this->e($this->url($plant->path() . '/icps')) ?>" class="form-stack">
            <?= $this->csrfField() ?>
            <input type="hidden" name="action" value="<?= IcpsService::SET ?>">
            <?= $nameFields() ?>
            <button type="submit" class="btn"><?= $plant->icpsRegistered ? 'Save' : 'Set the ICPS designation' ?></button>
        </form>
    </section>

    <?php if ($plant->icpsRegistered): ?>
        <section class="card">
            <h2>Clear the designation</h2>
            <p class="muted">
                For a designation set by mistake. Choose the stage the plant has without it; the change is kept
                in the stage history with your reason.
            </p>
            <form method="post" action="<?= $this->e($this->url($plant->path() . '/icps')) ?>" class="form-stack">
                <?= $this->csrfField() ?>
                <input type="hidden" name="action" value="<?= IcpsService::CLEAR ?>">
                <div class="form-field<?= isset($errors['stage']) ? ' has-error' : '' ?>">
                    <label for="field-stage">Stage without the designation</label>
                    <select name="stage" id="field-stage" required>
                        <?php foreach (array_reverse(Stage::cases()) as $stage): ?>
                            <option value="<?= $this->e($stage->value) ?>" <?= $old['stage'] === $stage->value ? 'selected' : '' ?>>
                                <?= $this->e($stage->label()) ?><?= $stage === $plant->stage ? ' (as it is now)' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (isset($errors['stage'])): ?>
                        <div class="form-field__error"><?= $this->e($errors['stage']) ?></div>
                    <?php endif; ?>
                </div>
                <?= $this->partial('partials/form-field', [
                    'name' => 'reason', 'label' => 'Reason (required)', 'value' => $old['reason'], 'required' => true,
                    'maxlength' => IcpsService::NOTE_MAX, 'error' => $errors['reason'] ?? null,
                ]) ?>
                <button type="submit" class="btn btn--outline">Clear the ICPS designation</button>
            </form>
        </section>
    <?php endif; ?>
<?php elseif ($blocker !== null): ?>
    <section class="card">
        <p><?= $this->e($blocker) ?></p>
    </section>
<?php else: ?>
    <section class="card">
        <h2>Suggest a change</h2>
        <p class="muted">Your suggestion goes to the review queue for an Admin to approve or decline. Everyone can read it.</p>
        <form method="post" action="<?= $this->e($this->url($plant->path() . '/icps/suggest')) ?>" class="form-stack">
            <?= $this->csrfField() ?>
            <?php if ($plant->icpsRegistered): ?>
                <fieldset class="form-field form-field__group<?= isset($errors['action']) ? ' has-error' : '' ?>">
                    <legend>What you suggest (required)</legend>
                    <label class="form-field__check">
                        <input type="radio" name="action" value="<?= IcpsService::SET ?>" required
                            <?= $old['action'] === IcpsService::SET ? 'checked' : '' ?>>
                        Change the registered name or publication, as filled in below
                    </label>
                    <label class="form-field__check">
                        <input type="radio" name="action" value="<?= IcpsService::CLEAR ?>" required
                            <?= $old['action'] === IcpsService::CLEAR ? 'checked' : '' ?>>
                        Clear the designation: this plant is not registered with the ICPS
                    </label>
                    <?php if (isset($errors['action'])): ?>
                        <div class="form-field__error"><?= $this->e($errors['action']) ?></div>
                    <?php endif; ?>
                </fieldset>
            <?php else: ?>
                <input type="hidden" name="action" value="<?= IcpsService::SET ?>">
            <?php endif; ?>
            <?= $nameFields() ?>
            <div class="form-field<?= isset($errors['reason']) ? ' has-error' : '' ?>">
                <label for="field-reason">Reason (required)</label>
                <div class="form-field__help" id="field-reason-help">Why, and where an Admin can check it.</div>
                <textarea id="field-reason" name="reason" rows="4" required aria-describedby="field-reason-help"
                          maxlength="<?= StageRequestService::REASON_MAX ?>"><?= $this->e($old['reason']) ?></textarea>
                <?php if (isset($errors['reason'])): ?>
                    <div class="form-field__error"><?= $this->e($errors['reason']) ?></div>
                <?php endif; ?>
            </div>
            <button type="submit" class="btn">Send the suggestion</button>
        </form>
    </section>
<?php endif; ?>
