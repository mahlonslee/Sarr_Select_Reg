<?php
/**
 * Custom field values on a record page, grouped under section headings.
 * Build $rows with FieldValueService::displayRows(), which already leaves out
 * private values the viewer may not see.
 *
 * @var \SarrSelectReg\Core\View                                                     $this
 * @var list<array{section: ?string, label: string, value: string, is_public: bool}> $rows
 */
$groups = ['' => []];
foreach ($rows as $row) {
    $groups[$row['section'] ?? ''][] = $row;
}
?>
<?php foreach ($groups as $section => $groupRows): ?>
    <?php if ($groupRows === []) {
        continue;
    } ?>
    <?php if ($section !== ''): ?>
        <h3><?= $this->e($section) ?></h3>
    <?php endif; ?>
    <dl class="facts facts--compact">
        <?= $this->partial('partials/custom-field-rows', ['rows' => $groupRows]) ?>
    </dl>
<?php endforeach; ?>
