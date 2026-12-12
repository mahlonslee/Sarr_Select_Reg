<?php
/**
 * The custom fields of one kind of record, as form inputs, grouped under
 * their section headings. Sections appear in the order of their first field;
 * fields without a section come first.
 *
 * Inputs are named custom[<field key>] and read back with
 * FieldValueService::readInput().
 *
 * @var \SarrSelectReg\Core\View                             $this
 * @var list<\SarrSelectReg\Fields\FieldDefinition>          $fields   active fields, in form order
 * @var array<int, list<\SarrSelectReg\Fields\OptionItem>>   $options  field id => choices
 * @var array<string, mixed>                                 $input    field key => submitted value (form shape)
 * @var array<string, string>                                $errors   'custom.<key>' => message
 */
$groups = ['' => []];
$keysById = [];
foreach ($fields as $field) {
    $groups[$field->section ?? ''][] = $field;
    $keysById[$field->id] = $field->key;
}
?>
<?php foreach ($groups as $section => $groupFields): ?>
    <?php if ($groupFields === []) {
        continue;
    } ?>
    <?php if ($section !== ''): ?>
        <h3 class="form-section"><?= $this->e($section) ?></h3>
    <?php endif; ?>
    <?php foreach ($groupFields as $field): ?>
        <?= $this->partial('partials/custom-field-input', [
            'field'       => $field,
            'choices'     => $options[$field->id] ?? [],
            'value'       => $input[$field->key] ?? null,
            'error'       => $errors['custom.' . $field->key] ?? null,
            'dependsOnId' => $field->dependsOnFieldId !== null && isset($keysById[$field->dependsOnFieldId])
                ? 'custom-' . $keysById[$field->dependsOnFieldId]
                : null,
        ]) ?>
    <?php endforeach; ?>
<?php endforeach; ?>
