<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Core;

use SarrSelectReg\Core\Config;
use SarrSelectReg\Core\Environment;
use SarrSelectReg\Core\SiteSecret;
use SarrSelectReg\Tests\TestCase;

/**
 * The 'app.environment' setting: what a public host must have before the site
 * starts, and where the development tools may take effect (Core\Environment,
 * Core\SiteSecret). The same rules tried on the real tools are in
 * DevelopmentToolsTest.
 */
final class EnvironmentTest extends TestCase
{
    /** A secret of the kind the example file tells a host to make. */
    private const STRONG_SECRET = '4f1c9a7e02bd583166e0a9c4d7b21f35c8e6a0914d7b3f52e1069ac8b4d7f230';

    public function testASiteWithoutTheSettingIsADevelopmentPc(): void
    {
        // A config.local.php written before the setting existed: debug on, a secret, nothing else.
        $environment = Environment::fromConfig(Config::fromArray([
            'app'      => ['debug' => true],
            'security' => ['secret' => self::STRONG_SECRET],
        ]));

        $this->assertSame(Environment::DEVELOPMENT, $environment->name());
        $this->assertFalse($environment->isProduction());
        $this->assertSame([], $environment->startupProblems());
        $this->assertTrue($environment->showsErrorDetails());
        $this->assertTrue($environment->allowsDevelopmentTools());
        $environment->assertSafeToStart(); // does not throw
    }

    public function testADevelopmentPcStartsEvenWithoutASecret(): void
    {
        // Sign-in then refuses on its own (Core\RateLimiter); the pages still show.
        $this->assertSame([], $this->environment('development', false, '')->startupProblems());
    }

    public function testProductionStartsWithDebugOffAndAStrongSecret(): void
    {
        $environment = $this->environment('production', false, self::STRONG_SECRET);

        $this->assertTrue($environment->isProduction());
        $this->assertSame([], $environment->startupProblems());
        $environment->assertSafeToStart(); // does not throw
    }

    public function testProductionRefusesToStartWithDebugOn(): void
    {
        $environment = $this->environment('production', true, self::STRONG_SECRET);

        $this->assertSame(1, count($environment->startupProblems()));
        $problem = $this->assertThrows(\RuntimeException::class, fn () => $environment->assertSafeToStart());
        $this->assertTrue(str_contains($problem->getMessage(), "'app.debug'"));
    }

    public function testProductionRefusesToStartWithAMissingOrWeakSecret(): void
    {
        $weakSecrets = [
            'missing'            => '',
            'one short of 32'    => substr(self::STRONG_SECRET, 0, SiteSecret::MIN_LENGTH - 1),
            'one letter 64 long' => str_repeat('a', 64),
            'a word repeated'    => str_repeat('secret', 8),
        ];

        foreach ($weakSecrets as $what => $secret) {
            $environment = $this->environment('production', false, $secret);
            $problem = $this->assertThrows(\RuntimeException::class, fn () => $environment->assertSafeToStart());
            $this->assertTrue(str_contains($problem->getMessage(), "'security.secret'"), "Secret $what: named in the message.");
            if ($secret !== '') {
                $this->assertFalse(str_contains($problem->getMessage(), $secret), "Secret $what: never shown in the message.");
            }
        }
    }

    public function testProductionReportsEveryProblemAtOnce(): void
    {
        $this->assertSame(2, count($this->environment('production', true, '')->startupProblems()));
    }

    public function testAnUnknownEnvironmentNameStopsTheSite(): void
    {
        // A typing mistake must not quietly count as a development PC, or as production.
        foreach (['prod', 'Production', 'live', ''] as $name) {
            $environment = $this->environment($name, false, self::STRONG_SECRET);

            $this->assertThrows(\RuntimeException::class, fn () => $environment->assertSafeToStart());
            $this->assertFalse($environment->allowsDevelopmentTools(), "No tools for '$name'.");
            $this->assertFalse($environment->showsErrorDetails(), "No error details for '$name'.");
        }
    }

    public function testErrorDetailsAndDevelopmentToolsNeedADevelopmentPcWithDebugOn(): void
    {
        $cases = [
            // environment, debug, allowed?
            ['development', true,  true],
            ['development', false, false],
            ['production',  true,  false],
            ['production',  false, false],
        ];

        foreach ($cases as [$name, $debug, $allowed]) {
            $environment = $this->environment($name, $debug, self::STRONG_SECRET);
            $label = $name . ($debug ? ', debug on' : ', debug off');

            $this->assertSame($allowed, $environment->allowsDevelopmentTools(), "Tools, $label");
            $this->assertSame($allowed, $environment->showsErrorDetails(), "Error details, $label");
            if (!$allowed) {
                $this->assertThrows(\RuntimeException::class, fn () => $environment->assertDevelopmentTools('a tool'));
            }
        }
    }

    public function testDebugIsOnlyOnForARealTrue(): void
    {
        // 'true' typed as text, or 1, does not switch error details on.
        foreach (['true', 1, 'yes'] as $value) {
            $environment = Environment::fromConfig(Config::fromArray(['app' => ['debug' => $value]]));
            $this->assertFalse($environment->showsErrorDetails());
        }
    }

    public function testTheSecretRuleForHashesIsLengthOnly(): void
    {
        // What a development PC needs before an address is hashed: unchanged by the stricter start-up rule.
        SiteSecret::assertLongEnough(str_repeat('z', SiteSecret::MIN_LENGTH)); // does not throw
        $this->assertThrows(\RuntimeException::class, fn () => SiteSecret::assertLongEnough(''));
        $this->assertSame(null, SiteSecret::weakness(self::STRONG_SECRET));
        $this->assertSame(null, SiteSecret::weakness(self::TEST_SECRET));
    }

    private function environment(string $name, bool $debug, string $secret): Environment
    {
        return Environment::fromConfig(Config::fromArray([
            'app'      => ['environment' => $name, 'debug' => $debug],
            'security' => ['secret' => $secret],
        ]));
    }
}
