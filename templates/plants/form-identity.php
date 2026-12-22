<?php
/**
 * The "Identity" group of the plant form: the four parts of the name and,
 * under them, the full name (D159, answer a). Everything is optional.
 *
 * The full name is what the site shows and searches. Left empty, it is put
 * together from the parts on saving (Plants\PlantName); typed, it is kept as
 * typed and the parts are shown beside it. Either way the site adds the
 * quotation marks around the clone name by the plant's stage (D166).
 *
 * "Species or hybrid" and "Variety" suggest what other plants already have,
 * so spellings settle on one form; any other text is accepted.
 *
 * Each help text is one line; the full explanation is folded under "More
 * about names" (a <details>, so it opens without JavaScript), which keeps the
 * form short for a member who already knows it (D190).
 *
 * @var \SarrSelectReg\Core\View $this
 * @var array<string, mixed>     $old    the form's values: the four parts and name
 * @var array{species_or_hybrid: list<string>, variety: list<string>} $inUse what other plants have
 * @var array<string, string>    $errors keyed by field name
 */

use SarrSelectReg\Plants\PlantName;
use SarrSelectReg\Plants\PlantService;

$labels = PlantName::PARTS;
$help = [
    'species_or_hybrid' => 'As it should read in the name, such as "flava" or "× moorei".',
    'variety'           => 'As it should read, such as "var. atropurpurea" or "f. heterophylla".',
    'clone_name'        => 'This one clone\'s name, such as "Kimber Red Ruffles", without quotation marks.',
    'breeder_code'      => 'The breeder\'s or grower\'s own code, such as "MK F195". Not part of the name.',
];
$hasError = array_intersect_key($errors, $labels + ['name' => true]) !== [];
?>
<fieldset class="form-field form-field__group<?= $hasError ? ' has-error' : '' ?>" id="field-identity">
    <legend>Identity (optional)</legend>
    <div class="form-field__help">Fill the parts you know; the full name is put together from them.</div>
    <details class="form-help-more">
        <summary>More about names</summary>
        <div class="form-field__help">
            <p>
                The full name is "<?= $this->e(PlantName::GENUS) ?>", then the species or hybrid, the variety, and the
                clone name. Each part is printed exactly as you type it. Everything can be added or changed later.
            </p>
            <p>
                Do not type quotation marks: the site puts the clone name in single marks at Cultivar and double marks
                at Registered Cultivar, and leaves them off below. From Cultivar upward a plant needs its clone name,
                and a full name typed below must hold it.
            </p>
            <p>
                For the species or hybrid and the variety, other spellings already on record are suggested as you
                type. The breeder code is shown on the plant's page and the search finds it.
            </p>
            <p>
                The full name box is for a name that does not fit the parts: a working label such as "Clone 3", or a
                cross written out. A name typed there is used as it is, instead of the one made from the parts.
            </p>
        </div>
    </details>
    <div class="form-columns">
        <?php foreach ($labels as $part => $label): ?>
            <?= $this->partial('partials/form-field', [
                'name' => $part, 'label' => $label, 'value' => (string) ($old[$part] ?? ''),
                'help' => $help[$part], 'error' => $errors[$part] ?? null, 'maxlength' => PlantName::PART_MAX,
                'suggestions' => $inUse[$part] ?? [],
            ]) ?>
        <?php endforeach; ?>
    </div>
    <?= $this->partial('partials/form-field', [
        'name' => 'name', 'label' => 'Full name (leave empty to have it made from the parts)',
        'value' => (string) ($old['name'] ?? ''),
        'help' => 'Only for a name the parts do not fit, such as "Clone 3".',
        'error' => $errors['name'] ?? null, 'maxlength' => PlantService::NAME_MAX,
    ]) ?>
</fieldset>
