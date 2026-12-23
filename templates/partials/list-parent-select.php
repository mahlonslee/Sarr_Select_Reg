<?php
/**
 * "Depends on" dropdown for a list form (add list, edit list).
 *
 * @var \SarrSelectReg\Core\View                  $this
 * @var list<\SarrSelectReg\Fields\OptionList>    $lists     lists it may depend on
 * @var string                                    $selected  chosen list id, or ''
 * @var string|null                               $error
 */
$error ??= null;
?>
<div class="form-field<?= $error !== null ? ' has-error' : '' ?>">
    <label for="field-parent_list_id">Depends on (optional)</label>
    <div class="form-field__help" id="field-parent_list_id-help">
        Only for a list whose choices each belong to a choice in another list, such as Variety → Species.
    </div>
    <select id="field-parent_list_id" name="parent_list_id" <?= $this->fieldState('field-parent_list_id', $error, hasHelp: true) ?>>
        <option value="">— Nothing, a plain list —</option>
        <?php foreach ($lists as $list): ?>
            <option value="<?= $list->id ?>" <?= $selected === (string) $list->id ? 'selected' : '' ?>><?= $this->e($list->name) ?></option>
        <?php endforeach; ?>
    </select>
    <?= $this->partial('partials/field-error', ['id' => 'field-parent_list_id', 'error' => $error]) ?>
</div>
