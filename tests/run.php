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

use SarrSelectReg\Tests\TestRunner;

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

        $failure = TestRunner::run($class, $method, $relative . '::' . $method);
        if ($failure === null) {
            $passed++;
            echo '.';
        } else {
            $failures[] = $failure;
            echo $failure[0]; // F for a failed check, E for an error
        }
    }
}

echo PHP_EOL . PHP_EOL;
foreach ($failures as $failure) {
    echo $failure . PHP_EOL;
}
printf("%d passed, %d failed.%s", $passed, count($failures), PHP_EOL);

exit($failures === [] ? 0 : 1);
