<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Admin;

use SarrSelectReg\Core\Router;
use SarrSelectReg\Fields\RecordType;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * Every address under /admin refuses everyone except Admins, checked through
 * App::handle() so the controllers' own checks are tested (the services check
 * again, and have their own tests).
 *
 * The addresses are read from config/routes.php, so a new admin route is
 * covered as soon as it is added.
 */
final class AdminRoutesAccessTest extends ControllerTestCase
{
    public function setUp(): void
    {
        parent::setUp();

        // A list, a choice and a field, each with id 1, so every {id} address
        // names something real: a missing permission check would then change
        // or show it, instead of hiding behind "not found".
        [$list] = $this->makeList('Species', ['flava']);
        $this->makeField(RecordType::Plant, 'Species', 'dropdown', ['option_list_id' => $list->id]);
    }

    public function testGrowersAndModeratorsAreRefusedOnEveryAdminRoute(): void
    {
        $before = $this->changeLogCount();

        foreach ($this->adminRoutes() as [$method, $path]) {
            foreach ([$this->grower, $this->moderator] as $user) {
                $status = $this->send($method, $path, $user)->status();
                $this->assertSame(403, $status, "$method $path as {$user->role->value}");
            }
        }

        $this->assertSame($before, $this->changeLogCount(), 'Nothing was changed.');
    }

    public function testSignedOutVisitorsAreSentToSignInOnEveryAdminRoute(): void
    {
        $before = $this->changeLogCount();

        foreach ($this->adminRoutes() as [$method, $path]) {
            // After a POST there is no page worth returning to, so "next" is the home page.
            $next = $method === 'POST' ? '/' : $path;
            $this->assertRedirect($this->send($method, $path), '/sign-in?' . http_build_query(['next' => $next]), "$method $path");
        }

        $this->assertSame($before, $this->changeLogCount(), 'Nothing was changed.');
    }

    /** Shows the addresses built here are real pages, so a 403 above means "refused", not "broken". */
    public function testAdminsCanOpenEveryAdminPage(): void
    {
        foreach ($this->adminRoutes() as [$method, $path]) {
            if ($method === 'GET') {
                $this->assertSame(200, $this->send('GET', $path, $this->admin)->status(), "GET $path as admin");
            }
        }
    }

    /**
     * Every /admin route with its placeholders filled in.
     *
     * @return list<array{0: string, 1: string}> method and path
     */
    private function adminRoutes(): array
    {
        $router = new Router();
        (require dirname(__DIR__, 2) . '/config/routes.php')($router);

        $routes = [];
        foreach ($router->routes() as $route) {
            if ($route['pattern'] !== '/admin' && !str_starts_with($route['pattern'], '/admin/')) {
                continue;
            }
            $path = strtr($route['pattern'], ['{id}' => '1', '{type}' => RecordType::Plant->slug()]);
            $this->assertFalse(str_contains($path, '{'), "Fill in the placeholder in {$route['pattern']} for this test.");
            $routes[] = [$route['method'], $path];
        }
        $this->assertTrue(count($routes) >= 30, 'The admin routes were found in config/routes.php.');

        return $routes;
    }

    private function changeLogCount(): int
    {
        return (int) $this->db->fetchValue('SELECT COUNT(*) FROM change_log');
    }
}
