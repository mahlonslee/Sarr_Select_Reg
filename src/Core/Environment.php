<?php

declare(strict_types=1);

namespace SarrSelectReg\Core;

/**
 * Where the site is running: on a development PC or on a public host.
 *
 * Set by 'app.environment' in the config: 'development' (the default, so a
 * PC set up before the setting existed still runs) or 'production'. A public
 * host must set 'production' in its config.local.php.
 *
 * This class is the one place that answers the questions that depend on it:
 *
 *   - May the site start? In production it refuses to start with error
 *     details switched on or with a missing or weak site secret
 *     (assertSafeToStart(), called from bootstrap.php).
 *   - May error details be shown on screen? Never in production.
 *   - May the development tools take effect (the test copy of the database,
 *     its test accounts, the test site, the seed data)? Only on a development
 *     PC that also has 'app.debug' on. Asking for both means a host where
 *     'app.environment' was forgotten is still safe, because 'app.debug' is
 *     off unless someone turns it on.
 */
final class Environment
{
    public const DEVELOPMENT = 'development';
    public const PRODUCTION = 'production';

    private function __construct(
        private readonly string $name,
        private readonly bool $debug,
        private readonly string $secret
    ) {
    }

    public static function fromConfig(Config $config): self
    {
        $name = $config->get('app.environment', self::DEVELOPMENT);

        return new self(
            is_string($name) ? $name : '',
            // Only a real true switches debug on; a mistyped value leaves it off.
            $config->get('app.debug', false) === true,
            (string) $config->get('security.secret', '')
        );
    }

    /** The setting as written, e.g. 'production'. */
    public function name(): string
    {
        return $this->name;
    }

    public function isProduction(): bool
    {
        return $this->name === self::PRODUCTION;
    }

    /** True only on a development PC with 'app.debug' on. */
    public function showsErrorDetails(): bool
    {
        return $this->name === self::DEVELOPMENT && $this->debug;
    }

    /**
     * May the test copy, the test accounts, the test site and the seed data
     * be used here? The same rule as showsErrorDetails(), under its own name
     * so each caller says what it is asking.
     */
    public function allowsDevelopmentTools(): bool
    {
        return $this->name === self::DEVELOPMENT && $this->debug;
    }

    /**
     * Stop a development tool that was started where it must not run.
     *
     * @param string $tool what was started, for the message, e.g. 'tools/test-env.php on'
     * @throws \RuntimeException when allowsDevelopmentTools() is false
     */
    public function assertDevelopmentTools(string $tool): void
    {
        if (!$this->allowsDevelopmentTools()) {
            throw new \RuntimeException(
                $tool . ' is a development tool. It runs only where config/config.local.php has '
                . "'app.environment' => 'development' (or leaves it out) and 'app.debug' => true; "
                . 'never on a public host.'
            );
        }
    }

    /**
     * Everything that makes it unsafe to start the site here; an empty list
     * when it may start. On a development PC only an unknown environment name
     * is a problem, so a PC with no secret yet can still show its pages.
     *
     * @return list<string>
     */
    public function startupProblems(): array
    {
        if (!in_array($this->name, [self::DEVELOPMENT, self::PRODUCTION], true)) {
            // A typing mistake such as 'prod' must not quietly mean "development".
            return ["'app.environment' must be '" . self::DEVELOPMENT . "' or '" . self::PRODUCTION . "'."];
        }
        if (!$this->isProduction()) {
            return [];
        }

        $problems = [];
        if ($this->debug) {
            $problems[] = "'app.debug' is on. A public host must not show error details: set it to false.";
        }
        $weakness = SiteSecret::weakness($this->secret);
        if ($weakness !== null) {
            $problems[] = "'security.secret' is not safe: " . $weakness
                . '. Set a random text of at least ' . SiteSecret::MIN_LENGTH
                . ' characters (see config/config.local.example.php).';
        }

        return $problems;
    }

    /**
     * Refuse to start when startupProblems() finds anything. The message names
     * the settings to change and never contains the secret.
     *
     * @throws \RuntimeException listing every problem
     */
    public function assertSafeToStart(): void
    {
        $problems = $this->startupProblems();
        if ($problems !== []) {
            throw new \RuntimeException(
                'The site will not start with these settings (config/config.local.php): ' . implode(' ', $problems)
            );
        }
    }
}
