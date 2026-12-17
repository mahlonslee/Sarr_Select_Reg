<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Backups;

use PDO;
use Pdo\Sqlite;
use SarrSelectReg\Backups\BackupException;
use SarrSelectReg\Backups\BackupRestorer;
use SarrSelectReg\Backups\BackupService;
use SarrSelectReg\Backups\PathCheck;
use SarrSelectReg\Tests\TestCase;

/**
 * Restoring a backup into a new folder (tools/backup.php restore).
 *
 * Everything happens in a temporary folder laid out like a small site: a
 * "site" folder holding the database, photos and backups, and room beside it
 * for restore targets. The project's own data is never used.
 */
final class BackupRestoreTest extends TestCase
{
    private string $folder;
    private string $site;
    private string $databasePath;
    private string $photoFolder;
    private string $backupsFolder;

    public function setUp(): void
    {
        // Windows may return a differently cased TEMP path than the restorer resolves.
        $temp = $this->real(sys_get_temp_dir());
        $this->assertTrue($temp !== '', 'The temporary folder must exist.');
        $this->folder = $temp . '/sarr-restore-' . bin2hex(random_bytes(4));
        $this->site = $this->folder . '/site';
        $this->databasePath = $this->site . '/storage/database/registry.sqlite';
        $this->photoFolder = $this->site . '/storage/photos';
        $this->backupsFolder = $this->site . '/storage/backups';
        mkdir($this->site . '/storage/database', 0775, true);
        mkdir($this->photoFolder);

        $database = new Sqlite('sqlite:' . $this->databasePath, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $database->exec('PRAGMA journal_mode = WAL'); // as the site's database is
        $database->exec('CREATE TABLE schema_migrations (file_name TEXT PRIMARY KEY)');
        $database->exec("INSERT INTO schema_migrations VALUES ('0001_first.sql')");
        $database->exec('CREATE TABLE plants (id INTEGER PRIMARY KEY, name TEXT)');
        $database->exec("INSERT INTO plants VALUES (1, 'flava'), (2, 'leucophylla')");
        unset($database);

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

    public function testABackupIsRestoredIntoANewFolderAndChecked(): void
    {
        $name = $this->service()->make()->backup->name;
        $siteBefore = $this->fingerprints($this->site . '/storage/database') + $this->fingerprints($this->photoFolder);
        $target = $this->folder . '/restored/one';

        $result = $this->restorer()->restore($name, $target);

        $this->assertTrue($result->isSound(), 'Sound: ' . implode(' ', $result->problems));
        $this->assertSame($name, $result->backupName);
        $this->assertSame(3, $result->expectedFiles);
        $this->assertSame(3, $result->restoredFiles);
        $this->assertSame('0001_first.sql', $result->lastMigration);
        $this->assertSame($target . '/database/registry.sqlite', $result->databasePath);
        $this->assertSame('the picture', file_get_contents($target . '/photos/aaaa.jpg'));
        $this->assertSame('its thumbnail', file_get_contents($target . '/photos/aaaa_thumb.jpg'));

        $restored = new Sqlite('sqlite:' . $result->databasePath, null, null, [Sqlite::ATTR_OPEN_FLAGS => Sqlite::OPEN_READONLY]);
        $this->assertSame('leucophylla', $restored->query('SELECT name FROM plants WHERE id = 2')->fetchColumn());
        unset($restored);

        $siteAfter = $this->fingerprints($this->site . '/storage/database') + $this->fingerprints($this->photoFolder);
        $this->assertSame($siteBefore, $siteAfter, 'The site\'s database and photos were not touched.');
    }

    public function testAnEmptyFolderThatExistsMayBeUsed(): void
    {
        $name = $this->service()->make()->backup->name;
        mkdir($this->folder . '/empty');

        $this->assertTrue($this->restorer()->restore($name, $this->folder . '/empty')->isSound());
    }

    public function testAFolderThatIsNotEmptyIsRefusedAndLeftAsItWas(): void
    {
        $name = $this->service()->make()->backup->name;
        mkdir($this->folder . '/full');
        file_put_contents($this->folder . '/full/keep.txt', 'mine');

        $error = $this->assertThrows(BackupException::class, fn () => $this->restorer()->restore($name, $this->folder . '/full'));

        $this->assertContains('is not empty', $error->getMessage());
        $this->assertSame(['keep.txt'], array_values(array_diff(scandir($this->folder . '/full'), ['.', '..'])));
    }

    public function testATargetInsideTheSiteIsRefusedHoweverItIsWritten(): void
    {
        $name = $this->service()->make()->backup->name;
        $targets = [
            $this->site,                                         // the site folder itself
            $this->site . '/restore-here',                        // inside it, not there yet
            $this->site . '/storage/database',                    // over the real database's folder
            $this->folder . '/elsewhere/../site/storage/photos',  // the photo folder, by a longer road
            str_replace('/', '\\', $this->site) . '\\new\\deep',  // with Windows' backslashes
        ];
        if (PHP_OS_FAMILY === 'Windows') {
            $targets[] = strtoupper($this->site) . '/upper'; // the same folder in other letters
        }

        foreach ($targets as $target) {
            $error = $this->assertThrows(BackupException::class, fn () => $this->restorer()->restore($name, $target));
            $this->assertContains('inside the site', $error->getMessage());
        }
        $this->assertFalse(is_dir($this->site . '/restore-here'), 'No folder was made inside the site.');
        $this->assertFalse(is_dir($this->site . '/new'), 'No folder was made inside the site.');
    }

    public function testABackupFolderKeptOutsideTheSiteIsProtectedToo(): void
    {
        // The backups may be kept elsewhere (paths.backups); that folder is refused as well.
        $outside = $this->folder . '/far-backups';
        $service = new BackupService($this->databasePath, $this->photoFolder, $outside, 14);
        $name = $service->make()->backup->name;
        $restorer = new BackupRestorer($service, [$this->site, $outside]);

        $this->assertThrows(BackupException::class, fn () => $restorer->restore($name, $outside . '/restore'));
        $this->assertTrue($restorer->restore($name, $this->folder . '/restore')->isSound());
    }

    public function testABackupThatDoesNotVerifyIsNotRestored(): void
    {
        $name = $this->service()->make()->backup->name;
        file_put_contents($this->backupsFolder . "/$name/photos/aaaa.jpg", 'a changed picture');
        $target = $this->folder . '/restored';

        $error = $this->assertThrows(BackupException::class, fn () => $this->restorer()->restore($name, $target));

        $this->assertContains('does not verify', $error->getMessage());
        $this->assertContains('photos/aaaa.jpg', $error->getMessage());
        $this->assertFalse(is_dir($target), 'Nothing was written.');
    }

    public function testAnUnknownOrMisshapenNameAndAMissingTargetAreRefused(): void
    {
        $this->service()->make();
        $target = $this->folder . '/restored';

        $this->assertThrows(BackupException::class, fn () => $this->restorer()->restore('2000-01-01_000000', $target));
        $this->assertThrows(BackupException::class, fn () => $this->restorer()->restore('../site', $target));
        $error = $this->assertThrows(BackupException::class, fn () => $this->restorer()->restore('2000-01-01_000000', ' '));
        $this->assertContains('--to=', $error->getMessage());
        $this->assertFalse(is_dir($target), 'Nothing was written.');
    }

    public function testAFileIsNotAFolder(): void
    {
        $name = $this->service()->make()->backup->name;
        file_put_contents($this->folder . '/a-file', 'x');

        $error = $this->assertThrows(BackupException::class, fn () => $this->restorer()->restore($name, $this->folder . '/a-file'));

        $this->assertContains('is a file', $error->getMessage());
    }

    public function testPathsAreResolvedBeforeTheyAreCompared(): void
    {
        $this->assertSame($this->real($this->folder) . '/a/c', PathCheck::resolve($this->folder . '/a/./b/../c/'));
        $this->assertSame(
            $this->real($this->folder) . '/x',
            PathCheck::resolve(str_replace('/', '\\', $this->folder) . '\\x')
        );

        $here = getcwd();
        chdir($this->folder);
        try {
            $this->assertSame($this->real($this->folder) . '/rel', PathCheck::resolve('rel'));
        } finally {
            chdir((string) $here);
        }

        $this->assertTrue(PathCheck::isSameOrInside('/a/b', '/a/b'));
        $this->assertTrue(PathCheck::isSameOrInside('/a/b/c', '/a/b'));
        $this->assertFalse(PathCheck::isSameOrInside('/a/bc', '/a/b'), 'A folder whose name only starts the same is not inside.');
        $this->assertFalse(PathCheck::isSameOrInside('/a', '/a/b'));
    }

    private function service(): BackupService
    {
        return new BackupService($this->databasePath, $this->photoFolder, $this->backupsFolder, 14);
    }

    /** Protected as tools/backup.php protects the real site. */
    private function restorer(): BackupRestorer
    {
        return new BackupRestorer($this->service(), [
            $this->site,
            dirname($this->databasePath),
            $this->photoFolder,
            $this->backupsFolder,
        ]);
    }

    /** @return array<string, string> each file's SHA-256, by path */
    private function fingerprints(string $folder): array
    {
        $hashes = [];
        foreach (array_diff(scandir($folder), ['.', '..']) as $file) {
            $hashes[$folder . '/' . $file] = (string) hash_file('sha256', $folder . '/' . $file);
        }

        return $hashes;
    }

    private function real(string $path): string
    {
        return str_replace('\\', '/', (string) realpath($path));
    }

    private function assertContains(string $needle, string $haystack): void
    {
        $this->assertTrue(str_contains($haystack, $needle), "Expected to find '$needle' in: $haystack");
    }
}
