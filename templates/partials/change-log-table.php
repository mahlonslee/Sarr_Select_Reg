<?php
/**
 * A table of change-log entries, as the change-log page and a record's
 * history page show them.
 *
 * @var \SarrSelectReg\Core\View                       $this
 * @var list<\SarrSelectReg\Audit\ChangeLogEntry>      $entries
 * @var bool                                           $showRecord  false on a record's own history page, where every row is about that record
 */
?>
<div class="table-scroll">
    <table class="table change-log">
        <thead>
            <tr>
                <th scope="col">When</th>
                <th scope="col">Who</th>
                <th scope="col">Action</th>
                <?php if ($showRecord): ?><th scope="col">Record</th><?php endif; ?>
                <th scope="col">Field</th>
                <th scope="col">Old value</th>
                <th scope="col">New value</th>
                <th scope="col">Note</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($entries as $entry): ?>
            <tr>
                <td class="change-log__when"><?= $this->e($this->isoDateTime($entry->createdAt)) ?></td>
                <td><?= $entry->userName === null ? '<em>' . $this->e($entry->who()) . '</em>' : $this->e($entry->who()) ?></td>
                <td><?= $this->e($entry->actionLabel()) ?></td>
                <?php if ($showRecord): ?>
                <td class="change-log__record">
                    <?php if ($entry->recordPath !== null): ?>
                        <a href="<?= $this->e($this->url($entry->recordPath)) ?>"><?= $this->e($entry->recordName) ?></a>
                    <?php else: ?>
                        <?= $this->e($entry->recordName) ?>
                    <?php endif; ?>
                    <div class="muted small">
                        <?= $this->e($entry->kindLabel) ?>
                        <?php if ($entry->historyPath !== null): ?>
                            · <a href="<?= $this->e($this->url($entry->historyPath)) ?>">history<span class="visually-hidden"> of <?= $this->e($entry->recordName) ?></span></a>
                        <?php endif; ?>
                    </div>
                </td>
                <?php endif; ?>
                <td><?= $this->e($entry->fieldLabel()) ?></td>
                <td class="change-log__value"><?= $this->e((string) $entry->oldValue) ?></td>
                <td class="change-log__value"><?= $this->e((string) $entry->newValue) ?></td>
                <td class="change-log__value"><?= $this->e((string) $entry->note) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
