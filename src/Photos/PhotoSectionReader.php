<?php

declare(strict_types=1);

namespace SarrSelectReg\Photos;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Core\ShowMore;
use SarrSelectReg\Users\User;

/**
 * The photo sections of the record pages, each with its "Show more" (D128):
 * the first TOP photos of a grower copy and a member's Growers page, the
 * first PLANT_TOP of a plant (D189), and the first CROSS_TOP of a Growout,
 * its plants, a Seed Cross and a Directional Cross (D182); and the number the
 * evidence summary counts.
 * Reads only.
 *
 * The database leaves out and counts what the viewer may not see
 * (PhotoListRepository); each list is then given to PhotoReader::visibleTo(),
 * which applies canSee() and says what the viewer may do with each photo.
 */
final class PhotoSectionReader
{
    /** How many photos a long photo section shows at first, and adds with each "Show more" (D128). */
    public const TOP = 24;

    /**
     * The same for the photo sections of the three cross pages (Directional
     * Cross, Seed Cross, Growout): one row, so the Seed Crosses, Growouts and
     * plants below come up sooner (D182, W3-13).
     */
    public const CROSS_TOP = 6;

    /**
     * The same for the Photos card of a plant's page: one row, as on the
     * cross pages, so the cards below come up sooner on a popular plant
     * (D189, R2-6 a).
     */
    public const PLANT_TOP = 6;

    public function __construct(
        private readonly PhotoListRepository $lists,
        private readonly PhotoReader $reader
    ) {
    }

    /**
     * The first photos of a plant (those of its grower copies and of the
     * reports about them) that this viewer may see, as
     * PhotoReader::visibleTo() gives them: PLANT_TOP of them, and PLANT_TOP
     * more for each further batch asked for.
     *
     * @param int $batches how many batches to show (ShowMore::batchesFrom())
     * @return array{items: list<array<string, mixed>>, more: ShowMore}
     */
    public function topOfPlant(?User $viewer, int $plantId, int $batches = 1): array
    {
        [$viewerId, $moderates] = self::asViewer($viewer);
        $more = new ShowMore('photos', self::PLANT_TOP, $batches, $this->lists->countOfPlant($plantId, $viewerId, $moderates));

        return [
            'items' => $this->reader->visibleTo($viewer, $this->lists->topOfPlant($plantId, $viewerId, $moderates, Photo::newSince(Clock::now()), $more->limit())),
            'more'  => $more,
        ];
    }

    /**
     * The same for the photos of a Growout itself (not those of its reports
     * or of its plants).
     *
     * @return array{items: list<array<string, mixed>>, more: ShowMore}
     */
    public function topOfGrowout(?User $viewer, int $growoutId, int $batches = 1): array
    {
        return $this->topOfSubject($viewer, PhotoSubject::Growout, $growoutId, $batches, self::CROSS_TOP);
    }

    /**
     * The same for the photos of one grower copy itself (not those of its
     * reports), D149 choice 14.
     *
     * @return array{items: list<array<string, mixed>>, more: ShowMore}
     */
    public function topOfCopy(?User $viewer, int $copyId, int $batches = 1): array
    {
        return $this->topOfSubject($viewer, PhotoSubject::GrowerCopy, $copyId, $batches, self::TOP);
    }

    /**
     * The same for the photos of the plants picked out of a Growout (D47).
     *
     * @return array{items: list<array<string, mixed>>, more: ShowMore}
     */
    public function topOfGrowoutPlants(?User $viewer, int $growoutId, int $batches = 1): array
    {
        [$viewerId, $moderates] = self::asViewer($viewer);
        $more = new ShowMore('plant_photos', self::CROSS_TOP, $batches, $this->lists->countOfGrowoutPlants($growoutId, $viewerId, $moderates));

        return [
            'items' => $this->reader->visibleTo($viewer, $this->lists->topOfGrowoutPlants($growoutId, $viewerId, $moderates, Photo::newSince(Clock::now()), $more->limit())),
            'more'  => $more,
        ];
    }

    /**
     * The same for every photo that descends from a Seed Cross: those of its
     * Growouts, of the plants picked out of them, and of the reports about
     * either (D47).
     *
     * @return array{items: list<array<string, mixed>>, more: ShowMore}
     */
    public function topOfSeedCross(?User $viewer, int $seedCrossId, int $batches = 1): array
    {
        [$viewerId, $moderates] = self::asViewer($viewer);
        $more = new ShowMore('photos', self::CROSS_TOP, $batches, $this->lists->countOfSeedCross($seedCrossId, $viewerId, $moderates));

        return [
            'items' => $this->reader->visibleTo($viewer, $this->lists->topOfSeedCross($seedCrossId, $viewerId, $moderates, Photo::newSince(Clock::now()), $more->limit())),
            'more'  => $more,
        ];
    }

    /**
     * The same for a Directional Cross, through all its Seed Crosses.
     *
     * @return array{items: list<array<string, mixed>>, more: ShowMore}
     */
    public function topOfDirectionalCross(?User $viewer, int $crossId, int $batches = 1): array
    {
        [$viewerId, $moderates] = self::asViewer($viewer);
        $more = new ShowMore('photos', self::CROSS_TOP, $batches, $this->lists->countOfDirectionalCross($crossId, $viewerId, $moderates));

        return [
            'items' => $this->reader->visibleTo($viewer, $this->lists->topOfDirectionalCross($crossId, $viewerId, $moderates, Photo::newSince(Clock::now()), $more->limit())),
            'more'  => $more,
        ];
    }

    /**
     * The first photos uploaded by one member that every visitor may see
     * under the member's name, for the member's Growers page (D149 choice 6).
     * Which photos those are does not depend on the viewer; the viewer only
     * decides what they may do with each (visibleTo()).
     *
     * @param int $total how many such photos the member has: the member's
     *                   own "photos" number (GrowerListing::$photos), which
     *                   the page has counted already by the same rule
     * @return array{items: list<array<string, mixed>>, more: ShowMore}
     */
    public function topUnderNameOf(?User $viewer, int $uploaderId, int $total, int $batches = 1): array
    {
        $more = new ShowMore('photos', self::TOP, $batches, $total);

        return [
            'items' => $this->reader->visibleTo($viewer, $this->lists->topUnderNameOf($uploaderId, Photo::newSince(Clock::now()), $more->limit())),
            'more'  => $more,
        ];
    }

    /**
     * How many photos of a plant every visitor may see: what the evidence
     * summary counts (D85).
     */
    public function publicCountOfPlant(int $plantId): int
    {
        return $this->lists->countOfPlant($plantId, null, false);
    }

    /**
     * The first photos attached to one record itself that this viewer may
     * see, $size of them a batch, with the section's "Show more".
     *
     * @return array{items: list<array<string, mixed>>, more: ShowMore}
     */
    private function topOfSubject(?User $viewer, PhotoSubject $subject, int $subjectId, int $batches, int $size): array
    {
        [$viewerId, $moderates] = self::asViewer($viewer);
        $more = new ShowMore('photos', $size, $batches, $this->lists->countOfSubject($subject, $subjectId, $viewerId, $moderates));

        return [
            'items' => $this->reader->visibleTo($viewer, $this->lists->topOfSubject($subject, $subjectId, $viewerId, $moderates, Photo::newSince(Clock::now()), $more->limit())),
            'more'  => $more,
        ];
    }

    /**
     * What the repository needs to know about a viewer to leave out what
     * they may not see; canSee() remains the rule.
     *
     * @return array{0: ?int, 1: bool} the member's id (null for a visitor), and whether they moderate
     */
    private static function asViewer(?User $viewer): array
    {
        return [$viewer?->id, $viewer !== null && $viewer->canModerate()];
    }
}
