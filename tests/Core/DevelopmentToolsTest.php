<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Core;

use SarrSelectReg\Core\Config;
use SarrSelectReg\Core\LogFile;
use SarrSelectReg\Core\TestEnvironment;
use SarrSelectReg\Tests\TestCase;

/**
 * Proof that the development tools and the test accounts cannot run, or take
 * effect, on a public host or with 'app.debug' off; and that a public host
 * with unsafe settings does not start.
 *
 * The real files are run, not stand-ins: each test builds a scratch copy of
 * the project in a temporary folder (bootstrap.php, config/config.php, src/
 * and tools/), gives it its own config.local.php, and runs the tools there
 * with the same PHP. The site's own settings, database and log are never used.
 *
 * The rules themselves are tested one by one in EnvironmentTest.
 */
final class DevelopmentToolsTest extends TestCase
{
    /** A secret of the kind the example file tells a host to make. */
    private const STRONG_SECRET = '4f1c9a7e02bd583166e0a9c4d7b21f35c8e6a0914d7b3f52e1069ac8b4d7f230';

    private const PRODUCTION = ['environment' => 'production', 'debug' => false];
    private const DEBUG_OFF = ['environment' => 'development', 'debug' => false];
    private const DEVELOPMENT = ['environment' => 'development', 'debug' => true];

    /** The scratch project's folder. */
    private string $project;

    public function setUp(): void
    {
        $source = dirname(__DIR__, 2);
        $this->project = sys_get_temp_dir() . '/sarr-dev-tools-' . bin2hex(random_bytes(4));

        mkdir($this->project . '/config', 0775, true);
        mkdir($this->project . '/public', 0775, true);
        mkdir($this->project . '/storage/database', 0775, true);
        copy($source . '/bootstrap.php', $this->project . '/bootstrap.php');
        // config.php works out every path from where it is, so the copy points into the scratch folder.
        copy($source . '/config/config.php', $this->project . '/config/config.php');
        self::copyFolder($source . '/src', $this->project . '/src');
        self::copyFolder($source . '/tools', $this->project . '/tools');
    }

    public function tearDown(): void
    {
        self::deleteFolder($this->project);
    }

    // ----- Starting the site (4.4) -----

    public function testAPublicHostWithSafeSettingsStarts(): void
    {
        $this->writeLocalConfig(self::PRODUCTION, self::STRONG_SECRET);

        [$exitCode, , $errors] = $this->startTheSite();

        $this->assertSame(0, $exitCode, $errors);
    }

    public function testAPublicHostWithDebugOnDoesNotStart(): void
    {
        $this->writeLocalConfig(['environment' => 'production', 'debug' => true], self::STRONG_SECRET);

        [$exitCode, $output, $errors] = $this->startTheSite();

        $this->assertSame(1, $exitCode);
        $this->assertTrue(str_contains($errors, "'app.debug'"), $errors);
        $this->assertFalse(str_contains($output, 'started'));
    }

    public function testAPublicHostWithAWeakOrMissingSecretDoesNotStart(): void
    {
        foreach (['', 'too-short', str_repeat('a', 64)] as $secret) {
            $this->writeLocalConfig(self::PRODUCTION, $secret);

            [$exitCode, $output, $errors] = $this->startTheSite();

            $this->assertSame(1, $exitCode);
            $this->assertTrue(str_contains($errors, "'security.secret'"), $errors);
            $this->assertFalse(str_contains($output, 'started'));
            // Not in what is printed, and not in the log either.
            $log = (string) file_get_contents($this->project . '/storage/logs/php-errors.log');
            $this->assertTrue(str_contains($log, "'security.secret'"), 'The refusal is logged.');
            if ($secret !== '') {
                $this->assertFalse(str_contains($errors . $log, $secret), 'The secret itself is never shown or logged.');
            }
        }
    }

    public function testTheExampleSettingsCopiedUnchangedDoNotStartTheSite(): void
    {
        // D204: forgotten on a host as it is, the example must not show visitors a site with debug on.
        $example = dirname(__DIR__, 2) . '/config/config.local.example.php';
        copy($example, $this->project . '/config/config.local.php');

        [$exitCode, $output, $errors] = $this->startTheSite();

        $this->assertSame(1, $exitCode);
        $this->assertTrue(str_contains($errors, "'security.secret'"), $errors);
        $this->assertFalse(str_contains($output, 'started'));

        // Its other values are right for a host: only the secret is missing.
        $settings = require $example;
        $this->assertSame(self::PRODUCTION, $settings['app']);
        $this->writeLocalConfig($settings['app'], self::STRONG_SECRET);
        [$exitCode, , $errors] = $this->startTheSite();
        $this->assertSame(0, $exitCode, $errors);
    }

    public function testADevelopmentPcStartsAsBeforeWithoutTheSetting(): void
    {
        // What the owner's PC has: debug on and a secret, no 'app.environment'.
        $this->writeLocalConfig(['debug' => true], self::STRONG_SECRET);

        [$exitCode, , $errors] = $this->startTheSite();

        $this->assertSame(0, $exitCode, $errors);
    }

    // ----- The development tools (4.3) -----

    public function testTheTestCopyCannotBeMadeOrServedOnAPublicHostOrWithDebugOff(): void
    {
        foreach ([self::PRODUCTION, self::DEBUG_OFF] as $settings) {
            $this->writeLocalConfig($settings, self::STRONG_SECRET);

            foreach (['on', 'beside', 'serve'] as $command) {
                [$exitCode, , $errors] = $this->runTool('test-env.php', [$command]);

                $this->assertSame(1, $exitCode, "test-env.php $command must be refused.");
                $this->assertTrue(str_contains($errors, 'development tool'), $errors);
            }

            // Nothing was made: no copy, no test accounts, no switched settings.
            $this->assertFalse(is_file($this->project . '/storage/database/test-copy.sqlite'), 'No test copy.');
            $this->assertFalse(is_file($this->project . '/storage/test-accounts.txt'), 'No test accounts.');
            $this->assertFalse(is_file($this->project . '/config/' . TestEnvironment::OVERRIDE_FILE));
            $this->assertFalse(is_file($this->project . '/config/' . TestEnvironment::SITE_OVERRIDE_FILE));
        }
    }

    public function testATestCopyLeftBehindCanStillBeRemovedOnAPublicHost(): void
    {
        $this->writeLocalConfig(self::PRODUCTION, self::STRONG_SECRET);
        $this->leaveATestCopyBehind();

        [$exitCode, , $errors] = $this->runTool('test-env.php', ['off']);

        $this->assertSame(0, $exitCode, $errors);
        $this->assertFalse(is_file($this->project . '/config/' . TestEnvironment::OVERRIDE_FILE));
        $this->assertFalse(is_file($this->project . '/config/' . TestEnvironment::SITE_OVERRIDE_FILE));
        $this->assertFalse(is_file($this->project . '/storage/database/test-copy.sqlite'));
    }

    public function testATestCopyLeftBehindIsIgnoredOnAPublicHostOrWithDebugOff(): void
    {
        $realPath = dirname($this->project . '/config') . '/storage/database/registry.sqlite';
        $this->leaveATestCopyBehind();

        foreach ([self::PRODUCTION, self::DEBUG_OFF] as $settings) {
            $this->writeLocalConfig($settings, self::STRONG_SECRET);

            // Both ways of reaching the copy: the site's own switch, and the test site's variable.
            foreach ([false, true] as $markedAsTestSite) {
                $config = $this->loadConfig($markedAsTestSite);

                $this->assertTrue(
                    TestEnvironment::samePath($realPath, (string) $config->get('database.path')),
                    'The real database, not the copy.'
                );
                $this->assertSame(null, $config->get('app.test_copy'));
                $this->assertSame('sarrreg_session', $config->get('session.cookie_name'));
            }
        }

        // The same files do take effect on a development PC with debug on.
        $this->writeLocalConfig(self::DEVELOPMENT, self::STRONG_SECRET);
        $this->assertSame(true, $this->loadConfig(false)->get('app.test_copy'));
    }

    public function testTheSeedToolIsRefusedOnAPublicHostOrWithDebugOff(): void
    {
        $this->leaveATestCopyBehind();

        foreach ([self::PRODUCTION, self::DEBUG_OFF] as $settings) {
            $this->writeLocalConfig($settings, self::STRONG_SECRET);

            // With and without the test site's variable.
            foreach ([[], [TestEnvironment::SITE_VARIABLE => '1']] as $variables) {
                [$exitCode, $output, $errors] = $this->runTool('seed-test-data.php', [], $variables);

                $this->assertSame(1, $exitCode);
                $this->assertTrue(str_contains($errors, 'Refused'), $errors);
                $this->assertSame('', $output, 'Nothing was seeded.');
            }
        }
        $this->assertSame(0, filesize($this->project . '/storage/database/test-copy.sqlite'), 'The copy was not written to.');
    }

    public function testTheTestSiteRouterAnswersNothingOnAPublicHostOrWithDebugOff(): void
    {
        $this->leaveATestCopyBehind();
        $this->writeLocalConfig(self::PRODUCTION, self::STRONG_SECRET);
        $port = self::freePort();

        // PHP's own web server with the router, as "tools\test-env.php serve" starts it.
        $server = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $this->project . '/public', $this->project . '/tools/test-site-router.php'],
            [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
            $pipes
        );
        $this->assertTrue(is_resource($server), 'The web server could not be started.');

        try {
            self::waitForPort($port);

            // The settings are read for each request, so the second case needs no new server.
            foreach ([self::PRODUCTION, self::DEBUG_OFF] as $settings) {
                $this->writeLocalConfig($settings, self::STRONG_SECRET);

                foreach (['/', '/login', '/plants'] as $page) {
                    [$status, $body] = self::fetch('http://127.0.0.1:' . $port . $page);

                    $this->assertSame(503, $status, "Page $page must be refused.");
                    $this->assertTrue(str_contains($body, 'development PC'), $body);
                }
            }
        } finally {
            proc_terminate($server);
            array_map('fclose', $pipes);
            proc_close($server);
        }

        // Neither database was opened: SQLite would have made the real one, and written to the copy.
        $this->assertFalse(is_file($this->project . '/storage/database/registry.sqlite'), 'The real database was not opened.');
        $this->assertSame(0, filesize($this->project . '/storage/database/test-copy.sqlite'), 'The copy was not opened.');
    }

    // ----- The test site's variable with no test copy on (2026-12-10) -----

    public function testEveryToolIsRefusedWhenTheVariableAsksForATestCopyThatIsNotOn(): void
    {
        $this->writeLocalConfig(self::DEVELOPMENT, self::STRONG_SECRET);
        $this->addAMigration();
        $variables = [TestEnvironment::SITE_VARIABLE => '1'];

        $tools = [
            ['migrate.php', ['run']],
            ['migrate.php', ['status']],
            ['seed-test-data.php', []],
            ['import-sheet.php', ['--file=none.xlsx']],
            ['check-integrity.php', []],
            ['backup.php', ['now']],
            ['create-user.php', []],
            ['rebuild-thumbnails.php', []],
        ];
        foreach ($tools as [$tool, $arguments]) {
            [$exitCode, $output, $errors] = $this->runTool($tool, $arguments, $variables);

            $label = $tool . ' ' . implode(' ', $arguments);
            $this->assertSame(1, $exitCode, "$label must be refused.");
            $this->assertTrue(str_contains($errors, 'no test copy is switched on'), "$label: $errors");
            $this->assertTrue(str_contains($errors, 'Nothing was read or changed'), "$label: $errors");
            $this->assertTrue(str_contains($errors, 'test-env.php beside'), "$label says how to switch one on.");
            $this->assertSame('', $output, "$label printed nothing else.");
        }

        // SQLite makes the database file when it is opened: none was.
        $this->assertFalse(is_file($this->project . '/storage/database/registry.sqlite'), 'The real database was not opened.');
    }

    public function testMigrateUsesTheRealDatabaseWithoutTheVariable(): void
    {
        $this->writeLocalConfig(self::DEVELOPMENT, self::STRONG_SECRET);
        $this->addAMigration();

        [$exitCode, $output, $errors] = $this->runTool('migrate.php', ['run'], ['SARRREG_UNRELATED' => '1']);

        $this->assertSame(0, $exitCode, $errors);
        $this->assertTrue(str_contains($output, 'Applied 0001_create_example.sql'), $output);
        $this->assertSame(['0001_create_example.sql'], $this->appliedIn($this->project . '/storage/database/registry.sqlite'));
    }

    public function testMigrateUsesTheCopyWhenTheVariableIsSetAndTheCopyIsBesideOrOn(): void
    {
        $this->writeLocalConfig(self::DEVELOPMENT, self::STRONG_SECRET);
        $this->addAMigration();
        $realPath = $this->project . '/storage/database/registry.sqlite';
        $copyPath = $this->project . '/storage/database/test-copy.sqlite';

        foreach ([true, false] as $beside) {
            $this->leaveATestCopyBehind(only: $beside ? 'beside' : 'on');

            [$exitCode, $output, $errors] = $this->runTool('migrate.php', ['run'], [TestEnvironment::SITE_VARIABLE => '1']);

            $this->assertSame(0, $exitCode, $errors);
            $this->assertTrue(str_contains($output, 'Applied 0001_create_example.sql'), $output);
            $this->assertSame(['0001_create_example.sql'], $this->appliedIn($copyPath));
            $this->assertFalse(is_file($realPath), 'The real database was not opened.');
            foreach ([TestEnvironment::OVERRIDE_FILE, TestEnvironment::SITE_OVERRIDE_FILE] as $file) {
                @unlink($this->project . '/config/' . $file);
            }
        }
    }

    public function testTheTestCopyToolStillRunsWithTheVariableSet(): void
    {
        $this->writeLocalConfig(self::DEVELOPMENT, self::STRONG_SECRET);

        [$exitCode, $output, $errors] = $this->runTool('test-env.php', ['status'], [TestEnvironment::SITE_VARIABLE => '1']);

        $this->assertSame(0, $exitCode, $errors);
        $this->assertTrue(str_contains($output, 'Test copy OFF'), $output);
    }

    public function testTheListOfVarietiesIsMadeWithoutTouchingTheDatabase(): void
    {
        // The tool builds its own services on a copy, so a change of their constructors can break it alone.
        $this->writeLocalConfig(self::DEVELOPMENT, self::STRONG_SECRET);
        self::copyFolder(dirname(__DIR__, 2) . '/database/migrations', $this->project . '/database/migrations');
        [$exitCode, , $errors] = $this->runTool('migrate.php', ['run']);
        $this->assertSame(0, $exitCode, $errors);
        $database = $this->project . '/storage/database/registry.sqlite';
        $before = hash_file('sha256', $database);

        [$exitCode, $output, $errors] = $this->runTool('suggest-varieties.php', []);

        $this->assertSame(0, $exitCode, $errors);
        $this->assertTrue(str_contains($output, 'Proposals: 0'), $output);
        $this->assertSame($before, hash_file('sha256', $database), 'Only a copy is written to.');
    }

    public function testAFailedBesideLeavesNoCopyAndSaysSo(): void
    {
        $this->writeLocalConfig(self::DEVELOPMENT, self::STRONG_SECRET);
        // A real database with no tables: making the test accounts fails ("no such table").
        $realPath = $this->project . '/storage/database/registry.sqlite';
        new \PDO('sqlite:' . $realPath);
        touch($realPath);

        [$exitCode, $output, $errors] = $this->runTool('test-env.php', ['beside']);

        $this->assertSame(1, $exitCode, $output);
        $this->assertTrue(str_contains($errors, 'The test copy is NOT on'), $errors);
        $this->assertFalse(str_contains($output, 'READY'), $output);
        $this->assertFalse(is_file($this->project . '/storage/database/test-copy.sqlite'), 'The half-made copy is gone.');
        $this->assertFalse(is_file($this->project . '/config/' . TestEnvironment::SITE_OVERRIDE_FILE));
        $this->assertFalse(is_file($this->project . '/storage/test-accounts.txt'));
    }

    // ----- The error log's size cap (4.7) -----

    public function testStartingTheSiteSetsAnOvergrownErrorLogAside(): void
    {
        $this->writeLocalConfig(self::DEVELOPMENT, self::STRONG_SECRET, ['logs' => ['max_bytes' => 1000]]);
        mkdir($this->project . '/storage/logs', 0775, true);
        $log = $this->project . '/storage/logs/php-errors.log';
        file_put_contents($log, str_repeat("an old entry\n", 100)); // 1,300 bytes

        [$exitCode, , $errors] = $this->startTheSite();

        $this->assertSame(0, $exitCode, $errors);
        $this->assertSame(1300, filesize($log . LogFile::OLD_SUFFIX));
        $this->assertFalse(is_file($log), 'A new log starts with the next error.');
    }

    // ----- Helpers -----

    /**
     * Write the scratch project's config.local.php.
     *
     * @param array<string, mixed> $app   the 'app' settings
     * @param array<string, mixed> $other any other sections
     */
    private function writeLocalConfig(array $app, string $secret, array $other = []): void
    {
        $values = ['app' => $app, 'security' => ['secret' => $secret]] + $other;
        $file = $this->project . '/config/config.local.php';

        file_put_contents($file, "<?php\nreturn " . var_export($values, true) . ";\n");
        // PHP may keep a compiled copy of a file it has just read.
        if (function_exists('opcache_invalidate')) {
            opcache_invalidate($file, true);
        }
    }

    /**
     * Put the files of a test copy in place by hand, as if "on" and "beside"
     * had both been used on a development PC and the folder then copied to a
     * host. The copy itself is an empty file, so a test can tell if it was opened.
     */
    private function leaveATestCopyBehind(?string $only = null): void
    {
        $copyPath = $this->project . '/storage/database/test-copy.sqlite';
        file_put_contents($copyPath, '');
        file_put_contents($this->project . '/storage/test-accounts.txt', 'accounts');

        $uses = match ($only) {
            'on'     => [false],
            'beside' => [true],
            default  => [false, true],
        };
        foreach ($uses as $beside) {
            $fileName = $beside ? TestEnvironment::SITE_OVERRIDE_FILE : TestEnvironment::OVERRIDE_FILE;
            file_put_contents(
                $this->project . '/config/' . $fileName,
                "<?php\nreturn " . var_export(TestEnvironment::overrideValues($copyPath, $beside), true) . ";\n"
            );
        }
    }

    /** Give the scratch project one migration of its own, so migrate.php has something to apply. */
    private function addAMigration(): void
    {
        mkdir($this->project . '/database/migrations', 0775, true);
        file_put_contents(
            $this->project . '/database/migrations/0001_create_example.sql',
            "CREATE TABLE example (id INTEGER PRIMARY KEY);\n"
        );
    }

    /** @return list<string> the migrations recorded in a database file */
    private function appliedIn(string $databasePath): array
    {
        $this->assertTrue(is_file($databasePath), "$databasePath exists.");
        $pdo = new \PDO('sqlite:' . $databasePath);
        $files = $pdo->query('SELECT file_name FROM schema_migrations ORDER BY file_name')->fetchAll(\PDO::FETCH_COLUMN);
        $pdo = null; // closed, so tearDown can delete it on Windows

        return $files;
    }

    /** Load the scratch project's settings, as a request for the site or for the test site would. */
    private function loadConfig(bool $markedAsTestSite): Config
    {
        if ($markedAsTestSite) {
            putenv(TestEnvironment::SITE_VARIABLE . '=1');
        }
        try {
            return Config::load($this->project . '/config');
        } finally {
            putenv(TestEnvironment::SITE_VARIABLE); // unset
        }
    }

    /**
     * Load the scratch project's bootstrap.php, the first thing every request and tool does.
     *
     * @return array{int, string, string} exit code, output, error output
     */
    private function startTheSite(): array
    {
        $script = $this->project . '/start.php';
        file_put_contents($script, "<?php\nrequire __DIR__ . '/bootstrap.php';\necho 'started';\n");

        return self::runPhp([$script]);
    }

    /**
     * Run one of the scratch project's tools.
     *
     * @param list<string>          $arguments
     * @param array<string, string> $variables extra environment variables
     * @return array{int, string, string} exit code, output, error output
     */
    private function runTool(string $tool, array $arguments, array $variables = []): array
    {
        return self::runPhp(array_merge([$this->project . '/tools/' . $tool], $arguments), $variables);
    }

    /**
     * @param list<string>          $arguments the script and what follows it
     * @param array<string, string> $variables extra environment variables
     * @return array{int, string, string} exit code, output, error output
     */
    private static function runPhp(array $arguments, array $variables = []): array
    {
        // A list, not one string, so no shell reads it.
        $process = proc_open(
            array_merge([PHP_BINARY], $arguments),
            [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
            $pipes,
            null,
            $variables === [] ? null : $variables + getenv()
        );
        fclose($pipes[0]);
        $output = (string) stream_get_contents($pipes[1]);
        $errors = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), $output, $errors];
    }

    /** A port nothing is listening on, so the test never meets the real test site (8081). */
    private static function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $name = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        return (int) substr($name, strrpos($name, ':') + 1);
    }

    /** Wait, for a few seconds at most, until something answers on the port. */
    private static function waitForPort(int $port): void
    {
        for ($attempt = 0; $attempt < 100; $attempt++) {
            $connection = @fsockopen('127.0.0.1', $port, $errorCode, $errorText, 0.2);
            if ($connection !== false) {
                fclose($connection);

                return;
            }
            usleep(50_000);
        }

        throw new \RuntimeException('The test web server did not start.');
    }

    /**
     * Fetch a page, whatever its status.
     *
     * @return array{int, string} status code, body
     */
    private static function fetch(string $url): array
    {
        $context = stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 10]]);
        $body = (string) file_get_contents($url, false, $context);
        // The first header line is the status: "HTTP/1.1 503 Service Unavailable".
        $status = (int) (explode(' ', $http_response_header[0] ?? '')[1] ?? 0);

        return [$status, $body];
    }

    private static function copyFolder(string $from, string $to): void
    {
        mkdir($to, 0775, true);
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($from, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($files as $file) {
            $target = $to . '/' . substr($file->getPathname(), strlen($from) + 1);
            $file->isDir() ? mkdir($target, 0775, true) : copy($file->getPathname(), $target);
        }
    }

    private static function deleteFolder(string $folder): void
    {
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($folder);
    }
}
