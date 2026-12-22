<?php
/**
 * Add or edit an Individual Plant Record. Three uses, one form:
 *   - pick a plant out of a Growout ($growout set, $plant null)
 *   - enter a plant directly        ($growout null, $plant null)
 *   - edit either kind              ($plant set; $growout set when it came from one)
 *
 * A plant from a Growout takes its parents from the cross, so they are shown,
 * not asked for; its generation (F1, a backcross..., D230) goes with them.
 *
 * @var \SarrSelectReg\Core\View                             $this
 * @var \SarrSelectReg\Plants\Plant|null                     $plant
 * @var \SarrSelectReg\Crosses\Growout|null                  $growout
 * @var \SarrSelectReg\Crosses\SeedCross|null                $seedCross         set with $growout
 * @var \SarrSelectReg\Crosses\DirectionalCross|null         $directionalCross  set with $growout
 * @var array<string, mixed>                                 $old      built-in values in form shape, with makeup[class], makeup[rows][…], traits[…], and on an edit other_names[…] and keep_old_name
 * @var list<\SarrSelectReg\Plants\GenerationHint>          $generationHints what the records suggest as the generation of a direct entry
 * @var array{species_or_hybrid: list<string>, variety: list<string>} $namePartsInUse what other plants have, suggested in the Identity group
 * @var list<string>|null                                    $cultivarNames the names "Labelled as cultivar" suggests; null leaves the box out (D248)
 * @var list<\SarrSelectReg\Fields\FieldDefinition>          $fields
 * @var array<int, list<\SarrSelectReg\Fields\OptionItem>>   $options
 * @var array<string, mixed>                                 $custom
 * @var list<\SarrSelectReg\Plants\Species>                  $species  the species of the Makeup group; none when picking out
 * @var list<\SarrSelectReg\Plants\Variety>                  $varieties the varieties offered beside them, each under its species
 * @var string|null                                          $classWarning how the class and shares on record contradict each other, or null
 * @var list<\SarrSelectReg\Plants\PlantTrait>               $traits   the traits of the Traits group; none when picking out
 * @var list<int>                                            $recordedTraits the ids of the traits recorded on the plant (never hidden)
 * @var array<string, string>                                $errors
 * @var string                                               $heading
 * @var bool                                                 $needsReason true for a Moderator or Admin changing someone else's record (D61)
 * @var \SarrSelectReg\Corrections\CorrectionSuggestion|null $correction optional: the suggested correction being made ("Make this change", D162)
 * @var array{cross: \SarrSelectReg\Crosses\DirectionalCross, side: string}|null $parentOf optional: the cross parent
 *      a direct entry is the record of; saving links it to the cross ("Create this parent's record", D173)
 */

use SarrSelectReg\Crosses\ParentName;
use SarrSelectReg\Cultivars\CultivarLabelService;
use SarrSelectReg\Plants\PlantName;

$parentOf ??= null;
if ($plant !== null) {
    $action = $plant->path() . '/edit';
    $cancel = $plant->path();
} elseif ($growout !== null) {
    $action = $growout->path() . '/plants/new';
    $cancel = $growout->path();
} else {
    $action = '/plants/new';
    $cancel = $parentOf !== null ? $parentOf['cross']->path() : '/plants';
}
$parentError = array_intersect_key($errors, ['pod_parent' => 1, 'pollen_parent' => 1, 'generation' => 1, 'backcross_to' => 1]) !== [];

if ($growout !== null) {
    $crumbs = [
        ['label' => 'Crosses', 'path' => '/crosses'],
        ['label' => $directionalCross->code(), 'path' => $directionalCross->path()],
        ['label' => $seedCross->code(), 'path' => $seedCross->path()],
        ['label' => $growout->code(), 'path' => $growout->path()],
    ];
} elseif ($parentOf !== null) {
    $crumbs = [
        ['label' => 'Crosses', 'path' => '/crosses'],
        ['label' => $parentOf['cross']->code(), 'path' => $parentOf['cross']->path()],
    ];
} else {
    $crumbs = [['label' => 'Plants', 'path' => '/plants']];
}
if ($plant !== null) {
    $crumbs[] = ['label' => $plant->code(), 'path' => $plant->path()];
}
?>
<?= $this->partial('partials/breadcrumb', ['crumbs' => $crumbs]) ?>
<h1><?= $this->e($heading) ?></h1>
<?= $this->partial('partials/correction-banner', ['suggestion' => $correction ?? null]) ?>
<?php if ($growout !== null): ?>
    <p class="muted">
        From <?= $this->e($growout->code()) ?>: <?= $this->e($directionalCross->title()) ?>.
        The plant takes its parents from that cross. It gets its own permanent SARR- ID.
        <?php if ($plant === null): ?>It is added to your collection. Its makeup and traits are added afterwards, from its page.<?php endif; ?>
    </p>
<?php elseif ($parentOf !== null): ?>
    <p class="muted">
        The plant record of the <?= $this->e($parentOf['side']) ?> parent of
        <?= $this->e($parentOf['cross']->code()) ?>, <?= $this->e($parentOf['cross']->title()) ?>.
        Its name is filled in as typed on the cross; change it if the plant is better known by another.
        On saving, the cross is linked to this record as that parent.
    </p>
<?php elseif ($plant === null): ?>
    <p class="muted">
        For a plant with no recorded Growout: a division, an old clone, a plant of unknown origin.
        A seedling from a recorded Growout is picked out from that Growout's page instead.
    </p>
<?php endif; ?>

<section class="card">
    <?= $this->partial('partials/form-message', [
        'message' => $errors === [] ? null : ($errors['form'] ?? 'Please fix the problems marked below.'),
    ]) ?>
    <form method="post" action="<?= $this->e($this->url($action, isset($correction) ? ['suggestion' => $correction->id] : [])) ?>" class="form-stack form-stack--wide">
        <?= $this->csrfField() ?>
        <?php if ($parentOf !== null): ?>
            <input type="hidden" name="parent_of" value="<?= $this->e($parentOf['cross']->code()) ?>">
            <input type="hidden" name="side" value="<?= $this->e($parentOf['side']) ?>">
        <?php endif; ?>

        <?= $this->partial('plants/form-identity', ['old' => $old, 'inUse' => $namePartsInUse, 'errors' => $errors]) ?>

        <?php if ($cultivarNames !== null): ?>
            <?= $this->partial('partials/form-field', [
                'name' => CultivarLabelService::FIELD, 'label' => 'Labelled as cultivar (optional)',
                'value' => is_string($old[CultivarLabelService::FIELD] ?? null) ? $old[CultivarLabelService::FIELD] : '',
                'maxlength' => ParentName::MAX_LENGTH, 'error' => $errors[CultivarLabelService::FIELD] ?? null, 'suggestions' => $cultivarNames,
                'help' => 'Received under this cultivar\'s name (see Cultivars). Not for its seedlings.',
            ]) ?>
        <?php endif; ?>

        <?php if ($plant !== null): ?>
            <?= $this->partial('plants/form-other-names', [
                'plantName' => PlantName::plain($plant->name), 'rows' => (array) ($old['other_names'] ?? []),
                'keepOld' => !empty($old['keep_old_name']), 'errors' => $errors,
            ]) ?>
        <?php endif; ?>

        <?php if ($growout === null): ?>
            <fieldset class="form-field form-field__group<?= $parentError ? ' has-error' : '' ?>">
                <legend>Parents</legend>
                <label class="form-field__check">
                    <input type="checkbox" data-no-two-parents name="no_cross" value="1" <?= !empty($old['no_cross']) ? 'checked' : '' ?>>
                    Not from a recorded cross (a species clone, or a plant whose parents are not a cross)
                </label>
                <div class="form-columns">
                    <?= $this->partial('partials/form-field', [
                        'name' => 'pod_parent', 'label' => 'Pod parent (seed parent)', 'value' => (string) ($old['pod_parent'] ?? ''),
                        'help' => 'Its name as you know it, or "unknown". Empty if the box above is ticked.',
                        'error' => $errors['pod_parent'] ?? null, 'maxlength' => ParentName::MAX_LENGTH,
                    ]) ?>
                    <?= $this->partial('partials/form-field', [
                        'name' => 'pollen_parent', 'label' => 'Pollen parent', 'value' => (string) ($old['pollen_parent'] ?? ''),
                        'help' => 'Type its name, "unknown", or "open pollinated".',
                        'error' => $errors['pollen_parent'] ?? null, 'maxlength' => ParentName::MAX_LENGTH,
                    ]) ?>
                </div>
                <?= $this->partial('partials/generation-fields', ['old' => $old, 'errors' => $errors, 'hints' => $generationHints]) ?>
            </fieldset>
        <?php endif; ?>

        <fieldset class="form-field form-field__group<?= isset($errors['picked_date']) ? ' has-error' : '' ?>">
            <legend><?= $growout !== null ? 'Date picked out' : 'Date picked out or acquired' ?> (optional)</legend>
            <?= $this->partial('partials/partial-date-input', [
                'name' => 'picked_date', 'id' => 'field-picked_date', 'value' => (array) ($old['picked_date'] ?? []),
                'error' => $errors['picked_date'] ?? null,
            ]) ?>
        </fieldset>

        <?php if ($plant === null && $growout === null): ?>
            <div class="form-field">
                <label class="form-field__check">
                    <input type="checkbox" name="grows_it" value="1" <?= !empty($old['grows_it']) ? 'checked' : '' ?>>
                    I grow this plant
                </label>
                <div class="form-field__help">
                    Ticked, it is added to your collection; untick it for a plant you do not hold.
                </div>
            </div>
        <?php endif; ?>

        <?= $this->partial('plants/form-makeup', [
            'species' => $species, 'varieties' => $varieties, 'input' => (array) ($old['makeup'] ?? []), 'errors' => $errors,
            'warning' => $classWarning,
        ]) ?>

        <?= $this->partial('plants/form-traits', [
            'traits' => $traits, 'recorded' => $recordedTraits, 'input' => (array) ($old['traits'] ?? []), 'errors' => $errors,
        ]) ?>

        <?= $this->partial('partials/custom-fields-form', [
            'fields' => $fields, 'options' => $options, 'input' => $custom, 'errors' => $errors,
        ]) ?>

        <?= $this->partial('partials/moderator-reason', [
            'needed' => $needsReason, 'value' => (string) ($old['reason'] ?? ''), 'error' => $errors['reason'] ?? null,
        ]) ?>

        <div class="button-row">
            <button type="submit" class="btn"><?= $plant === null ? 'Add plant' : 'Save' ?></button>
            <a class="btn btn--outline" href="<?= $this->e($this->url($cancel)) ?>">Cancel</a>
        </div>
    </form>
</section>
<?php if ($growout === null): ?>
    <script src="<?= $this->e($this->asset('js/generation.js')) ?>" defer></script>
<?php endif; ?>
