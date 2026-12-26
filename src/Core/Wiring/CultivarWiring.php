<?php

declare(strict_types=1);

namespace SarrSelectReg\Core\Wiring;

use SarrSelectReg\Cultivars\CultivarLabelService;
use SarrSelectReg\Cultivars\CultivarLinkService;
use SarrSelectReg\Cultivars\CultivarListRepository;
use SarrSelectReg\Cultivars\CultivarReader;
use SarrSelectReg\Cultivars\CultivarRepository;
use SarrSelectReg\Cultivars\CultivarService;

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

    /** "Labelled as cultivar" on the plant form (D248). */
    public function cultivarLabelService(): CultivarLabelService
    {
        return new CultivarLabelService($this->cultivarReader(), $this->cultivarLinkService());
    }

    /** What the pages show about cultivars; reads only (D249). */
    public function cultivarReader(): CultivarReader
    {
        return new CultivarReader($this->cultivarRepository(), new CultivarListRepository($this->db()), $this->plantRepository());
    }

    /** Adds and changes cultivar records by hand, and confirms the plant of one (D249). */
    public function cultivarService(): CultivarService
    {
        return new CultivarService(
            $this->db(),
            $this->cultivarRepository(),
            $this->plantRepository(),
            $this->plantStageService(),
            $this->cultivarNameRule(),
            $this->requestCloser(),
            $this->changeLog()
        );
    }
}
