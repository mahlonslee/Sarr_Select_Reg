<?php

declare(strict_types=1);

namespace SarrSelectReg\Stages;

use SarrSelectReg\Collections\GrowerCopyRepository;
use SarrSelectReg\Photos\PhotoSectionReader;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Reports\ReportRepository;

/**
 * The evidence summary of a plant (DECISIONS D85): what is on record about
 * how widely it is grown and how well it is documented. It is the same for
 * every viewer, so it counts only what everyone may see: copies still
 * growing, and the grow reports and photos a visitor could read. It gives
 * numbers, never a member's name or place.
 *
 * The guidelines for a Cultivar (D84) are shown beside it as met or not
 * met. They are advice for the reviewer and stop nothing; the numbers are
 * settings an Admin can change (Settings\Setting, Admin > Settings).
 */
final class EvidenceService
{
    /** @param array{collections: int, report_growers: int, photos: int} $cultivarGuidelines */
    public function __construct(
        private readonly GrowerCopyRepository $copies,
        private readonly ReportRepository $reportRows,
        private readonly PhotoSectionReader $photos,
        private readonly PlantVoteRepository $votes,
        private readonly array $cultivarGuidelines
    ) {
    }

    /**
     * @return array{
     *     collections: int, zones: int, growReports: int, reportGrowers: int, photos: int, votes: int, firstYear: string,
     *     guidelines: list<array{label: string, needed: int, have: int, met: bool}>
     * }
     */
    public function summary(Plant $plant): array
    {
        // Counted as a visitor would see them, so the reports' and photos' own privacy rules decide
        // what counts. Counted in SQL: a well documented plant has hundreds of each.
        $growReports = $this->reportRows->publicGrowReportsOfPlant($plant->id);
        $reportGrowers = $growReports['growers'];
        $collections = $this->copies->countGrowingForPlant($plant->id);
        $photos = $this->photos->publicCountOfPlant($plant->id);

        return [
            'collections'   => $collections,
            'zones'         => count($this->copies->growingZonesOfPlant($plant->id)),
            'growReports'   => $growReports['reports'],
            'reportGrowers' => $reportGrowers,
            'photos'        => $photos,
            'votes'         => $this->votes->count($plant->id),
            // Stored as UTC text starting with the year.
            'firstYear'     => substr($plant->createdAt, 0, 4),
            'guidelines'    => [
                self::guideline('Held in at least %d collections', $this->cultivarGuidelines['collections'], $collections),
                self::guideline('Public grow reports from at least %d growers', $this->cultivarGuidelines['report_growers'], $reportGrowers),
                self::guideline('At least %d public photos', $this->cultivarGuidelines['photos'], $photos),
            ],
        ];
    }

    /** @return array{label: string, needed: int, have: int, met: bool} */
    private static function guideline(string $label, int $needed, int $have): array
    {
        return ['label' => sprintf($label, $needed), 'needed' => $needed, 'have' => $have, 'met' => $have >= $needed];
    }
}
