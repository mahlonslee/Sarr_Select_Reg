<?php
/**
 * A small thumbnail for the first column of a list of plants or crosses.
 * Draws nothing when there is no photo everyone may see.
 *
 * @var \SarrSelectReg\Core\View         $this
 * @var \SarrSelectReg\Photos\Photo|null $photo the main photo (PhotoReader::mainOfPlants(), topOfDirectionalCrosses())
 */
?>
<?php if ($photo !== null): ?>
    <img class="list-thumb" src="<?= $this->e($this->url($photo->thumbPath(), $photo->thumbQuery())) ?>" alt="" width="48" height="48" loading="lazy">
<?php endif; ?>
