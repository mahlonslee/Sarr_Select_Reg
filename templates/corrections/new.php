<?php
/**
 * Suggest a correction to one field of a record the member cannot edit
 * (DECISIONS D162 (1a), (3a)): which field, what it should say, and why.
 * Each choice of field shows its value now. When this member may not
 * suggest, the page says why and shows no form.
 *
 * @var \SarrSelectReg\Core\View                                              $this
 * @var \SarrSelectReg\Corrections\CorrectionRecord                           $record
 * @var list<array{key: string, label: string, value: string, max: int}>     $fields  the fields the record offers, "Something else" last
 * @var string|null                                                           $why     why this member may not suggest, or null
 * @var bool                                                                  $canEdit true when the member may edit the record themself
 * @var array{field_key: string, suggested_value: string, reason: string}     $old
 * @var array<string, string>                                                 $errors
 */
use SarrSelectReg\Corrections\CorrectionFields;
use SarrSelectReg\Corrections\CorrectionService;

// A long value is cut in the list of choices; the suggestion's page shows it whole.
$short = static fn (string $value): string => mb_strlen($value) > 60 ? mb_substr($value, 0, 57) . '…' : $value;
?>
<p class="breadcrumb">
    <a href="<?= $this->e($this->url($record->path())) ?>"><?= $this->e($record->code()) ?></a> ›
</p>
<h1>Suggest a correction: <?= $this->e($record->label()) ?></h1>

<?php if ($why !== null): ?>
    <section class="card">
        <p><?= $this->e($why) ?></p>
        <p>
            <?php if ($canEdit): ?>
                <a class="btn" href="<?= $this->e($this->url($record->target->editPathOf($record->id))) ?>">Edit <?= $this->e($record->code()) ?></a>
            <?php endif; ?>
            <a class="btn btn--outline" href="<?= $this->e($this->url($record->path())) ?>">Back to <?= $this->e($record->code()) ?></a>
        </p>
    </section>
<?php else: ?>
    <section class="card">
        <p class="muted">
            Seen something wrong on this record? Pick the field, say what it should be and why. The member who added
            the record and the Moderators see your suggestion and decide; you can follow it on
            <a href="<?= $this->e($this->url('/my/suggestions')) ?>">My suggestions</a>. Nobody else sees it.
            For a wrong parent link, a duplicate or anything without a field of its own, choose "Something else".
        </p>
        <?= $this->partial('partials/form-message', ['message' => $errors['form'] ?? null]) ?>
        <form method="post" action="<?= $this->e($this->url('/corrections/new')) ?>" class="form-stack">
            <?= $this->csrfField() ?>
            <input type="hidden" name="kind" value="<?= $this->e($record->target->slug()) ?>">
            <input type="hidden" name="id" value="<?= $this->e((string) $record->id) ?>">

            <div class="form-field<?= isset($errors['field_key']) ? ' has-error' : '' ?>">
                <label for="field-field_key">Which field is wrong (required)</label>
                <div class="form-field__help" id="field-field_key-help">Each choice shows what the record says now.</div>
                <select id="field-field_key" name="field_key" required aria-describedby="field-field_key-help">
                    <option value="">Choose a field</option>
                    <?php foreach ($fields as $field): ?>
                        <option value="<?= $this->e($field['key']) ?>"<?= $old['field_key'] === $field['key'] ? ' selected' : '' ?>>
                            <?= $this->e($field['label']) ?><?php if ($field['key'] !== CorrectionFields::OTHER): ?>
                                (now: <?= $this->e($field['value'] === '' ? 'empty' : $short($field['value'])) ?>)<?php endif; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (isset($errors['field_key'])): ?>
                    <div class="form-field__error"><?= $this->e($errors['field_key']) ?></div>
                <?php endif; ?>
            </div>

            <div class="form-field<?= isset($errors['suggested_value']) ? ' has-error' : '' ?>">
                <label for="field-suggested_value">What it should say (required)</label>
                <div class="form-field__help" id="field-suggested_value-help">
                    For a field: its right value, as it should be written. For "Something else": what is wrong and what
                    it should be. A date or a number may be written as you would say it; whoever makes the change checks it.
                </div>
                <textarea id="field-suggested_value" name="suggested_value" rows="3" required
                          aria-describedby="field-suggested_value-help"
                          maxlength="<?= CorrectionFields::OTHER_MAX ?>"><?= $this->e($old['suggested_value']) ?></textarea>
                <?php if (isset($errors['suggested_value'])): ?>
                    <div class="form-field__error"><?= $this->e($errors['suggested_value']) ?></div>
                <?php endif; ?>
            </div>

            <div class="form-field<?= isset($errors['reason']) ? ' has-error' : '' ?>">
                <label for="field-reason">Why (required)</label>
                <div class="form-field__help" id="field-reason-help">
                    How you know: a label, a note, a photo on your own record (say where).
                    <?= CorrectionService::REASON_MIN ?> to <?= CorrectionService::REASON_MAX ?> characters.
                </div>
                <textarea id="field-reason" name="reason" rows="5" required aria-describedby="field-reason-help"
                          minlength="<?= CorrectionService::REASON_MIN ?>"
                          maxlength="<?= CorrectionService::REASON_MAX ?>"><?= $this->e($old['reason']) ?></textarea>
                <?php if (isset($errors['reason'])): ?>
                    <div class="form-field__error"><?= $this->e($errors['reason']) ?></div>
                <?php endif; ?>
            </div>

            <p>
                <button type="submit" class="btn">Send the suggestion</button>
                <a class="btn btn--outline" href="<?= $this->e($this->url($record->path())) ?>">Cancel</a>
            </p>
        </form>
    </section>
<?php endif; ?>
