<?php

declare(strict_types=1);

namespace SarrSelectReg\Core\Wiring;

use SarrSelectReg\Crosses\CrossParentReader;
use SarrSelectReg\Crosses\CrossSearch;
use SarrSelectReg\Crosses\DirectionalCrossRepository;
use SarrSelectReg\Crosses\DirectionalCrossService;
use SarrSelectReg\Crosses\GrowoutLossService;
use SarrSelectReg\Crosses\GrowoutRepository;
use SarrSelectReg\Crosses\GrowoutService;
use SarrSelectReg\Crosses\ReciprocalLinkService;
use SarrSelectReg\Crosses\SearchSuggestions;
use SarrSelectReg\Crosses\SeedCrossRepository;
use SarrSelectReg\Crosses\SeedCrossService;

/**
 * The wiring of the breeding hierarchy (Directional Cross -> Seed Cross ->
 * Growout): how each of its repositories and services is made.
 *
 * Part of Core\App, which uses this trait; it is not used anywhere else.
 * `$this` is always the App, so these methods call its other factories
 * (db(), changeLog(), and those of the other traits in this folder).
 * Controllers reach them as `$this->app->growoutService()` and so on.
 */
trait CrossWiring
{
    public function directionalCrossRepository(): DirectionalCrossRepository
    {
        return new DirectionalCrossRepository($this->db());
    }

    public function directionalCrossService(): DirectionalCrossService
    {
        return new DirectionalCrossService(
            $this->db(),
            $this->directionalCrossRepository(),
            $this->reciprocalLinkService(),
            $this->fieldValueService(),
            $this->changeLog()
        );
    }

    /** Linking reciprocal crosses, by the site and by hand (D16, D63). */
    public function reciprocalLinkService(): ReciprocalLinkService
    {
        return new ReciprocalLinkService($this->db(), $this->directionalCrossRepository(), $this->changeLog());
    }

    /** A cross's two parents as its pages show them: linked records, thumbnails, "create this parent's record" (D173). */
    public function crossParentReader(): CrossParentReader
    {
        return new CrossParentReader($this->plantRepository(), $this->photoReader());
    }

    public function seedCrossRepository(): SeedCrossRepository
    {
        return new SeedCrossRepository($this->db());
    }

    public function seedCrossService(): SeedCrossService
    {
        return new SeedCrossService(
            $this->db(),
            $this->seedCrossRepository(),
            $this->growoutRepository(),
            $this->fieldValueService(),
            $this->changeLog()
        );
    }

    public function growoutRepository(): GrowoutRepository
    {
        return new GrowoutRepository($this->db());
    }

    public function growoutService(): GrowoutService
    {
        return new GrowoutService(
            $this->db(),
            $this->growoutRepository(),
            $this->seedCrossRepository(),
            $this->plantRepository(),
            $this->fieldValueService(),
            $this->changeLog()
        );
    }

    /** Recording and striking out a Growout's losses. */
    public function growoutLossService(): GrowoutLossService
    {
        return new GrowoutLossService($this->db(), $this->growoutRepository(), $this->growoutService(), $this->changeLog());
    }

    public function crossSearch(): CrossSearch
    {
        return new CrossSearch(
            $this->directionalCrossRepository(),
            $this->seedCrossRepository(),
            $this->growoutRepository(),
            $this->plantRepository(),
            $this->cultivarRepository()
        );
    }

    /** The records offered under a search box while someone types (D171). */
    public function searchSuggestions(): SearchSuggestions
    {
        return new SearchSuggestions($this->crossSearch(), $this->plantListRepository(), $this->plantOtherNameService(), $this->cultivarReader());
    }
}
