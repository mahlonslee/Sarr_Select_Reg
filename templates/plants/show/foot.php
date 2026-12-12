<?php
/**
 * The foot line of a plant's page: who added the record and when, who last
 * changed it, and the link to its history beside them (D159, answer h).
 *
 * Only the place is new. Every visitor reads the line, as they read the two
 * rows it replaces; the adder's name links to their grower's page by the rule
 * of partials/grower-name; the history link is drawn only for those who may
 * open it (partials/history-link). "Last changed" is left out for a record
 * that was never changed.
 *
 * @var \SarrSelectReg\Core\View    $this
 * @var \SarrSelectReg\Plants\Plant $plant
 */
?>
<div class="record-foot">
    <p class="muted small">
        Added by <?= $this->partial('partials/grower-name', ['id' => $plant->createdBy, 'name' => $plant->createdByName]) ?>, <?= $this->e($this->localDate($plant->createdAt)) ?><?php if ($plant->updatedAt !== null): ?>
            · last changed by <?= $this->e((string) $plant->updatedByName) ?>, <?= $this->e($this->localDate($plant->updatedAt)) ?>
        <?php endif; ?>
    </p>
    <?= $this->partial('partials/history-link', ['kind' => \SarrSelectReg\Audit\LoggedKind::Plant, 'id' => $plant->id]) ?>
</div>
