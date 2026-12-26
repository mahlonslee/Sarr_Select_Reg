<?php

declare(strict_types=1);

/**
 * Add the hand-picked records the browser tests open: a plant with everything on
 * its page, one with nothing, one with very long names, open requests, and so on.
 *
 * Not run by hand. site/build-site.js runs it on the throw-away site it builds,
 * after tools/seed-test-data.php has added the bulk (lists, searches, paging):
 *
 *   php make-records.php <folder of the throw-away site> <file to write>
 *
 * The records are made through the site's own services, so every rule holds and
 * the change log fills up as it would in use. Their addresses are written to the
 * file as JSON, name => ID or number; support/pages.js uses those names.
 *
 * It writes only to a test copy, and refuses anything else (TestEnvironment).
 */

use SarrSelectReg\Core\App;
use SarrSelectReg\Core\Config;
use SarrSelectReg\Core\TestEnvironment;
use SarrSelectReg\Corrections\CorrectionTarget;
use SarrSelectReg\Fields\InputType;
use SarrSelectReg\Fields\RecordType;
use SarrSelectReg\Photos\PhotoSubject;
use SarrSelectReg\Plants\HybridClass;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Plants\TraitState;
use SarrSelectReg\Reports\ReportKind;
use SarrSelectReg\Stages\StageRequestService;
use SarrSelectReg\Users\User;

if (PHP_SAPI !== 'cli' || $argc !== 3) {
    exit('Run by tests/Browser/site/build-site.js.');
}

[, $siteFolder, $resultFile] = $argv;
require $siteFolder . '/bootstrap.php';

$config = Config::load($siteFolder . '/config');
$refusal = TestEnvironment::forProject($siteFolder)->refusalToWrite((string) $config->require('database.path'));
if ($refusal !== null) {
    fwrite(STDERR, 'Refused: ' . $refusal . PHP_EOL);
    exit(1);
}

/** Names as long as the site accepts; the last has no space to break at. */
const LONG_PARENT = "Sarracenia leucophylla var. alba 'Hurricane Creek White' clone F of the old Alabama population, selfed twice and then backcrossed, tall upright form";
const LONG_NAME = 'Sarracenia × mitchelliana var. atropurpurea, the very tall one from the back corner of the old bog 7';
const UNBROKEN_NAME = 'Donaudampfschifffahrtsgesellschaftskapitaensmuetzenrot2026';
/** A parent of that kind: another word, so a search for the plant above does not find its child too. */
const UNBROKEN_PARENT = 'Rhabarberbarbarabarbarbarenbartbarbierbierbarbaerbel2026';

$app = new App($config);
$users = [];
foreach (['admin' => 'test-admin', 'moderator' => 'test-moderator', 'growerA' => 'test-grower-a', 'growerB' => 'test-grower-b'] as $key => $address) {
    $users[$key] = member($app, $address . '@example.test');
}
['admin' => $admin, 'moderator' => $moderator, 'growerA' => $growerA, 'growerB' => $growerB] = $users;
$seedGrowers = array_map(static fn (int $n): User => member($app, "seed-user-$n@example.test"), range(1, 9));

$records = ['growerNumber' => $growerA->id];
$records += makeCustomFields($app, $admin);
$records += makeCrosses($app, $growerA, $growerB, $moderator);
$records += makePedigree($app, $users);
$records += makeSeedlings($app, $growerA, $growerB, (int) $records['growoutId']);
$records += makeFullPlant($app, $records, $users, $seedGrowers);
$records += makeOtherPlants($app, $records, $users);
$records += makeSuggestions($app, $records, $users);
startImport($app, $admin);

// An account waiting for an Admin's approval, for Admin > Users.
$app->accountService()->register('Waiting Member', 'waiting-member@example.test', 'browser-tests-1', 'browser-tests-1', 'browser-tests');

file_put_contents($resultFile, json_encode($records, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");
echo count($records) . ' named records for the browser tests.' . PHP_EOL;

/**
 * An import an Admin has not confirmed, with a row of each kind: ready, a possible
 * duplicate, a name twice, one without a name, and words the site cannot place.
 */
function startImport(App $app, User $admin): void
{
    $path = tempnam(sys_get_temp_dir(), 'sheet');
    $file = fopen($path, 'wb');
    foreach ([
        ['Plant name', 'Source', 'Date received', 'Qty', 'Leucophylla', 'Flava', 'Comments', 'Bench'],
        ['Made-up Bog Star', 'A made-up nursery', '4/5/2024', '2', '50%', '50%', 'Tall, and late to open. The oldest of the bench, divided twice and given away once.', 'A1'],
        ['Browser Test Beauty', 'A friend', '2023', '1', '', '', '', 'A2'],
        [UNBROKEN_NAME . '-2', '', 'last spring', 'a few', '', '', LONG_PARENT, 'B1'],
        ['made-up bog star', '', '2025', '', '', '', '', 'B2'],
        ['', 'A made-up nursery', '2025', '3', '', '', '', 'B3'],
    ] as $row) {
        fputcsv($file, $row, ',', '"', '');
    }
    fclose($file);

    $imports = $app->sheetImportService();
    $imports->upload($admin, [['name' => 'made-up bench list 2026.csv', 'path' => $path, 'error' => UPLOAD_ERR_OK, 'size' => (int) filesize($path)]]);
    unlink($path);
    $draft = $imports->draftOf($admin) ?? throw new RuntimeException('The import did not start.');
    $imports->matchColumns($admin, $draft, $app->columnTargets()->proposedFor($draft->table()), false, 'private');
}

function member(App $app, string $email): User
{
    return $app->users()->findByEmail($email) ?? throw new RuntimeException("No account $email in the test copy.");
}

/** The form boxes of a date written YYYY, YYYY-MM or YYYY-MM-DD. */
function day(string $date): array
{
    $parts = explode('-', $date);

    return ['year' => $parts[0], 'month' => (string) (int) ($parts[1] ?? 0) ?: '', 'day' => (string) (int) ($parts[2] ?? 0) ?: ''];
}

/**
 * One custom field of every kind on plants (all in one section, so the form and
 * the page show each kind of box), and one on grow reports.
 *
 * @return array<string, int> plantField: the id of one of them, listId: a list with choices
 */
function makeCustomFields(App $app, User $admin): array
{
    $list = $app->optionListService()->createList($admin, 'Pitcher colour', 'Made for the browser tests.', null);
    $app->optionItemService()->addItems($admin, $list->id, "Green\nRed\nWhite with red veins\nAlmost black", null);

    $firstId = null;
    foreach (InputType::cases() as $type) {
        $field = $app->fieldDefinitionService()->create($admin, RecordType::Plant, [
            'label'               => 'Test ' . strtolower($type->label()),
            'help_text'           => 'A field made for the browser tests.',
            'input_type'          => $type->value,
            'option_list_id'      => $type->usesOptionList() ? $list->id : null,
            'depends_on_field_id' => null,
            'section'             => 'Browser tests',
            'is_required'         => false,
            'is_public'           => true,
        ]);
        $firstId ??= $field->id;
    }
    $app->fieldDefinitionService()->create($admin, RecordType::Report, [
        'label' => 'Tallest pitcher (cm)', 'help_text' => '', 'input_type' => InputType::Decimal->value,
        'option_list_id' => null, 'depends_on_field_id' => null, 'section' => '', 'is_required' => false, 'is_public' => true,
    ]);

    return ['plantField' => $firstId, 'list' => $list->id];
}

/**
 * A cross with long parent names that is a backcross to one of them, its reciprocal, a Seed Cross, and a Growout
 * with losses (one struck out), a report and photos.
 *
 * @return array<string, string|int>
 */
function makeCrosses(App $app, User $growerA, User $growerB, User $moderator): array
{
    $cross = $app->directionalCrossService()->create($growerA, [
        'pod_parent' => LONG_PARENT, 'pollen_parent' => 'S. flava clone 7', 'generation' => 'bc1', 'backcross_to' => 'pod',
    ], []);
    // Its edit form suggests the generation of the cross above.
    $reciprocal = $app->directionalCrossService()->create($growerB, ['pod_parent' => 'S. flava clone 7', 'pollen_parent' => LONG_PARENT], []);
    $seedCross = $app->seedCrossService()->create($growerA, $cross, [
        'made_by' => 'member', 'cross_date' => day('2021-04-20'), 'harvest_date' => day('2021-10-02'), 'seed_count' => '1250',
    ], []);
    $growout = $app->growoutService()->create($growerA, $seedCross, [
        'grower' => 'member', 'sown_date' => day('2022-02-14'), 'seeds_sown' => '1200', 'germinated' => '1034',
    ], []);
    foreach ([['2022-06-01', '14', 'Damping off in the first tray after a week of rain.'], ['2023-01', '3', ''], ['2023-08-11', '250', 'Typed wrong.']] as [$date, $lost, $note]) {
        $app->growoutLossService()->addLoss($growerA, $growout->id, ['loss_date' => day($date), 'lost' => $lost, 'note' => $note]);
    }
    $wrong = $app->growoutRepository()->losses($growout->id);
    $wrong = array_values(array_filter($wrong, static fn ($loss): bool => $loss->lost === 250))[0];
    $app->growoutLossService()->strikeLoss($moderator, $growout->id, $wrong->id, 'The grower meant 25 and will enter it again.');

    $report = $app->reportService()->addToGrowout($growerA, $growout->id, ReportKind::GrowReport, [
        'report_date' => day('2023-05-01'), 'report_end_date' => day('2023-09-30'), 'visibility' => 'public',
        'body' => "Strong growth in the second season.\n\nAbout forty seedlings already show red veins.",
    ], []);
    addPhotos($app, $growerA, PhotoSubject::Growout, $growout->id, 8, 'Tray');

    return [
        'cross' => $cross->code(), 'crossId' => $cross->id, 'reciprocal' => $reciprocal->code(), 'seedCross' => $seedCross->code(),
        'growout' => $growout->code(), 'growoutId' => $growout->id, 'growoutReport' => $report->id,
    ];
}

/**
 * A plant whose name is one word without a break, then fifty ordinary seedlings.
 * The seedlings keep that plant off the first page of the lists, so its name is
 * looked at where a test asks for it and nowhere else.
 *
 * @return array<string, string>
 */
function makeSeedlings(App $app, User $growerA, User $growerB, int $growoutId): array
{
    $unbroken = $app->plantService()->createDirect($growerB, [
        'clone_name' => UNBROKEN_NAME, 'species_or_hybrid' => 'flava', 'no_cross' => '1', 'makeup' => [], 'traits' => [],
    ], []);
    for ($number = 1; $number <= 50; $number++) {
        $seedling = $app->plantService()->pickOut($growerA, $growoutId, ['name' => "Tray seedling $number", 'picked_date' => day('2023-05-20')], []);
        if ($number <= 5) { // a photo with a vote, so Home has plants to feature
            $app->photoVoteService()->setVote($growerB, addPhotoOfPlant($app, $growerA, $seedling), true);
        }
    }

    return ['unbrokenPlant' => $unbroken->code()];
}

/**
 * The plant with something in every part of its page: name parts, makeup, traits,
 * custom fields, stage history, many holders, clones, a later receipt, many
 * photos and reports of every kind, votes, and an open request.
 *
 * @param array<string, string|int> $records
 * @param array<string, User>       $users
 * @param list<User>                $seedGrowers
 * @return array<string, string|int>
 */
function makeFullPlant(App $app, array $records, array $users, array $seedGrowers): array
{
    ['moderator' => $moderator, 'growerA' => $growerA, 'growerB' => $growerB] = $users;
    $plant = $app->plantService()->pickOut($growerA, (int) $records['growoutId'], [
        'species_or_hybrid' => '× moorei', 'variety' => 'f. heterophylla', 'clone_name' => 'Browser Test Beauty',
        'breeder_code' => 'BT 101', 'picked_date' => day('2023-06-15'),
    ], []);
    $app->plantService()->update($growerA, $plant->id, [
        'species_or_hybrid' => '× moorei', 'variety' => 'f. heterophylla', 'clone_name' => 'Browser Test Beauty',
        'breeder_code' => 'BT 101', 'picked_date' => day('2023-06-15'),
        'makeup' => fullMakeup($app), 'traits' => fullTraits($app, fullMakeup($app)),
        // One of each kind, one of them long (D227).
        'other_names' => [
            ['name' => 'Tray 4 best red', 'kind' => 'earlier', 'note' => ''],
            ['name' => 'Browser Test Beuaty', 'kind' => 'spelling', 'note' => ''],
            ['name' => 'BT 101 Large Red Tube with a Ruffled Lid', 'kind' => 'label', 'note' => 'sold under this label by two nurseries in 2024'],
        ],
    ], customValues($app));
    $stages = $app->plantStageService();
    $stages->change($growerA, $plant->id, 'candidate', 'Noticed for its colour in the second season.');
    $stages->change($growerA, $plant->id, 'select', 'Still the best of the tray after two winters, and it divides well.');

    $copyIds = [];
    foreach ([$growerA, $growerB, ...$seedGrowers] as $index => $holder) {
        $copy = $app->growerCopyRepository()->findFor($plant->id, $holder->id) ?? $app->growerCopyService()->add($holder, $plant->id);
        $copyIds[] = $copy->id;
        if ($index > 0) {
            $app->growerCopyService()->update($holder, $copy->id, [
                'acquired_date' => day('2024-0' . min(9, $index)), 'from_user_id' => (string) $growerA->id, 'from_name' => '',
                'show_holder' => $index % 4 === 3 ? '' : '1',
            ], []);
        }
        addPhotos($app, $holder, PhotoSubject::GrowerCopy, $copy->id, $index < 2 ? 6 : 1, 'Holder ' . ($index + 1));
        $report = $app->reportService()->addToCopy($holder, $copy->id, $index % 3 === 2 ? ReportKind::Note : ReportKind::GrowReport, [
            'report_date' => day('2025-0' . (1 + $index % 9) . '-10'), 'visibility' => 'public',
            'body' => str_repeat('Pitchers coloured well after the cold spell, new growth strong. ', 1 + $index % 4),
        ], []);
        $records['copyReport'] ??= $report->id;
        if ($index < 2) {
            addPhotos($app, $holder, PhotoSubject::Report, $report->id, 5, 'Report');
        }
        if ($holder->id !== $growerA->id) { // nobody votes for a plant they added
            $app->plantVoteService()->set($holder, $plant->id, true);
        }
    }
    foreach (['private' => 'Only for the staff to see.', 'draft' => 'Not finished yet.', 'public' => 'Written on the wrong plant.'] as $visibility => $body) {
        $last = $app->reportService()->addToCopy($growerA, $copyIds[0], ReportKind::Note, ['report_date' => day('2025-11-02'), 'visibility' => $visibility, 'body' => $body], []);
    }
    $app->reportService()->strike($moderator, $last->id, 'This note is about another plant.');

    $app->growerCopyCloneService()->add($growerA, $copyIds[0], 'Division for the greenhouse at the far end of the garden');
    $second = $app->growerCopyCloneService()->add($growerA, $copyIds[0], 'Bog');
    $app->growerCopyCloneService()->end($growerA, $copyIds[0], $second->id, ['ended_date' => day('2025-03'), 'ended_note' => 'Lost to rot.']);
    $receipt = $app->laterReceiptService()->add($growerB, $copyIds[1], [
        'received_date' => day('2025-04-01'), 'number_received' => '2', 'from_user_id' => (string) $growerA->id, 'from_name' => '', 'show_source' => '1',
    ]);

    $photo = (int) $app->db()->fetchValue('SELECT MIN(id) FROM photos WHERE entity_type = ? AND entity_id = ?', ['grower_copy', $copyIds[0]]);
    foreach ([$growerB, $moderator, $seedGrowers[0]] as $voter) {
        $app->photoVoteService()->setVote($voter, $photo, true);
    }

    // Asked for by someone who does not hold it, so the Moderator may decide.
    $request = $app->stageRequestService()->ask($growerB, $plant->id, "Grown by eleven of us, and it looks the same everywhere.\nIt deserves a wider audience.", '');

    return [
        'plant' => $plant->code(), 'plantId' => $plant->id, 'copy' => $copyIds[0], 'copyB' => $copyIds[1],
        'copyReport' => $records['copyReport'], 'receipt' => $receipt->id, 'photo' => $photo, 'request' => $request->id,
    ];
}

/**
 * Plants for the other states a page can be in.
 *
 * @param array<string, string|int> $records
 * @param array<string, User>       $users
 * @return array<string, string|int>
 */
function makeOtherPlants(App $app, array $records, array $users): array
{
    ['admin' => $admin, 'moderator' => $moderator, 'growerA' => $growerA, 'growerB' => $growerB] = $users;
    $direct = static fn (User $by, array $input): Plant => $app->plantService()->createDirect($by, $input + ['makeup' => [], 'traits' => []], []);

    $bare = $direct($growerA, ['no_cross' => '1']);
    $long = $direct($growerA, ['name' => LONG_NAME, 'pod_parent' => LONG_PARENT, 'pollen_parent' => LONG_PARENT, 'grows_it' => '1']);

    // Registered with the ICPS: the last stage, set by an Admin.
    $registered = $direct($growerB, ['clone_name' => 'Browser Test Crown', 'species_or_hybrid' => 'leucophylla', 'no_cross' => '1', 'grows_it' => '1']);
    $app->icpsService()->set($admin, $registered->id, 'Browser Test Crown', 'ICPS register, made up for the browser tests.');

    // A Cultivar reached by an approved request, and a request that was declined.
    $cultivar = $direct($growerA, ['clone_name' => 'Browser Test Velvet', 'species_or_hybrid' => 'purpurea', 'no_cross' => '1', 'grows_it' => '1']);
    $declined = $direct($growerA, ['clone_name' => 'Browser Test Patience', 'species_or_hybrid' => 'minor', 'no_cross' => '1', 'grows_it' => '1']);
    $decided = [];
    foreach ([[$cultivar, StageRequestService::APPROVE, 'Well documented.'], [$declined, StageRequestService::DECLINE, 'One season is too short. Please ask again next year.']] as [$plant, $decision, $note]) {
        $app->plantStageService()->change($growerA, $plant->id, 'candidate', 'Worth watching.');
        $app->plantStageService()->change($growerA, $plant->id, 'select', 'Chosen.');
        $request = $app->stageRequestService()->ask($growerB, $plant->id, 'It is grown widely.', '');
        $app->stageRequestService()->decide($moderator, $request->id, $decision, $note);
        $decided[] = $request->id;
    }

    // Another plant with one of the other names of the plant with everything (D227), and a named hybrid (D228).
    $hybrid = $direct($growerB, ['clone_name' => 'Tray 4 Best Red', 'no_cross' => '1', 'makeup' => mooreiMakeup($app)]);

    // An ICPS cultivar nobody here has, with every detail, and two plants received under its name (D248, D249).
    $icpsCultivar = $app->cultivarService()->add($admin, [
        'name' => 'Browser Test Lantern', 'icps_registered' => true, 'icps_name' => 'Browser Test Lantern of the North',
        'icps_note' => 'Made up for the browser tests, in a journal with a rather long name, volume 29, number 4.',
        'originator' => 'Someone who raised it', 'published_in' => 'Carnivorous Plant Newsletter 29(4)',
        'published_date' => ['year' => '2000', 'month' => '12'], 'note' => "Raised from open-pollinated seed.\nSold widely.",
    ]);
    $labelled = $direct($growerA, ['name' => 'Lantern from a nursery', 'no_cross' => '1', 'grows_it' => '1', 'cultivar_label' => $icpsCultivar->code()]);
    $direct($growerB, ['no_cross' => '1', 'cultivar_label' => $icpsCultivar->code()]);

    foreach ([$registered, $cultivar, $declined, $long, $labelled] as $plant) {
        addPhotoOfPlant($app, $plant === $registered ? $growerB : $growerA, $plant);
    }

    // A record taken down, and one merged into the plant with everything.
    $removed = $direct($growerA, ['name' => 'Entered by mistake', 'no_cross' => '1']);
    $app->plantRemovalService()->remove($moderator, $removed->id, 'Entered by mistake.');
    $merged = $direct($growerA, ['name' => 'Entered twice', 'no_cross' => '1']);
    $app->plantRemovalService()->merge($moderator, $merged->id, (string) $records['plant'], 'The same plant, entered twice.');

    return [
        'barePlant' => $bare->code(), 'longPlant' => $long->code(),
        'registeredPlant' => $registered->code(), 'cultivar' => $cultivar->code(), 'declinedPlant' => $declined->code(),
        'decidedRequest' => $decided[1], 'removedPlant' => $removed->code(), 'mergedPlant' => $merged->code(),
        'namedHybrid' => $hybrid->code(), 'labelledPlant' => $labelled->code(),
        'icpsCultivar' => $icpsCultivar->code(), 'confirmedCultivar' => (string) $app->plantRepository()->find($cultivar->id)?->cultivarCode(),
    ];
}

/**
 * A plant with six generations behind it, and a seventh, for the Pedigree page
 * (D236): on the way a long name, an ancestor of both sides, one merged, one
 * removed, one with no record, and parents that are no one plant. Made before
 * the seedlings, which keep these too off the first page of the lists.
 *
 * @param array<string, User> $users
 * @return array<string, string>
 */
function makePedigree(App $app, array $users): array
{
    ['moderator' => $moderator, 'growerA' => $growerA, 'growerB' => $growerB] = $users;
    // A parent given as a plant is typed by its name and linked to its record.
    $child = static function (string $name, Plant|string $pod, Plant|string $pollen, array $input = []) use ($app, $growerA): Plant {
        $typed = static fn (Plant|string $parent): string => $parent instanceof Plant ? (string) $parent->name : $parent;
        $plant = $app->plantService()->createDirect($growerA, $input + [
            'name' => $name, 'pod_parent' => $typed($pod), 'pollen_parent' => $typed($pollen), 'makeup' => [], 'traits' => [],
        ], []);
        foreach (['pod' => $pod, 'pollen' => $pollen] as $side => $parent) {
            if ($parent instanceof Plant) {
                $app->parentLinkService()->setPlantParent($growerA, $plant->id, $side, $parent->code());
            }
        }

        return $plant;
    };

    $founder = $app->plantService()->createDirect($growerB, ['name' => 'Pedigree Founder', 'no_cross' => '1', 'makeup' => ['class' => 'pure_species'], 'traits' => []], []);
    $app->plantService()->update($growerB, $founder->id, [
        'name' => 'Pedigree Founder', 'no_cross' => '1', 'makeup' => ['class' => 'pure_species'], 'traits' => [],
        'other_names' => [['name' => 'Old Bog No. 1', 'kind' => 'label', 'note' => '']],
    ], []);
    $twice = $app->plantService()->createDirect($growerA, ['name' => 'Pedigree Founder, entered twice', 'no_cross' => '1', 'makeup' => [], 'traits' => []], []);
    $mistake = $app->plantService()->createDirect($growerA, ['name' => 'Pedigree Mistake', 'no_cross' => '1', 'makeup' => [], 'traits' => []], []);

    $line = $child('Pedigree 1', $twice, 'unknown');
    $line = $child('Pedigree 2', $line, $mistake);
    $line = $child(LONG_NAME, $line, LONG_PARENT, ['generation' => 'bc1', 'backcross_to' => 'pollen']);
    $line = $child('Pedigree 4', $line, UNBROKEN_PARENT);
    $line = $child('Pedigree 5', $line, 'OP');
    $line = $child('Pedigree 6', $line, $founder, ['generation' => 'f1', 'makeup' => mooreiMakeup($app)]);
    $descendant = $child('Pedigree Descendant', $line, 'S. flava clone 7');

    $app->plantRemovalService()->merge($moderator, $twice->id, $founder->code(), 'The same plant, entered twice.');
    $app->plantRemovalService()->remove($moderator, $mistake->id, 'Entered by mistake.');

    return ['descendant' => $descendant->code()];
}

/**
 * Suggested corrections: one open on the plant with everything, one open on its
 * cross, one declined.
 *
 * @param array<string, string|int> $records
 * @param array<string, User>       $users
 * @return array<string, int>
 */
function makeSuggestions(App $app, array $records, array $users): array
{
    $service = $app->correctionService();
    $open = $service->suggest($users['growerB'], CorrectionTarget::Plant, (int) $records['plantId'], 'picked_date', 'Jun 25, 2023', 'My label says the 25th, not the 15th.');
    $service->suggest($users['growerB'], CorrectionTarget::DirectionalCross, (int) $records['crossId'], 'pollen_parent', 'S. flava clone 17', 'Clone 17, as on the seed packet.');
    $declined = $service->suggest($users['growerB'], CorrectionTarget::Growout, (int) $records['growoutId'], 'other', 'Sown in peat', 'I was there.');
    $service->declineAsCreator($users['growerA'], $declined->id, 'It was a mix, not peat.');

    return ['suggestion' => $open->id];
}

/**
 * Half Flava, half Leucophylla: Sarracenia × moorei.
 *
 * @return array{class: string, rows: list<array{species: string, variety: string, percent: string}>}
 */
function mooreiMakeup(App $app): array
{
    $rows = [];
    foreach ($app->plantMakeupService()->allSpecies() as $species) {
        if (in_array($species->key, ['flava', 'leucophylla'], true)) {
            $rows[] = ['species' => (string) $species->id, 'variety' => '', 'percent' => '50'];
        }
    }

    return ['class' => 'simple_hybrid', 'rows' => $rows];
}

/** Four shares, two of them with a variety, for a Complex Hybrid. */
function fullMakeup(App $app): array
{
    $varieties = [];
    foreach ($app->plantMakeupService()->allVarieties() as $variety) {
        $varieties[$variety->speciesId] ??= $variety->id;
    }
    $speciesIds = array_keys($varieties);
    $rows = [];
    foreach ([['40', true], ['30', true], ['20', false], ['10', false]] as $index => [$percent, $withVariety]) {
        $speciesId = $speciesIds[$index % count($speciesIds)];
        $rows[] = ['species' => (string) $speciesId, 'variety' => $withVariety ? (string) $varieties[$speciesId] : '', 'percent' => $percent];
    }

    return ['class' => HybridClass::ComplexHybrid->value, 'rows' => $rows];
}

/**
 * A state for each trait that occurs in the species of fullMakeup(), so every kind of pill is drawn.
 *
 * @param array{rows: list<array{species: string}>} $makeup
 */
function fullTraits(App $app, array $makeup): array
{
    $speciesIds = array_map(static fn (array $row): int => (int) $row['species'], $makeup['rows']);
    $states = TraitState::cases();
    $input = [];
    foreach ($app->plantTraitService()->none()->traits as $trait) {
        if ($trait->isActive && $trait->appliesTo($speciesIds)) {
            $input[$trait->id] = $states[count($input) % count($states)]->value;
        }
    }

    return $input;
}

/** A value for every custom plant field made above. */
function customValues(App $app): array
{
    $values = [];
    foreach ($app->fieldRepository()->forRecordType(RecordType::Plant, true) as $field) {
        $items = $field->optionListId === null ? [] : $app->optionListRepository()->items($field->optionListId, true);
        $values[$field->id] = match ($field->inputType) {
            InputType::ShortText   => 'Short text',
            InputType::LongText    => "First line\nSecond line",
            InputType::WholeNumber => '42',
            InputType::Decimal     => '12.5',
            InputType::YesNo       => 'yes',
            InputType::PartialDate => day('2024-05'),
            InputType::Dropdown    => (string) $items[0]->id,
            InputType::MultiSelect => [(string) $items[0]->id, (string) $items[2]->id],
        };
    }

    return $values;
}

/** Add one photo to a member's own record of a plant. Returns the photo's number. */
function addPhotoOfPlant(App $app, User $holder, Plant $plant): int
{
    addPhotos($app, $holder, PhotoSubject::GrowerCopy, $app->growerCopyRepository()->findFor($plant->id, $holder->id)->id, 1, 'Plant');

    return (int) $app->db()->fetchValue('SELECT MAX(id) FROM photos');
}

/** Upload made-up pictures: wide, tall and square in turn. */
function addPhotos(App $app, User $by, PhotoSubject $subject, int $subjectId, int $count, string $caption): void
{
    static $number = 0;
    for ($i = 0; $i < $count; $i++) {
        [$width, $height] = [[1200, 800], [700, 1050], [900, 900]][$number % 3];
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, 40 + $number * 37 % 180, 70 + $number * 53 % 130, 50 + $number * 71 % 150));
        imagefilledellipse($image, intdiv($width, 2), intdiv($height, 2), 300, 500, imagecolorallocate($image, 200, 220, 190));
        $path = tempnam(sys_get_temp_dir(), 'photo');
        imagejpeg($image, $path, 80);
        $captions = ["$caption, photo $i", '', "$caption: a caption long enough that it does not fit on the one line it is given under a thumbnail"];
        $app->photoUploadService()->upload(
            $by,
            $subject,
            $subjectId,
            [['name' => "photo-$number.jpg", 'path' => $path, 'error' => UPLOAD_ERR_OK, 'size' => (int) filesize($path)]],
            ['caption' => $captions[$number % 3], 'taken_date' => day('2024-07-0' . (1 + $number % 9))]
        );
        unlink($path);
        $number++;
    }
}
