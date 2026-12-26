<?php
/**
 * One plant of a cultivar, in a list on its page: photo, ID, name and stage.
 *
 * @var \SarrSelectReg\Core\View         $this
 * @var \SarrSelectReg\Plants\Plant      $plant
 * @var \SarrSelectReg\Photos\Photo|null $photo its main photo, or null
 */
?>
<div class="cultivar-plant">
    <?= $this->partial('partials/list-thumb', ['photo' => $photo]) ?>
    <div>
        <a href="<?= $this->e($this->url($plant->path())) ?>"><?= $this->e($plant->code()) ?></a>
        <?= $this->e((string) ($plant->name ?? $plant->parentsTitle() ?? 'Not named')) ?>
        <span class="cultivar-plant__stage"><?= $this->partial('partials/stage-pill', ['plant' => $plant]) ?></span>
    </div>
</div>
