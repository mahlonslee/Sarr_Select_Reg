<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests;

use Throwable;

/**
 * Runs one test method for tests/run.php: setUp(), the test, tearDown().
 *
 * Whatever goes wrong in any of the three is this one test's failure, and
 * the run goes on to the next test.
 */
final class TestRunner
{
    /**
     * @param class-string<TestCase> $class
     * @param string                 $method the test method
     * @param string                 $name   the test's name in the report
     * @return string|null what to print in the report, or null when the test passed
     */
    public static function run(string $class, string $method, string $name): ?string
    {
        $test = new $class();
        $failure = null;

        try {
            $test->setUp();
            $test->$method();
        } catch (Throwable $error) {
            $failure = self::describe($error, $name);
        }

        try {
            $test->tearDown();
        } catch (Throwable $error) {
            // After a setUp() that stopped halfway, tearDown() often fails too, for want of
            // what setUp() did not make. The first error is the one to read, so it is kept.
            $failure ??= self::describe($error, $name . ' (in tearDown)');
        }

        return $failure;
    }

    private static function describe(Throwable $error, string $name): string
    {
        if ($error instanceof AssertionFailed) {
            return "FAIL  $name\n      " . $error->getMessage();
        }

        return "ERROR $name\n      " . $error::class . ': ' . $error->getMessage()
            . ' (' . $error->getFile() . ':' . $error->getLine() . ')';
    }
}
