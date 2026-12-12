<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Backups;

use PDO;
use Pdo\Sqlite;
use SarrSelectReg\Backups\Backup;
use SarrSelectReg\Backups\BackupManifest;
use SarrSelectReg\Core\App;
use SarrSelectReg\Core\Csrf;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\Request;
use SarrSelectReg\Core\Response;
use SarrSelectReg\Core\Router;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;
use SarrSelectReg\Users\User;

/**
 * Admin > Backups (/admin/backups): who may see and use it, the list, "Back
 * up now", "Verify", and the change-log entry.
 *
 * The backups are of a small database file and two photo files in a temporary
 * folder made here; the project's own database, photos and backups are never
 * used. The change log is the test database every controller test has.
 */
final class BackupPageTest extends ControllerTestCase
{
    private string $folder;
    private string $backupsFolder;

    public function setUp(): void
    {
        // Before the shared set-up, which already builds an App with these settings.
        $this->folder = sys_get_temp_dir() . '/sarr-backup-page-' . bin2hex(random_bytes(4));
        $this->backupsFolder = $this->folder . '/backups';
        parent::setUp();

        mkdir($this->folder . '/photos', 0775, true);

        $database = new Sqlite('sqlite:' . $this->folder . '/registry.sqlite', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $database->exec('CREATE TABLE schema_migrations (file_name TEXT PRIMARY KEY)');
        $database->exec("INSERT INTO schema_migrations VALUES ('0001_first.sql')");
        $database->exec('CREATE TABLE plants (id INTEGER PRIMARY KEY, name TEXT)');
        $database->exec("INSERT INTO plants VALUES (1, 'flava')");
        unset($database);

        file_put_contents($this->folder . '/photos/aaaa.jpg', 'the picture');
        file_put_contents($this->folder . '/photos/aaaa_thumb.jpg', 'its thumbnail');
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

        parent::tearDown();
    }

    public function testOnlyAnAdminSeesAndUsesThePage(): void
    {
        $name = $this->makeBackup();
        $actions = [['GET', '/admin/backups', []], ['POST', '/admin/backups', []], ['POST', '/admin/backups/verify', ['name' => $name]]];

        foreach ($actions as [$method, $path, $post]) {
            $next = $method === 'POST' ? '/' : $path;
            $this->assertRedirect($this->send($method, $path, null, $post), '/sign-in?' . http_build_query(['next' => $next]), "$method $path");
            foreach ([$this->grower, $this->moderator] as $user) {
                $this->assertSame(403, $this->send($method, $path, $user, $post)->status(), "$method $path as {$user->role->value}");
            }
        }
        $this->assertSame([$name], $this->backupNames(), 'Nobody but an Admin made a backup.');
        $this->assertSame([], $this->logged());

        $this->assertSame(200, $this->send('GET', '/admin/backups', $this->admin)->status());
    }

    /** The rule is the service's too, whichever page calls it. */
    public function testTheServiceRefusesAnyoneButAnAdmin(): void
    {
        $service = $this->app()->backupAdminService();

        foreach ([$this->grower, $this->moderator] as $user) {
            $this->assertThrows(HttpException::class, static fn () => $service->all($user));
            $this->assertThrows(HttpException::class, static fn () => $service->make($user));
            $this->assertThrows(HttpException::class, static fn () => $service->verify($user, '2020-01-01_000000'));
        }
        $this->assertSame([], $this->backupNames());
    }

    public function testThePageSaysSoWhenThereIsNoBackup(): void
    {
        $page = $this->send('GET', '/admin/backups', $this->admin)->body();

        $this->assertContains('There is no backup yet.', $page);
        $this->assertContains('Back up now', $page);
        // Where the files are, and that they are fetched from the host.
        $this->assertContains(htmlspecialchars($this->app()->backupService()->folder()), $page);
        $this->assertContains('sarr-backup-page-', $page);
        $this->assertContains('fetched from the host', $page);
    }

    public function testBackUpNowMakesABackupAndLogsIt(): void
    {
        [$response, $flash] = $this->post('/admin/backups', $this->admin);

        $this->assertRedirect($response, '/admin/backups');
        $names = $this->backupNames();
        $this->assertSame(1, count($names));
        $this->assertSame('success', $flash[0]['type']);
        $this->assertContains("Backup {$names[0]} was made and verified.", $flash[0]['message']);
        $this->assertContains('2 photo files', $flash[0]['message']);

        // The log entry: who, and the backup under the number its name gives.
        $entries = $this->logged();
        $this->assertSame(1, count($entries));
        $this->assertSame($this->admin->id, (int) $entries[0]['user_id']);
        $this->assertSame('create', $entries[0]['action']);
        $this->assertSame(Backup::numberOf($names[0]), (int) $entries[0]['entity_id']);
        $this->assertSame($names[0], Backup::nameOfNumber((int) $entries[0]['entity_id']));
        $this->assertSame('verified', $entries[0]['new_value']);
        $this->assertContains('2 photo files', (string) $entries[0]['note']);

        // The list shows it: its folder, its size, its photo files, its result.
        $page = $this->send('GET', '/admin/backups', $this->admin)->body();
        $this->assertContains($names[0], $page);
        $this->assertContains('<td>2</td>', $page);
        $this->assertContains('Verified', $page);
        $this->assertFalse(str_contains($page, 'There is no backup yet.'));
    }

    public function testTheChangeLogNamesTheBackupAndItsHistoryIsForAdmins(): void
    {
        $this->post('/admin/backups', $this->admin);
        $name = $this->backupNames()[0];
        $history = '/history/backup/' . Backup::numberOf($name);

        $log = $this->send('GET', '/admin/change-log', $this->admin, [], ['kind' => 'backup'])->body();
        $this->assertContains('Backup ' . $name, $log);
        $this->assertContains($history, $log);

        $this->assertSame(200, $this->send('GET', $history, $this->admin)->status());
        $this->assertSame(403, $this->send('GET', $history, $this->moderator)->status());
    }

    public function testBackupsAreListedNewestFirstInTheViewersTimeZone(): void
    {
        $this->makeBackup();
        $made = $this->backupNames()[0];
        // An older folder with no manifest: it is still drawn.
        mkdir($this->backupsFolder . '/2020-01-02_030405/photos', 0775, true);

        $page = $this->send('GET', '/admin/backups', $this->admin)->body();

        $this->assertTrue(strpos($page, $made) < strpos($page, '2020-01-02_030405'), 'Newest first.');
        $this->assertContains('manifest.json) is missing or cannot be read', $page);
        $this->assertContains('Not checked yet', $page);
        // 03:04 UTC on 2 January is the evening of 1 January in Los Angeles.
        $this->assertContains('2020-01-01 19:04', $page);
    }

    public function testVerifyingAGoodBackupSaysSoAndIsNotLogged(): void
    {
        $name = $this->makeBackup();
        unlink($this->backupsFolder . '/' . $name . '/verify.json');

        [$response, $flash] = $this->post('/admin/backups/verify', $this->admin, ['name' => $name]);

        $this->assertRedirect($response, '/admin/backups');
        $this->assertSame('success', $flash[0]['type']);
        $this->assertContains("Backup $name verified", $flash[0]['message']);
        $this->assertTrue($this->app()->backupService()->find($name)->isVerified());
        $this->assertSame([], $this->logged(), 'Verifying changes no record.');
    }

    public function testVerifyingADamagedBackupShowsWhatWasFound(): void
    {
        $name = $this->makeBackup();
        file_put_contents($this->backupsFolder . '/' . $name . '/photos/aaaa.jpg', 'something else entirely');

        [$response, $flash] = $this->post('/admin/backups/verify', $this->admin, ['name' => $name]);

        $this->assertRedirect($response, '/admin/backups');
        $this->assertSame('error', $flash[0]['type']);
        $this->assertContains("Backup $name did NOT verify", $flash[0]['message']);

        $backup = $this->app()->backupService()->find($name);
        $this->assertSame(Backup::FAILED, $backup->statusWord());
        $page = $this->send('GET', '/admin/backups', $this->admin)->body();
        $this->assertContains('FAILED: do not rely on it', $page);
        $this->assertContains(htmlspecialchars($backup->problems[0], ENT_QUOTES), $page);
    }

    public function testABackupWithManyProblemsShowsTheFirstAndCountsTheRest(): void
    {
        $name = $this->makeBackup();
        for ($number = 1; $number <= 14; $number++) {
            file_put_contents($this->backupsFolder . '/' . $name . "/photos/extra$number.jpg", 'not in the manifest');
        }
        $this->post('/admin/backups/verify', $this->admin, ['name' => $name]);

        $page = $this->send('GET', '/admin/backups', $this->admin)->body();

        $this->assertContains('and 4 more.', $page);
    }

    public function testANameThatIsNotABackupIsRefusedWithAMessage(): void
    {
        $this->makeBackup();
        $before = $this->everyFile();

        foreach (['', '2020-01-01_000000', '../photos', '..\\..\\registry.sqlite', 'aaaa.jpg'] as $name) {
            [$response, $flash] = $this->post('/admin/backups/verify', $this->admin, ['name' => $name]);

            $this->assertRedirect($response, '/admin/backups', $name);
            $this->assertSame('error', $flash[0]['type'], $name);
            $this->assertContains('There is no backup named', $flash[0]['message']);
        }
        // A name sent as a list instead of text is read as no name.
        [, $flash] = $this->post('/admin/backups/verify', $this->admin, ['name' => ['2020-01-01_000000']]);
        $this->assertSame('error', $flash[0]['type']);

        $this->assertSame($before, $this->everyFile(), 'Nothing was written or removed.');
    }

    public function testAFormWithoutItsTokenChangesNothing(): void
    {
        $name = $this->makeBackup();

        $this->assertSame(400, $this->send('POST', '/admin/backups', $this->admin, [], [], false)->status());
        $this->assertSame(400, $this->send('POST', '/admin/backups/verify', $this->admin, ['name' => $name], [], false)->status());
        $this->assertSame([$name], $this->backupNames());
    }

    public function testOnTheTestCopyNoBackupIsMadeAndThePageSaysSo(): void
    {
        $name = $this->makeBackup();
        $onCopy = ['app' => ['test_copy' => true] + $this->settings()['app']];

        $page = $this->handle($this->app($this->admin, $onCopy), 'GET', '/admin/backups')->body();
        $this->assertContains('no backup can be made here', $page);
        $this->assertContains($name, $page);

        [$response, $flash] = $this->post('/admin/backups', $this->admin, [], $onCopy);
        $this->assertRedirect($response, '/admin/backups');
        $this->assertSame('error', $flash[0]['type']);
        $this->assertContains('No backup was made', $flash[0]['message']);
        $this->assertSame([$name], $this->backupNames());
        $this->assertSame([], $this->logged());

        // Listing and verifying still work there.
        [, $flash] = $this->post('/admin/backups/verify', $this->admin, ['name' => $name], $onCopy);
        $this->assertSame('success', $flash[0]['type']);
    }

    public function testABackupThatWasNotFinishedIsPointedOut(): void
    {
        $this->assertFalse(str_contains($this->send('GET', '/admin/backups', $this->admin)->body(), 'Not finished'));

        mkdir($this->backupsFolder . '/2021-05-06_070809.partial/photos', 0775, true);
        $page = $this->send('GET', '/admin/backups', $this->admin)->body();

        $this->assertContains('Not finished', $page);
        $this->assertContains('2021-05-06_070809.partial', $page);
        $this->assertContains('There is no backup yet.', $page);
    }

    public function testTheAdminHomeHasACardForBackups(): void
    {
        $this->assertContains('No backup yet', $this->send('GET', '/admin', $this->admin)->body());

        $this->makeBackup();
        $home = $this->send('GET', '/admin', $this->admin)->body();

        $this->assertContains('href="/admin/backups"', $home);
        $this->assertContains('1 kept, the newest from', $home);
    }

    /** No address downloads, deletes or restores a backup: the three routes are all there are. */
    public function testNothingDownloadsDeletesOrRestoresABackup(): void
    {
        $router = new Router();
        (require dirname(__DIR__, 2) . '/config/routes.php')($router);

        $routes = [];
        foreach ($router->routes() as $route) {
            if (str_contains($route['pattern'], 'backup')) {
                $routes[] = $route['method'] . ' ' . $route['pattern'];
            }
        }
        sort($routes);

        $this->assertSame(['GET /admin/backups', 'POST /admin/backups', 'POST /admin/backups/verify'], $routes);
    }

    /** Every request of this test backs up the scratch folder, never the project's data. */
    protected function app(?User $user = null, array $settings = []): App
    {
        return parent::app($user, $settings + $this->settings());
    }

    /** @return array<string, array<string, mixed>> the settings that point the backups at the scratch folder */
    private function settings(): array
    {
        return [
            'app'      => [
                'name' => 'Test site', 'base_url' => '', 'debug' => false, 'timezone' => 'UTC',
                'display_timezone' => 'America/Los_Angeles',
            ],
            'database' => ['path' => $this->folder . '/registry.sqlite'],
            'paths'    => [
                'templates' => dirname(__DIR__, 2) . '/templates',
                'public'    => dirname(__DIR__, 2) . '/public',
                'photos'    => $this->folder . '/photos',
                'backups'   => $this->backupsFolder,
            ],
            'backups'  => ['keep' => 14],
        ];
    }

    /**
     * Send a form as $user and return the answer with the messages it left
     * for the next page (the page after a redirect would show them).
     *
     * @param array<string, mixed> $post
     * @param array<string, mixed> $settings
     * @return array{0: Response, 1: list<array{type: string, message: string}>}
     */
    private function post(string $path, User $user, array $post = [], array $settings = []): array
    {
        $app = $this->app($user, $settings);
        $response = $this->handle($app, 'POST', $path, $post + [Csrf::FIELD_NAME => $app->csrf()->token()]);

        return [$response, $app->flash()->takeAll()];
    }

    /** @param array<string, mixed> $post */
    private function handle(App $app, string $method, string $path, array $post = []): Response
    {
        return $app->handle(new Request($method, $path, [], $post, [], '', false, ['User-Agent' => self::BROWSER]));
    }

    /** Make a backup of the scratch data straight through the service; returns its name. */
    private function makeBackup(): string
    {
        return $this->app()->backupService()->make()->backup->name;
    }

    /** @return list<string> the names of the backups in the scratch folder, newest first */
    private function backupNames(): array
    {
        return array_map(static fn (Backup $backup): string => $backup->name, $this->app()->backupService()->all());
    }

    /** @return list<array<string, mixed>> the change-log entries about backups */
    private function logged(): array
    {
        return $this->db->fetchAll("SELECT * FROM change_log WHERE entity_type = 'backup' ORDER BY id");
    }

    /** @return array<string, string> every file in the scratch folder with its fingerprint */
    private function everyFile(): array
    {
        $files = [];
        $entries = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->folder, \FilesystemIterator::SKIP_DOTS));
        foreach ($entries as $entry) {
            $files[$entry->getPathname()] = (string) hash_file('sha256', $entry->getPathname());
        }
        ksort($files);

        return $files;
    }

    private function assertContains(string $needle, string $haystack): void
    {
        $this->assertTrue(str_contains($haystack, $needle), "Expected to find '$needle' in: " . substr($haystack, 0, 3000));
    }
}
