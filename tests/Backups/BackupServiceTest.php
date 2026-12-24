<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Backups;

use PDO;
use Pdo\Sqlite;
use SarrSelectReg\Backups\Backup;
use SarrSelectReg\Backups\BackupException;
use SarrSelectReg\Backups\BackupManifest;
use SarrSelectReg\Backups\BackupService;
use SarrSelectReg\Core\App;
use SarrSelectReg\Core\Config;
use SarrSelectReg\Tests\TestCase;

/**
 * Making, listing and verifying backups (tools/backup.php).
 *
 * Everything happens in a temporary folder with a small database built here:
 * the project's own database, photos and backups are never used.
 */
final class BackupServiceTest extends TestCase
{
    private string $folder;
    private string $databasePath;
    private string $photoFolder;
    private string $backupsFolder;

    public function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/sarr-backup-' . bin2hex(random_bytes(4));
        $this->databasePath = $this->folder . '/database/registry.sqlite';
        $this->photoFolder = $this->folder . '/photos';
        $this->backupsFolder = $this->folder . '/backups';
        mkdir($this->folder . '/database', 0775, true);
        mkdir($this->photoFolder);

        $database = $this->writable($this->databasePath);
        $database->exec('PRAGMA journal_mode = WAL'); // as the site's database is
        $database->exec('CREATE TABLE schema_migrations (file_name TEXT PRIMARY KEY)');
        $database->exec("INSERT INTO schema_migrations VALUES ('0001_first.sql'), ('0002_second.sql')");
        $database->exec('CREATE TABLE plants (id INTEGER PRIMARY KEY, name TEXT)');
        $database->exec(
            'CREATE TABLE photos (id INTEGER PRIMARY KEY, plant_id INTEGER NOT NULL REFERENCES plants (id),
                                  file_name TEXT NOT NULL UNIQUE, removed_at TEXT)'
        );
        $database->exec("INSERT INTO plants VALUES (1, 'flava'), (2, 'leucophylla'), (3, 'purpurea')");
        $database->exec("INSERT INTO photos VALUES (1, 1, 'aaaa', NULL)");

        file_put_contents($this->photoFolder . '/aaaa.jpg', 'the picture');
        file_put_contents($this->photoFolder . '/aaaa_thumb.jpg', 'its thumbnail');
    }

    public function tearDown(): void
    {
        $entries = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->folder, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($entries as $entry) {
            $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }
        rmdir($this->folder);
    }

    public function testABackupThatCannotBeWrittenSaysSoAndLeavesNothing(): void
    {
        // A file where the backups folder should be, so no folder can be made in it.
        file_put_contents($this->backupsFolder, 'in the way');
        $error = $this->assertThrows(BackupException::class, fn () => $this->service()->make());
        $this->assertTrue(str_starts_with($error->getMessage(), 'A folder for the backup could not be made. Is the disk full?'));
        $this->assertSame('in the way', file_get_contents($this->backupsFolder));
    }

    public function testACheckWhoseResultCannotBeKeptSaysSo(): void
    {
        $name = $this->service()->make()->backup->name;
        // A folder where the result's file should be, so it cannot be written.
        $result = $this->backupsFolder . '/' . $name . '/' . BackupService::VERIFY_FILE;
        unlink($result);
        mkdir($result);

        $error = $this->assertThrows(BackupException::class, fn () => $this->service()->verify($name));
        $this->assertTrue(str_contains($error->getMessage(), "The result of checking backup $name could not be saved"));
    }

    public function testABackupIsMadeAndVerifies(): void
    {
        $databaseBefore = hash_file('sha256', $this->databasePath);

        $run = $this->service()->make();
        $backup = $run->backup;

        $this->assertTrue($backup->isVerified(), 'Verified: ' . implode(' ', $backup->problems));
        $this->assertSame(Backup::VERIFIED, $backup->statusWord());
        $this->assertSame(1, preg_match('/^\d{4}-\d{2}-\d{2}_\d{6}$/', $backup->name), 'Named after the time.');
        $this->assertSame([], $run->removed);

        $manifest = $backup->manifest;
        $this->assertTrue($manifest !== null, 'The manifest was written.');
        $this->assertSame('0002_second.sql', $manifest->lastMigration);
        $this->assertSame(['photos' => 1, 'plants' => 3, 'schema_migrations' => 2], $manifest->rowCounts);
        $this->assertSame(
            ['database.sqlite', 'photos/aaaa.jpg', 'photos/aaaa_thumb.jpg'],
            array_keys($manifest->files)
        );
        $this->assertSame(2, $manifest->photoFileCount());
        $this->assertSame(hash('sha256', 'the picture'), $manifest->files['photos/aaaa.jpg']['sha256']);
        $this->assertSame(strlen('the picture'), $manifest->files['photos/aaaa.jpg']['bytes']);

        // The copy is a database holding the same rows, and the result is kept beside it.
        $folder = $this->backupsFolder . '/' . $backup->name;
        $copy = $this->writable($folder . '/database.sqlite');
        $this->assertSame('leucophylla', $copy->query('SELECT name FROM plants WHERE id = 2')->fetchColumn());
        unset($copy);
        $this->assertTrue(is_file($folder . '/verify.json'), 'The verify result is kept with the backup.');

        // Nothing half-made is left, and what was backed up is as it was.
        $this->assertSame([$backup->name], $this->backupFolders());
        $this->assertSame($databaseBefore, hash_file('sha256', $this->databasePath), 'The real database was only read.');
        $this->assertSame('the picture', file_get_contents($this->photoFolder . '/aaaa.jpg'));
    }

    public function testASiteWithNoPhotosYetHasNoPhotoFolderAndIsBackedUpToo(): void
    {
        $this->writable($this->databasePath)->exec('DELETE FROM photos');
        $this->removePhotoFolder();

        $backup = $this->service()->make()->backup;

        $this->assertTrue($backup->isVerified(), implode(' ', $backup->problems));
        $this->assertSame(0, $backup->manifest?->photoFileCount());
    }

    public function testAMissingPhotoFolderFailsVerifyAndNothingOlderIsRemoved(): void
    {
        $this->removePhotoFolder();
        $this->makeOldBackups(['2020-01-01_000000', '2020-01-02_000000']);

        $run = $this->service(keep: 1)->make();

        $this->assertSame(
            ['Photos are missing: the database needs 2 photo files and 2 of them were not in the photo folder '
                . 'when the backup was made (aaaa.jpg, aaaa_thumb.jpg).'],
            $run->backup->problems
        );
        $this->assertSame([], $run->removed, 'The older backups may hold the photos.');
        $this->assertSame(3, count($this->backupFolders()));
    }

    public function testOneMissingPhotoFileFailsVerify(): void
    {
        unlink($this->photoFolder . '/aaaa_thumb.jpg');

        $problems = $this->service()->make()->backup->problems;

        $this->assertSame(1, count($problems));
        $this->assertContains('needs 2 photo files and 1 of them', $problems[0]);
        $this->assertContains('(aaaa_thumb.jpg)', $problems[0]);
    }

    public function testManyMissingPhotosAreCountedAndOnlySomeAreNamed(): void
    {
        $this->writable($this->databasePath)->exec("INSERT INTO photos VALUES (2, 1, 'bbbb', NULL), (3, 1, 'cccc', NULL)");

        $problems = $this->service()->make()->backup->problems;

        $this->assertSame(1, count($problems));
        $this->assertContains('needs 6 photo files and 4 of them', $problems[0]);
        $this->assertContains('(bbbb.jpg, bbbb_thumb.jpg, cccc.jpg and others)', $problems[0]);
    }

    public function testAPhotoThatWasTakenDownNeedsNoFiles(): void
    {
        $this->writable($this->databasePath)->exec("INSERT INTO photos VALUES (2, 1, 'bbbb', '2026-01-01 00:00:00')");

        $backup = $this->service()->make()->backup;

        $this->assertTrue($backup->isVerified(), implode(' ', $backup->problems));
    }

    /** Backups that passed before this check existed are caught when they are verified again. */
    public function testAnOlderBackupWithoutItsPhotosFailsWhenVerifiedAgain(): void
    {
        $service = $this->service();
        $name = $service->make()->backup->name;
        $folder = $this->backupsFolder . "/$name";
        unlink($folder . '/photos/aaaa.jpg');
        unlink($folder . '/photos/aaaa_thumb.jpg');
        // As it would have been made then: the manifest lists no photos either.
        $manifest = BackupManifest::read($folder);
        (new BackupManifest(
            $manifest->madeAt,
            $manifest->lastMigration,
            $manifest->rowCounts,
            BackupManifest::describeFiles($folder)
        ))->write($folder);

        $this->assertContains('Photos are missing', implode(' ', $service->verify($name)->problems));
    }

    public function testAChangedPhotoFileFailsVerify(): void
    {
        $service = $this->service();
        $name = $service->make()->backup->name;
        file_put_contents($this->backupsFolder . "/$name/photos/aaaa.jpg", 'a longer, different picture');

        $backup = $service->verify($name);

        $this->assertFalse($backup->isVerified());
        $this->assertSame(Backup::FAILED, $backup->statusWord());
        $this->assertSame(1, count($backup->problems));
        $this->assertContains('has changed since the backup was made: photos/aaaa.jpg is 27 bytes', $backup->problems[0]);
        // The failed result replaces the good one kept from when the backup was made.
        $this->assertSame(Backup::FAILED, $service->find($name)->statusWord());
    }

    public function testAPhotoChangedWithoutChangingSizeFailsVerify(): void
    {
        $service = $this->service();
        $name = $service->make()->backup->name;
        file_put_contents($this->backupsFolder . "/$name/photos/aaaa.jpg", 'the pictur3');

        $problems = $service->verify($name)->problems;

        $this->assertSame(1, count($problems));
        $this->assertContains('the contents of photos/aaaa.jpg no longer match its fingerprint', $problems[0]);
    }

    public function testAMissingFileFailsVerify(): void
    {
        $service = $this->service();
        $name = $service->make()->backup->name;
        unlink($this->backupsFolder . "/$name/photos/aaaa_thumb.jpg");

        $this->assertSame(['A file is missing: photos/aaaa_thumb.jpg.'], $service->verify($name)->problems);
    }

    public function testAFileTheManifestDoesNotListFailsVerify(): void
    {
        $service = $this->service();
        $name = $service->make()->backup->name;
        file_put_contents($this->backupsFolder . "/$name/photos/added.jpg", 'slipped in');

        $this->assertSame(
            ['A file is in the backup that the manifest does not list: photos/added.jpg.'],
            $service->verify($name)->problems
        );
    }

    public function testAMissingManifestFailsVerifyAndTheBackupIsStillListed(): void
    {
        $service = $this->service();
        $name = $service->make()->backup->name;
        unlink($this->backupsFolder . "/$name/manifest.json");

        $backup = $service->verify($name);

        $this->assertSame(['The manifest (manifest.json) is missing.'], $backup->problems);
        $this->assertSame($name, $service->all()[0]->name);
        $this->assertTrue($service->all()[0]->manifest === null);
    }

    public function testADamagedDatabaseFailsVerify(): void
    {
        $service = $this->service();
        $name = $service->make()->backup->name;
        $file = $this->backupsFolder . "/$name/database.sqlite";
        $bytes = (string) file_get_contents($file);
        // Keep the first page's header, wreck the rest: the size stays the same.
        file_put_contents($file, substr($bytes, 0, 100) . str_repeat("\xAB", strlen($bytes) - 100));

        $problems = $service->verify($name)->problems;

        $this->assertContains('the contents of database.sqlite no longer match its fingerprint', $problems[0]);
        $this->assertContains('The database copy is damaged', implode(' ', array_slice($problems, 1)));
    }

    /**
     * The database checks stand on their own: here the file's fingerprint in
     * the manifest is made to match the damaged file, as if the damage had
     * been there when the backup was made.
     */
    public function testADamagedDatabaseIsCaughtEvenWhenItsFingerprintMatches(): void
    {
        $service = $this->service();
        $name = $service->make()->backup->name;
        $file = $this->backupsFolder . "/$name/database.sqlite";
        $bytes = (string) file_get_contents($file);
        file_put_contents($file, substr($bytes, 0, 100) . str_repeat("\xAB", strlen($bytes) - 100));
        $this->refreshFingerprint($name);

        $problems = $service->verify($name)->problems;

        $this->assertSame(1, count($problems));
        $this->assertContains('The database copy is damaged', $problems[0]);
    }

    public function testARowCountThatDiffersFromTheManifestFailsVerify(): void
    {
        $service = $this->service();
        $name = $service->make()->backup->name;
        $copy = $this->writable($this->backupsFolder . "/$name/database.sqlite");
        $copy->exec('DELETE FROM plants WHERE id = 3');
        unset($copy);
        $this->refreshFingerprint($name);

        $this->assertSame(
            ['The table plants holds 2 rows; the manifest says 3.'],
            $service->verify($name)->problems
        );
    }

    public function testABrokenLinkInTheDatabaseFailsVerifyAndNothingOlderIsRemoved(): void
    {
        // A photo of a plant that does not exist. VACUUM INTO copies it faithfully,
        // so the new backup itself fails its verify.
        $database = $this->writable($this->databasePath);
        $database->exec("INSERT INTO photos VALUES (2, 99, 'bbbb', '2026-01-01 00:00:00')");
        unset($database);
        $old = ['2020-01-01_000000', '2020-01-02_000000', '2020-01-03_000000'];
        $this->makeOldBackups($old);

        $run = $this->service(keep: 1)->make();

        $this->assertFalse($run->backup->isVerified());
        $this->assertContains('broken link (foreign key check): photos row 2 points at a missing row of plants', $run->backup->problems[0]);
        $this->assertSame([], $run->removed, 'Nothing is removed when the new backup did not verify.');
        $this->assertSame(4, count($this->backupFolders()));
    }

    public function testOnlyTheNewestBackupsAreKept(): void
    {
        $old = ['2020-01-01_000000', '2020-01-02_000000', '2020-01-03_000000', '2020-01-04_000000'];
        $this->makeOldBackups($old);
        // Not a backup: never listed, never removed.
        mkdir($this->backupsFolder . '/notes');

        $service = $this->service(keep: 3);
        $run = $service->make();

        $this->assertSame(['2020-01-02_000000', '2020-01-01_000000'], $run->removed);
        $this->assertSame(
            [$run->backup->name, '2020-01-04_000000', '2020-01-03_000000'],
            array_map(static fn (Backup $backup): string => $backup->name, $service->all()),
            'Newest first.'
        );
        $this->assertTrue(is_dir($this->backupsFolder . '/notes'));
        $this->assertSame(Backup::NOT_CHECKED, $service->all()[1]->statusWord());
    }

    public function testTheNewestVerifiedBackupIsKeptWhateverTheCount(): void
    {
        // D161 point 2 (D143/D144). Folders named later than now (a clock that
        // went back) and never checked sort before the new backup, so the new
        // one, the only one that passed its check, lies past the keep count.
        $this->makeOldBackups(['2099-01-01_000000', '2099-01-02_000000']);

        $service = $this->service(keep: 1);
        $run = $service->make();

        $this->assertTrue($run->backup->isVerified());
        $this->assertSame(['2099-01-01_000000'], $run->removed);
        $this->assertSame(
            ['2099-01-02_000000', $run->backup->name],
            array_map(static fn (Backup $backup): string => $backup->name, $service->all()),
            'The backup that passed its check survives past the count.'
        );
    }

    public function testKeepZeroKeepsEveryBackup(): void
    {
        $this->makeOldBackups(['2020-01-01_000000', '2020-01-02_000000']);

        $run = $this->service(keep: 0)->make();

        $this->assertSame([], $run->removed);
        $this->assertSame(3, count($this->backupFolders()));
    }

    public function testNoBackupIsMadeWhileTheSiteIsOnTheTestCopy(): void
    {
        $service = new BackupService($this->databasePath, $this->photoFolder, $this->backupsFolder, 14, onTestCopy: true);

        $error = $this->assertThrows(BackupException::class, static fn () => $service->make());

        $this->assertContains('the site is using the test copy', $error->getMessage());
        $this->assertFalse(is_dir($this->backupsFolder), 'Nothing was written.');
        // Listing and verifying the backups that exist is still allowed.
        $this->assertSame([], $service->all());
    }

    public function testNoBackupIsMadeWithoutADatabase(): void
    {
        $service = new BackupService($this->folder . '/nowhere.sqlite', $this->photoFolder, $this->backupsFolder, 14);

        $error = $this->assertThrows(BackupException::class, static fn () => $service->make());

        $this->assertContains('there is no database at', $error->getMessage());
        $this->assertFalse(is_file($this->folder . '/nowhere.sqlite'), 'No empty database was created.');
    }

    public function testANameThatIsNotABackupIsRefused(): void
    {
        $service = $this->service();
        $service->make();

        foreach (['2020-01-01_000000', '..', '../photos', 'notes', ''] as $name) {
            $this->assertThrows(BackupException::class, static fn () => $service->verify($name));
        }
    }

    public function testOnlyADateAndTimeIsABackupsName(): void
    {
        $this->assertTrue(BackupService::isName('2026-12-08_151341'));

        // Anything before or after the date and time is refused: a path, a
        // space, and a line break at the end, which a pattern ending in "$"
        // would let through.
        foreach (["2026-12-08_151341\n", ' 2026-12-08_151341', '2026-12-08_151341/..', '../2026-12-08_151341', '2026-12-08', ''] as $name) {
            $this->assertFalse(BackupService::isName($name), var_export($name, true));
        }
    }

    public function testTheAppBuildsTheServiceFromTheSettings(): void
    {
        $settings = [
            'app'      => ['timezone' => 'UTC'],
            'database' => ['path' => $this->databasePath],
            'paths'    => ['photos' => $this->photoFolder, 'backups' => $this->backupsFolder],
            'backups'  => ['keep' => 2],
        ];
        $this->makeOldBackups(['2020-01-01_000000', '2020-01-02_000000']);

        $run = (new App(Config::fromArray($settings)))->backupService()->make();
        $this->assertTrue($run->backup->isVerified());
        $this->assertSame(['2020-01-01_000000'], $run->removed);

        $onCopy = new App(Config::fromArray(['app' => ['timezone' => 'UTC', 'test_copy' => true]] + $settings));
        $this->assertThrows(BackupException::class, static fn () => $onCopy->backupService()->make());
    }

    private function service(int $keep = 14): BackupService
    {
        return new BackupService($this->databasePath, $this->photoFolder, $this->backupsFolder, $keep);
    }

    /** As when the photo folder is lost, or the setting names the wrong place. */
    private function removePhotoFolder(): void
    {
        unlink($this->photoFolder . '/aaaa.jpg');
        unlink($this->photoFolder . '/aaaa_thumb.jpg');
        rmdir($this->photoFolder);
    }

    /** A plain connection that may write; the tests use it to build and to damage files. */
    private function writable(string $path): Sqlite
    {
        return new Sqlite('sqlite:' . $path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    }

    /**
     * Folders that look like backups made long ago. They hold one file and no
     * manifest, which is enough for the keep rule: it goes by the name.
     *
     * @param list<string> $names
     */
    private function makeOldBackups(array $names): void
    {
        foreach ($names as $name) {
            mkdir($this->backupsFolder . '/' . $name . '/photos', 0775, true);
            file_put_contents($this->backupsFolder . '/' . $name . '/photos/old.jpg', 'old');
        }
    }

    /** Make the manifest's size and fingerprint of the database copy match the file as it is now. */
    private function refreshFingerprint(string $name): void
    {
        $folder = $this->backupsFolder . '/' . $name;
        $manifest = BackupManifest::read($folder);
        $files = $manifest->files;
        $files[BackupManifest::DATABASE_FILE] = BackupManifest::describeFiles($folder)[BackupManifest::DATABASE_FILE];

        (new BackupManifest($manifest->madeAt, $manifest->lastMigration, $manifest->rowCounts, $files))->write($folder);
    }

    /** @return list<string> the names of everything in the backups folder */
    private function backupFolders(): array
    {
        return array_values(array_diff(scandir($this->backupsFolder) ?: [], ['.', '..']));
    }

    private function assertContains(string $needle, string $haystack): void
    {
        $this->assertTrue(str_contains($haystack, $needle), "Expected to find '$needle' in: $haystack");
    }
}
