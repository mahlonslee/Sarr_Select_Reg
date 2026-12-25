<?php

declare(strict_types=1);

namespace SarrSelectReg\Core\Wiring;

use SarrSelectReg\Plants\CultivarNameRule;
use SarrSelectReg\Settings\Setting;
use SarrSelectReg\Stages\ApprovalRule;
use SarrSelectReg\Stages\EvidenceService;
use SarrSelectReg\Stages\IcpsSuggestionService;
use SarrSelectReg\Stages\PlantVoteRepository;
use SarrSelectReg\Stages\PlantVoteService;
use SarrSelectReg\Stages\RequestCloser;
use SarrSelectReg\Stages\StageRequestReader;
use SarrSelectReg\Stages\StageRequestRepository;
use SarrSelectReg\Stages\StageRequestService;

/**
 * The wiring of stage changes by the community: stage requests and their
 * approval rule, the evidence a request is weighed on, votes on plants, ICPS
 * suggestions, and the closing of requests that can no longer be decided.
 *
 * Part of Core\App, which uses this trait; it is not used anywhere else.
 * `$this` is always the App, so these methods call its other factories
 * (db(), settings(), changeLog(), and those of the other traits in this folder).
 */
trait StageWiring
{
    public function plantVoteService(): PlantVoteService
    {
        return new PlantVoteService($this->db(), $this->plantRepository(), $this->plantVoteRepository());
    }

    public function plantVoteRepository(): PlantVoteRepository
    {
        return new PlantVoteRepository($this->db());
    }

    public function evidenceService(): EvidenceService
    {
        $settings = $this->settings();

        return new EvidenceService(
            $this->growerCopyRepository(),
            $this->reportRepository(),
            $this->photoSectionReader(),
            $this->plantVoteRepository(),
            // The guidelines are settings: for a Cultivar (D84), and the higher ones for a Registered Cultivar (D184).
            [
                'collections'    => $settings->int(Setting::EvidenceCollections),
                'report_growers' => $settings->int(Setting::EvidenceReportGrowers),
                'photos'         => $settings->int(Setting::EvidencePhotos),
            ],
            [
                'collections'    => $settings->int(Setting::RegisteredCollections),
                'report_growers' => $settings->int(Setting::RegisteredReportGrowers),
                'photos'         => $settings->int(Setting::RegisteredPhotos),
            ]
        );
    }

    public function stageRequestService(): StageRequestService
    {
        return new StageRequestService(
            $this->db(),
            $this->plantRepository(),
            new StageRequestRepository($this->db()),
            $this->evidenceService(),
            new CultivarNameRule($this->plantRepository()),
            $this->plantStageService(),
            $this->changeLog(),
            $this->stageRequestReader(),
            $this->icpsService()
        );
    }

    /** What a page may show about requests, and the lists of them; reads only. */
    public function stageRequestReader(): StageRequestReader
    {
        $settings = $this->settings();

        return new StageRequestReader(
            new StageRequestRepository($this->db()),
            new CultivarNameRule($this->plantRepository()),
            // Who approves Registered Cultivar is a setting (D99).
            ApprovalRule::fromSettings([
                'moderator_approvals' => $settings->int(Setting::ModeratorApprovals),
                'admin_alone'         => $settings->bool(Setting::AdminAlone),
            ])
        );
    }

    /** A Moderator's suggestion about a plant's ICPS designation (D100). */
    public function icpsSuggestionService(): IcpsSuggestionService
    {
        return new IcpsSuggestionService(
            $this->db(),
            $this->plantRepository(),
            new StageRequestRepository($this->db()),
            $this->evidenceService(),
            new CultivarNameRule($this->plantRepository()),
            $this->changeLog()
        );
    }

    /** Closes open requests, and suggested corrections, that can no longer be decided (D94, D106, D109, D162). */
    public function requestCloser(): RequestCloser
    {
        return new RequestCloser(new StageRequestRepository($this->db()), $this->changeLog(), $this->correctionCloser());
    }
}
