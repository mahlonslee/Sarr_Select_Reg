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
 * What the Home page shows (DECISIONS D149, choices 1 to 3): the site's
 * totals, the newest records, a featured plant and a member's own numbers.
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

    /**
     * How many of the newest plants are searched for LATEST with a photo. On
     * a site where few new plants have a public photo the list is shorter,
     * rather than reaching far back for old records.
     */
    private const NEWEST_SEARCHED = 200;

    /** How many plants are asked about their photos in one query while looking for the featured one. */
    private const FEATURED_BATCH = 50;

    /** The most plants looked at for the featured one; past this the page goes without. */
    private const FEATURED_SEARCHED = 400;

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
     * The newest plants that have a photo every visitor may see, newest
     * first, at most LATEST.
     *
     * @return list<Plant>
     */
    public function newestPlantsWithPhoto(): array
    {
        $ids = $this->home->newestPlantIds(self::NEWEST_SEARCHED);
        $withPhoto = array_flip($this->photos->plantsSeenByAll($ids));
        $chosen = array_slice(array_values(array_filter($ids, static fn (int $id): bool => isset($withPhoto[$id]))), 0, self::LATEST);
        $plants = $this->plants->findAll($chosen);

        // findAll() answers by id; put the plants back in the order chosen.
        return array_values(array_filter(array_map(static fn (int $id): ?Plant => $plants[$id] ?? null, $chosen)));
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
     * The featured plant for one day: a plant at Select or above with a photo
     * every visitor may see. The site picks it; nobody chooses.
     *
     * The plants that qualify by stage are taken in the order they were
     * added, and the day says where in that row to start looking, so the
     * pick is the same for everyone all day and moves on the next day. It
     * changes early only when plants are added to or leave those stages.
     *
     * @param string $day the day as YYYY-MM-DD (the caller passes today's, in UTC)
     * @return Plant|null null when no plant qualifies
     */
    public function featuredPlant(string $day): ?Plant
    {
        $ids = $this->home->plantIdsAtStages(self::featuredStages());
        if ($ids === []) {
            return null;
        }

        // Days since 1970: one step along the row each day.
        $start = intdiv((int) strtotime($day . ' 00:00:00 UTC'), 86400) % count($ids);
        $inOrder = array_slice([...array_slice($ids, $start), ...array_slice($ids, 0, $start)], 0, self::FEATURED_SEARCHED);

        foreach (array_chunk($inOrder, self::FEATURED_BATCH) as $batch) {
            $withPhoto = array_flip($this->photos->plantsSeenByAll($batch));
            foreach ($batch as $id) {
                if (isset($withPhoto[$id])) {
                    return $this->plants->find($id);
                }
            }
        }

        return null;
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
     * The stages a featured plant may stand at: Select and every stage above it.
     *
     * @return list<Stage>
     */
    private static function featuredStages(): array
    {
        return array_values(array_filter(
            Stage::cases(),
            static fn (Stage $stage): bool => $stage->rank() >= Stage::Select->rank()
        ));
    }
}
