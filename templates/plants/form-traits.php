<?php
/**
 * The "Traits" group of the plant form: one dropdown for each trait of the
 * trait list (D159), each "Not recorded" or one of the seven choices of
 * TraitState. Everything is optional.
 *
 * Each trait carries the species it occurs in (data-species, D192);
 * js/trait-species.js hides a trait that occurs in none of the species chosen
 * in the Makeup group above, unless it is recorded on the plant
 * (data-recorded), which is never hidden. With no species chosen every trait
 * shows, and without JavaScript every trait shows; the server refuses a
 * trait newly set outside the plant's species (PlantTraitService::read()).
 *
 * Not drawn when there is no trait to offer, which is how the pick-out form
 * leaves the group out (PlantFormController::formPage()).
 *
 * @var \SarrSelectReg\Core\View                 $this
 * @var list<\SarrSelectReg\Plants\PlantTrait>   $traits the traits offered, in list order
 * @var list<int>                                $recorded the ids of the traits recorded on the plant
 * @var array<int|string, mixed>                 $input  trait id => the chosen state's value, as sent or as stored
 * @var array<string, string>                    $errors keys traits.<trait id>
 */

use SarrSelectReg\Plants\TraitState;

if ($traits === []) {
    return;
}
$hasError = array_filter(array_keys($errors), static fn (string $key): bool => str_starts_with($key, 'traits.')) !== [];
?>
<fieldset class="form-field form-field__group<?= $hasError ? ' has-error' : '' ?>" id="field-traits">
    <legend>Traits (optional)</legend>
    <div class="form-field__help" id="field-traits-help">
        What you know of each trait; leave "<?= $this->e(TraitState::NOT_RECORDED) ?>" where you know nothing.
    </div>
    <details class="form-help-more">
        <summary>More about traits</summary>
        <div class="form-field__help">
            <em>Homozygous (200%)</em>: it has the trait from both parents.
            <em>Heterozygous (Het., 100%)</em>: it has it from one parent and can pass it on.
            <em>66%, 50% or 25% pHet.</em>: possibly heterozygous, with the chance that follows from its parents.
            <em>Not present (0%)</em>: looked into, and it does not have it.
            <em>? (Unsure)</em>: looked into, and still not known.
        </div>
    </details>
    <div class="trait-choices">
        <?php foreach ($traits as $trait): ?>
            <?php
            $id = 'field-trait-' . $trait->id;
            $chosen = is_string($input[$trait->id] ?? null) ? $input[$trait->id] : '';
            $error = $errors['traits.' . $trait->id] ?? null;
            $describedBy = 'field-traits-help' . ($error !== null ? ' ' . $id . '-error' : '');
            ?>
            <div class="trait-choices__one<?= $error !== null ? ' has-error' : '' ?>"
                 data-species="<?= $this->e(implode(' ', $trait->speciesIds)) ?>"<?= in_array($trait->id, $recorded, true) ? ' data-recorded' : '' ?>>
                <label for="<?= $this->e($id) ?>">
                    <?= $this->e($trait->name) ?><?= $trait->isActive ? '' : ' <span class="muted small">(retired)</span>' ?>
                </label>
                <select id="<?= $this->e($id) ?>" name="traits[<?= $trait->id ?>]"
                        aria-describedby="<?= $this->e($describedBy) ?>"
                        <?= $error !== null ? 'aria-invalid="true"' : '' ?>>
                    <option value=""><?= $this->e(TraitState::NOT_RECORDED) ?></option>
                    <?php foreach (TraitState::cases() as $state): ?>
                        <option value="<?= $this->e($state->value) ?>" <?= $chosen === $state->value ? 'selected' : '' ?>><?= $this->e($state->label()) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if ($error !== null): ?>
                    <div class="form-field__error" id="<?= $this->e($id) ?>-error"><?= $this->e($error) ?></div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
</fieldset>
<script src="<?= $this->e($this->asset('js/trait-species.js')) ?>" defer></script>
