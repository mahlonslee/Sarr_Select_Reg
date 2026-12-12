<?php
/**
 * A plant's stage as a coloured pill, with the "ICPS" label directly after
 * it when the plant has the ICPS designation (D101).
 *
 * @var \SarrSelectReg\Core\View    $this
 * @var \SarrSelectReg\Plants\Plant $plant
 */
?>
<span class="stage-pill stage-pill--<?= $plant->stage->rank() ?>"><?= $this->e($plant->stage->label()) ?></span>
<?php if ($plant->icpsRegistered): ?>
    <span class="icps-label" title="Registered as a cultivar with the International Carnivorous Plant Society">ICPS</span>
<?php endif; ?>
