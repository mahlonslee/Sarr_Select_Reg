<?php

declare(strict_types=1);

namespace SarrSelectReg\Pages;

use SarrSelectReg\Crosses\Growout;
use SarrSelectReg\Crosses\GrowoutRepository;
use SarrSelectReg\Photos\PhotoListRepository;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Plants\PlantRepository;
use SarrSelectReg\Plants\Stage;
use SarrSelectReg\Users\User;

/**
 * What the Home page shows (DECISIONS D149, choices 1 to 3, changed by D172):
 * the site's totals, "Newest and featured" plants, the newest Growouts and a
 * member's own numbers.
 *
 * Everything here is the same for every visitor, so nothing private is read:
 * a plant counts as having a photo only when every visitor may see one
 * (PhotoListRepository::plantsSeenByAll(), the rule of the main photo, D48), and
 * removed plants are never counted or listed.
 */
final class HomeReader
{
    /** How many of the newest plants, and of the newest Growouts, the page lists. */
    public const LATEST = 6;

    /** The most featured plants shown after the newest ones (D172). */
    public const FEATURED = 6;

    /**
     * How many rows of "Newest and featured" a phone shows before its "Show
     * more" link (D180): one screen, not two. A wider screen shows them all.
     */
    public const SHOWN_ON_A_PHONE = 6;

    /**
     * How many of the newest plants are searched for LATEST with a photo. On
     * a site where few new plants have a public photo the list is shorter,
     * rather than reaching far back for old records.
     */
    private const NEWEST_SEARCHED = 200;

    /**
     * What it takes to be featured (D172): at least this many votes on photos
     * every visitor may see, or a place in at least this many collections at
     * once. One collection is the plant's own grower's, so it takes a second.
     */
    private const FEATURED_MIN_VOTES = 1;
    private const FEATURED_MIN_HELD = 2;

    /**
     * How many of the best-scoring plants are looked at for FEATURED with a
     * photo to show; a plant may be held widely and have no public photo.
     */
    private const FEATURED_SEARCHED = 50;

    public function __construct(
        private readonly HomeRepository $home,
        private readonly PlantRepository $plants,
        private readonly PhotoListRepository $photos,
        private readonly GrowoutRepository $growouts
    ) {
    }

    /**
     * The numbers at the top of the page.
     *
     * @return array{plants: int, crosses: int, growouts: int, growers: int, stages: list<array{stage: Stage, plants: int}>}
     *         "stages" has every stage, lowest first, with 0 where no plant stands
     */
    public function totals(): array
    {
        $byStage = $this->home->plantsByStage();
        $stages = [];
        foreach (Stage::cases() as $stage) {
            $stages[] = ['stage' => $stage, 'plants' => $byStage[$stage->value] ?? 0];
        }

        return $this->home->totals() + ['stages' => $stages];
    }

    /**
     * "Newest and featured" (D172): the newest plants that have a photo every
     * visitor may see, newest first, at most LATEST; then the plants most
     * worth featuring that have such a photo, best first, at most FEATURED.
     * No plant is listed twice: a new plant that would also be featured is
     * listed once, as new.
     *
     * @return list<array{plant: Plant, featured: bool}> featured is false for a new plant
     */
    public function newestAndFeatured(): array
    {
        $newest = $this->withPublicPhoto($this->home->newestPlantIds(self::NEWEST_SEARCHED), self::LATEST);

        $candidates = array_values(array_diff(
            $this->home->featuredPlantIds(self::FEATURED_MIN_VOTES, self::FEATURED_MIN_HELD, self::FEATURED_SEARCHED),
            $newest
        ));
        $featured = $this->withPublicPhoto($candidates, self::FEATURED);

        $plants = $this->plants->findAll([...$newest, ...$featured]);
        $entries = [];
        foreach ([[$newest, false], [$featured, true]] as [$ids, $isFeatured]) {
            foreach ($ids as $id) {
                if (isset($plants[$id])) {
                    $entries[] = ['plant' => $plants[$id], 'featured' => $isFeatured];
                }
            }
        }

        return $entries;
    }

    /**
     * The newest Growouts, newest first, at most LATEST.
     *
     * @return list<Growout>
     */
    public function newestGrowouts(): array
    {
        return $this->growouts->newest(self::LATEST);
    }

    /**
     * A signed-in member's own numbers, for the "Your registry" card.
     *
     * @return array{growing: int, openRequests: int}
     */
    public function memberSummary(User $user): array
    {
        return [
            'growing'      => $this->home->growingCountFor($user->id),
            'openRequests' => $this->home->openRequestCountFor($user->id),
        ];
    }

    /**
     * The first $limit of these plants that have a photo every visitor may
     * see, in the order given.
     *
     * @param list<int> $ids
     * @return list<int>
     */
    private function withPublicPhoto(array $ids, int $limit): array
    {
        $withPhoto = array_flip($this->photos->plantsSeenByAll($ids));

        return array_slice(array_values(array_filter($ids, static fn (int $id): bool => isset($withPhoto[$id]))), 0, $limit);
    }
}
