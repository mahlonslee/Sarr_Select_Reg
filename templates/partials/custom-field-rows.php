<?php
/**
 * Custom field values as rows of a fact list: a <dt> and a <dd> for each.
 * Put it inside a <dl class="facts">, after the built-in rows if there are any.
 *
 * Build $rows with FieldValueService::displayRows(), which already leaves out
 * private values the viewer may not see. A private value that is shown (to
 * whoever may edit the record) is marked "(private)".
 *
 * @var \SarrSelectReg\Core\View                                                     $this
 * @var list<array{section: ?string, label: string, value: string, is_public: bool}> $rows
 */
?>
<?php foreach ($rows as $row): ?>
    <dt><?= $this->e($row['label']) ?></dt>
    <dd class="preserve-lines"><?= $this->e($row['value']) ?><?= $row['is_public'] ? '' : ' <span class="muted small">(private)</span>' ?></dd>
<?php endforeach; ?>
