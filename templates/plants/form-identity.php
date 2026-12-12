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
 * @var \SarrSelectReg\Core\View $this
 * @var array<string, mixed>     $old    the form's values: the four parts and name
 * @var array{species_or_hybrid: list<string>, variety: list<string>} $inUse what other plants have
 * @var array<string, string>    $errors keyed by field name
 */

use SarrSelectReg\Plants\PlantName;
use SarrSelectReg\Plants\PlantService;

$labels = PlantName::PARTS;
$help = [
    'species_or_hybrid' => 'Written as it should read in the name, such as "flava" or "× moorei". Other spellings already on record are suggested as you type.',
    'variety'           => 'Written as it should read, such as "var. atropurpurea" or "f. heterophylla".',
    'clone_name'        => 'The name of this one clone, such as "Kimber Red Ruffles". Without quotation marks.',
    'breeder_code'      => 'The breeder\'s or grower\'s own code for the plant, such as "MK F195". It is not part of the name; it is shown on the plant\'s page and the search finds it.',
];
$hasError = array_intersect_key($errors, $labels + ['name' => true]) !== [];
?>
<fieldset class="form-field form-field__group<?= $hasError ? ' has-error' : '' ?>" id="field-identity">
    <legend>Identity (optional)</legend>
    <div class="form-field__help">
        What the plant is called. Fill the parts you know and the full name is put together from them:
        "<?= $this->e(PlantName::GENUS) ?>", then the species or hybrid, the variety, and the clone name.
        Each part is printed exactly as you type it. Everything can be added or changed later.
        Do not type quotation marks: the site puts the clone name in single marks at Cultivar and double marks
        at Registered Cultivar, and leaves them off below. From Cultivar upward a plant needs its clone name,
        and a full name typed below must hold it.
    </div>
    <?php foreach ($labels as $part => $label): ?>
        <?= $this->partial('partials/form-field', [
            'name' => $part, 'label' => $label, 'value' => (string) ($old[$part] ?? ''),
            'help' => $help[$part], 'error' => $errors[$part] ?? null, 'maxlength' => PlantName::PART_MAX,
            'suggestions' => $inUse[$part] ?? [],
        ]) ?>
    <?php endforeach; ?>
    <?= $this->partial('partials/form-field', [
        'name' => 'name', 'label' => 'Full name (leave empty to have it made from the parts)',
        'value' => (string) ($old['name'] ?? ''),
        'help' => 'For a name that does not fit the parts: a working label such as "Clone 3", or a cross written out. A name typed here is used as it is, instead of the one made from the parts.',
        'error' => $errors['name'] ?? null, 'maxlength' => PlantService::NAME_MAX,
    ]) ?>
</fieldset>
