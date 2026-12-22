<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests;

use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\Migrator;

/**
 * Base class for tests. A deliberately tiny alternative to PHPUnit, so the
 * tests run with nothing installed (tests/run.php).
 *
 * Every public method whose name starts with "test" is run. A test passes
 * when it finishes without an assertion failing.
 */
abstract class TestCase
{
    /** Stands in for the site secret ('security.secret') in tests. Not used anywhere real. */
    protected const TEST_SECRET = 'test-only-secret-0123456789abcdef';

    /** Runs before each test method. Override to build fresh objects. */
    public function setUp(): void
    {
    }

    /** Runs after each test method, even a failed one. Override to clean up. */
    public function tearDown(): void
    {
    }

    /**
     * A new, empty in-memory database with every real migration applied.
     * Each test gets its own, so tests never affect each other or the real data.
     */
    protected function freshDatabase(): Database
    {
        $db = new Database(':memory:');
        (new Migrator($db, dirname(__DIR__) . '/database/migrations'))->migrate();

        return $db;
    }

    /**
     * A password hash for test accounts whose password is never checked.
     * Made once at the lowest cost: a real hash takes about a fifth of a
     * second, which adds up over hundreds of test set-ups.
     */
    protected static function unusedPasswordHash(): string
    {
        static $hash = null;

        return $hash ??= password_hash('x', PASSWORD_BCRYPT, ['cost' => 4]);
    }

    protected function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        if ($expected !== $actual) {
            $this->fail(sprintf(
                "%sExpected %s, got %s.",
                $message === '' ? '' : $message . ': ',
                var_export($expected, true),
                var_export($actual, true)
            ));
        }
    }

    protected function assertTrue(bool $condition, string $message = 'Expected true.'): void
    {
        if (!$condition) {
            $this->fail($message);
        }
    }

    protected function assertFalse(bool $condition, string $message = 'Expected false.'): void
    {
        if ($condition) {
            $this->fail($message);
        }
    }

    /**
     * Check that $code throws an exception of class $expectedClass.
     * Returns the exception so the test can check more about it.
     *
     * @template T of \Throwable
     * @param class-string<T> $expectedClass
     * @param string          $message what was being checked, put in front of a failure
     * @return T
     */
    protected function assertThrows(string $expectedClass, callable $code, string $message = ''): \Throwable
    {
        $about = $message === '' ? '' : $message . ': ';

        try {
            $code();
        } catch (\Throwable $error) {
            if ($error instanceof $expectedClass) {
                return $error;
            }
            $this->fail("{$about}Expected $expectedClass, but " . $error::class . ' was thrown: ' . $error->getMessage());
        }

        $this->fail("{$about}Expected $expectedClass to be thrown, but nothing was thrown.");
    }

    protected function fail(string $message): never
    {
        throw new AssertionFailed($message);
    }
}
