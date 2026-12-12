<?php

declare(strict_types=1);

namespace SarrSelectReg\Core;

/**
 * Read-only access to the site settings in config/config.php
 * (and config/config.local.php, which overrides it).
 *
 * Values are read with "dot" keys: $config->get('app.base_url').
 */
final class Config
{
    /**
     * Files laid on top of config.php, in this order; later files win.
     *
     * config.local.php holds the settings for one computer or host.
     * test-env.local.php exists only while the test copy of the database is in use;
     * tools/test-env.php writes and removes it, so it is never edited by hand.
     * test-site.local.php is the same for the test site that runs beside the real
     * one; it is read only for a request or command marked as the test site's
     * (TestEnvironment::forTestSite()), so the real site never sees it.
     * Neither test file is read except on a development PC with app.debug on
     * (Environment::allowsDevelopmentTools()).
     */
    private const OVERRIDE_FILES = [
        'config.local.php',
        TestEnvironment::OVERRIDE_FILE,
        TestEnvironment::SITE_OVERRIDE_FILE,
    ];

    /** The override files that belong to the test copy; left out when the real settings are wanted. */
    private const TEST_FILES = [TestEnvironment::OVERRIDE_FILE, TestEnvironment::SITE_OVERRIDE_FILE];

    /** @param array<string, mixed> $values */
    private function __construct(private readonly array $values)
    {
    }

    /**
     * Load config.php from a folder, then lay each override file that exists on top.
     *
     * When the command or request is marked as the test site's
     * (TestEnvironment::forTestSite()) on a development PC, a test copy must be
     * switched on ("beside" or "on"); otherwise it refuses rather than hand back
     * the real settings, so a tool meant for the copy never reaches the real
     * database by mistake. With $withTestEnvironment false the real settings are
     * asked for, so there is nothing to refuse.
     *
     * @param bool $withTestEnvironment false to ignore the test-copy overrides, so the
     *                                  real settings can be read while the copy is in use
     * @throws TestSiteNotOnException when marked as the test site's but no test copy is on
     */
    public static function load(string $configFolder, bool $withTestEnvironment = true): self
    {
        $values = require $configFolder . '/config.php';
        $testFileRead = false;

        foreach (self::OVERRIDE_FILES as $fileName) {
            if (!$withTestEnvironment && in_array($fileName, self::TEST_FILES, true)) {
                continue;
            }
            if ($fileName === TestEnvironment::SITE_OVERRIDE_FILE && !TestEnvironment::forTestSite()) {
                continue;
            }
            // The test copy is for a development PC only. Anywhere else its
            // files are not read, so one left behind on a public host (or the
            // test site's variable set there) cannot move the site off its
            // real database. config.local.php is always read before the test
            // files, so the answer is known by the time one is reached.
            if (in_array($fileName, self::TEST_FILES, true)
                && !Environment::fromConfig(new self($values))->allowsDevelopmentTools()
            ) {
                continue;
            }
            $file = $configFolder . '/' . $fileName;
            if (is_file($file)) {
                $values = array_replace_recursive($values, require $file);
                $testFileRead = $testFileRead || in_array($fileName, self::TEST_FILES, true);
            }
        }

        // Marked as the test site's, but no copy is on: refuse, never fall back to the
        // real database. Not on a public host, where the test files are never read.
        if ($withTestEnvironment
            && !$testFileRead
            && TestEnvironment::forTestSite()
            && Environment::fromConfig(new self($values))->allowsDevelopmentTools()
        ) {
            throw TestSiteNotOnException::create();
        }

        return new self($values);
    }

    /**
     * A copy of this Config with some values replaced, e.g. ['database' => ['path' => '...']].
     *
     * @param array<string, mixed> $overrides
     */
    public function with(array $overrides): self
    {
        return new self(array_replace_recursive($this->values, $overrides));
    }

    /**
     * Build a Config directly from an array (used by tests).
     *
     * @param array<string, mixed> $values
     */
    public static function fromArray(array $values): self
    {
        return new self($values);
    }

    /**
     * Get a setting by dot key, e.g. 'database.path'. Returns $default when missing.
     */
    public function get(string $key, mixed $default = null): mixed
    {
        $value = $this->values;

        foreach (explode('.', $key) as $part) {
            if (!is_array($value) || !array_key_exists($part, $value)) {
                return $default;
            }
            $value = $value[$part];
        }

        return $value;
    }

    /**
     * Get a setting that must exist. Use for values the site cannot run without.
     *
     * @throws \RuntimeException when the setting is missing
     */
    public function require(string $key): mixed
    {
        $value = $this->get($key);
        if ($value === null) {
            throw new \RuntimeException("Missing required setting '$key' in config/config.php.");
        }

        return $value;
    }
}
