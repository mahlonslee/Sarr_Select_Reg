<?php

declare(strict_types=1);

/**
 * Bootstrap: the one file every entry point loads first.
 *
 * It registers the class autoloader, loads configuration, installs error
 * handling, checks that the settings are safe for where the site is running
 * (Core\Environment), and returns a ready-to-use App object. It is used by:
 *   - public/index.php  (web requests)
 *   - tools/*.php       (command-line scripts)
 *   - tests/run.php     (the test runner)
 */

use SarrSelectReg\Core\App;
use SarrSelectReg\Core\Config;
use SarrSelectReg\Core\Environment;
use SarrSelectReg\Core\ErrorHandler;
use SarrSelectReg\Core\TestSiteNotOnException;

/**
 * Class autoloader (PSR-4 style).
 *
 * A class name maps directly to a file path, so a developer can always find
 * a class by its name:
 *   SarrSelectReg\Core\Router        -> src/Core/Router.php
 *   SarrSelectReg\Tests\Core\XTest   -> tests/Core/XTest.php
 */
spl_autoload_register(static function (string $class): void {
    $namespaceFolders = [
        'SarrSelectReg\\Tests\\' => __DIR__ . '/tests/',
        'SarrSelectReg\\'        => __DIR__ . '/src/',
    ];

    foreach ($namespaceFolders as $prefix => $folder) {
        if (str_starts_with($class, $prefix)) {
            $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
            $file = $folder . $relative . '.php';
            if (is_file($file)) {
                require $file;
            }
            return;
        }
    }
});

try {
    $config = Config::load(__DIR__ . '/config');
} catch (TestSiteNotOnException $refusal) {
    // SARRREG_TEST_SITE=1 but no test copy is on. Stop before any database is
    // opened, so a tool meant for the copy never changes the real data.
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, 'Refused: ' . $refusal->getMessage() . PHP_EOL);
        exit(1);
    }
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    exit('The test site is switched off. Nothing was read or changed.');
}

ErrorHandler::register($config);

// A public host with unsafe settings (error details on, or a missing or weak
// site secret) stops here: logged, and shown as the plain error page.
Environment::fromConfig($config)->assertSafeToStart();

return new App($config);
