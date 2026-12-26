<?php

declare(strict_types=1);

namespace SarrSelectReg\Core\Wiring;

use SarrSelectReg\Pages\HomeReader;
use SarrSelectReg\Pages\HomeRepository;
use SarrSelectReg\Plants\ClassificationGuide;
use SarrSelectReg\Plants\ClassificationNameRepository;
use SarrSelectReg\Plants\ClassificationNameService;
use SarrSelectReg\Plants\ClassificationReader;
use SarrSelectReg\Plants\ClassificationRepository;
use SarrSelectReg\Plants\CultivarNameRule;
use SarrSelectReg\Plants\GenerationHints;
use SarrSelectReg\Plants\IcpsService;
use SarrSelectReg\Plants\ParentLinkService;
use SarrSelectReg\Plants\PedigreeReader;
use SarrSelectReg\Plants\PlantFamily;
use SarrSelectReg\Plants\PlantListRepository;
use SarrSelectReg\Plants\PlantMakeupRepository;
use SarrSelectReg\Plants\PlantMakeupService;
use SarrSelectReg\Plants\PlantOtherNameRepository;
use SarrSelectReg\Plants\PlantOtherNameService;
use SarrSelectReg\Plants\PlantRemovalService;
use SarrSelectReg\Plants\PlantRepository;
use SarrSelectReg\Plants\PlantSearch;
use SarrSelectReg\Plants\PlantService;
use SarrSelectReg\Plants\PlantStageService;
use SarrSelectReg\Plants\PlantTraitRepository;
use SarrSelectReg\Plants\PlantTraitService;
use SarrSelectReg\Plants\StageHistoryRepository;
use SarrSelectReg\Plants\VarietyMatchRepository;
use SarrSelectReg\Plants\VarietyMatchService;

/**
 * The wiring of Individual Plant Records: the plant's repository and
 * services (makeup, traits, other names, stage, parent links, removal, ICPS designation, varieties from names),
 * plant search, the plant's family, and what the Home page shows.
 *
 * Part of Core\App, which uses this trait; it is not used anywhere else.
 * `$this` is always the App, so these methods call its other factories
 * (db(), changeLog(), and those of the other traits in this folder).
 */
trait PlantWiring
{
    /** What the Home page shows: totals, the newest records, the featured plant. */
    public function homeReader(): HomeReader
    {
        return new HomeReader(
            new HomeRepository($this->db()),
            $this->plantRepository(),
            $this->photoListRepository(),
            $this->growoutRepository()
        );
    }

    public function plantRepository(): PlantRepository
    {
        return new PlantRepository($this->db());
    }

    /** The Plants list's SQL: one filtered page, and the count (PlantSearch). */
    public function plantListRepository(): PlantListRepository
    {
        return new PlantListRepository($this->db());
    }

    /** Browse by classification (D194): the counts at each level of the hierarchy. */
    public function classificationReader(): ClassificationReader
    {
        return new ClassificationReader(
            new ClassificationRepository($this->db()),
            $this->plantMakeupService(),
            $this->plantTraitService(),
            $this->classificationNameService()
        );
    }

    /** What others call the species, varieties and hybrids, and who says so (D228). */
    public function classificationNameService(): ClassificationNameService
    {
        return new ClassificationNameService(
            $this->db(),
            new ClassificationNameRepository($this->db()),
            $this->plantMakeupService(),
            $this->changeLog()
        );
    }

    /** The classification as About explains it (D196): species, their varieties and their traits, from the lists. */
    public function classificationGuide(): ClassificationGuide
    {
        $makeups = $this->plantMakeupService();

        return ClassificationGuide::from($makeups->allSpecies(), $makeups->allVarieties(), $this->plantTraitService()->allTraits());
    }

    /** What the records suggest as the generation of a cross or a plant, for its edit form (D230). */
    public function generationHints(): GenerationHints
    {
        return new GenerationHints($this->plantRepository(), $this->directionalCrossRepository(), $this->plantMakeupService());
    }

    public function plantFamily(): PlantFamily
    {
        return new PlantFamily($this->plantRepository(), $this->photoListRepository(), $this->photoReader());
    }

    /** A plant's recorded ancestors, for its Pedigree page (D236). */
    public function pedigreeReader(): PedigreeReader
    {
        return new PedigreeReader($this->plantRepository());
    }

    public function plantService(): PlantService
    {
        return new PlantService(
            $this->db(),
            $this->plantRepository(),
            $this->growoutRepository(),
            $this->growerCopyService(),
            $this->fieldValueService(),
            $this->plantMakeupService(),
            $this->plantTraitService(),
            $this->plantOtherNameService(),
            $this->cultivarNameRule(),
            $this->cultivarLinkService(),
            $this->cultivarLabelService(),
            $this->changeLog()
        );
    }

    /** The name rule from Cultivar upward (D105, D247). */
    public function cultivarNameRule(): CultivarNameRule
    {
        return new CultivarNameRule($this->plantRepository(), $this->cultivarRepository());
    }

    /** The other names of plants, "Also known as" (D227). */
    public function plantOtherNameService(): PlantOtherNameService
    {
        return new PlantOtherNameService(new PlantOtherNameRepository($this->db()), $this->plantRepository(), $this->changeLog());
    }

    public function plantMakeupService(): PlantMakeupService
    {
        return new PlantMakeupService($this->db(), new PlantMakeupRepository($this->db()), $this->changeLog());
    }

    /** Admin > Varieties from names: varieties proposed from plant names, and the Admin's decisions (D195). */
    public function varietyMatchService(): VarietyMatchService
    {
        return new VarietyMatchService(
            $this->db(),
            new VarietyMatchRepository($this->db()),
            $this->plantMakeupService(),
            $this->plantRepository(),
            $this->classificationNameService(),
            $this->changeLog()
        );
    }

    public function plantTraitService(): PlantTraitService
    {
        return new PlantTraitService($this->db(), new PlantTraitRepository($this->db()), $this->changeLog());
    }

    public function plantStageService(): PlantStageService
    {
        return new PlantStageService(
            $this->db(),
            $this->plantRepository(),
            new StageHistoryRepository($this->db()),
            $this->plantService(),
            $this->cultivarNameRule(),
            $this->requestCloser(),
            $this->cultivarLinkService(),
            $this->changeLog()
        );
    }

    public function parentLinkService(): ParentLinkService
    {
        return new ParentLinkService(
            $this->db(),
            $this->plantRepository(),
            $this->directionalCrossRepository(),
            $this->plantService(),
            $this->directionalCrossService(),
            $this->changeLog()
        );
    }

    /** Sets, changes and clears a plant's ICPS designation (D100). */
    public function icpsService(): IcpsService
    {
        return new IcpsService(
            $this->db(),
            $this->plantRepository(),
            $this->plantStageService(),
            $this->cultivarNameRule(),
            $this->requestCloser(),
            $this->cultivarRepository(),
            $this->changeLog()
        );
    }

    public function plantRemovalService(): PlantRemovalService
    {
        return new PlantRemovalService(
            $this->db(),
            $this->plantRepository(),
            $this->directionalCrossRepository(),
            $this->growoutRepository(),
            $this->plantService(),
            $this->parentLinkService(),
            $this->plantOtherNameService(),
            $this->plantStageService(),
            $this->cultivarLinkService(),
            $this->requestCloser(),
            $this->cultivarNameRule(),
            $this->growerCopyMerger(),
            $this->plantVoteRepository(),
            $this->changeLog()
        );
    }

    public function plantSearch(): PlantSearch
    {
        return new PlantSearch(
            $this->plantListRepository(),
            $this->plantMakeupService(),
            $this->plantTraitService(),
            $this->plantOtherNameService(),
            $this->classificationNameService()
        );
    }
}
