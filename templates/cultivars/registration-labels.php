<?php
/**
 * Where a cultivar is registered, as the badges the plants have
 * (partials/stage-pill): "Registered here" while its plant is a Registered
 * Cultivar of this site, "ICPS" while the ICPS has it. Draws nothing for one
 * registered at neither.
 *
 * @var \SarrSelectReg\Core\View            $this
 * @var \SarrSelectReg\Cultivars\Cultivar   $cultivar
 * @var \SarrSelectReg\Plants\Plant|null    $plant its confirmed plant
 */

use SarrSelectReg\Plants\Stage;
?>
<?php if ($plant?->stage === Stage::RegisteredCultivar): ?>
    <span class="registration-label" title="A Registered Cultivar of this site">Registered here</span>
<?php endif; ?>
<?php if ($cultivar->icpsRegistered): ?>
    <span class="registration-label" title="Registered as a cultivar with the International Carnivorous Plant Society">ICPS</span>
<?php endif; ?>
