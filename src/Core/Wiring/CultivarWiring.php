<?php

declare(strict_types=1);

namespace SarrSelectReg\Core\Wiring;

use SarrSelectReg\Cultivars\CultivarLinkService;
use SarrSelectReg\Cultivars\CultivarRepository;

/**
 * The wiring of cultivar records: their repository and services.
 *
 * Part of Core\App, which uses this trait; it is not used anywhere else.
 * `$this` is always the App, so these methods call its other factories
 * (db(), changeLog(), and those of the other traits in this folder).
 */
trait CultivarWiring
{
    public function cultivarRepository(): CultivarRepository
    {
        return new CultivarRepository($this->db());
    }

    /** Keeps a plant and its cultivar in step (D247). */
    public function cultivarLinkService(): CultivarLinkService
    {
        return new CultivarLinkService($this->plantRepository(), $this->cultivarRepository(), $this->changeLog());
    }
}
