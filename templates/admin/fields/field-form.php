<?php
/**
 * Add or edit one custom field.
 *
 * @var \SarrSelectReg\Core\View                       $this
 * @var \SarrSelectReg\Fields\RecordType               $type
 * @var \SarrSelectReg\Fields\FieldDefinition|null     $field             null when adding
 * @var array<string, mixed>                           $old               values to show
 * @var array<string, string>                          $errors
 * @var list<\SarrSelectReg\Fields\InputType>          $inputTypes
 * @var list<\SarrSelectReg\Fields\OptionList>         $lists
 * @var list<\SarrSelectReg\Fields\FieldDefinition>    $parentCandidates  dropdown fields of this record type
 * @var list<string>                                   $sections          section headings already used
 * @var bool                                           $isLocked          records use this field: type and list fixed
 */
$action = $field === null
    ? $this->url('/admin/fields/' . $type->slug() . '/new')
    : $this->url('/admin/field/' . $field->id);
$listsById = [];
foreach ($lists as $list) {
    $listsById[$list->id] = $list;
}
?>
<?= $this->partial('partials/admin-nav') ?>
<?= $this->partial('partials/breadcrumb', ['crumbs' => [
    ['label' => 'Fields', 'path' => '/admin/fields'],
    ['label' => $type->label(), 'path' => '/admin/fields/' . $type->slug()],
]]) ?>
<h1><?= $field === null ? 'Add a field' : 'Edit “' . $this->e($field->label) . '”' ?></h1>

<section class="card">
    <?= $this->partial('partials/form-message', [
        'message' => $errors['form'] ?? ($errors === [] ? null : 'Please fix the problems marked below.'),
    ]) ?>

    <form method="post" action="<?= $this->e($action) ?>" class="form-stack">
        <?= $this->csrfField() ?>

        <?= $this->partial('partials/form-field', [
            'name' => 'label', 'label' => 'Label', 'value' => (string) $old['label'],
            'error' => $errors['label'] ?? null, 'required' => true, 'maxlength' => \SarrSelectReg\Fields\FieldDefinitionService::LABEL_MAX,
            'help' => 'What the form shows next to the input, e.g. "Pitcher colour".',
        ]) ?>

        <?= $this->partial('partials/form-field', [
            'name' => 'help_text', 'label' => 'Help text (optional)', 'value' => (string) $old['help_text'],
            'error' => $errors['help_text'] ?? null, 'maxlength' => 300,
            'help' => 'A short hint shown under the label, like this one.',
        ]) ?>

        <div class="form-field<?= isset($errors['section']) ? ' has-error' : '' ?>">
            <label for="field-section">Section heading (optional)</label>
            <div class="form-field__help" id="field-section-help">Fields with the same heading are grouped together on the form, e.g. "Pitchers" or "Flowers".</div>
            <input type="text" id="field-section" name="section" value="<?= $this->e((string) $old['section']) ?>"
                   maxlength="60" list="known-sections" <?= $this->fieldState('field-section', $errors['section'] ?? null, hasHelp: true) ?>>
            <datalist id="known-sections">
                <?php foreach ($sections as $section): ?>
                    <option value="<?= $this->e($section) ?>">
                <?php endforeach; ?>
            </datalist>
            <?= $this->partial('partials/field-error', ['id' => 'field-section', 'error' => $errors['section'] ?? null]) ?>
        </div>

        <?php if ($isLocked && $field !== null): ?>
            <?php /* Records already use this field: its kind and list are fixed, so send them back unchanged. */ ?>
            <input type="hidden" name="input_type" value="<?= $this->e($field->inputType->value) ?>">
            <input type="hidden" name="option_list_id" value="<?= $this->e((string) $field->optionListId) ?>">
            <dl class="facts facts--compact">
                <dt>Kind of input</dt>
                <dd><?= $this->e($field->inputType->label()) ?></dd>
                <?php if ($field->optionListId !== null): ?>
                    <dt>Dropdown list</dt>
                    <dd><?= $this->e($listsById[$field->optionListId]->name ?? '?') ?></dd>
                <?php endif; ?>
            </dl>
            <p class="muted small">Records already use this field, so its kind of input and its list cannot change.
                To change them, retire this field and add a new one.</p>
        <?php else: ?>
            <div class="form-field<?= isset($errors['input_type']) ? ' has-error' : '' ?>">
                <label for="field-input_type">Kind of input</label>
                <select id="field-input_type" name="input_type" required <?= $this->fieldState('field-input_type', $errors['input_type'] ?? null) ?>>
                    <option value="">Choose…</option>
                    <?php foreach ($inputTypes as $inputType): ?>
                        <option value="<?= $this->e($inputType->value) ?>" <?= $old['input_type'] === $inputType->value ? 'selected' : '' ?>>
                            <?= $this->e($inputType->label()) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?= $this->partial('partials/field-error', ['id' => 'field-input_type', 'error' => $errors['input_type'] ?? null]) ?>
            </div>

            <div class="form-field<?= isset($errors['option_list_id']) ? ' has-error' : '' ?>">
                <label for="field-option_list_id">Dropdown list</label>
                <div class="form-field__help" id="field-option_list_id-help">Only for <em>Dropdown</em> and <em>Tick boxes</em>: where the choices come from.
                    <a href="<?= $this->e($this->url('/admin/lists')) ?>">Manage lists</a></div>
                <select id="field-option_list_id" name="option_list_id" <?= $this->fieldState('field-option_list_id', $errors['option_list_id'] ?? null, hasHelp: true) ?>>
                    <option value="">—</option>
                    <?php foreach ($lists as $list): ?>
                        <?php if (!$list->isActive && (string) $list->id !== (string) $old['option_list_id']) {
                            continue;
                        } ?>
                        <option value="<?= $list->id ?>" <?= (string) $list->id === (string) $old['option_list_id'] ? 'selected' : '' ?>>
                            <?= $this->e($list->name) ?><?= $list->parentListId !== null ? ' (depends on ' . $this->e($listsById[$list->parentListId]->name ?? '?') . ')' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?= $this->partial('partials/field-error', ['id' => 'field-option_list_id', 'error' => $errors['option_list_id'] ?? null]) ?>
            </div>
        <?php endif; ?>

        <div class="form-field<?= isset($errors['depends_on_field_id']) ? ' has-error' : '' ?>">
            <label for="field-depends_on_field_id">Depends on</label>
            <div class="form-field__help" id="field-depends_on_field_id-help">Only when the list depends on another list (e.g. Variety on Species):
                the dropdown on this form that supplies the parent choice. Otherwise leave it empty.</div>
            <select id="field-depends_on_field_id" name="depends_on_field_id" <?= $this->fieldState('field-depends_on_field_id', $errors['depends_on_field_id'] ?? null, hasHelp: true) ?>>
                <option value="">—</option>
                <?php foreach ($parentCandidates as $candidate): ?>
                    <option value="<?= $candidate->id ?>" <?= (string) $candidate->id === (string) $old['depends_on_field_id'] ? 'selected' : '' ?>>
                        <?= $this->e($candidate->label) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?= $this->partial('partials/field-error', ['id' => 'field-depends_on_field_id', 'error' => $errors['depends_on_field_id'] ?? null]) ?>
        </div>

        <div class="form-field">
            <label class="form-field__check">
                <input type="checkbox" name="is_required" value="1" <?= $old['is_required'] ? 'checked' : '' ?>>
                Required: the form cannot be saved without it
            </label>
        </div>
        <div class="form-field">
            <label class="form-field__check">
                <input type="checkbox" name="is_public" value="1" <?= $old['is_public'] ? 'checked' : '' ?>>
                Public: everyone can see the value (untick to show it only to the record's owner, Moderators and Admins)
            </label>
        </div>

        <div class="button-row">
            <button type="submit" class="btn"><?= $field === null ? 'Add field' : 'Save field' ?></button>
            <a class="btn btn--outline" href="<?= $this->e($this->url('/admin/fields/' . $type->slug())) ?>">Cancel</a>
        </div>
    </form>
</section>

<?php if ($field !== null): ?>
    <section class="card">
        <h2>Remove this field</h2>
        <?php if ($isLocked): ?>
            <p class="muted">Records already use this field, so it can only be retired (use Retire on the field list).
                Retired fields keep their values.</p>
        <?php else: ?>
            <p class="muted">No record uses this field yet, so it can be deleted completely.</p>
            <details class="block-form">
                <summary>Delete…</summary>
                <form method="post" action="<?= $this->e($this->url('/admin/field/' . $field->id . '/delete')) ?>">
                    <?= $this->csrfField() ?>
                    <button type="submit" class="btn btn--danger">Yes, delete “<?= $this->e($field->label) ?>”</button>
                </form>
            </details>
        <?php endif; ?>
    </section>
<?php endif; ?>
