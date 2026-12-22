<?php
/**
 * The boxes that say how a plant arrived, shared by the collection record's
 * form (its first receipt) and the form of a later receipt (D159): who it
 * came from, with "Show who I received this from" for the holder only,
 * "Received as" and "Number received". All optional.
 *
 * @var \SarrSelectReg\Core\View        $this
 * @var list<\SarrSelectReg\Users\User> $members  members it can have come from
 * @var bool                            $isHolder true when the holder is the one editing
 * @var array<string, mixed>            $old      the values in form shape
 * @var array<string, string>           $errors
 * @var array<string, string>           $receivedAsChoices the "Received as" choices, key => label (Collections\ReceivedAs::choices())
 */

use SarrSelectReg\Collections\CopyReceipt;
use SarrSelectReg\Collections\GrowerCopyDetails;

$fromError = $errors['from_user_id'] ?? null;
?>
<fieldset class="form-field form-field__group<?= $fromError !== null || isset($errors['from_name']) ? ' has-error' : '' ?>">
    <legend>Received from (optional)</legend>
    <div class="form-field__help">
        Who the plant came from: choose a member, or type a name. Leave both empty for a plant raised here.
    </div>
    <div class="form-field<?= $fromError !== null ? ' has-error' : '' ?>">
        <label for="field-from_user_id">A member of this site</label>
        <select id="field-from_user_id" name="from_user_id" <?= $this->fieldState('field-from_user_id', $fromError) ?>>
            <option value="">—</option>
            <?php foreach ($members as $member): ?>
                <option value="<?= $member->id ?>" <?= (string) ($old['from_user_id'] ?? '') === (string) $member->id ? 'selected' : '' ?>><?= $this->e($member->displayName) ?></option>
            <?php endforeach; ?>
        </select>
        <?= $this->partial('partials/field-error', ['id' => 'field-from_user_id', 'error' => $fromError]) ?>
    </div>
    <?= $this->partial('partials/form-field', [
        'name' => 'from_name', 'label' => 'Or someone else', 'value' => (string) ($old['from_name'] ?? ''),
        'help' => 'A grower without an account, a nursery, a society sale...',
        'error' => $errors['from_name'] ?? null, 'maxlength' => GrowerCopyDetails::FROM_NAME_MAX,
    ]) ?>
    <?php if ($isHolder): ?>
        <div class="form-field">
            <label class="form-field__check">
                <input type="checkbox" name="show_source" value="1" <?= !empty($old['show_source']) ? 'checked' : '' ?>>
                Show who I received this from
            </label>
            <div class="form-field__help">
                Unticked, only you, Moderators and Admins can read who the plant came from. Tick it when
                that person or nursery is happy to be named on this site.
            </div>
        </div>
    <?php endif; ?>
</fieldset>

<div class="form-field<?= isset($errors['received_as']) ? ' has-error' : '' ?>">
    <label for="field-received_as">Received as (optional)</label>
    <select id="field-received_as" name="received_as" <?= $this->fieldState('field-received_as', $errors['received_as'] ?? null, hasHelp: true) ?>>
        <option value="">Not recorded</option>
        <?php foreach ($receivedAsChoices as $key => $label): ?>
            <option value="<?= $this->e($key) ?>" <?= (string) ($old['received_as'] ?? '') === $key ? 'selected' : '' ?>><?= $this->e($label) ?></option>
        <?php endforeach; ?>
    </select>
    <div class="form-field__help" id="field-received_as-help">What arrived: a division of the plant, a seedling, seed, or a unique plant (one individual with no divisions taken, the only one of its kind, held by its owner).</div>
    <?= $this->partial('partials/field-error', ['id' => 'field-received_as', 'error' => $errors['received_as'] ?? null]) ?>
</div>

<div class="form-field<?= isset($errors['number_received']) ? ' has-error' : '' ?>">
    <label for="field-number_received">Number received (optional)</label>
    <input type="number" id="field-number_received" name="number_received" min="1" max="<?= CopyReceipt::NUMBER_MAX ?>" step="1"
           value="<?= $this->e((string) ($old['number_received'] ?? '')) ?>" <?= $this->fieldState('field-number_received', $errors['number_received'] ?? null, hasHelp: true) ?>>
    <div class="form-field__help" id="field-number_received-help">How many you received then, not how many are alive now.</div>
    <?= $this->partial('partials/field-error', ['id' => 'field-number_received', 'error' => $errors['number_received'] ?? null]) ?>
</div>
