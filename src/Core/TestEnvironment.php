<?php

declare(strict_types=1);

namespace SarrSelectReg\Core;

use PDO;
use Pdo\Sqlite;

/**
 * Switches the site between the real database and a throw-away test copy.
 *
 * Used by tools/test-env.php so that browser checks and helper agents can sign
 * in with test accounts and change records without touching the real data.
 *
 * While the test copy is in use:
 *   - storage/database/test-copy.sqlite is a copy of the real database
 *   - config/test-env.local.php points 'database.path' at the copy, sets
 *     'app.test_copy' so every page shows a "test copy" banner, and gives the
 *     sign-in cookie a separate name (see overrideValues())
 *   - storage/test-accounts.txt lists the test accounts (storage/ is never web-served)
 *   - photos uploaded while testing go in storage/database/test-copy-photos,
 *     not among the real photos in storage/photos
 *
 * Switching off deletes all of these. The real database is only ever read here,
 * through a read-only connection.
 *
 * The copy can be used in two ways, never both at once:
 *   - "on": the site itself (its usual address) uses the copy, as above.
 *   - "beside": the site stays on the real database, and a second address,
 *     the test site (siteAddress()), uses the copy. The settings then go in
 *     config/test-site.local.php, which is read only for a request that came
 *     through tools/test-site-router.php (see forTestSite()). So the owner can
 *     keep working with the real data while the copy is being tested.
 */
final class TestEnvironment
{
    /** Name of the override file in config/ that Config::load() lays on top of everything else. */
    public const OVERRIDE_FILE = 'test-env.local.php';

    /** The override file for the test site: laid on top only when forTestSite() is true. */
    public const SITE_OVERRIDE_FILE = 'test-site.local.php';

    /** Environment variable that marks a request, or a command, as one for the test site. */
    public const SITE_VARIABLE = 'SARRREG_TEST_SITE';

    /** Where the test site is served, by PHP's own web server (tools/test-env.php serve). */
    public const SITE_HOST = 'localhost';
    public const SITE_PORT = 8081;

    public function __construct(
        private readonly string $configFolder,
        private readonly string $realDatabasePath,
        private readonly string $copyPath,
        private readonly string $accountsFile
    ) {
    }

    /**
     * Build one for this project from its settings, ignoring any test override,
     * so the "real" path is always the real database.
     */
    public static function forProject(string $projectRoot): self
    {
        $config = Config::load($projectRoot . '/config', withTestEnvironment: false);

        return new self(
            $projectRoot . '/config',
            (string) $config->require('database.path'),
            $projectRoot . '/storage/database/test-copy.sqlite',
            $projectRoot . '/storage/test-accounts.txt'
        );
    }

    /** True while the site itself is using the test copy. */
    public function isOn(): bool
    {
        return is_file($this->overrideFile());
    }

    /** True while the test site, beside the real one, is using the test copy. */
    public function isBeside(): bool
    {
        return is_file($this->overrideFile(beside: true));
    }

    /**
     * Is this request, or this command, for the test site? Only then does
     * Config::load() read the test site's settings. The variable is set by
     * tools/test-site-router.php, and by hand before a tool that should work
     * on the copy (tools/seed-test-data.php).
     */
    public static function forTestSite(): bool
    {
        return getenv(self::SITE_VARIABLE) === '1';
    }

    /**
     * Why a tool that must only ever write to the test copy may not run, or
     * null when it may: the copy has to be in use, and the database the tool
     * was configured with has to be the copy and not the real file.
     *
     * @param string $configuredPath 'database.path' as the tool's own Config gives it
     */
    public function refusalToWrite(string $configuredPath): ?string
    {
        if (!$this->isOn() && !$this->isBeside()) {
            return 'the test copy is not in use. Run "tools\\test-env.php on" (or "beside") first.';
        }
        if (self::samePath($configuredPath, $this->realDatabasePath)) {
            return 'this command is using the real database. When the test copy is "beside" the site, set '
                . self::SITE_VARIABLE . '=1 first.';
        }
        if (!self::samePath($configuredPath, $this->copyPath)) {
            return 'the configured database is not the test copy (' . $configuredPath . ').';
        }

        return null;
    }

    /** The address of the test site, without a trailing slash. */
    public static function siteAddress(): string
    {
        return 'http://' . self::SITE_HOST . ':' . self::SITE_PORT;
    }

    public function realDatabasePath(): string
    {
        return $this->realDatabasePath;
    }

    public function copyPath(): string
    {
        return $this->copyPath;
    }

    public function accountsFile(): string
    {
        return $this->accountsFile;
    }

    /**
     * Make a fresh copy of the real database (any old copy is replaced).
     *
     * VACUUM INTO writes a complete, consistent copy, including changes still in
     * the write-ahead log, which copying the file itself could miss.
     *
     * @throws \RuntimeException when the test copy is already in use, or the paths are the same file
     */
    public function copyRealDatabase(): void
    {
        if ($this->isOn() || $this->isBeside()) {
            throw new \RuntimeException('The test copy is already in use. Run "off" first.');
        }
        $this->assertCopyIsNotReal();

        $this->deleteCopyFiles();
        $folder = dirname($this->copyPath);
        if (!is_dir($folder)) {
            mkdir($folder, 0775, true);
        }

        // A raw read-only connection rather than Core\Database, which would switch
        // the file to WAL mode and so could write to it.
        $real = new Sqlite('sqlite:' . $this->realDatabasePath, null, null, [
            Sqlite::ATTR_OPEN_FLAGS => Sqlite::OPEN_READONLY,
            PDO::ATTR_ERRMODE       => PDO::ERRMODE_EXCEPTION,
        ]);
        $real->prepare('VACUUM INTO ?')->execute([$this->copyPath]);
    }

    /**
     * Point the site at the copy. Call after copyRealDatabase() and after the
     * test accounts are made, so the site never sees a half-prepared copy.
     *
     * @param bool $beside true to leave the site on the real database and give
     *                     the copy to the test site instead
     */
    public function activate(bool $beside = false): void
    {
        $this->assertCopyIsNotReal();
        if (!is_file($this->copyPath)) {
            throw new \RuntimeException('There is no test copy to use. Run "on" to make one.');
        }

        $override = "<?php\n\n"
            . "declare(strict_types=1);\n\n"
            . "/**\n"
            . ($beside
                ? " * TEST SITE IN USE: " . self::siteAddress() . " is reading and writing a throw-away copy of the database.\n"
                    . " * The site itself is on the real database.\n"
                : " * TEST COPY IN USE: the site is reading and writing a throw-away copy of the database.\n")
            . " * Written by tools/test-env.php, removed by tools/test-env.php off. Do not edit by hand.\n"
            . " */\n\n"
            . 'return ' . var_export(self::overrideValues($this->copyPath, $beside), true)
            . ";\n";

        file_put_contents($this->overrideFile($beside), $override, LOCK_EX);
    }

    /**
     * Point the site back at the real database and delete the copy and the accounts file.
     * Refuses, deleting nothing, if the copy path is the real database (for example after
     * a config mistake), because it deletes whatever file the copy path names.
     *
     * @return list<string> the files that were deleted
     * @throws \RuntimeException when the copy path is the real database
     */
    public function deactivate(): array
    {
        $this->assertCopyIsNotReal();
        $deleted = [];
        foreach ([$this->overrideFile(), $this->overrideFile(beside: true), $this->accountsFile] as $file) {
            if (is_file($file)) {
                unlink($file);
                $deleted[] = $file;
            }
        }

        return array_merge($deleted, $this->deleteCopyFiles(), $this->deleteTestPhotos());
    }

    /** The folder the test copy keeps its photos in: storage/database/test-copy-photos. */
    public static function photoFolderFor(string $copyPath): string
    {
        return dirname($copyPath) . '/' . pathinfo($copyPath, PATHINFO_FILENAME) . '-photos';
    }

    /**
     * Refuse to go on if the copy and the real database are the same file,
     * so "off" can never delete the real data and test accounts never land in it.
     */
    public function assertCopyIsNotReal(): void
    {
        if (self::samePath($this->copyPath, $this->realDatabasePath)) {
            throw new \RuntimeException('The test copy path is the real database. Stopping.');
        }
    }

    /** Compare two paths the way Windows does: ignoring case and / versus \. */
    public static function samePath(string $a, string $b): bool
    {
        $normalise = static fn (string $path): string => strtolower(str_replace('\\', '/', $path));

        return $normalise($a) === $normalise($b);
    }

    /**
     * The settings the override file holds.
     *
     * The sign-in cookie gets its own name while the copy is in use. A session
     * only remembers a user's id, and the real database will later give out the
     * ids the test accounts used, so a test sign-in left in a browser must never
     * be read once the site is back on the real database.
     *
     * The test site is served from the top of its address, so it has no base
     * URL; the site itself keeps the one in config.php.
     *
     * @param bool $beside true for the test site's settings
     * @return array<string, mixed>
     */
    public static function overrideValues(string $copyPath, bool $beside = false): array
    {
        return [
            'app'      => ['test_copy' => true] + ($beside ? ['base_url' => ''] : []),
            'database' => ['path' => $copyPath],
            // Test uploads go in their own folder, beside the copy, never among the real photos.
            'paths'    => ['photos' => self::photoFolderFor($copyPath)],
            'session'  => ['cookie_name' => 'sarrreg_test_session'],
        ];
    }

    /**
     * Delete the test copy's photo folder and the picture files in it. Only
     * .jpg files are deleted; a folder holding anything else is left in place.
     *
     * @return list<string> the files that were deleted
     */
    private function deleteTestPhotos(): array
    {
        $folder = self::photoFolderFor($this->copyPath);
        if (!is_dir($folder)) {
            return [];
        }
        $deleted = [];
        foreach (glob($folder . '/*.jpg') ?: [] as $file) {
            unlink($file);
            $deleted[] = $file;
        }
        @rmdir($folder);

        return $deleted;
    }

    private function overrideFile(bool $beside = false): string
    {
        return $this->configFolder . '/' . ($beside ? self::SITE_OVERRIDE_FILE : self::OVERRIDE_FILE);
    }

    /**
     * Delete the copy and SQLite's side files (-wal, -shm) for it.
     *
     * @return list<string> the files that were deleted
     */
    private function deleteCopyFiles(): array
    {
        $this->assertCopyIsNotReal(); // checked again here, the one place files are deleted
        $deleted = [];
        foreach (['', '-wal', '-shm'] as $suffix) {
            $file = $this->copyPath . $suffix;
            if (is_file($file)) {
                unlink($file);
                $deleted[] = $file;
            }
        }

        return $deleted;
    }
}
