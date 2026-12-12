<?php

declare(strict_types=1);

namespace SarrSelectReg\Core;

/**
 * Matches a request's method and path to a controller method.
 *
 * Routes are declared in config/routes.php, for example:
 *   $router->get('/growouts/{code}', [GrowoutController::class, 'show']);
 *
 * A {name} part matches one path segment (anything except "/") and is
 * returned in the match's 'params' array.
 */
final class Router
{
    /**
     * Registered routes, in the order they were added.
     *
     * @var list<array{method: string, pattern: string, regex: string, handler: array{0: class-string, 1: string}}>
     */
    private array $routes = [];

    /** @param array{0: class-string, 1: string} $handler */
    public function get(string $pattern, array $handler): void
    {
        $this->add('GET', $pattern, $handler);
    }

    /** @param array{0: class-string, 1: string} $handler */
    public function post(string $pattern, array $handler): void
    {
        $this->add('POST', $pattern, $handler);
    }

    /** @param array{0: class-string, 1: string} $handler */
    public function add(string $method, string $pattern, array $handler): void
    {
        $this->routes[] = [
            'method'  => strtoupper($method),
            'pattern' => $pattern,
            'regex'   => self::compile($pattern),
            'handler' => $handler,
        ];
    }

    /**
     * Every registered route, in the order added. For checks that must cover
     * all routes (for example "every admin address refuses non-Admins").
     *
     * @return list<array{method: string, pattern: string}>
     */
    public function routes(): array
    {
        return array_map(
            static fn (array $route): array => ['method' => $route['method'], 'pattern' => $route['pattern']],
            $this->routes
        );
    }

    /**
     * Find the route for a request.
     *
     * HEAD requests are answered by GET routes, as the HTTP standard expects.
     *
     * @return array{handler: array{0: class-string, 1: string}, params: array<string, string>}
     * @throws HttpException 404 when no path matches, 405 when the path matches another method
     */
    public function match(string $method, string $path): array
    {
        $method = $method === 'HEAD' ? 'GET' : strtoupper($method);
        $allowedMethods = [];

        foreach ($this->routes as $route) {
            if (!preg_match($route['regex'], $path, $matches)) {
                continue;
            }

            if ($route['method'] !== $method) {
                $allowedMethods[] = $route['method'];
                continue;
            }

            $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);

            return ['handler' => $route['handler'], 'params' => $params];
        }

        if ($allowedMethods !== []) {
            throw HttpException::methodNotAllowed(array_values(array_unique($allowedMethods)));
        }

        throw HttpException::notFound();
    }

    /**
     * Turn '/plants/{code}' into the regex '#\A/plants/(?P<code>[^/]+)\z#'.
     */
    private static function compile(string $pattern): string
    {
        $parts = preg_split('/(\{[a-z_]+\})/', $pattern, -1, PREG_SPLIT_DELIM_CAPTURE);
        $regex = '';

        foreach ($parts as $part) {
            if (preg_match('/\A\{([a-z_]+)\}\z/', $part, $name)) {
                $regex .= '(?P<' . $name[1] . '>[^/]+)';
            } elseif (str_contains($part, '{') || str_contains($part, '}')) {
                // Otherwise a name such as {lossId} would be matched as literal text and never match.
                throw new \InvalidArgumentException("Route '$pattern': placeholder names may use only a-z and _, e.g. {loss_id}.");
            } else {
                $regex .= preg_quote($part, '#');
            }
        }

        return '#\A' . $regex . '\z#';
    }
}
