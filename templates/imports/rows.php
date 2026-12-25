<?php
/**
 * Rows of a sheet as a table: what will be recorded, what could not be
 * placed, and a dropdown with what to do, for the rows that can be imported.
 *
 * @var \SarrSelectReg\Core\View                       $this
 * @var list<\SarrSelectReg\GrowerSheets\CheckedRow>   $rows
 * @var array<mixed>                                   $sent   choices as sent, when they were refused
 * @var array<string, string>                          $errors
 */
?>
<div class="table-scroll">
    <table class="table list-blocks">
        <thead>
            <tr><th scope="col">Row</th><th scope="col">Name</th><th scope="col">What it says</th><th scope="col">What to do</th></tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $row): ?>
            <?php
            $number = $row->row->number;
            $id = 'field-choice-' . $number;
            $error = $errors['choice.' . $number] ?? null;
            $chosen = is_string($sent[$number] ?? null) ? $sent[$number] : $row->choice->value;
            $name = $row->row->name === '' ? 'no name' : $row->row->name;
            ?>
            <tr>
                <td class="list-blocks__count" data-label="Row"><?= $number ?></td>
                <td class="list-blocks__title"><?= $this->e($name) ?></td>
                <td>
                    <?php if ($row->problem !== null): ?>
                        <div class="form-field__warning"><?= $this->e($row->problem) ?></div>
                    <?php endif; ?>
                    <?php if ($row->importedBefore !== null): ?>
                        <div>Imported before: <?= $this->e($row->importedBefore) ?>.</div>
                    <?php endif; ?>
                    <?php foreach ($row->plants as $plant): ?>
                        <div>
                            <?= $plant->isInOwnCollection ? 'In your collection already' : 'On the site already' ?>:
                            <a href="<?= $this->e($this->url('/plants/' . $plant->code())) ?>"><?= $this->e($plant->code()) ?></a>
                            <?= $this->e($plant->name) ?>
                            <?php if ($plant->alsoKnownAs !== null): ?><span class="muted">(also known as <?= $this->e($plant->alsoKnownAs) ?>)</span><?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                    <?php if ($row->sameAsRow !== null): ?>
                        <div>The same name as row <?= $row->sameAsRow ?>.</div>
                    <?php endif; ?>
                    <?php foreach ($row->row->remarks as $remark): ?>
                        <div class="form-field__warning"><?= $this->e($remark) ?></div>
                    <?php endforeach; ?>
                    <?php if ($row->row->summary !== []): ?>
                        <div class="small muted"><?= $this->e(implode(' · ', array_map(static fn (string $line): string => mb_strimwidth($line, 0, 160, '…'), $row->row->summary))) ?></div>
                    <?php endif; ?>
                </td>
                <td class="form-field sheet-import__choice<?= $error !== null ? ' has-error' : '' ?>">
                    <?php if ($row->canBeImported()): ?>
                        <select name="choice[<?= $number ?>]" id="<?= $this->e($id) ?>" aria-label="What to do with row <?= $number ?>, <?= $this->e($name) ?>" <?= $this->fieldState($id, $error) ?>>
                            <?php foreach ($row->options() as $value => $words): ?>
                                <option value="<?= $this->e($value) ?>" <?= $chosen === $value ? 'selected' : '' ?>><?= $this->e($words) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?= $this->partial('partials/field-error', ['id' => $id, 'error' => $error]) ?>
                    <?php else: ?>
                        Left out
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
