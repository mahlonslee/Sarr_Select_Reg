<?php

declare(strict_types=1);

namespace SarrSelectReg\Core\Wiring;

use SarrSelectReg\Photos\ImageResizer;
use SarrSelectReg\Photos\PhotoDetails;
use SarrSelectReg\Photos\PhotoListRepository;
use SarrSelectReg\Photos\PhotoReader;
use SarrSelectReg\Photos\PhotoRepository;
use SarrSelectReg\Photos\PhotoSectionReader;
use SarrSelectReg\Photos\PhotoService;
use SarrSelectReg\Photos\PhotoStorage;
use SarrSelectReg\Photos\PhotoUploadService;
use SarrSelectReg\Photos\PhotoViewCounter;
use SarrSelectReg\Photos\PhotoVoteRepository;
use SarrSelectReg\Photos\PhotoVoteService;
use SarrSelectReg\Reports\ReportDetails;
use SarrSelectReg\Reports\ReportReader;
use SarrSelectReg\Reports\ReportRepository;
use SarrSelectReg\Reports\ReportService;

/**
 * The wiring of photos, notes and grow reports: how their repositories,
 * services and readers are made, and where photo files are kept.
 *
 * Part of Core\App, which uses this trait; it is not used anywhere else.
 * `$this` is always the App, so these methods call its other factories
 * (db(), config(), changeLog(), and those of the other traits in this folder).
 */
trait PhotoReportWiring
{
    /** Photo rows, the plain lists of a record's photos, and view counts. */
    public function photoRepository(): PhotoRepository
    {
        return new PhotoRepository($this->db());
    }

    /** The photo lists that leave out in SQL what a viewer may not see, and the main photos. */
    public function photoListRepository(): PhotoListRepository
    {
        return new PhotoListRepository($this->db());
    }

    public function photoVoteRepository(): PhotoVoteRepository
    {
        return new PhotoVoteRepository($this->db());
    }

    /** Checks the details typed with a photo, for the upload and the edit. */
    public function photoDetails(): PhotoDetails
    {
        return new PhotoDetails($this->growerCopyRepository());
    }

    /** Changing a photo once it is there: edit, take down, frame, pin, rebuild thumbnails. */
    public function photoService(): PhotoService
    {
        return new PhotoService(
            $this->db(),
            $this->photoRepository(),
            $this->photoStorage(),
            $this->imageResizer(),
            $this->plantRepository(),
            $this->changeLog(),
            $this->photoReader(),
            $this->photoDetails()
        );
    }

    public function photoUploadService(): PhotoUploadService
    {
        return new PhotoUploadService(
            $this->db(),
            $this->photoRepository(),
            $this->photoStorage(),
            $this->imageResizer(),
            $this->changeLog(),
            $this->photoReader(),
            $this->photoDetails(),
            (int) $this->config()->get('photos.daily_limit', 0)
        );
    }

    /** Votes for photos and views of their pages. */
    public function photoVoteService(): PhotoVoteService
    {
        return new PhotoVoteService(
            $this->db(),
            $this->photoRepository(),
            $this->photoVoteRepository(),
            $this->photoReader(),
            new PhotoViewCounter($this->photoRepository(), (string) $this->config()->get('security.secret', ''))
        );
    }

    /** Who may see a photo and do what with it, and the lists of photos; reads only. */
    public function photoReader(): PhotoReader
    {
        return new PhotoReader(
            $this->photoRepository(),
            $this->photoListRepository(),
            $this->photoVoteRepository(),
            $this->photoStorage(),
            $this->growerCopyRepository(),
            $this->growoutRepository(),
            $this->reportRepository(),
            $this->reportReader(),
            $this->memberVisits()
        );
    }

    /** The photo sections of the record pages, with their "Show more"; reads only. */
    public function photoSectionReader(): PhotoSectionReader
    {
        return new PhotoSectionReader($this->photoListRepository(), $this->photoReader());
    }

    public function reportRepository(): ReportRepository
    {
        return new ReportRepository($this->db());
    }

    public function reportService(): ReportService
    {
        return new ReportService(
            $this->db(),
            $this->reportRepository(),
            $this->growerCopyRepository(),
            $this->growoutRepository(),
            $this->fieldValueService(),
            $this->changeLog(),
            $this->reportReader(),
            new ReportDetails($this->fieldValueService())
        );
    }

    /** Who may read a note or grow report and do what with it, and the lists of them; reads only. */
    public function reportReader(): ReportReader
    {
        return new ReportReader($this->reportRepository(), $this->growoutService(), $this->fieldValueService());
    }

    /** Where photo files are kept. */
    private function photoStorage(): PhotoStorage
    {
        return new PhotoStorage((string) $this->config()->require('paths.photos'));
    }

    private function imageResizer(): ImageResizer
    {
        return new ImageResizer($this->config()->get('photos.watermark_font'));
    }
}
