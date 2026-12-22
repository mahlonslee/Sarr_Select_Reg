<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Core;

use SarrSelectReg\Core\Csrf;
use SarrSelectReg\Core\Request;
use SarrSelectReg\Core\Response;
use SarrSelectReg\Crosses\SearchSuggestController;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * Every per-visitor limit counts an IPv6 visitor by network (D204): taking a
 * new address in the same /64 for each request does not get round it. How an
 * address becomes a network is in ClientConnectionTest.
 */
final class VisitorLimitTest extends ControllerTestCase
{
    private const OTHER_NETWORK = '2001:db8:1:3::1';

    public function testSignInFailuresAreCountedByNetwork(): void
    {
        // A different email each time, so only the visitor's own limit (20) is reached.
        for ($i = 1; $i <= 20; $i++) {
            $this->assertFalse($this->isRefused($this->signIn($i, self::addressInNetwork($i))), "Try $i");
        }

        $this->assertTrue($this->isRefused($this->signIn(21, self::addressInNetwork(21))));
        $this->assertFalse($this->isRefused($this->signIn(22, self::OTHER_NETWORK)));
    }

    public function testRegistrationsAreCountedByNetwork(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->assertSame(303, $this->register($i, self::addressInNetwork($i))->status(), "Account $i");
        }

        $refused = $this->register(6, self::addressInNetwork(6));
        $this->assertSame(422, $refused->status());
        $this->assertTrue(str_contains($refused->body(), 'Too many new accounts'));
        $this->assertSame(303, $this->register(7, self::OTHER_NETWORK)->status());
    }

    public function testSearchSuggestionsAreCountedByNetwork(): void
    {
        for ($i = 1; $i <= SearchSuggestController::RATE_LIMIT; $i++) {
            $this->suggest(self::addressInNetwork($i));
        }

        $this->assertSame(429, $this->suggest(self::addressInNetwork(9999))->status());
        $this->assertSame(200, $this->suggest(self::OTHER_NETWORK)->status());
    }

    /** A different address for each $number, all in 2001:db8:1:2::/64. */
    private static function addressInNetwork(int $number): string
    {
        return '2001:db8:1:2::' . dechex($number);
    }

    private function signIn(int $number, string $address): Response
    {
        return $this->sendFrom($address, 'POST', '/sign-in', ['email' => "nobody$number@example.org", 'password' => 'wrong']);
    }

    private function isRefused(Response $response): bool
    {
        return str_contains($response->body(), 'Too many unsuccessful attempts');
    }

    private function register(int $number, string $address): Response
    {
        return $this->sendFrom($address, 'POST', '/register', [
            'display_name' => "Person $number", 'email' => "person$number@example.org",
            'password' => 'a good password', 'password_confirm' => 'a good password',
        ]);
    }

    private function suggest(string $address): Response
    {
        return $this->sendFrom($address, 'GET', '/search/suggest', [], ['q' => 'x']);
    }

    /**
     * A signed-out request from $address, with a valid CSRF token.
     *
     * @param array<string, string> $post
     * @param array<string, string> $query
     */
    private function sendFrom(string $address, string $method, string $path, array $post = [], array $query = []): Response
    {
        $app = $this->app();
        $post[Csrf::FIELD_NAME] = $app->csrf()->token();

        return $app->handle(new Request($method, $path, $query, $post, [], $address, false, ['User-Agent' => self::BROWSER]));
    }
}
