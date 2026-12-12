<?php
/**
 * "Pod parent × pollen parent" in a list, each name with a small thumbnail
 * of its plant record's main photo in front of it, where it has one (D176).
 * The Crosses list and the Plants list share it.
 *
 * The thumbnails are decorative (alt=""): the name beside each says what
 * it is. Only a photo every visitor may see is drawn (PhotoReader::mainOfParents()).
 *
 * @var \SarrSelectReg\Core\View $this
 * @var string                   $pod     the pod parent's name
 * @var string                   $pollen  the pollen parent's name, or "Self"
 * @var array{pod: ?\SarrSelectReg\Photos\Photo, pollen: ?\SarrSelectReg\Photos\Photo}|null $photos
 *      PhotoReader::mainOfParents() for this row; null for none
 */
?>
<span class="list-parent"><?= $this->partial('partials/list-thumb', ['photo' => $photos['pod'] ?? null, 'small' => true]) ?><?= $this->e($pod) ?></span>
× <span class="list-parent"><?= $this->partial('partials/list-thumb', ['photo' => $photos['pollen'] ?? null, 'small' => true]) ?><?= $this->e($pollen) ?></span>
