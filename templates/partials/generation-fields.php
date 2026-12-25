<?php
/**
 * The generation of a cross or of a plant entered directly (D230), after the
 * parents: "Generation", and for a backcross "Crossed back to". The same on
 * both forms.
 *
 * generation.js shows "Crossed back to" only while a backcross is chosen and
 * the record has two parents (no "Self-pollinated", no "Not from a recorded
 * cross"). Without JavaScript it always shows, and the site ignores it where
 * it has no meaning (Plants\RecordedGeneration::columnsFrom()).
 *
 * A form that includes this also loads js/generation.js.
 *
 * @var \SarrSelectReg\Core\View                     $this
 * @var array<string, mixed>                         $old    generation, backcross_to, as typed or as stored
 * @var array<string, string>                        $errors
 * @var list<\SarrSelectReg\Plants\GenerationHint>   $hints  what the records suggest (GenerationHints); none for a new record
 */

use SarrSelectReg\Plants\Generation;
use SarrSelectReg\Plants\RecordedGeneration;

$chosen = (string) ($old['generation'] ?? '');
$side = (string) ($old['backcross_to'] ?? '');
$generationError = $errors['generation'] ?? null;
$sideError = $errors['backcross_to'] ?? null;
?>
<div class="form-columns" data-generation-fields>
    <div class="form-field<?= $generationError !== null ? ' has-error' : '' ?>">
        <label for="field-generation">Generation (optional)</label>
        <div class="form-field__help" id="field-generation-help">
            A first cross, a later generation, or a backcross.
            <?php foreach ($hints as $hint): ?>
                <p class="form-field__hint"><strong>Suggestion:</strong> <?= $this->e($hint->sentence) ?></p>
            <?php endforeach; ?>
        </div>
        <select id="field-generation" name="generation" <?= $this->fieldState('field-generation', $generationError, hasHelp: true) ?>>
            <option value="">Not recorded</option>
            <?php foreach (Generation::cases() as $generation): ?>
                <option value="<?= $this->e($generation->value) ?>"<?= $generation->isBackcross() ? ' data-backcross' : '' ?><?= $chosen === $generation->value ? ' selected' : '' ?>><?= $this->e($generation->label()) ?></option>
            <?php endforeach; ?>
        </select>
        <?= $this->partial('partials/field-error', ['id' => 'field-generation', 'error' => $generationError]) ?>
        <details class="form-help-more">
            <summary>More about generations</summary>
            <div class="form-field__help">
                <p>F1: the first cross between two different parents.</p>
                <p>
                    F2: an F1 selfed, or two F1 plants of the same cross crossed together. The same again is an F3.
                </p>
                <p>
                    Backcross: the offspring crossed again with one of its parents, or with that parent's species.
                    Once is BC1; crossing the BC1 with that parent again is BC2.
                </p>
                <p>It can also be used within one species, and it changes nothing about the plant's class or makeup.</p>
            </div>
        </details>
    </div>
    <div class="form-field<?= $sideError !== null ? ' has-error' : '' ?>" data-backcross-to>
        <label for="field-backcross_to">Crossed back to</label>
        <div class="form-field__help" id="field-backcross_to-help">For a backcross: the parent it goes back to.</div>
        <select id="field-backcross_to" name="backcross_to" <?= $this->fieldState('field-backcross_to', $sideError, hasHelp: true) ?>>
            <option value="">Not recorded</option>
            <?php foreach (RecordedGeneration::SIDES as $value => $label): ?>
                <option value="<?= $this->e($value) ?>"<?= $side === $value ? ' selected' : '' ?>><?= $this->e($label) ?></option>
            <?php endforeach; ?>
        </select>
        <?= $this->partial('partials/field-error', ['id' => 'field-backcross_to', 'error' => $sideError]) ?>
    </div>
</div>
