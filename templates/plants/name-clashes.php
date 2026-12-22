<?php
/**
 * The other plants that go by one of this plant's names, where one of the two
 * has it as an other name (D227): on the plant's page and on the page of a
 * request for a higher stage. Draws nothing when there are none.
 *
 * @var \SarrSelectReg\Core\View                   $this
 * @var list<\SarrSelectReg\Plants\PlantNameClash> $clashes
 */
?>
<?php foreach ($clashes as $clash): ?>
    <div><a href="<?= $this->e($this->url($clash->plant->path())) ?>"><?= $this->e($clash->plant->code()) ?></a> <?= $this->e($clash->says()) ?></div>
<?php endforeach; ?>
