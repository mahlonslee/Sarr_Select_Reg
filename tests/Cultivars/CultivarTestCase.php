<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Cultivars;

use SarrSelectReg\Cultivars\Cultivar;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;
use SarrSelectReg\Users\User;

/** What the tests of cultivar records share: plants with a clone name, and short ways to read the records. */
abstract class CultivarTestCase extends ControllerTestCase
{
    /** A plant entered directly (by $grower when not said), moved to the stage by an Admin. */
    protected function plant(string $cloneName, ?string $stage = null, string $species = '', ?User $by = null): Plant
    {
        $plant = $this->app()->plantService()->createDirect($by ?? $this->grower, [
            'no_cross' => true, 'clone_name' => $cloneName, 'species_or_hybrid' => $species,
        ], []);

        return $stage === null ? $plant : $this->app()->plantStageService()->change($this->admin, $plant->id, $stage, 'A well-known plant.');
    }

    protected function reread(Plant $plant): Plant
    {
        return $this->app()->plantRepository()->find($plant->id) ?? $this->fail('The plant is gone.');
    }

    protected function cultivar(string $name): Cultivar
    {
        return $this->app()->cultivarReader()->called($name) ?? $this->fail("No cultivar $name.");
    }

    protected function cultivarCount(): int
    {
        return (int) $this->db->fetchValue('SELECT COUNT(*) FROM cultivars');
    }
}
