<?php

declare(strict_types=1);

/**
 * Run every test in tests/ (files named *Test.php).
 *
 * Usage (from the project folder):
 *   C:\xampp\php\php.exe tests\run.php
 *
 * Exits with 0 when every test passes, 1 otherwise.
 */

use SarrSelectReg\Tests\AssertionFailed;
use SarrSelectReg\Tests\TestCase;

if (PHP_SAPI !== 'cli') {
    exit('Run this from the command line.');
}

require dirname(__DIR__) . '/bootstrap.php';

$testFiles = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__, FilesystemIterator::SKIP_DOTS));
$passed = 0;
$failures = [];

foreach ($testFiles as $file) {
    if (!str_ends_with($file->getFilename(), 'Test.php')) {
        continue;
    }

    // tests/Core/RouterTest.php -> SarrSelectReg\Tests\Core\RouterTest
    $relative = substr($file->getPathname(), strlen(__DIR__) + 1, -4);
    $class = 'SarrSelectReg\\Tests\\' . str_replace(['/', '\\'], '\\', $relative);

    foreach (get_class_methods($class) as $method) {
        if (!str_starts_with($method, 'test')) {
            continue;
        }

        /** @var TestCase $test */
        $test = new $class();
        $name = $relative . '::' . $method;

        try {
            $test->setUp();
            $test->$method();
            $passed++;
            echo '.';
        } catch (AssertionFailed $failure) {
            $failures[] = "FAIL  $name\n      " . $failure->getMessage();
            echo 'F';
        } catch (Throwable $error) {
            $failures[] = "ERROR $name\n      " . $error::class . ': ' . $error->getMessage()
                . ' (' . $error->getFile() . ':' . $error->getLine() . ')';
            echo 'E';
        } finally {
            $test->tearDown();
        }
    }
}

echo PHP_EOL . PHP_EOL;
foreach ($failures as $failure) {
    echo $failure . PHP_EOL;
}
printf("%d passed, %d failed.%s", $passed, count($failures), PHP_EOL);

exit($failures === [] ? 0 : 1);
