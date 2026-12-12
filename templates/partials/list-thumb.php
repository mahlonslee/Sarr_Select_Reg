<?php
/**
 * A small thumbnail for the first column of a list of plants or crosses, or
 * a smaller one beside a parent's name in a list (D176). Draws nothing when
 * there is no photo everyone may see.
 *
 * @var \SarrSelectReg\Core\View         $this
 * @var \SarrSelectReg\Photos\Photo|null $photo the main photo (PhotoReader::mainOfPlants(), topOfDirectionalCrosses())
 * @var bool|null                        $small true for the smaller thumbnail beside a parent's name (optional)
 */
$size = ($small ?? false) ? 24 : 48;
?>
<?php if ($photo !== null): ?>
    <img class="list-thumb<?= $size === 24 ? ' list-thumb--small' : '' ?>" src="<?= $this->e($this->url($photo->thumbPath(), $photo->thumbQuery())) ?>" alt="" width="<?= $size ?>" height="<?= $size ?>" loading="lazy">
<?php endif; ?>
