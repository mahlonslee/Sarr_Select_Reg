<?php
/**
 * Record or edit a Directional Cross: the two parents, the generation, then
 * the owner's custom fields.
 *
 * @var \SarrSelectReg\Core\View                             $this
 * @var \SarrSelectReg\Crosses\DirectionalCross|null         $cross      null when recording a new cross
 * @var array<string, mixed>                                 $old        pod_parent, pollen_parent, is_self, generation, backcross_to (and reason)
 * @var list<\SarrSelectReg\Plants\GenerationHint>          $generationHints what the records suggest as its generation
 * @var list<\SarrSelectReg\Fields\FieldDefinition>          $fields
 * @var array<int, list<\SarrSelectReg\Fields\OptionItem>>   $options
 * @var array<string, mixed>                                 $custom     custom values in form shape
 * @var array<string, string>                                $errors
 * @var \SarrSelectReg\Crosses\DirectionalCross|null         $duplicate  the same cross, already recorded
 * @var bool                                                 $needsReason true for a Moderator or Admin changing someone else's record (D61)
 * @var \SarrSelectReg\Corrections\CorrectionSuggestion|null $correction optional: the suggested correction being made ("Make this change", D162)
 */
$action = $cross === null ? '/crosses/new' : $cross->path() . '/edit';
$cancel = $cross === null ? '/crosses' : $cross->path();

$crumbs = [['label' => 'Crosses', 'path' => '/crosses']];
if ($cross !== null) {
    $crumbs[] = ['label' => $cross->code(), 'path' => $cross->path()];
}
?>
<?= $this->partial('partials/breadcrumb', ['crumbs' => $crumbs]) ?>
<h1><?= $cross === null ? 'Record a Directional Cross' : 'Edit ' . $this->e($cross->code()) ?></h1>
<?= $this->partial('partials/correction-banner', ['suggestion' => $correction ?? null]) ?>

<?php if ($duplicate !== null): ?>
    <div class="flash flash--warning" role="alert">
        This cross is already recorded as
        <a href="<?= $this->e($this->url($duplicate->path())) ?>"><?= $this->e($duplicate->code()) ?></a>
        (<?= $this->e($duplicate->title()) ?>).
        <?php if ($duplicate->isSelf): ?>
            The self of a plant is recorded once; add your own cross event to that record instead. If yours
            is a different plant of the same name, link that record's pod parent to its plant record first.
        <?php else: ?>
            Each pod × pollen pair is recorded once; add your own cross event to that record instead.
        <?php endif; ?>
    </div>
<?php endif; ?>

<section class="card">
    <?= $this->partial('partials/form-message', [
        'message' => $errors === [] ? null : 'Please fix the problems marked below.',
    ]) ?>
    <form method="post" action="<?= $this->e($this->url($action, isset($correction) ? ['suggestion' => $correction->id] : [])) ?>" class="form-stack">
        <?= $this->csrfField() ?>

        <?= $this->partial('partials/form-field', [
            'name' => 'pod_parent', 'label' => 'Pod parent (seed parent)', 'value' => $old['pod_parent'],
            'help' => 'The plant that carried the seed. Type its name as you know it.',
            'error' => $errors['pod_parent'] ?? null, 'required' => true, 'maxlength' => \SarrSelectReg\Crosses\ParentName::MAX_LENGTH,
        ]) ?>
        <div class="form-field">
            <label class="form-field__check">
                <input type="checkbox" data-no-two-parents name="is_self" value="1" data-self-cross <?= !empty($old['is_self']) ? 'checked' : '' ?>>
                Self-pollinated (the pod parent pollinated with its own pollen)
            </label>
            <p class="form-field__help">Shown as "<?= $this->e(\SarrSelectReg\Crosses\DirectionalCross::SELF_LABEL) ?>" in place of a pollen parent. A self has no reciprocal cross.</p>
        </div>
        <?php // Hidden while the box above is ticked (js/self-cross.js); a self has no pollen parent (D98). ?>
        <div data-self-cross-hides>
            <?= $this->partial('partials/form-field', [
                'name' => 'pollen_parent', 'label' => 'Pollen parent', 'value' => $old['pollen_parent'],
                'help' => 'The plant the pollen came from.',
                'error' => $errors['pollen_parent'] ?? null, 'required' => true, 'maxlength' => \SarrSelectReg\Crosses\ParentName::MAX_LENGTH,
            ]) ?>
        </div>
        <p class="muted small">
            Capital letters and extra spaces do not matter when the site checks for an existing cross,
            and "x" between names counts the same as "×".
        </p>

        <?= $this->partial('partials/generation-fields', ['old' => $old, 'errors' => $errors, 'hints' => $generationHints]) ?>

        <?= $this->partial('partials/custom-fields-form', [
            'fields' => $fields, 'options' => $options, 'input' => $custom, 'errors' => $errors,
        ]) ?>

        <?= $this->partial('partials/moderator-reason', [
            'needed' => $needsReason, 'value' => (string) ($old['reason'] ?? ''), 'error' => $errors['reason'] ?? null,
        ]) ?>

        <div class="button-row">
            <button type="submit" class="btn"><?= $cross === null ? 'Record cross' : 'Save' ?></button>
            <a class="btn btn--outline" href="<?= $this->e($this->url($cancel)) ?>">Cancel</a>
        </div>
    </form>
</section>
<script src="<?= $this->e($this->asset('js/self-cross.js')) ?>" defer></script>
<script src="<?= $this->e($this->asset('js/generation.js')) ?>" defer></script>
