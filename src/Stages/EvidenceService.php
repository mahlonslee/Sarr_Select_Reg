<?php

declare(strict_types=1);

namespace SarrSelectReg\Stages;

use SarrSelectReg\Collections\GrowerCopyRepository;
use SarrSelectReg\Photos\PhotoSectionReader;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Plants\Stage;
use SarrSelectReg\Reports\ReportRepository;

/**
 * The evidence summary of a plant (DECISIONS D85): what is on record about
 * how widely it is grown and how well it is documented. It is the same for
 * every viewer, so it counts only what everyone may see: copies still
 * growing, and the grow reports and photos a visitor could read. It gives
 * numbers, never a member's name or place.
 *
 * Guidelines are shown beside it as met or not met: those for a Cultivar
 * (D84) on a plant below Cultivar, and the higher ones for a Registered
 * Cultivar (D184) on a Cultivar or Registered Cultivar, so a request is
 * always measured against the stage it asks for (a request starts from the
 * stage just below, StageRules::requestTarget()). They are advice for the
 * reviewer and stop nothing; the numbers are settings an Admin can change
 * (Settings\Setting, Admin > Settings).
 *
 * The summary is kept with a request (D107) and read back from it, so its
 * keys are never renamed. A summary kept before D184 has no 'guidelinesFor';
 * its guidelines were always the Cultivar ones.
 */
final class EvidenceService
{
    /** The numbers of a summary, without its guidelines: what sameNumbers() compares. */
    private const NUMBERS = ['collections', 'zones', 'growReports', 'reportGrowers', 'photos', 'votes', 'firstYear'];

    /**
     * @param array{collections: int, report_growers: int, photos: int} $cultivarGuidelines    for a Cultivar (D84)
     * @param array{collections: int, report_growers: int, photos: int} $registeredGuidelines for a Registered Cultivar (D184)
     */
    public function __construct(
        private readonly GrowerCopyRepository $copies,
        private readonly ReportRepository $reportRows,
        private readonly PhotoSectionReader $photos,
        private readonly PlantVoteRepository $votes,
        private readonly array $cultivarGuidelines,
        private readonly array $registeredGuidelines
    ) {
    }

    /**
     * The stage whose guidelines are shown for this plant: Registered
     * Cultivar once it is a Cultivar, else Cultivar.
     */
    public static function guidelinesFor(Plant $plant): Stage
    {
        return $plant->stage->rank() >= Stage::Cultivar->rank() ? Stage::RegisteredCultivar : Stage::Cultivar;
    }

    /**
     * Do two summaries give the same numbers? Then a request's page shows
     * today's evidence once, as unchanged since it was asked (W3-30). The
     * guidelines are left out: an Admin may have changed them since, and
     * the page shows today's. A number missing from either (a summary kept
     * before it existed) makes them different.
     *
     * @param array<string, mixed> $one
     * @param array<string, mixed> $other
     */
    public static function sameNumbers(array $one, array $other): bool
    {
        foreach (self::NUMBERS as $key) {
            if (!isset($one[$key], $other[$key]) || (string) $one[$key] !== (string) $other[$key]) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array{
     *     collections: int, zones: int, growReports: int, reportGrowers: int, photos: int, votes: int, firstYear: string,
     *     guidelinesFor: string, guidelines: list<array{label: string, needed: int, have: int, met: bool}>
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
        $towards = self::guidelinesFor($plant);
        $needed = $towards === Stage::RegisteredCultivar ? $this->registeredGuidelines : $this->cultivarGuidelines;

        return [
            'collections'   => $collections,
            'zones'         => count($this->copies->growingZonesOfPlant($plant->id)),
            'growReports'   => $growReports['reports'],
            'reportGrowers' => $reportGrowers,
            'photos'        => $photos,
            'votes'         => $this->votes->count($plant->id),
            // Stored as UTC text starting with the year.
            'firstYear'     => substr($plant->createdAt, 0, 4),
            // The stage's value ('cultivar', 'registered_cultivar'): kept with a request, so not its label.
            'guidelinesFor' => $towards->value,
            'guidelines'    => [
                self::guideline('Held in at least %d collections', $needed['collections'], $collections),
                self::guideline('Public grow reports from at least %d growers', $needed['report_growers'], $reportGrowers),
                self::guideline('At least %d public photos', $needed['photos'], $photos),
            ],
        ];
    }

    /** @return array{label: string, needed: int, have: int, met: bool} */
    private static function guideline(string $label, int $needed, int $have): array
    {
        return ['label' => sprintf($label, $needed), 'needed' => $needed, 'have' => $have, 'met' => $have >= $needed];
    }
}
