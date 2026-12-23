<?php
/**
 * A plant's stage as a coloured pill. Directly after it, a Registered
 * Cultivar has the "Registered here" badge (D207), and a plant with the ICPS
 * designation the "ICPS" label (D101). An ICPS plant is a Registered Cultivar
 * on this site too (D102), so it has both.
 *
 * @var \SarrSelectReg\Core\View    $this
 * @var \SarrSelectReg\Plants\Plant $plant
 */

use SarrSelectReg\Plants\Stage;
?>
<span class="stage-pill stage-pill--<?= $plant->stage->rank() ?>"><?= $this->e($plant->stage->label()) ?></span>
<?php if ($plant->stage === Stage::RegisteredCultivar): ?>
    <span class="registration-label" title="A Registered Cultivar of this site">Registered here</span>
<?php endif; ?>
<?php if ($plant->icpsRegistered): ?>
    <span class="registration-label" title="Registered as a cultivar with the International Carnivorous Plant Society">ICPS</span>
<?php endif; ?>
