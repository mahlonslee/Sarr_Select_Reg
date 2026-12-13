<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Crosses;

use SarrSelectReg\Core\App;
use SarrSelectReg\Core\Config;
use SarrSelectReg\Core\Csrf;
use SarrSelectReg\Core\Request;
use SarrSelectReg\Core\Response;
use SarrSelectReg\Core\Session;
use SarrSelectReg\Crosses\DirectionalCross;
use SarrSelectReg\Crosses\Growout;
use SarrSelectReg\Crosses\GrowoutService;
use SarrSelectReg\Crosses\SeedCross;
use SarrSelectReg\Crosses\SeedCrossService;
use SarrSelectReg\Tests\Fields\FieldsTestCase;
use SarrSelectReg\Users\Role;
use SarrSelectReg\Users\User;
use SarrSelectReg\Users\UserRepository;

/**
 * Shared set-up for tests that send whole requests through App::handle():
 * the in-memory database, a signed-in user, a valid CSRF token, and one
 * sample Directional Cross > Seed Cross > Growout made by $grower.
 *
 * Each request gets a fresh App that uses the migrated test database and an
 * in-memory session (Session::inMemory) holding only the signed-in user's id;
 * send() adds a valid CSRF token. No real PHP session is started, because the
 * test runner has already printed output by then.
 */
abstract class ControllerTestCase extends FieldsTestCase
{
    protected User $otherGrower;
    protected User $moderator;
    protected DirectionalCross $cross;
    protected SeedCross $seedCross;
    protected Growout $growout;

    /** The browser name send() gives every request: an ordinary browser's, not a bot's. */
    protected const BROWSER = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:140.0) Gecko/20100101 Firefox/140.0';

    public function setUp(): void
    {
        parent::setUp();

        $users = new UserRepository($this->db);
        $this->otherGrower = $users->findById($users->create('Olive Other', 'olive@example.org', self::unusedPasswordHash(), Role::Grower));
        $this->moderator = $users->findById($users->create('Mo Moderator', 'mo@example.org', self::unusedPasswordHash(), Role::Moderator));

        // Built through the services, as the site does, so the rows are always valid.
        $this->cross = $this->app()->directionalCrossService()->create(
            $this->grower,
            ['pod_parent' => 'S. flava', 'pollen_parent' => 'S. purpurea'],
            []
        );
        $this->seedCross = $this->app()->seedCrossService()->create($this->grower, $this->cross, [
            'made_by' => SeedCrossService::MADE_BY_MEMBER, 'cross_date' => ['year' => '2025'],
        ], []);
        $this->growout = $this->app()->growoutService()->create($this->grower, $this->seedCross, [
            'grower' => GrowoutService::GROWER_MEMBER, 'sown_date' => ['year' => '2026'],
            'seeds_sown' => '20', 'germinated' => '10',
        ], []);
    }

    /** Delete the photo files a test uploaded. */
    public function tearDown(): void
    {
        foreach (glob(self::photoFolder() . '/*.jpg') ?: [] as $file) {
            unlink($file);
        }
        if (is_dir(self::photoFolder())) {
            rmdir(self::photoFolder());
        }
        parent::tearDown();
    }

    /** Where test uploads are kept: a folder of this test run's own, outside the project. */
    protected static function photoFolder(): string
    {
        return sys_get_temp_dir() . '/sarrreg-test-photos-' . getmypid();
    }

    /**
     * Send a request through App::handle() and return the Response.
     *
     * @param array<string, mixed> $post  form values; a valid CSRF token is added to every POST
     * @param array<string, mixed> $query values after the ? in the address
     * @param array<string, mixed> $files uploaded files, shaped as PHP's $_FILES
     * @param array<string, string> $headers request headers by name; a browser's name (User-Agent)
     *                                       is added unless one is given, as every real browser sends
     *                                       one and a request without is taken for a script (D135)
     */
    protected function send(
        string $method,
        string $path,
        ?User $user = null,
        array $post = [],
        array $query = [],
        bool $withCsrf = true,
        array $files = [],
        array $headers = []
    ): Response {
        $app = $this->app($user);

        if ($method === 'POST' && $withCsrf) {
            $post[Csrf::FIELD_NAME] = $app->csrf()->token();
        }

        return $app->handle(new Request($method, $path, $query, $post, $files, '', false, $headers + ['User-Agent' => self::BROWSER]));
    }

    /**
     * Send a request in a session that lasts from one request to the next, as
     * a browser's does (send() starts a new one each time).
     *
     * @param array<string, mixed> $post
     */
    protected function sendWith(Session $session, string $method, string $path, array $post = []): Response
    {
        $app = new App($this->app()->config(), $this->db, $session);
        if ($method === 'POST') {
            $post[Csrf::FIELD_NAME] = $app->csrf()->token();
        } else {
            $post = [];
        }

        return $app->handle(new Request($method, $path, [], $post, [], '', false, ['User-Agent' => self::BROWSER]));
    }

    /**
     * A fresh App on the test database, with $user signed in (or nobody).
     *
     * @param array<string, mixed> $settings further parts of the configuration, by their top-level
     *                                       name (e.g. 'review'), for a test of a setting
     */
    protected function app(?User $user = null, array $settings = []): App
    {
        $config = Config::fromArray($settings + [
            'app'      => [
                'name' => 'Test site', 'base_url' => '', 'debug' => false, 'timezone' => 'UTC',
                'display_timezone' => 'America/Los_Angeles',
            ],
            'paths'    => [
                'templates' => dirname(__DIR__, 2) . '/templates',
                'public'    => dirname(__DIR__, 2) . '/public',
                'photos'    => self::photoFolder(),
                // Never made: the tests of the Backups page bring their own folder.
                'backups'   => sys_get_temp_dir() . '/sarrreg-test-backups-' . getmypid(),
            ],
            'database' => ['path' => ':memory:'],
            'security' => ['secret' => self::TEST_SECRET],
            'session'  => ['cookie_name' => 'sarrreg_test_session'],
        ]);

        return new App($config, $this->db, Session::inMemory($user === null ? [] : ['user_id' => $user->id]));
    }

    /** Check for a "see other" redirect (the site's post/redirect/get answer) to $location. */
    /**
     * A Moderator changing someone else's record through its edit form must
     * give a reason, which is kept in the change log; the record's own member
     * is not asked for one (D61). Ends with the change saved.
     *
     * @param string               $path       the record's address, e.g. /crosses/DC-000001
     * @param User                 $owner      who added the record
     * @param array<string, mixed> $change     form values that change something
     * @param string               $entityType the record's name in the change log
     */
    protected function assertModeratorMustGiveAReason(string $path, User $owner, array $change, string $entityType): void
    {
        $edit = $path . '/edit';
        $this->assertFalse(str_contains($this->send('GET', $edit, $owner)->body(), 'name="reason"'), "$path: its own member is not asked.");
        $this->assertTrue(str_contains($this->send('GET', $edit, $this->moderator)->body(), 'name="reason"'), "$path: a Moderator is asked.");

        $refused = $this->send('POST', $edit, $this->moderator, $change);
        $this->assertSame(422, $refused->status(), "$path: no reason, no change.");
        $this->assertTrue(str_contains($refused->body(), 'Say why you are changing this.'), $path);
        $logged = "SELECT note FROM change_log WHERE entity_type = ? AND action = 'moderator_edit'";
        $this->assertSame([], $this->db->fetchAll($logged, [$entityType]), $path);

        $this->assertRedirect($this->send('POST', $edit, $this->moderator, $change + ['reason' => 'Corrected after a report']), $path);
        $this->assertSame([['note' => 'Corrected after a report']], $this->db->fetchAll($logged, [$entityType]), $path);
    }

    protected function assertRedirect(Response $response, string $location, string $message = ''): void
    {
        $this->assertSame(303, $response->status(), $message . ' status');
        $this->assertSame($location, $response->header('Location'), $message . ' location');
    }
}
