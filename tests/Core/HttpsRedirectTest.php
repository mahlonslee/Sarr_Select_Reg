<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Core;

use SarrSelectReg\Core\Config;
use SarrSelectReg\Core\HttpsRedirect;
use SarrSelectReg\Tests\TestCase;

/**
 * The redirect from http:// to https:// (Core\HttpsRedirect, D179): off unless
 * 'security.redirect_to_https' is true, and pointing only at 'app.public_url'.
 */
final class HttpsRedirectTest extends TestCase
{
    private const SITE = 'https://registry.example.org';

    // --- Off unless switched on ---

    public function testOffByDefaultNothingIsRedirected(): void
    {
        $this->assertSame(null, HttpsRedirect::fromConfig(Config::fromArray([]))->responseFor(false, '/plants'));
        $this->assertSame([], HttpsRedirect::settingProblems(Config::fromArray([])));
    }

    public function testTheSiteDefaultsLeaveItOff(): void
    {
        // config.php alone: a PC's own config.local.php is not what is being checked.
        $config = Config::fromArray(require dirname(__DIR__, 2) . '/config/config.php');

        $this->assertSame(null, HttpsRedirect::fromConfig($config)->responseFor(false, '/'));
    }

    public function testOnlyARealTrueSwitchesItOn(): void
    {
        foreach ([1, 'true', 'yes'] as $setting) {
            $config = $this->config($setting);
            $this->assertSame(null, HttpsRedirect::fromConfig($config)->responseFor(false, '/'), var_export($setting, true));
            $this->assertSame(1, count(HttpsRedirect::settingProblems($config)), 'Refused: ' . var_export($setting, true));
        }
    }

    // --- When on ---

    public function testAPlainHttpVisitorIsSentToTheSamePageOverHttps(): void
    {
        $response = HttpsRedirect::fromConfig($this->config(true))->responseFor(false, '/Sarr_Select_Reg/plants?page=2&sort=name');

        $this->assertSame(301, $response?->status());
        $this->assertSame(self::SITE . '/Sarr_Select_Reg/plants?page=2&sort=name', $response?->header('Location'));
    }

    public function testAVisitorOnHttpsIsServedAsUsual(): void
    {
        $this->assertSame(null, HttpsRedirect::fromConfig($this->config(true))->responseFor(true, '/plants'));
    }

    public function testATrailingSlashOnThePublicAddressIsNotDoubled(): void
    {
        $config = $this->config(true, self::SITE . '/');

        $this->assertSame([], HttpsRedirect::settingProblems($config));
        $this->assertSame(self::SITE . '/about', HttpsRedirect::fromConfig($config)->responseFor(false, '/about')?->header('Location'));
    }

    public function testAnOddRequestAddressGoesToTheHomePage(): void
    {
        $redirect = HttpsRedirect::fromConfig($this->config(true));

        foreach (['', 'plants', 'http://elsewhere.example/', "/plants\r\nSet-Cookie: x=1", '/a b'] as $uri) {
            $this->assertSame(self::SITE . '/', $redirect->responseFor(false, $uri)?->header('Location'), var_export($uri, true));
        }
    }

    public function testTheAddressAlwaysStaysOnTheSite(): void
    {
        // A path that starts with two slashes is still a path on the site's own host.
        $location = HttpsRedirect::fromConfig($this->config(true))->responseFor(false, '//elsewhere.example/')?->header('Location');

        $this->assertSame(self::SITE . '//elsewhere.example/', $location);
        $this->assertSame('registry.example.org', parse_url((string) $location, PHP_URL_HOST));
    }

    // --- Switched on, the public address must be the site's https:// address ---

    public function testOnWithAUsablePublicAddressHasNoProblems(): void
    {
        foreach ([self::SITE, 'https://registry.example.org:8443', 'HTTPS://registry.example.org'] as $url) {
            $this->assertSame([], HttpsRedirect::settingProblems($this->config(true, $url)), $url);
        }
    }

    public function testOnWithoutAUsablePublicAddressIsAProblem(): void
    {
        $bad = ['', 'http://registry.example.org', 'registry.example.org', 'https://', 'https://registry.example.org/Sarr_Select_Reg',
            'https://registry.example.org?x=1', 'https://user@registry.example.org'];
        foreach ($bad as $url) {
            $problems = HttpsRedirect::settingProblems($this->config(true, $url));
            $this->assertSame(1, count($problems), $url);
            $this->assertTrue(str_contains($problems[0], "'app.public_url'"), 'Names the setting: ' . $url);
        }
    }

    public function testOffThePublicAddressIsNotChecked(): void
    {
        $this->assertSame([], HttpsRedirect::settingProblems($this->config(false, 'http://registry.example.org')));
    }

    private function config(mixed $redirect, string $publicUrl = self::SITE): Config
    {
        return Config::fromArray([
            'app'      => ['public_url' => $publicUrl],
            'security' => ['redirect_to_https' => $redirect],
        ]);
    }
}
