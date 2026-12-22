<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Permissions;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Core\Response;
use SarrSelectReg\Corrections\CorrectionTarget;
use SarrSelectReg\Fields\RecordType;
use SarrSelectReg\Photos\PhotoStorage;
use SarrSelectReg\Reports\ReportKind;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;
use SarrSelectReg\Tests\GrowerSheets\MadeUpSheet;
use SarrSelectReg\Users\Role;
use SarrSelectReg\Users\User;
use SarrSelectReg\Users\UserRepository;

/**
 * A small registry in which every kind of record exists, for the tests that
 * try every address as every kind of person.
 *
 * Everything was added by OWNER unless a line below says otherwise:
 *
 * - DC-1 (with its reciprocal, DC-2) > SC-1 > GO-1, which has loss 1. DC-3
 *   and DC-4 are crosses with no reciprocal and no linked parents. DC-5 is
 *   OTHER's.
 * - SARR-1 "Big Red", picked out of GO-1. Copy 1 is OWNER's, with clone 1
 *   (growing), clone 2 (ended) and later receipt 1.
 * - SARR-2, a Select. ASKER's request 1, to make it a Cultivar, is open.
 * - SARR-3, a Select with no request. OWNER's copy of it has ended.
 * - SARR-4, a Cultivar. ASKER's request 2, for Registered Cultivar, has its
 *   first approval, from MODERATOR.
 * - SARR-5, removed by an Admin.
 * - SARR-6, entered directly, in nobody's collection.
 * - Suggested correction 1, by ASKER, to SARR-1.
 * - Reports and photos of each visibility: the constants below.
 * - An import in progress of MODERATOR's and one of ADMIN's, with the columns matched (D235).
 */
abstract class PermissionsTestCase extends ControllerTestCase
{
    // The kinds of person. VISITOR is not signed in. BLOCKED is OWNER's own
    // account once blocked, still holding the session it had before: the
    // account with the most to lose access to.
    protected const VISITOR = 'visitor';
    protected const BLOCKED = 'blocked owner';
    protected const OTHER = 'another grower';
    protected const ASKER = 'the grower who asked';
    protected const OWNER = 'owner';
    protected const MODERATOR = 'moderator';
    protected const ADMIN = 'admin';

    /** A blocked member is treated as signed out (Users\Auth). */
    protected const SIGNED_OUT = [self::VISITOR, self::BLOCKED];
    protected const SIGNED_IN = [self::OTHER, self::ASKER, self::OWNER, self::MODERATOR, self::ADMIN];

    /** How each report and photo number is seen (setUp() makes them in this order). */
    protected const PUBLIC_REPORT = 1;
    protected const PRIVATE_REPORT = 2;
    protected const DRAFT_REPORT = 3;
    protected const STRUCK_REPORT = 4;
    protected const PUBLIC_PHOTO = 1;
    protected const PRIVATE_PHOTO = 2;
    protected const PHOTO_OF_PRIVATE_REPORT = 3;
    protected const PHOTO_OF_DRAFT = 4;
    protected const PHOTO_OF_STRUCK_REPORT = 5;
    protected const PHOTO_OF_REMOVED_PLANT = 6;

    /** Thrown to undo what one request did; never leaves undoing(). */
    private const UNDO = 'undo this request';

    protected User $asker;
    private string $picture;

    public function setUp(): void
    {
        parent::setUp();
        $users = new UserRepository($this->db);
        $this->asker = $users->findById($users->create('Sue Asker', 'sue@example.org', self::unusedPasswordHash(), Role::Grower));

        $this->addCrosses();
        $this->addPlants();
        $this->addCollectionDetails();
        $this->addReports();
        $this->addPhotos();
        $this->addRequestsAndSuggestion();

        // A list, a choice and a field, each number 1, for the admin addresses.
        [$list] = $this->makeList('Origins', ['Seed']);
        $this->makeField(RecordType::Plant, 'Origin', 'dropdown', ['option_list_id' => $list->id]);

        $this->app()->plantRemovalService()->remove($this->admin, 5, 'Entered twice.');
        $this->startImport($this->moderator);
        $this->startImport($this->admin);
    }

    public function tearDown(): void
    {
        MadeUpSheet::cleanUp();
        parent::tearDown();
    }

    /** The account a request is sent with; null for a visitor. */
    protected function account(string $person): ?User
    {
        return match ($person) {
            self::VISITOR   => null,
            self::OTHER     => $this->otherGrower,
            self::ASKER     => $this->asker,
            self::MODERATOR => $this->moderator,
            self::ADMIN     => $this->admin,
            default         => $this->grower,
        };
    }

    /**
     * Send one request as that kind of person, give $check the response and
     * whether the request changed anything in the database (asked of a form
     * only), then undo everything it did. So every request starts from the
     * same records, without building them again.
     *
     * @param array<string, mixed> $post
     * @param array<string, mixed> $query
     * @param array<string, mixed> $files
     * @param callable(Response, bool): void $check
     */
    protected function sendAndUndo(string $person, string $method, string $path, array $post, array $query, array $files, callable $check, bool $withCsrf = true): void
    {
        $this->undoing(function () use ($person, $method, $path, $post, $query, $files, $check, $withCsrf): void {
            if ($person === self::BLOCKED) {
                $this->db->updateById('users', $this->grower->id, ['is_blocked' => 1]);
            }
            $before = $method === 'POST' ? $this->databaseContents() : '';
            $response = $this->send($method, $path, $this->account($person), $post, $query, $withCsrf, $files);
            $check($response, $method === 'POST' && $this->databaseContents() !== $before);
        });
    }

    /** Run $work and undo every change it made to the database and the photo files. */
    private function undoing(callable $work): void
    {
        try {
            // The site's own transactions join this one (Database::transaction()).
            $this->db->transaction(static function () use ($work): void {
                $work();
                throw new \LogicException(self::UNDO);
            });
        } catch (\LogicException $undone) {
            if ($undone->getMessage() !== self::UNDO) {
                throw $undone;
            }
        } finally {
            $this->storePictures();
        }
    }

    /**
     * Everything the database holds, as one value to compare. The tables that
     * only remember visits and attempts are left out: opening a page may write them.
     */
    private function databaseContents(): string
    {
        $contents = [];
        $tables = $this->db->fetchColumn("SELECT name FROM sqlite_master WHERE type = 'table' ORDER BY name");
        foreach (array_diff($tables, ['member_visits', 'rate_limits', 'photo_views']) as $table) {
            $contents[$table] = $this->db->fetchAll('SELECT * FROM "' . $table . '"');
        }

        return hash('sha256', serialize($contents));
    }

    /** A JPEG a form can upload, shaped as PHP's $_FILES. */
    protected function uploadedPhoto(): array
    {
        $file = self::photoFolder() . '/upload.jpg';
        file_put_contents($file, $this->picture);

        return ['photos' => ['name' => ['a.jpg'], 'tmp_name' => [$file], 'error' => [UPLOAD_ERR_OK], 'size' => [filesize($file)]]];
    }

    /** A spreadsheet a form can upload, shaped as PHP's $_FILES. */
    protected function uploadedSheet(): array
    {
        return MadeUpSheet::formFile($this->sheet());
    }

    /** The mark the confirm page sends: the same for both imports, which hold the same rows. */
    protected function importMark(): string
    {
        $imports = $this->app()->sheetImportService();
        $draft = $imports->draftOf($this->admin);

        return ($draft === null ? null : $imports->planOf($this->admin, $draft)?->mark()) ?? $this->fail('No import to confirm.');
    }

    private function sheet(): string
    {
        return MadeUpSheet::csv([['Name', 'Source'], ['Bog Star', 'A nursery']]);
    }

    // ---- The records ----------------------------------------------------

    private function addCrosses(): void
    {
        $crosses = $this->app()->directionalCrossService();
        $crosses->create($this->grower, ['pod_parent' => 'S. purpurea', 'pollen_parent' => 'S. flava'], []);
        $crosses->create($this->grower, ['pod_parent' => 'S. minor', 'pollen_parent' => 'S. alata'], []);
        $crosses->create($this->grower, ['pod_parent' => 'S. rubra', 'pollen_parent' => 'S. oreophila'], []);
        $this->app()->growoutLossService()->addLoss($this->grower, $this->growout->id, ['loss_date' => ['year' => '2026'], 'lost' => '1']);
        // Something public under OTHER's name, so that they have a Growers page.
        $crosses->create($this->otherGrower, ['pod_parent' => 'S. jonesii', 'pollen_parent' => 'S. alabamensis'], []);
    }

    private function addPlants(): void
    {
        $plants = $this->app()->plantService();
        foreach (['Big Red', 'Second', 'Third', 'Fourth', 'Fifth'] as $name) {
            $plants->pickOut($this->grower, $this->growout->id, ['name' => $name, 'clone_name' => $name], []);
        }
        $plants->createDirect($this->grower, ['name' => 'Sixth', 'pod_parent' => 'S. flava', 'pollen_parent' => 'S. minor'], []);

        $stages = $this->app()->plantStageService();
        foreach ([2 => 'select', 3 => 'select', 4 => 'cultivar'] as $plantId => $stage) {
            $stages->change($this->admin, $plantId, $stage, 'A well-known plant.');
        }
        // CV-000001 is SARR-4's; CV-000002 has no plant, and SARR-3 has its name.
        $this->app()->cultivarService()->add($this->admin, ['name' => 'Third', 'icps_registered' => true, 'icps_name' => 'Third']);
    }

    private function addCollectionDetails(): void
    {
        $clones = $this->app()->growerCopyCloneService();
        $clones->add($this->grower, 1, 'bog bed');
        $clones->add($this->grower, 1, 'pot');
        $clones->end($this->grower, 1, 2, ['ended_date' => ['year' => '2026'], 'ended_note' => '']);
        $this->app()->laterReceiptService()->add($this->grower, 1, ['received_date' => ['year' => '2026'], 'from_name' => 'A nursery']);
        // Copy 3 is OWNER's of SARR-3: picking a plant out makes one each time (D37).
        $this->app()->growerCopyService()->end($this->grower, 3, ['ended_date' => ['year' => '2026'], 'ended_note' => '']);
    }

    private function addReports(): void
    {
        $reports = $this->app()->reportService();
        foreach (['public', 'private', 'draft', 'public'] as $visibility) {
            $reports->addToCopy($this->grower, 1, ReportKind::Note, [
                'report_date' => ['year' => '2026'], 'body' => 'Grew well.', 'visibility' => $visibility,
            ], []);
        }
        $reports->strike($this->moderator, self::STRUCK_REPORT, 'About another plant.');
    }

    private function addPhotos(): void
    {
        $image = imagecreatetruecolor(60, 40);
        ob_start();
        imagejpeg($image);
        $this->picture = (string) ob_get_clean();

        foreach ([
            self::PUBLIC_PHOTO            => ['grower_copy', 1, 1],
            self::PRIVATE_PHOTO           => ['grower_copy', 1, 0],
            self::PHOTO_OF_PRIVATE_REPORT => ['report', self::PRIVATE_REPORT, 1],
            self::PHOTO_OF_DRAFT          => ['report', self::DRAFT_REPORT, 1],
            self::PHOTO_OF_STRUCK_REPORT  => ['report', self::STRUCK_REPORT, 1],
            self::PHOTO_OF_REMOVED_PLANT  => ['grower_copy', 5, 1],
        ] as $number => [$type, $entityId, $isPublic]) {
            $this->db->insert('photos', [
                'id' => $number, 'entity_type' => $type, 'entity_id' => $entityId, 'file_name' => md5("photo $number"),
                'width' => 60, 'height' => 40, 'is_public' => $isPublic,
                'uploaded_by' => $this->grower->id, 'created_at' => Clock::now(),
            ]);
        }
        $this->storePictures();
    }

    /** Put every photo's files in place, also those a request deleted. */
    private function storePictures(): void
    {
        $storage = new PhotoStorage(self::photoFolder());
        foreach ($this->db->fetchColumn('SELECT file_name FROM photos') as $name) {
            if ($storage->read($name, false) === null) {
                $storage->store($name, $this->picture, $this->picture);
            }
        }
    }

    private function startImport(User $member): void
    {
        $imports = $this->app()->sheetImportService();
        $imports->upload($member, MadeUpSheet::upload($this->sheet()));
        $draft = $imports->draftOf($member) ?? $this->fail('The import did not start.');
        $imports->matchColumns($member, $draft, ['A' => 'name'], false, 'public');
    }

    private function addRequestsAndSuggestion(): void
    {
        $requests = $this->app()->stageRequestService();
        $requests->ask($this->asker, 2, 'Grown in many collections.', '');
        $requests->ask($this->asker, 4, 'Grown in every collection.', '');
        $requests->decide($this->moderator, 2, 'approve', 'Seen in three climates.');
        $this->app()->correctionService()->suggest(
            $this->asker, CorrectionTarget::Plant, 1, 'name', 'Big Red Sunset', 'The label on the pot says so.'
        );
    }
}
