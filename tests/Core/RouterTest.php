<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Core;

use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\Router;
use SarrSelectReg\Tests\TestCase;

final class RouterTest extends TestCase
{
    private Router $router;

    public function setUp(): void
    {
        $this->router = new Router();
        $this->router->get('/', ['HomeController', 'index']);
        $this->router->get('/growouts/{code}', ['GrowoutController', 'show']);
        $this->router->post('/growouts/{code}', ['GrowoutController', 'update']);
    }

    public function testMatchesAFixedPath(): void
    {
        $match = $this->router->match('GET', '/');

        $this->assertSame(['HomeController', 'index'], $match['handler']);
        $this->assertSame([], $match['params']);
    }

    public function testCapturesNamedParameters(): void
    {
        $match = $this->router->match('GET', '/growouts/GO-000004');

        $this->assertSame(['GrowoutController', 'show'], $match['handler']);
        $this->assertSame(['code' => 'GO-000004'], $match['params']);
    }

    public function testChoosesTheRouteForTheRequestMethod(): void
    {
        $match = $this->router->match('POST', '/growouts/GO-000004');

        $this->assertSame(['GrowoutController', 'update'], $match['handler']);
    }

    public function testHeadIsAnsweredByGetRoutes(): void
    {
        $match = $this->router->match('HEAD', '/');

        $this->assertSame(['HomeController', 'index'], $match['handler']);
    }

    public function testUnknownPathIs404(): void
    {
        $error = $this->assertThrows(HttpException::class, fn () => $this->router->match('GET', '/nowhere'));

        $this->assertSame(404, $error->status());
    }

    public function testAPathFollowedByALineBreakIs404(): void
    {
        // An address ending in %0A arrives as a path with a line break after it.
        $this->router->get('/plants', ['PlantController', 'index']);

        $error = $this->assertThrows(HttpException::class, fn () => $this->router->match('GET', "/plants\n"));

        $this->assertSame(404, $error->status());
    }

    public function testAParameterNeverSpansTwoSegments(): void
    {
        $error = $this->assertThrows(HttpException::class, fn () => $this->router->match('GET', '/growouts/a/b'));

        $this->assertSame(404, $error->status());
    }

    public function testWrongMethodIs405WithAllowHeader(): void
    {
        $this->router->post('/only-post', ['X', 'y']);

        $error = $this->assertThrows(HttpException::class, fn () => $this->router->match('GET', '/only-post'));

        $this->assertSame(405, $error->status());
        $this->assertSame(['Allow' => 'POST'], $error->headers());
    }

    public function testRefusesBadlyNamedPlaceholders(): void
    {
        $this->assertThrows(\InvalidArgumentException::class, fn () => $this->router->post('/growouts/{code}/losses/{lossId}', ['X', 'y']));

        $this->router->post('/growouts/{code}/losses/{loss_id}', ['X', 'y']);
        $this->assertSame(['code' => 'GO-1', 'loss_id' => '7'], $this->router->match('POST', '/growouts/GO-1/losses/7')['params']);
    }
}
