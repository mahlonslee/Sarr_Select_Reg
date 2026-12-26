<?php

declare(strict_types=1);

/**
 * Fill the TEST COPY of the database with realistic volume, for checking pages,
 * searches and speed with a lot of records.
 *
 * Makes, through the same services the site uses (so every rule and the change log apply):
 *   - 10 extra accounts (9 Growers and 1 Moderator, seed-user-N@example.test, random passwords
 *     that are never shown or saved)
 *   - about 200 Directional Crosses, about 20 of them in reciprocal pairs (A x B and B x A)
 *   - about 600 Seed Crosses, about 1,500 Growouts and about 3,000 growout losses
 *   - about 400 plants picked out of those Growouts, with their makeups (below)
 * About two in three of the crosses have a generation (F1, a backcross..., D230).
 * Names are generic (species and "clone N"); no real people or nurseries. A fixed random
 * seed makes every run produce the same data.
 *
 * At both sizes the new plants get a makeup, so the classification pages have something to
 * show (R3-21): a class (30% Pure Species, 30% Two-species hybrid, 25% Complex Hybrid, 15% none),
 * species shares that fit it, a variety on about half the shares of a pure species and a
 * quarter of a hybrid's (only for species with varieties), a shown or carried trait on about
 * 12% of the plants (only a trait that occurs in one of the plant's species, trait_species),
 * and about 3% names that name a variety the makeup does not record yet ("Flava Rubricorpora
 * 12"), for Admin > Varieties from names to propose.
 *
 * It only runs on the test copy and refuses (exit code 1) otherwise. It never opens the real
 * database. Running it again on the same copy adds nothing: it stops when the crosses already exist.
 *
 * Usage (from the project folder):
 *   C:\xampp\php\php.exe tools\test-env.php on
 *   C:\xampp\php\php.exe tools\seed-test-data.php
 *
 * "tools\test-env.php off" throws all of this data away, with the rest of the copy.
 *
 * Size option (the default is the size above):
 *   --size=large   a big volume for timing the heavy pages, written straight to the tables with
 *                  SQL in transactions (not through the services): about 300 more accounts,
 *                  5,000 Directional Crosses with 8,000 Seed Crosses and 12,000 Growouts under
 *                  them, 10,000 plants, 5,000 grower copies, 20,000 notes and grow reports,
 *                  50,000 photo rows, 20,000 photo votes, a few "popular" plants with hundreds of
 *                  holders, reports and photos, one member (test-grower-a) with a very large
 *                  collection, one big Growout and one big copy (that member's record of one
 *                  plant, with 30 reports and 60 photos). The photo rows share 64 small real JPEGs,
 *                  hard-linked under each row's own file name in the copy's photo folder. The
 *                  10,000 plants get their makeups too, written with SQL as the rest.
 *
 * When the test copy is "beside" the real site rather than "on", set SARRREG_TEST_SITE=1 first
 * (PowerShell: $env:SARRREG_TEST_SITE = '1'); without it the tool sees the real database and refuses.
 */

use SarrSelectReg\Core\App;
use SarrSelectReg\Core\Config;
use SarrSelectReg\Core\Environment;
use SarrSelectReg\Core\PartialDate;
use SarrSelectReg\Core\TestEnvironment;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Crosses\DirectionalCross;
use SarrSelectReg\Crosses\DuplicateCrossException;
use SarrSelectReg\Crosses\Growout;
use SarrSelectReg\Crosses\ParentName;
use SarrSelectReg\Crosses\SeedCross;
use SarrSelectReg\Plants\Generation;
use SarrSelectReg\Plants\HybridClass;
use SarrSelectReg\Plants\PlantMakeup;
use SarrSelectReg\Plants\PlantMakeupRepository;
use SarrSelectReg\Plants\PlantName;
use SarrSelectReg\Plants\PlantTrait;
use SarrSelectReg\Plants\PlantTraitRepository;
use SarrSelectReg\Plants\PlantTraits;
use SarrSelectReg\Plants\RecordedGeneration;
use SarrSelectReg\Plants\Species;
use SarrSelectReg\Plants\SpeciesShare;
use SarrSelectReg\Plants\Stage;
use SarrSelectReg\Plants\TraitState;
use SarrSelectReg\Plants\Variety;
use SarrSelectReg\Users\Role;
use SarrSelectReg\Users\TemporaryPassword;
use SarrSelectReg\Users\User;

if (PHP_SAPI !== 'cli') {
    exit('Run this from the command line.');
}

/** Same data on every run. */
const RANDOM_SEED = 20261205;

const USER_COUNT = 10;               // the last one is the Moderator
const DIRECTIONAL_CROSS_COUNT = 200;
const RECIPROCAL_PAIR_COUNT = 20;    // included in the 200
const SEED_CROSS_COUNT = 600;
const GROWOUT_COUNT = 1500;
const MAX_LOSS_ENTRIES_PER_GROWOUT = 4;  // 0 to 4 entries: about 2 on average, so about 3,000 in all
const PLANT_COUNT = 400;                 // picked out of the Growouts, each with a makeup

/** The makeups of the new plants, at both sizes (R3-21), in percent of the plants. */
const PURE_SPECIES_PERCENT = 30;
const PRIMARY_HYBRID_PERCENT = 30;
const COMPLEX_HYBRID_PERCENT = 25;         // the other 15% have no class and no shares
const PURE_VARIETY_PERCENT = 50;           // a pure species' share with a variety, when it can have one
const HYBRID_VARIETY_PERCENT = 25;         // the same for each of a hybrid's shares
const TRAIT_PERCENT = 12;                  // plants with a trait shown or carried
const VARIETY_NAME_PERCENT = 3;            // plants whose name names a variety the makeup has not
/** How a Complex Hybrid's shares may be split. */
const COMPLEX_SPLITS = [[50, 25, 25], [25, 25, 25, 25], [50, 25, 12.5, 12.5], [75, 12.5, 12.5], [37.5, 37.5, 25]];

/** The "--size=large" volumes (see the top of this file). */
const LARGE_USER_COUNT = 300;
const LARGE_DIRECTIONAL_CROSS_COUNT = 5000;
const LARGE_RECIPROCAL_PAIR_COUNT = 200;   // included in the 5,000
const LARGE_SEED_CROSS_COUNT = 8000;
const LARGE_GROWOUT_COUNT = 12000;
const LARGE_PLANT_COUNT = 10000;
const LARGE_COPY_COUNT = 5000;
const LARGE_REPORT_COUNT = 20000;
const LARGE_PHOTO_COUNT = 50000;
const LARGE_PHOTO_VOTE_COUNT = 20000;
const LARGE_PLANT_VOTE_COUNT = 1000;       // besides the votes for the popular plants
const POPULAR_PLANT_COUNT = 5;
const POPULAR_HOLDERS = 200;               // copies of each popular plant
const POPULAR_REPORTS_PER_HOLDER = 3;
const POPULAR_PHOTOS = 1200;               // photos of each popular plant
const BIG_COLLECTION_COPIES = 1500;        // held by the big collector
const BIG_GROWOUT_PLANTS = 300;
const BIG_GROWOUT_REPORTS = 250;
const BIG_GROWOUT_PHOTOS = 800;
const BIG_GROWOUT_LOSSES = 60;
const BIG_COPY_REPORTS = 30;               // on the big copy: the big collector's first copy
const BIG_COPY_PHOTOS = 60;                // on the big copy itself, besides its share of the collector's
const BIG_COLLECTOR_EMAIL = 'test-grower-a@example.test';
const PHOTO_BASE_FILES = 64;               // real JPEGs the photo rows share (a file takes at most 1,023 hard links)

/** Event dates stop here (the site allows up to the end of next year, D15). */
const LATEST_DATE = '2026-12-31';
const FIRST_CROSS_YEAR = 2014;
const LAST_CROSS_YEAR = 2025;

const SPECIES = [
    'S. flava', 'S. flava var. rubricorpora', 'S. flava var. ornata', 'S. purpurea subsp. purpurea',
    'S. purpurea subsp. venosa', 'S. leucophylla', 'S. alata', 'S. rubra', 'S. rubra subsp. gulfensis',
    'S. minor', 'S. psittacina', 'S. oreophila',
];

$projectRoot = dirname(__DIR__);
require $projectRoot . '/bootstrap.php';

try {
    exit(seed($projectRoot, sizeFromArguments($argv)));
} catch (\Throwable $error) {
    fwrite(STDERR, 'Stopped: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}

/**
 * The size asked for: "normal" (the default) or "large" ("--size=large").
 *
 * @param list<string> $arguments
 */
function sizeFromArguments(array $arguments): string
{
    $size = 'normal';
    foreach (array_slice($arguments, 1) as $argument) {
        if (!str_starts_with($argument, '--size=')) {
            throw new \InvalidArgumentException('Unknown option "' . $argument . '". The only option is --size=normal or --size=large.');
        }
        $size = substr($argument, strlen('--size='));
    }
    if (!in_array($size, ['normal', 'large'], true)) {
        throw new \InvalidArgumentException('Unknown size "' . $size . '". Use --size=normal or --size=large.');
    }

    return $size;
}

/** Check it is safe, then make everything and print the summary. Returns the exit code. */
function seed(string $projectRoot, string $size): int
{
    $environment = TestEnvironment::forProject($projectRoot);
    $config = Config::load($projectRoot . '/config');

    // A development tool: never on a public host (Core\Environment).
    if (!Environment::fromConfig($config)->allowsDevelopmentTools()) {
        fwrite(STDERR, "Refused: this tool runs only on a development PC with 'app.debug' on." . PHP_EOL);

        return 1;
    }

    $refusal = refusalReason($environment, (string) $config->require('database.path'));
    if ($refusal !== null) {
        fwrite(STDERR, 'Refused: ' . $refusal . PHP_EOL);

        return 1;
    }

    echo 'Test copy: ' . $config->require('database.path') . PHP_EOL;

    mt_srand(RANDOM_SEED);
    $started = hrtime(true);
    $app = new App($config);

    if ($size === 'large') {
        return seedLarge($app, (string) $config->require('paths.photos'), $started);
    }

    $users = seedUsers($app);
    echo count($users) . ' seed accounts ready.' . PHP_EOL;

    [$crosses, $skipped['directional crosses (already recorded)']] = seedDirectionalCrosses($app, $users);
    if ($crosses === []) {
        echo 'No new Directional Crosses: this copy is already seeded. Nothing more added.' . PHP_EOL;
        echo 'Start again with "tools\\test-env.php off" then "on".' . PHP_EOL;

        return 0;
    }
    [$seedCrosses, $skipped['seed crosses (rule clash)']] = seedSeedCrosses($app, $users, $crosses);
    [$growouts, $skipped['growouts (rule clash)']] = seedGrowouts($app, $users, $seedCrosses);
    [$losses, $skipped['losses (rule clash)']] = seedLosses($app, $growouts);
    [$plants, $skipped['plants (rule clash)']] = seedPlants($app, $growouts);

    $seconds = (hrtime(true) - $started) / 1e9;
    printSummary(count($crosses), $seedCrosses, $growouts, $losses, $plants, $skipped, $seconds);

    return 0;
}

/**
 * Why it must not run, or null when it is safe: the test copy has to be switched on,
 * and the database the site is configured to use has to be the copy, not the real file.
 */
function refusalReason(TestEnvironment $environment, string $configuredPath): ?string
{
    if (!$environment->isOn() && !$environment->isBeside()) {
        return 'the test copy is not in use. Run "tools\\test-env.php on" (or "beside") first; this tool never fills the real database.';
    }
    if (TestEnvironment::samePath($configuredPath, $environment->realDatabasePath())) {
        return 'the site is configured to use the real database.';
    }
    if (!TestEnvironment::samePath($configuredPath, $environment->copyPath())) {
        return 'the configured database is not the test copy (' . $configuredPath . ').';
    }

    return null;
}

/**
 * Make the seed accounts, or find them when an earlier run made them.
 *
 * @return list<User>
 */
function seedUsers(App $app): array
{
    $users = [];
    for ($number = 1; $number <= USER_COUNT; $number++) {
        $email = "seed-user-$number@example.test";
        $user = $app->users()->findByEmail($email);
        if ($user === null) {
            $password = TemporaryPassword::generate(); // never printed or saved
            $role = $number === USER_COUNT ? Role::Moderator : Role::Grower;
            $user = $app->accountService()->createAccount("Seed User $number", $email, $password, $password, $role, null);
        }
        $users[] = $user;
    }

    return $users;
}

/**
 * @param list<User> $users
 * @return array{0: list<array{DirectionalCross, User}>, 1: int} [crosses with their creator, number already recorded]
 */
function seedDirectionalCrosses(App $app, array $users): array
{
    $created = [];
    $duplicates = 0;
    foreach (planParentPairs() as $index => [$pod, $pollen]) {
        $actor = pick($users);
        try {
            $cross = $app->directionalCrossService()->create($actor, ['pod_parent' => $pod, 'pollen_parent' => $pollen] + plannedGeneration($index), []);
            $created[] = [$cross, $actor];
        } catch (DuplicateCrossException) {
            $duplicates++;
        }
        progress('Directional Crosses', count($created) + $duplicates, DIRECTIONAL_CROSS_COUNT);
    }

    return [$created, $duplicates];
}

/**
 * The generation of the cross at this place in the list: by its place and not at random, so
 * that adding it left every other record of the seed as it was.
 *
 * @return array{generation: ?string, backcross_to: ?string} the columns, which are also the form's values
 */
function plannedGeneration(int $index): array
{
    $plan = [
        null,
        new RecordedGeneration(Generation::F1),
        new RecordedGeneration(Generation::F2),
        null,
        new RecordedGeneration(Generation::F1),
        new RecordedGeneration(Generation::Backcross1, $index % 2 === 0 ? 'pod' : 'pollen'),
    ];

    return RecordedGeneration::columnsOf($plan[$index % count($plan)]);
}

/**
 * The [pod parent, pollen parent] pairs to record: distinct pairs, then the reverse of
 * the first RECIPROCAL_PAIR_COUNT of them, so those are reciprocal pairs.
 *
 * @return list<array{string, string}>
 */
function planParentPairs(): array
{
    $parents = parentPool();
    $pairs = [];
    $seen = [];
    $add = static function (string $pod, string $pollen) use (&$pairs, &$seen): bool {
        $key = ParentName::key($pod) . '|' . ParentName::key($pollen);
        if ($pod === $pollen || isset($seen[$key])) {
            return false;
        }
        $seen[$key] = true;
        $pairs[] = [$pod, $pollen];

        return true;
    };

    $forward = DIRECTIONAL_CROSS_COUNT - RECIPROCAL_PAIR_COUNT;
    while (count($pairs) < $forward) {
        $add(pick($parents), pick($parents));
    }
    foreach (array_slice($pairs, 0, RECIPROCAL_PAIR_COUNT) as [$pod, $pollen]) {
        $add($pollen, $pod);
    }

    return $pairs;
}

/**
 * Parent names: each species on its own, plus five made-up clone labels per species.
 *
 * @return list<string>
 */
function parentPool(): array
{
    $parents = SPECIES;
    foreach (SPECIES as $species) {
        for ($i = 0; $i < 5; $i++) {
            $parents[] = $species . ' clone ' . mt_rand(1, 60);
        }
    }

    return array_values(array_unique($parents));
}

/**
 * @param list<User>                                 $users
 * @param list<array{DirectionalCross, User}>        $crosses
 * @return array{0: list<array{seedCross: SeedCross, actor: User, cross: DateTimeImmutable, harvest: ?DateTimeImmutable}>, 1: int}
 */
function seedSeedCrosses(App $app, array $users, array $crosses): array
{
    $created = [];
    $skipped = 0;
    for ($i = 0; $i < SEED_CROSS_COUNT; $i++) {
        [$directional] = pick($crosses);
        $actor = pick($users);
        $crossDay = randomDate(FIRST_CROSS_YEAR, LAST_CROSS_YEAR);
        $harvestDay = chance(70) ? $crossDay->modify('+' . mt_rand(60, 200) . ' days') : null;

        $input = [
            'made_by'      => 'member',
            'cross_date'   => formDate($crossDay),
            'harvest_date' => $harvestDay === null ? [] : formDate(capped($harvestDay)),
            'seed_count'   => chance(60) ? (string) mt_rand(5, 400) : '',
        ];
        if (chance(25)) {
            $input['made_by'] = 'other';
            $input['made_by_name'] = 'Visiting grower ' . mt_rand(1, 8);
        }

        try {
            $seedCross = $app->seedCrossService()->create($actor, $directional, $input, []);
            $created[] = ['seedCross' => $seedCross, 'actor' => $actor, 'cross' => $crossDay, 'harvest' => $harvestDay];
        } catch (ValidationException) {
            $skipped++;
        }
        progress('Seed Crosses', $i + 1, SEED_CROSS_COUNT);
    }

    return [$created, $skipped];
}

/**
 * @param list<User>   $users
 * @param list<array{seedCross: SeedCross, actor: User, cross: DateTimeImmutable, harvest: ?DateTimeImmutable}> $seedCrosses
 * @return array{0: list<array{growout: Growout, actor: User, sown: DateTimeImmutable}>, 1: int}
 */
function seedGrowouts(App $app, array $users, array $seedCrosses): array
{
    $created = [];
    $skipped = 0;
    for ($i = 0; $i < GROWOUT_COUNT; $i++) {
        $source = pick($seedCrosses);
        $actor = pick($users);
        // Seed is sown after it was harvested, or after the cross when no harvest date is known.
        $sownDay = capped(($source['harvest'] ?? $source['cross'])->modify('+' . mt_rand(30, 365) . ' days'));

        $seedsSown = chance(85) ? mt_rand(20, 300) : null;
        $germinated = chance(80) ? mt_rand(10, $seedsSown ?? 200) : null;
        $input = [
            'grower'     => 'member',
            'sown_date'  => formDate($sownDay),
            'seeds_sown' => $seedsSown === null ? '' : (string) $seedsSown,
            'germinated' => $germinated === null ? '' : (string) $germinated,
        ];
        if (chance(20)) {
            $input['grower'] = 'other';
            $input['grower_name'] = 'Visiting grower ' . mt_rand(1, 8);
        }

        try {
            $growout = $app->growoutService()->create($actor, $source['seedCross'], $input, []);
            $created[] = ['growout' => $growout, 'actor' => $actor, 'sown' => $sownDay];
        } catch (ValidationException) {
            $skipped++;
        }
        progress('Growouts', $i + 1, GROWOUT_COUNT);
    }

    return [$created, $skipped];
}

/**
 * Add 0 to MAX_LOSS_ENTRIES_PER_GROWOUT dated losses to each growout, never more in total
 * than the number germinated (or sown, when germinated is empty).
 *
 * @param list<array{growout: Growout, actor: User, sown: DateTimeImmutable}> $growouts
 * @return array{0: int, 1: int} [losses added, losses skipped]
 */
function seedLosses(App $app, array $growouts): array
{
    $added = 0;
    $skipped = 0;
    foreach ($growouts as $index => ['growout' => $growout, 'actor' => $actor, 'sown' => $sown]) {
        $remaining = $growout->germinated ?? $growout->seedsSown; // null: no limit is checked
        for ($entry = mt_rand(0, MAX_LOSS_ENTRIES_PER_GROWOUT); $entry > 0; $entry--) {
            $most = $remaining === null ? 5 : min($remaining, 15);
            if ($most < 1) {
                break;
            }
            $lost = mt_rand(1, $most);
            $input = [
                'loss_date' => formDate(capped($sown->modify('+' . mt_rand(20, 900) . ' days'))),
                'lost'      => (string) $lost,
                'note'      => chance(30) ? 'Rot after a wet spell.' : '',
            ];
            try {
                $app->growoutLossService()->addLoss($actor, $growout->id, $input);
                $added++;
                $remaining = $remaining === null ? null : $remaining - $lost;
            } catch (ValidationException) {
                $skipped++;
            }
        }
        progress('Growouts with losses done', $index + 1, count($growouts));
    }

    return [$added, $skipped];
}

/**
 * A random day in the given years, shown in the form as a day, month-only or year-only date.
 */
function randomDate(int $firstYear, int $lastYear): DateTimeImmutable
{
    return new DateTimeImmutable(sprintf('%04d-01-01', mt_rand($firstYear, $lastYear)))
        ->modify('+' . mt_rand(0, 364) . ' days');
}

/** Never later than LATEST_DATE. */
function capped(DateTimeImmutable $day): DateTimeImmutable
{
    $latest = new DateTimeImmutable(LATEST_DATE);

    return $day > $latest ? $latest : $day;
}

/**
 * The form boxes for a date, with a mix of exact (50%), month-only (25%) and year-only (25%)
 * dates, and the "approximate" box ticked for about 40% of the partial ones and 5% of exact ones.
 * The day it is cut down from is never earlier than the date it was made from, so the rules
 * that compare dates (sown after harvest, loss after sowing) still hold.
 *
 * @return array{year: string, month: string, day: string, approx: string}
 */
function formDate(DateTimeImmutable $day): array
{
    $roll = mt_rand(1, 100);
    $precision = $roll <= 50 ? 'day' : ($roll <= 75 ? 'month' : 'year');

    $date = PartialDate::fromInput(
        $day->format('Y'),
        $precision === 'year' ? '' : $day->format('n'),
        $precision === 'day' ? $day->format('j') : '',
        chance($precision === 'day' ? 5 : 40)
    );

    return $date->toFormArray();
}

/** True with the given percent chance. */
function chance(int $percent): bool
{
    return mt_rand(1, 100) <= $percent;
}

/**
 * A random item of a list.
 *
 * @template T
 * @param list<T> $items
 * @return T
 */
function pick(array $items): mixed
{
    return $items[mt_rand(0, count($items) - 1)];
}

/** Print a progress line every 100 items and at the end. */
function progress(string $what, int $done, int $total): void
{
    if ($done % 100 === 0 || $done === $total) {
        echo sprintf('  %s: %d of %d', $what, $done, $total) . PHP_EOL;
    }
}

/**
 * @param list<array{growout: Growout}> $growouts
 * @param list<array<string, mixed>>    $seedCrosses
 * @param array<string, int>            $skipped
 */
function printSummary(int $directional, array $seedCrosses, array $growouts, int $losses, int $plants, array $skipped, float $seconds): void
{
    echo PHP_EOL . 'Created on the test copy:' . PHP_EOL;
    echo sprintf('  %5d Directional Crosses', $directional) . PHP_EOL;
    echo sprintf('  %5d Seed Crosses', count($seedCrosses)) . PHP_EOL;
    echo sprintf('  %5d Growouts', count($growouts)) . PHP_EOL;
    echo sprintf('  %5d growout losses', $losses) . PHP_EOL;
    echo sprintf('  %5d plants, with makeups', $plants) . PHP_EOL;
    echo 'Skipped:' . PHP_EOL;
    foreach ($skipped as $what => $count) {
        echo sprintf('  %5d %s', $count, $what) . PHP_EOL;
    }
    echo sprintf('Took %.1f seconds.', $seconds) . PHP_EOL;
}

/**
 * Pick PLANT_COUNT plants out of random Growouts, each by the member who added the Growout, and
 * give each its makeup and traits through the services, so they are in the plants' histories.
 * A Growout with no room left is skipped and counted.
 *
 * @param list<array{growout: Growout, actor: User, sown: DateTimeImmutable}> $growouts
 * @return array{0: int, 1: int} [plants made, plants skipped]
 */
function seedPlants(App $app, array $growouts): array
{
    $made = 0;
    $skipped = 0;
    $lists = classificationLists($app);
    for ($i = 1; $i <= PLANT_COUNT; $i++) {
        $source = pick($growouts);
        $plan = plannedMakeup($lists);
        $name = varietyName($plan['makeup'], $lists['varieties'], $i) ?? (chance(40) ? 'Seedling ' . $i : '');

        try {
            $plant = $app->plantService()->pickOut($source['actor'], $source['growout']->id, [
                'name'        => $name,
                'picked_date' => formDate(capped($source['sown']->modify('+' . mt_rand(180, 1500) . ' days'))),
            ], []);
            $app->plantMakeupService()->save($source['actor'], $plant->id, $plan['makeup']);
            $app->plantTraitService()->save($source['actor'], $plant->id, $plan['traits']);
            $made++;
        } catch (ValidationException) {
            $skipped++;
        }
        progress('Plants', $i, PLANT_COUNT);
    }

    return [$made, $skipped];
}

/**
 * The lists a makeup is chosen from: the species and varieties in use, and the traits in use.
 *
 * @return array{species: list<Species>, varieties: array<int, list<Variety>>, traits: list<PlantTrait>}
 */
function classificationLists(App $app): array
{
    $makeups = new PlantMakeupRepository($app->db());
    $species = array_values(array_filter($makeups->species(), static fn (Species $one): bool => $one->isActive));
    $varieties = [];
    foreach ($makeups->varieties() as $variety) {
        if ($variety->isActive) {
            $varieties[$variety->speciesId][] = $variety;
        }
    }
    $traits = array_values(array_filter((new PlantTraitRepository($app->db()))->traits(), static fn (PlantTrait $trait): bool => $trait->isActive));

    return ['species' => $species, 'varieties' => $varieties, 'traits' => $traits];
}

/**
 * A random makeup and traits for one plant, in the shares of the top of this file. Every share's
 * variety belongs to its species, and a trait is one that occurs in a species of the makeup.
 *
 * @param array{species: list<Species>, varieties: array<int, list<Variety>>, traits: list<PlantTrait>} $lists
 * @return array{makeup: PlantMakeup, traits: PlantTraits}
 */
function plannedMakeup(array $lists): array
{
    $roll = mt_rand(1, 100);
    [$class, $split, $varietyPercent] = match (true) {
        $roll <= PURE_SPECIES_PERCENT => [HybridClass::PureSpecies, [100], PURE_VARIETY_PERCENT],
        $roll <= PURE_SPECIES_PERCENT + PRIMARY_HYBRID_PERCENT => [HybridClass::SimpleHybrid, [50, 50], HYBRID_VARIETY_PERCENT],
        $roll <= PURE_SPECIES_PERCENT + PRIMARY_HYBRID_PERCENT + COMPLEX_HYBRID_PERCENT => [HybridClass::ComplexHybrid, pick(COMPLEX_SPLITS), HYBRID_VARIETY_PERCENT],
        default => [null, [], 0],
    };

    $species = $lists['species'];
    shuffle($species);
    $shares = [];
    foreach ($split as $index => $percent) {
        $one = $species[$index];
        $ofSpecies = $lists['varieties'][$one->id] ?? [];
        $variety = $ofSpecies !== [] && chance($varietyPercent) ? pick($ofSpecies) : null;
        $shares[] = new SpeciesShare($one, (float) $percent, $variety);
    }

    $states = [];
    if ($shares !== [] && chance(TRAIT_PERCENT)) {
        $speciesIds = array_map(static fn (SpeciesShare $share): int => $share->species->id, $shares);
        $fitting = array_values(array_filter($lists['traits'], static fn (PlantTrait $trait): bool => $trait->appliesTo($speciesIds)));
        if ($fitting !== []) {
            $states[pick($fitting)->id] = chance(60) ? TraitState::Shows : TraitState::Carrier;
        }
    }

    return ['makeup' => new PlantMakeup($class, $shares), 'traits' => new PlantTraits($lists['traits'], $states)];
}

/**
 * For about VARIETY_NAME_PERCENT of the plants with a share that has no variety but could:
 * a name that names one of its species' varieties, in one of the ways growers write it
 * ("Flava Rubricorpora 12", "Flava var. Rubricorpora 12", "var. Rubricorpora 12"). Null for
 * the rest. A variety named like its species (Flava var. Flava) is left out: its name would
 * need the word twice to be read (D195).
 *
 * @param array<int, list<Variety>> $varieties species id => its varieties in use
 */
function varietyName(PlantMakeup $makeup, array $varieties, int $number): ?string
{
    if (!chance(VARIETY_NAME_PERCENT)) {
        return null;
    }
    $open = array_values(array_filter(
        $makeup->shares,
        static fn (SpeciesShare $share): bool => $share->variety === null && isset($varieties[$share->species->id])
    ));
    if ($open === []) {
        return null;
    }
    $share = pick($open);
    $named = array_values(array_filter(
        $varieties[$share->species->id],
        static fn (Variety $variety): bool => $variety->name !== $share->species->name
    ));
    if ($named === []) {
        return null;
    }

    return sprintf(pick(['%1$s %2$s %3$d', '%1$s var. %2$s %3$d', 'var. %2$s %3$d']), $share->species->name, pick($named)->name, $number);
}

// ---------------------------------------------------------------------------------------------
// --size=large: written straight to the tables, in one transaction per kind of record.
// ---------------------------------------------------------------------------------------------

/**
 * Make the large data set. Returns the exit code.
 *
 * The ids of what is made are kept in lists, so each step can point at the one before it.
 * "Popular" plants and the big collector get their share first, the rest is spread at random.
 */
function seedLarge(App $app, string $photoFolder, int $started): int
{
    $db = $app->db();
    if ((int) $db->fetchValue("SELECT COUNT(*) FROM users WHERE email LIKE 'load-user-%@example.test'") > 0) {
        echo 'This copy already has the large data set. Nothing more added.' . PHP_EOL;
        echo 'Start again with "tools\\test-env.php off" then "beside".' . PHP_EOL;

        return 0;
    }
    $collector = $db->fetchValue('SELECT id FROM users WHERE email = ?', [BIG_COLLECTOR_EMAIL]);
    if ($collector === null) {
        throw new \RuntimeException('The big collector ' . BIG_COLLECTOR_EMAIL . ' is not in this copy.');
    }
    $collector = (int) $collector;

    $users = largeUsers($db);
    echo count($users) . ' accounts to use.' . PHP_EOL;
    $crossIds = largeDirectionalCrosses($db, $users);
    $seedCrossIds = largeSeedCrosses($db, $users, $crossIds);
    $growouts = largeGrowouts($db, $users, $seedCrossIds);
    $plantIds = largePlants($db, $users, $growouts);
    $popular = array_slice($plantIds, 0, POPULAR_PLANT_COUNT);
    $copies = largeCopies($db, $users, $plantIds, $popular, $collector);
    // The big copy is the big collector's first copy. Its holder's name is shown, so that a
    // visitor is given the whole page.
    $bigCopy = $copies['collector'][0];
    $db->run('UPDATE grower_copies SET show_holder = 1 WHERE id = ?', [$bigCopy]);
    $reports = largeReports($db, $users, $copies, $growouts, $popular);
    largeLosses($db, $users, $growouts);
    $photos = largePhotos($db, $users, $copies, $reports, $growouts, $popular, $collector, $photoFolder);
    largeVotes($db, $users, $plantIds, $popular, $photos);
    // Last, so the records above stay the same as before makeups were added.
    largeMakeups($app, $plantIds);

    echo PHP_EOL . 'Rows now in the test copy:' . PHP_EOL;
    foreach (['users', 'directional_crosses', 'seed_crosses', 'growouts', 'growout_losses', 'plants', 'plant_stage_history',
        'grower_copies', 'grower_copy_clones', 'reports', 'photos', 'photo_votes', 'plant_votes',
        'plant_species_shares', 'plant_traits'] as $table) {
        echo sprintf('  %6d %s', (int) $db->fetchValue('SELECT COUNT(*) FROM ' . $table), $table) . PHP_EOL;
    }
    echo 'Popular plants: ' . implode(', ', array_map(static fn (int $id): string => 'SARR-' . sprintf('%06d', $id), $popular)) . PHP_EOL;
    echo 'Big collector: ' . BIG_COLLECTOR_EMAIL . PHP_EOL;
    echo 'Big Growout: GO-' . sprintf('%06d', $growouts['big']) . PHP_EOL;
    echo 'Big copy: /copies/' . $bigCopy . ' (' . BIG_COPY_REPORTS . ' reports and at least ' . BIG_COPY_PHOTOS . ' photos)' . PHP_EOL;
    echo sprintf('Took %.1f seconds.', (hrtime(true) - $started) / 1e9) . PHP_EOL;

    return 0;
}

/**
 * Add LARGE_USER_COUNT growers (load-user-N@example.test) that share one random password
 * hash (the password is never shown or saved), and return the ids of every account that may
 * be used as a record's owner: these and the copy's own accounts that are not blocked.
 *
 * @return list<int>
 */
function largeUsers(\SarrSelectReg\Core\Database $db): array
{
    $hash = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
    $db->transaction(static function ($db) use ($hash): void {
        for ($number = 1; $number <= LARGE_USER_COUNT; $number++) {
            $db->insert('users', [
                'display_name'  => "Load User $number",
                'email'         => "load-user-$number@example.test",
                'password_hash' => $hash,
                'role'          => 'grower',
                'created_at'    => \SarrSelectReg\Core\Clock::now(),
            ]);
        }
    });

    return array_map('intval', $db->fetchColumn('SELECT id FROM users WHERE is_blocked = 0 ORDER BY id'));
}

/**
 * Make LARGE_DIRECTIONAL_CROSS_COUNT distinct crosses, the first LARGE_RECIPROCAL_PAIR_COUNT
 * of them also made the other way round and linked as reciprocals.
 *
 * @param list<int> $users
 * @return list<int> ids
 */
function largeDirectionalCrosses(\SarrSelectReg\Core\Database $db, array $users): array
{
    $parents = SPECIES;
    foreach (SPECIES as $species) {
        for ($clone = 1; $clone <= 120; $clone++) {
            $parents[] = "$species clone $clone";
        }
    }
    $pairs = [];
    $seen = [];
    $add = static function (string $pod, string $pollen) use (&$pairs, &$seen): void {
        $key = ParentName::key($pod) . '|' . ParentName::key($pollen);
        if ($pod !== $pollen && !isset($seen[$key])) {
            $seen[$key] = true;
            $pairs[] = [$pod, $pollen];
        }
    };
    // Crosses that are already in the copy count as taken, so the UNIQUE rule is never hit.
    foreach ($db->fetchAll('SELECT pod_parent_key, pollen_parent_key FROM directional_crosses') as $row) {
        $seen[$row['pod_parent_key'] . '|' . $row['pollen_parent_key']] = true;
    }
    while (count($pairs) < LARGE_DIRECTIONAL_CROSS_COUNT - LARGE_RECIPROCAL_PAIR_COUNT) {
        $add(pick($parents), pick($parents));
    }
    // Each reverse pair is noted with the position of the forward pair it answers.
    $reciprocals = [];
    foreach (array_slice($pairs, 0, LARGE_RECIPROCAL_PAIR_COUNT) as $position => [$pod, $pollen]) {
        $before = count($pairs);
        $add($pollen, $pod);
        if (count($pairs) > $before) {
            $reciprocals[] = [$position, $before];
        }
    }

    $ids = [];
    $db->transaction(static function ($db) use ($pairs, $reciprocals, $users, &$ids): void {
        foreach ($pairs as $index => [$pod, $pollen]) {
            $ids[] = $db->insert('directional_crosses', [
                'pod_parent'        => $pod,
                'pollen_parent'     => $pollen,
                'pod_parent_key'    => ParentName::key($pod),
                'pollen_parent_key' => ParentName::key($pollen),
                'created_by'        => pick($users),
                'created_at'        => \SarrSelectReg\Core\Clock::now(),
            ] + plannedGeneration($index));
        }
        foreach ($reciprocals as [$forward, $reverse]) {
            $a = $ids[$forward];
            $b = $ids[$reverse];
            $db->run('UPDATE directional_crosses SET reciprocal_id = ? WHERE id = ?', [$b, $a]);
            $db->run('UPDATE directional_crosses SET reciprocal_id = ? WHERE id = ?', [$a, $b]);
        }
    });
    echo '  Directional Crosses: ' . count($ids) . PHP_EOL;

    return $ids;
}

/**
 * @param list<int> $users
 * @param list<int> $crossIds
 * @return list<int> ids
 */
function largeSeedCrosses(\SarrSelectReg\Core\Database $db, array $users, array $crossIds): array
{
    $ids = [];
    $db->transaction(static function ($db) use ($users, $crossIds, &$ids): void {
        for ($i = 0; $i < LARGE_SEED_CROSS_COUNT; $i++) {
            $maker = chance(80) ? pick($users) : null;
            $crossDay = randomDate(FIRST_CROSS_YEAR, LAST_CROSS_YEAR);
            $ids[] = $db->insert('seed_crosses', [
                // The first crosses get many Seed Crosses each, like a well known cross.
                'directional_cross_id' => $i < 400 ? $crossIds[$i % 20] : pick($crossIds),
                'made_by_user_id'      => $maker,
                'made_by_name'         => $maker === null ? 'Visiting grower ' . mt_rand(1, 8) : null,
                'cross_date'           => $crossDay->format('Y-m-d'),
                'harvest_date'         => chance(70) ? capped($crossDay->modify('+' . mt_rand(60, 200) . ' days'))->format('Y-m-d') : null,
                'seed_count'           => chance(60) ? mt_rand(5, 400) : null,
                'created_by'           => $maker ?? pick($users),
                'created_at'           => \SarrSelectReg\Core\Clock::now(),
            ]);
        }
    });
    echo '  Seed Crosses: ' . count($ids) . PHP_EOL;

    return $ids;
}

/**
 * @param list<int> $users
 * @param list<int> $seedCrossIds
 * @return array{ids: list<int>, big: int} every Growout id, and the one made big
 */
function largeGrowouts(\SarrSelectReg\Core\Database $db, array $users, array $seedCrossIds): array
{
    $ids = [];
    $db->transaction(static function ($db) use ($users, $seedCrossIds, &$ids): void {
        for ($i = 0; $i < LARGE_GROWOUT_COUNT; $i++) {
            $grower = chance(80) ? pick($users) : null;
            $seeds = chance(85) ? mt_rand(20, 300) : null;
            $ids[] = $db->insert('growouts', [
                'seed_cross_id'  => pick($seedCrossIds),
                'grower_user_id' => $grower,
                'grower_name'    => $grower === null ? 'Visiting grower ' . mt_rand(1, 8) : null,
                'sown_date'      => randomDate(FIRST_CROSS_YEAR, LAST_CROSS_YEAR)->format('Y-m-d'),
                'seeds_sown'     => $seeds,
                'germinated'     => $seeds === null ? null : mt_rand(10, $seeds),
                'created_by'     => $grower ?? pick($users),
                'created_at'     => \SarrSelectReg\Core\Clock::now(),
            ]);
        }
    });
    echo '  Growouts: ' . count($ids) . PHP_EOL;

    return ['ids' => $ids, 'big' => $ids[0]];
}

/**
 * Plants: BIG_GROWOUT_PLANTS from the big Growout, the rest from other Growouts (70%) or entered
 * directly, with parents as typed (24%) or with no recorded parents (6%). The first
 * POPULAR_PLANT_COUNT ids are the popular plants (named cultivars). Plants above "individual"
 * get one history row per step.
 *
 * @param list<int>                         $users
 * @param array{ids: list<int>, big: int}   $growouts
 * @return list<int> ids, popular plants first
 */
function largePlants(\SarrSelectReg\Core\Database $db, array $users, array $growouts): array
{
    $stages = ['individual', 'candidate', 'select', 'cultivar', 'registered_cultivar'];
    $ids = [];
    $db->transaction(static function ($db) use ($users, $growouts, $stages, &$ids): void {
        for ($i = 0; $i < LARGE_PLANT_COUNT; $i++) {
            $roll = mt_rand(1, 100);
            $level = $i < POPULAR_PLANT_COUNT ? 3 : ($roll <= 70 ? 0 : ($roll <= 85 ? 1 : ($roll <= 93 ? 2 : ($roll <= 97 ? 3 : 4))));
            // From Cultivar upward a plant needs a clone name its name holds, shown in
            // single quotation marks (D166, D207): "Load 'Cultivar 7'".
            $cloneName = $level >= 3 ? "Cultivar $i" : null;
            $plain = $level >= 3 ? "Load Cultivar $i" : (chance(35) ? 'Seedling ' . pick(['red', 'green', 'tall', 'veined', 'dark']) . " $i" : null);
            $row = [
                'name'         => PlantName::forStage($plain, $cloneName, Stage::from($stages[$level])),
                'name_key'     => PlantName::key($plain),
                'clone_name'   => $cloneName,
                'stage'        => $stages[$level],
                'picked_date'  => randomDate(2015, 2026)->format('Y-m-d'),
                'created_by'   => pick($users),
                'created_at'   => \SarrSelectReg\Core\Clock::now(),
            ];
            if ($i >= POPULAR_PLANT_COUNT && $i < POPULAR_PLANT_COUNT + BIG_GROWOUT_PLANTS) {
                $row['growout_id'] = $growouts['big'];
            } elseif ($i >= POPULAR_PLANT_COUNT && chance(70) || $i < POPULAR_PLANT_COUNT) {
                $row['growout_id'] = pick($growouts['ids']);
            } elseif (chance(80)) {
                $pod = pick(SPECIES) . ' clone ' . mt_rand(1, 120);
                $pollen = pick(SPECIES) . ' clone ' . mt_rand(1, 120);
                $row += [
                    'pod_parent' => $pod, 'pod_parent_key' => ParentName::key($pod),
                    'pollen_parent' => $pollen, 'pollen_parent_key' => ParentName::key($pollen),
                ];
            }
            if ($cloneName !== null) {
                // Every plant from Cultivar upward is the confirmed plant of its cultivar (D247).
                $row['cultivar_id'] = $db->insert('cultivars', [
                    'name' => $cloneName, 'name_key' => PlantName::key($cloneName),
                    'created_by' => $row['created_by'], 'created_at' => $row['created_at'],
                ]);
                $row['cultivar_link'] = 'confirmed';
            }
            $id = $db->insert('plants', $row);
            $ids[] = $id;
            for ($step = 1; $step <= $level; $step++) {
                $db->insert('plant_stage_history', [
                    'plant_id'   => $id,
                    'from_stage' => $stages[$step - 1],
                    'to_stage'   => $stages[$step],
                    'note'       => 'Moved up for the large test data.',
                    'changed_by' => $row['created_by'],
                    'changed_at' => \SarrSelectReg\Core\Clock::now(),
                ]);
            }
        }
    });
    echo '  Plants: ' . count($ids) . PHP_EOL;

    return $ids;
}

/**
 * The plants' makeups and traits (R3-21), chosen as at the normal size (plannedMakeup()) and
 * written with SQL. About VARIETY_NAME_PERCENT of the plants without a clone name are renamed
 * so that their name names a variety (varietyName()); a plant with a clone name keeps its own.
 *
 * @param list<int> $plantIds
 */
function largeMakeups(App $app, array $plantIds): void
{
    $db = $app->db();
    $lists = classificationLists($app);
    $plants = [];
    foreach ($db->fetchAll('SELECT id, stage, clone_name FROM plants') as $row) {
        $plants[(int) $row['id']] = $row;
    }
    $counts = ['classes' => 0, 'shares' => 0, 'traits' => 0, 'names' => 0];
    $db->transaction(static function ($db) use ($plantIds, $plants, $lists, &$counts): void {
        foreach ($plantIds as $id) {
            $plan = plannedMakeup($lists);
            $makeup = $plan['makeup'];
            if ($makeup->class !== null) {
                $db->run('UPDATE plants SET hybrid_class = ? WHERE id = ?', [$makeup->class->value, $id]);
                $counts['classes']++;
            }
            foreach ($makeup->shares as $share) {
                $db->insert('plant_species_shares', [
                    'plant_id' => $id, 'species_item_id' => $share->species->id,
                    'variety_item_id' => $share->variety?->id, 'percent' => $share->percent,
                ]);
                $counts['shares']++;
            }
            foreach ($plan['traits']->states as $traitId => $state) {
                $db->insert('plant_traits', ['plant_id' => $id, 'trait_item_id' => $traitId, 'state' => $state->value]);
                $counts['traits']++;
            }
            $plain = varietyName($makeup, $lists['varieties'], $id);
            if ($plain !== null && $plants[$id]['clone_name'] === null) {
                $db->run('UPDATE plants SET name = ?, name_key = ? WHERE id = ?', [
                    PlantName::forStage($plain, null, Stage::from((string) $plants[$id]['stage'])), PlantName::key($plain), $id,
                ]);
                $counts['names']++;
            }
        }
    });
    echo sprintf(
        '  Makeups: %d classes, %d species shares, %d traits, %d names that name a variety',
        $counts['classes'], $counts['shares'], $counts['traits'], $counts['names']
    ) . PHP_EOL;
}

/**
 * Grower copies: the big collector's collection first, then POPULAR_HOLDERS holders for each
 * popular plant, then random ones up to LARGE_COPY_COUNT. One copy per plant per member.
 * A tenth of them get a clone.
 *
 * @param list<int> $users
 * @param list<int> $plantIds
 * @param list<int> $popular
 * @return array{all: list<array{id: int, plant: int, user: int}>, collector: list<int>, popular: array<int, list<int>>}
 */
function largeCopies(\SarrSelectReg\Core\Database $db, array $users, array $plantIds, array $popular, int $collector): array
{
    $taken = [];
    foreach ($db->fetchAll('SELECT plant_id, user_id FROM grower_copies') as $row) {
        $taken[$row['plant_id'] . ':' . $row['user_id']] = true;
    }
    $copies = ['all' => [], 'collector' => [], 'popular' => []];
    $make = static function ($db, int $plant, int $user) use (&$taken, &$copies, $collector, $popular): ?int {
        if (isset($taken["$plant:$user"])) {
            return null;
        }
        $taken["$plant:$user"] = true;
        $acquired = chance(70);
        $id = $db->insert('grower_copies', [
            'plant_id'      => $plant,
            'user_id'       => $user,
            'acquired_date' => $acquired ? randomDate(2015, 2026)->format('Y-m-d') : null,
            'show_holder'   => chance(80) ? 1 : 0,
            'created_at'    => \SarrSelectReg\Core\Clock::now(),
        ]);
        $copies['all'][] = ['id' => $id, 'plant' => $plant, 'user' => $user];
        if ($user === $collector) {
            $copies['collector'][] = $id;
        }
        if (in_array($plant, $popular, true)) {
            $copies['popular'][$plant][] = $id;
        }
        if (chance(10)) {
            $db->insert('grower_copy_clones', ['grower_copy_id' => $id, 'label' => 'Division ' . mt_rand(1, 9), 'created_at' => \SarrSelectReg\Core\Clock::now()]);
        }

        return $id;
    };

    $db->transaction(static function ($db) use ($make, $users, $plantIds, $popular, $collector): void {
        $made = 0;
        while ($made < BIG_COLLECTION_COPIES) {
            $made += $make($db, pick($plantIds), $collector) === null ? 0 : 1;
        }
        foreach ($popular as $plant) {
            $holders = 0;
            while ($holders < POPULAR_HOLDERS) {
                $holders += $make($db, $plant, pick($users)) === null ? 0 : 1;
            }
        }
        $total = (int) $db->fetchValue('SELECT COUNT(*) FROM grower_copies');
        while ($total < LARGE_COPY_COUNT) {
            $total += $make($db, pick($plantIds), pick($users)) === null ? 0 : 1;
        }
    });
    echo '  Grower copies: ' . count($copies['all']) . ' made' . PHP_EOL;

    return $copies;
}

/**
 * Notes and grow reports: BIG_GROWOUT_REPORTS on the big Growout, POPULAR_REPORTS_PER_HOLDER on
 * each copy of a popular plant, 2 on each copy of the big collector (BIG_COPY_REPORTS on the
 * first, the "big copy"), the rest at random (85% on a copy, 15% on a Growout).
 *
 * @param list<int>                         $users
 * @param array{all: list<array{id: int, plant: int, user: int}>, collector: list<int>, popular: array<int, list<int>>} $copies
 * @param array{ids: list<int>, big: int}   $growouts
 * @param list<int>                         $popular
 * @return array{all: list<array{id: int, user: int}>, popular: array<int, list<int>>, big: list<int>, collector: list<int>}
 */
function largeReports(\SarrSelectReg\Core\Database $db, array $users, array $copies, array $growouts, array $popular): array
{
    $owners = [];
    foreach ($copies['all'] as $copy) {
        $owners[$copy['id']] = $copy['user'];
    }
    $reports = ['all' => [], 'popular' => [], 'big' => [], 'collector' => []];
    $make = static function ($db, ?int $copyId, ?int $growoutId, int $user) use (&$reports): int {
        $date = randomDate(2015, 2026);
        $id = $db->insert('reports', [
            'grower_copy_id' => $copyId,
            'growout_id'     => $growoutId,
            'kind'           => chance(60) ? 'grow_report' : 'note',
            'report_date'    => $date->format('Y-m-d'),
            'body'           => 'Large test report. ' . str_repeat('Pitchers colouring well after the cold spell, new growth strong. ', mt_rand(1, 6)),
            'is_public'      => chance(90) ? 1 : 0,
            'created_by'     => $user,
            'created_at'     => \SarrSelectReg\Core\Clock::now(),
        ]);
        $reports['all'][] = ['id' => $id, 'user' => $user];

        return $id;
    };

    $db->transaction(static function ($db) use ($make, $users, $copies, $growouts, $popular, $owners, &$reports): void {
        for ($i = 0; $i < BIG_GROWOUT_REPORTS; $i++) {
            $reports['big'][] = $make($db, null, $growouts['big'], pick($users));
        }
        foreach ($popular as $plant) {
            foreach ($copies['popular'][$plant] as $copyId) {
                for ($i = 0; $i < POPULAR_REPORTS_PER_HOLDER; $i++) {
                    $reports['popular'][$plant][] = $make($db, $copyId, null, $owners[$copyId]);
                }
            }
        }
        foreach ($copies['collector'] as $copyId) {
            for ($i = 0; $i < 2; $i++) {
                $reports['collector'][] = $make($db, $copyId, null, $owners[$copyId]);
            }
        }
        // The big copy: enough reports that its page has several batches of "Show more".
        $bigCopy = $copies['collector'][0];
        for ($i = 2; $i < BIG_COPY_REPORTS; $i++) {
            $reports['collector'][] = $make($db, $bigCopy, null, $owners[$bigCopy]);
        }
        while (count($reports['all']) < LARGE_REPORT_COUNT) {
            if (chance(85)) {
                $copy = pick($copies['all']);
                $make($db, $copy['id'], null, $copy['user']);
            } else {
                $make($db, null, pick($growouts['ids']), pick($users));
            }
        }
    });
    echo '  Reports: ' . count($reports['all']) . PHP_EOL;

    return $reports;
}

/**
 * Loss entries on the big Growout (BIG_GROWOUT_LOSSES), so its page has a long loss list.
 *
 * @param list<int>                         $users
 * @param array{ids: list<int>, big: int}   $growouts
 */
function largeLosses(\SarrSelectReg\Core\Database $db, array $users, array $growouts): void
{
    $db->transaction(static function ($db) use ($users, $growouts): void {
        // Enough germinated that the entries stay within it, as the site's own rule wants.
        $db->run('UPDATE growouts SET seeds_sown = 5000, germinated = 4000 WHERE id = ?', [$growouts['big']]);
        for ($i = 0; $i < BIG_GROWOUT_LOSSES; $i++) {
            $db->insert('growout_losses', [
                'growout_id' => $growouts['big'],
                'loss_date'  => randomDate(2026, 2026)->format('Y-m-d'),
                'lost'       => mt_rand(1, 20),
                'note'       => chance(30) ? 'Rot after a wet spell.' : null,
                'created_by' => pick($users),
                'created_at' => \SarrSelectReg\Core\Clock::now(),
            ]);
        }
    });
    echo '  Big Growout losses: ' . BIG_GROWOUT_LOSSES . PHP_EOL;
}

/**
 * Photo rows, each with its own file name, and the two files of each, hard-linked to one of
 * PHOTO_BASE_FILES real JPEGs written first. POPULAR_PHOTOS go to each popular plant (on its
 * copies and their reports), BIG_GROWOUT_PHOTOS to the big Growout, BIG_COPY_PHOTOS to the big
 * copy, 4,500 to the big collector's copies and reports, the rest at random.
 *
 * @param list<int> $users
 * @param array{all: list<array{id: int, plant: int, user: int}>, collector: list<int>, popular: array<int, list<int>>} $copies
 * @param array{all: list<array{id: int, user: int}>, popular: array<int, list<int>>, big: list<int>, collector: list<int>} $reports
 * @param array{ids: list<int>, big: int} $growouts
 * @param list<int> $popular
 * @return array{all: list<int>, popular: list<int>} photo ids
 */
function largePhotos(\SarrSelectReg\Core\Database $db, array $users, array $copies, array $reports, array $growouts, array $popular, int $collector, string $folder): array
{
    $bases = writeBasePhotos($folder);
    $reportOwner = [];
    foreach ($reports['all'] as $report) {
        $reportOwner[$report['id']] = $report['user'];
    }
    $copyOwner = [];
    foreach ($copies['all'] as $copy) {
        $copyOwner[$copy['id']] = $copy['user'];
    }

    $photos = ['all' => [], 'popular' => []];
    $number = 0;
    // Windows wants backslashes for a hard link; elsewhere they are part of the name, so keep the slashes.
    $native = static fn (string $path): string => DIRECTORY_SEPARATOR === '\\' ? str_replace('/', '\\', $path) : $path;
    $make = static function ($db, string $type, int $entityId, int $user, bool $isPopular) use (&$photos, &$number, $bases, $folder, $native): void {
        $name = md5('large-test-photo-' . $number++);
        [$base, $width, $height] = $bases[$number % count($bases)];
        foreach (['', '_thumb'] as $suffix) {
            $target = $folder . '/' . $name . $suffix . '.jpg';
            if (!is_file($target) && !link($native($base . $suffix . '.jpg'), $native($target))) {
                throw new \RuntimeException('Could not link the photo file ' . $target);
            }
        }
        $id = $db->insert('photos', [
            'entity_type' => $type,
            'entity_id'   => $entityId,
            'file_name'   => $name,
            'width'       => $width,
            'height'      => $height,
            'caption'     => chance(40) ? 'Large test photo ' . $number : null,
            'taken_date'  => randomDate(2015, 2026)->format('Y-m-d'),
            'is_public'   => chance(95) ? 1 : 0,
            'view_count'  => mt_rand(0, 300),
            'uploaded_by' => $user,
            'created_at'  => \SarrSelectReg\Core\Clock::now(),
        ]);
        $photos['all'][] = $id;
        if ($isPopular) {
            $photos['popular'][] = $id;
        }
    };

    $db->transaction(static function ($db) use ($make, $users, $copies, $reports, $growouts, $popular, $collector, $copyOwner, $reportOwner, &$photos): void {
        for ($i = 0; $i < BIG_GROWOUT_PHOTOS; $i++) {
            $make($db, 'growout', $growouts['big'], pick($users), false);
        }
        foreach ($popular as $plant) {
            for ($i = 0; $i < POPULAR_PHOTOS; $i++) {
                if (chance(70)) {
                    $reportId = pick($reports['popular'][$plant]);
                    $make($db, 'report', $reportId, $reportOwner[$reportId], true);
                } else {
                    $copyId = pick($copies['popular'][$plant]);
                    $make($db, 'grower_copy', $copyId, $copyOwner[$copyId], true);
                }
            }
        }
        for ($i = 0; $i < BIG_COPY_PHOTOS; $i++) {
            $make($db, 'grower_copy', $copies['collector'][0], $collector, false);
        }
        for ($i = 0; $i < 4500; $i++) {
            if (chance(60)) {
                $make($db, 'grower_copy', pick($copies['collector']), $collector, false);
            } else {
                $reportId = pick($reports['collector']);
                $make($db, 'report', $reportId, $reportOwner[$reportId], false);
            }
        }
        while (count($photos['all']) < LARGE_PHOTO_COUNT) {
            $roll = mt_rand(1, 100);
            if ($roll <= 50) {
                $copy = pick($copies['all']);
                $make($db, 'grower_copy', $copy['id'], $copy['user'], false);
            } elseif ($roll <= 90) {
                $report = pick($reports['all']);
                $make($db, 'report', $report['id'], $report['user'], false);
            } else {
                $make($db, 'growout', pick($growouts['ids']), pick($users), false);
            }
        }
    });
    echo '  Photos: ' . count($photos['all']) . PHP_EOL;

    return $photos;
}

/**
 * Write PHOTO_BASE_FILES small real JPEGs (a display copy and a thumbnail each) in the test
 * copy's photo folder, and return [path without ".jpg", width, height] for each. The folder
 * must be the test copy's own: the tool refuses to write anywhere else.
 *
 * @return list<array{string, int, int}>
 */
function writeBasePhotos(string $folder): array
{
    if (!str_ends_with(str_replace('\\', '/', $folder), '/test-copy-photos')) {
        throw new \RuntimeException('Not the test copy\'s photo folder: ' . $folder);
    }
    if (!is_dir($folder) && !mkdir($folder, 0775, true) && !is_dir($folder)) {
        throw new \RuntimeException('The photo folder could not be made: ' . $folder);
    }

    $bases = [];
    for ($i = 0; $i < PHOTO_BASE_FILES; $i++) {
        $path = $folder . '/' . str_pad((string) ($i + 1), 32, 'f', STR_PAD_LEFT); // an ffff...N name no photo row uses
        foreach ([[''  , 800, 600], ['_thumb', 300, 300]] as [$suffix, $width, $height]) {
            $image = imagecreatetruecolor($width, $height);
            imagefill($image, 0, 0, imagecolorallocate($image, 30 + ($i * 37) % 200, 60 + ($i * 53) % 150, 40 + ($i * 71) % 180));
            imagestring($image, 5, 20, 20, 'Large test photo ' . ($i + 1), imagecolorallocate($image, 255, 255, 255));
            imagejpeg($image, $path . $suffix . '.jpg', 80);
        }
        $bases[] = [$path, 800, 600];
    }

    return $bases;
}

/**
 * Photo votes: LARGE_PHOTO_VOTE_COUNT distinct (photo, member) pairs, a third of them on the
 * popular plants' photos; and plant votes: every popular plant gets 150, then
 * LARGE_PLANT_VOTE_COUNT more at random.
 *
 * @param list<int> $users
 * @param list<int> $plantIds
 * @param list<int> $popular
 * @param array{all: list<int>, popular: list<int>} $photos
 */
function largeVotes(\SarrSelectReg\Core\Database $db, array $users, array $plantIds, array $popular, array $photos): void
{
    $db->transaction(static function ($db) use ($users, $plantIds, $popular, $photos): void {
        $seen = [];
        while (count($seen) < LARGE_PHOTO_VOTE_COUNT) {
            $photo = chance(33) ? pick($photos['popular']) : pick($photos['all']);
            $user = pick($users);
            if (isset($seen["$photo:$user"])) {
                continue;
            }
            $seen["$photo:$user"] = true;
            $db->insert('photo_votes', ['photo_id' => $photo, 'user_id' => $user, 'created_at' => \SarrSelectReg\Core\Clock::now()]);
        }
        // Each photo's stored number of votes (migration 0043), filled at once
        // rather than one update per vote as PhotoVoteRepository::addVote() does.
        $db->run('UPDATE photos SET vote_count = (SELECT COUNT(*) FROM photo_votes v WHERE v.photo_id = photos.id)
                   WHERE id IN (SELECT photo_id FROM photo_votes)');

        $seen = [];
        $vote = static function (int $plant, int $user) use ($db, &$seen): void {
            if (!isset($seen["$plant:$user"])) {
                $seen["$plant:$user"] = true;
                $db->insert('plant_votes', ['plant_id' => $plant, 'user_id' => $user, 'created_at' => \SarrSelectReg\Core\Clock::now()]);
            }
        };
        foreach ($popular as $plant) {
            foreach (array_slice($users, 0, 150) as $user) {
                $vote($plant, $user);
            }
        }
        for ($i = 0; $i < LARGE_PLANT_VOTE_COUNT; $i++) {
            $vote(pick($plantIds), pick($users));
        }
    });
    echo '  Votes: done' . PHP_EOL;
}
