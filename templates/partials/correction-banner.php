<?php
/**
 * Above a record's edit form opened with "Make this change"
 * (`?suggestion=<id>`; DECISIONS D162 (5a), Corrections\AppliesCorrections):
 * what was suggested and why, so the form can be changed to match. Saving a
 * change accepts the suggestion; saving nothing leaves it open. Draws
 * nothing when the form was opened without a suggestion.
 *
 * @var \SarrSelectReg\Core\View                             $this
 * @var \SarrSelectReg\Corrections\CorrectionSuggestion|null $suggestion
 */
use SarrSelectReg\Corrections\CorrectionFields;

if ($suggestion === null) {
    return;
}
?>
<section class="card correction-banner" aria-labelledby="correction-banner-heading">
    <h2 id="correction-banner-heading">
        Making suggested correction <?= $this->e((string) $suggestion->id) ?>
    </h2>
    <dl class="facts facts--compact">
        <dt>Field</dt>
        <dd><?= $this->e($suggestion->fieldLabel) ?></dd>
        <?php if ($suggestion->fieldKey !== CorrectionFields::OTHER): ?>
            <dt>Was (when suggested)</dt>
            <dd class="preserve-lines"><?= $this->e($suggestion->valueThen === '' ? '(empty)' : $suggestion->valueThen) ?></dd>
        <?php endif; ?>
        <dt>Suggested</dt>
        <dd class="preserve-lines"><strong><?= $this->e($suggestion->suggestedValue) ?></strong></dd>
        <dt>Why</dt>
        <dd class="preserve-lines"><?= $this->e($suggestion->reason) ?></dd>
        <dt>Suggested by</dt>
        <dd><?= $this->e($suggestion->suggestedByName) ?>, <?= $this->e($this->localDate($suggestion->createdAt)) ?></dd>
    </dl>
    <p class="muted">
        Change the form below as needed and save it: the suggestion is then accepted, with your change.
        Saving with nothing changed leaves it open.
        <a href="<?= $this->e($this->url($suggestion->path())) ?>">Back to the suggestion</a>
        to decline it or mark it already corrected.
    </p>
</section>
