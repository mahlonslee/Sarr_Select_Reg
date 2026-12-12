<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Core;

use SarrSelectReg\Core\Config;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\TestEnvironment;
use SarrSelectReg\Tests\TestCase;

/**
 * The test-copy switch (tools/test-env.php) and the config override it relies on.
 * Everything happens in a temporary folder; the project's own files are never used.
 */
final class TestEnvironmentTest extends TestCase
{
    private string $folder;

    public function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/sarr-test-env-' . bin2hex(random_bytes(4));
        mkdir($this->folder . '/config', 0775, true);
        mkdir($this->folder . '/storage/database', 0775, true);
    }

    public function tearDown(): void
    {
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->folder, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->folder);
    }

    public function testConfigLaysTheTestOverrideOnTopUnlessAskedNotTo(): void
    {
        $this->writeConfig('config.php', ['app' => ['name' => 'Base', 'debug' => false], 'database' => ['path' => 'real']]);
        $this->writeConfig('config.local.php', ['app' => ['debug' => true], 'database' => ['path' => 'local']]);
        $this->writeConfig(TestEnvironment::OVERRIDE_FILE, ['database' => ['path' => 'copy']]);

        $config = Config::load($this->folder . '/config');
        $this->assertSame('copy', $config->get('database.path'));
        $this->assertSame(true, $config->get('app.debug'));
        $this->assertSame('Base', $config->get('app.name'));

        $real = Config::load($this->folder . '/config', withTestEnvironment: false);
        $this->assertSame('local', $real->get('database.path'));
    }

    public function testWithReplacesOnlyTheGivenValues(): void
    {
        $config = Config::fromArray(['app' => ['name' => 'X', 'debug' => false]])->with(['app' => ['debug' => true]]);

        $this->assertSame('X', $config->get('app.name'));
        $this->assertSame(true, $config->get('app.debug'));
    }

    public function testOnAndOffUseACopyAndLeaveTheRealDatabaseUnchanged(): void
    {
        $realPath = $this->folder . '/storage/database/registry.sqlite';
        $real = new Database($realPath);
        $real->run('CREATE TABLE plants (name TEXT)');
        $real->run('INSERT INTO plants (name) VALUES (?)', ['flava']);
        unset($real); // close it, as the site does after each request
        $realHashBefore = hash_file('sha256', $realPath);

        $this->writeConfig('config.php', ['app' => ['debug' => true], 'database' => ['path' => $realPath]]);
        $environment = $this->environment($realPath);

        $environment->copyRealDatabase();
        $environment->activate();
        $this->assertTrue($environment->isOn(), 'On after activate().');
        $siteConfig = Config::load($this->folder . '/config');
        $this->assertSame($environment->copyPath(), $siteConfig->get('database.path'));
        $this->assertSame(true, $siteConfig->get('app.test_copy'));
        $this->assertSame('sarrreg_test_session', $siteConfig->get('session.cookie_name'));
        // Test uploads get a folder of their own, beside the copy.
        $photoFolder = $this->folder . '/storage/database/test-copy-photos';
        $this->assertSame($photoFolder, $siteConfig->get('paths.photos'));
        mkdir($photoFolder);
        file_put_contents($photoFolder . '/0123.jpg', 'a test upload');

        // The copy holds the real data, and changing it leaves the real file alone.
        $copy = new Database($environment->copyPath());
        $this->assertSame('flava', $copy->fetchValue('SELECT name FROM plants'));
        $copy->run('INSERT INTO plants (name) VALUES (?)', ['test only']);
        unset($copy);

        file_put_contents($environment->accountsFile(), 'accounts');
        $environment->deactivate();

        $this->assertFalse($environment->isOn(), 'Off after deactivate().');
        $this->assertFalse(is_file($environment->copyPath()), 'Copy deleted.');
        $this->assertFalse(is_file($environment->accountsFile()), 'Accounts file deleted.');
        $this->assertFalse(is_dir($photoFolder), 'Test photos deleted with their folder.');
        $this->assertSame($realPath, Config::load($this->folder . '/config')->get('database.path'));
        $this->assertSame($realHashBefore, hash_file('sha256', $realPath));
    }

    public function testRefusesToTreatTheRealDatabaseAsTheCopy(): void
    {
        $realPath = $this->folder . '/storage/database/registry.sqlite';
        // Same file written differently, as Windows allows.
        $samePath = strtoupper(str_replace('/', '\\', $realPath));
        $environment = new TestEnvironment($this->folder . '/config', $realPath, $samePath, $this->folder . '/accounts.txt');

        $this->assertThrows(\RuntimeException::class, fn () => $environment->copyRealDatabase());
        $this->assertThrows(\RuntimeException::class, fn () => $environment->activate());
    }

    public function testOffNeverDeletesTheRealDatabase(): void
    {
        // A config mistake makes the copy path name the real file: "off" must refuse.
        $realPath = $this->folder . '/storage/database/registry.sqlite';
        new Database($realPath);
        $environment = new TestEnvironment($this->folder . '/config', $realPath, $realPath, $this->folder . '/accounts.txt');

        $this->assertThrows(\RuntimeException::class, fn () => $environment->deactivate());
        $this->assertTrue(is_file($realPath), 'The real database is still there.');
    }

    public function testRefusesToSwitchOnTwice(): void
    {
        $realPath = $this->folder . '/storage/database/registry.sqlite';
        new Database($realPath);
        $environment = $this->environment($realPath);
        $environment->copyRealDatabase();
        $environment->activate();

        $this->assertThrows(\RuntimeException::class, fn () => $environment->copyRealDatabase());

        $environment->deactivate();
    }

    public function testBesideGivesTheCopyToTheTestSiteAndLeavesTheSiteOnTheRealDatabase(): void
    {
        $realPath = $this->folder . '/storage/database/registry.sqlite';
        new Database($realPath);
        $this->writeConfig('config.php', ['app' => ['base_url' => '/Sarr_Select_Reg', 'debug' => true], 'database' => ['path' => $realPath]]);
        $environment = $this->environment($realPath);

        $environment->copyRealDatabase();
        $environment->activate(beside: true);
        $this->assertTrue($environment->isBeside() && !$environment->isOn());

        // The site itself: the real database, no banner.
        $site = Config::load($this->folder . '/config');
        $this->assertSame($realPath, $site->get('database.path'));
        $this->assertSame(null, $site->get('app.test_copy'));
        $this->assertSame('/Sarr_Select_Reg', $site->get('app.base_url'));

        // A request marked as the test site's: the copy, at the top of its own address.
        putenv(TestEnvironment::SITE_VARIABLE . '=1');
        try {
            $testSite = Config::load($this->folder . '/config');
            $real = Config::load($this->folder . '/config', withTestEnvironment: false);
        } finally {
            putenv(TestEnvironment::SITE_VARIABLE); // unset
        }
        $this->assertSame($environment->copyPath(), $testSite->get('database.path'));
        $this->assertSame(true, $testSite->get('app.test_copy'));
        $this->assertSame('', $testSite->get('app.base_url'));
        $this->assertSame('sarrreg_test_session', $testSite->get('session.cookie_name'));
        $this->assertSame($realPath, $real->get('database.path'), 'The real settings can still be read.');

        // One copy, one use at a time; "off" ends either.
        $this->assertThrows(\RuntimeException::class, fn () => $environment->copyRealDatabase());
        $environment->deactivate();
        $this->assertFalse($environment->isBeside());
        $this->assertFalse(is_file($environment->copyPath()), 'Copy deleted.');
    }

    public function testAToolForTheCopyIsRefusedUntilTheCopyIsInUseAndConfigured(): void
    {
        $realPath = $this->folder . '/storage/database/registry.sqlite';
        new Database($realPath)->run('CREATE TABLE t (id INTEGER)');
        $environment = $this->environment($realPath);

        $this->assertTrue(str_contains((string) $environment->refusalToWrite($environment->copyPath()), 'not in use'));

        $environment->copyRealDatabase();
        $environment->activate(beside: true);

        $this->assertTrue(str_contains((string) $environment->refusalToWrite(strtoupper($realPath)), 'real database'));
        $this->assertTrue(str_contains((string) $environment->refusalToWrite($this->folder . '/other.sqlite'), 'not the test copy'));
        $this->assertSame(null, $environment->refusalToWrite($environment->copyPath()));
    }

    private function environment(string $realPath): TestEnvironment
    {
        return new TestEnvironment(
            $this->folder . '/config',
            $realPath,
            $this->folder . '/storage/database/test-copy.sqlite',
            $this->folder . '/storage/test-accounts.txt'
        );
    }

    /** @param array<string, mixed> $values */
    private function writeConfig(string $fileName, array $values): void
    {
        file_put_contents(
            $this->folder . '/config/' . $fileName,
            "<?php\nreturn " . var_export($values, true) . ";\n"
        );
    }
}
