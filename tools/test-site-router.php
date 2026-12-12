<?php

declare(strict_types=1);

/**
 * Router for the test site: the copy of the site that runs beside the real one.
 *
 * Not run by hand. "tools\test-env.php serve" starts PHP's own web server with
 * this file as its router, and every request to the test site's address comes
 * through here. It does what public/.htaccess does for Apache, and one thing
 * more: it marks the request as the test site's, so Config::load() reads
 * config/test-site.local.php and the request uses the test copy of the database.
 *
 * If that file is not there (the test site was switched off while this server
 * was still running) every page is refused. Without the check the request would
 * fall through to the real database. For the same reason every page is refused
 * when the loaded settings are not the test copy's, which is the case anywhere
 * but a development PC with 'app.debug' on (Core\Environment).
 *
 * How the test copy works: SarrSelectReg\Core\TestEnvironment.
 */

if (PHP_SAPI !== 'cli-server') {
    exit('Not run by hand. Use: php tools/test-env.php serve');
}

$projectRoot = dirname(__DIR__);
$path = rawurldecode((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH));

// Real files in public/ (CSS, JavaScript, images) are served as they are:
// returning false tells PHP's web server to send the file itself. Not PHP
// files, and not settings files such as .htaccess and .user.ini.
$isPrivate = str_starts_with(basename($path), '.') || strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'php';
if ($path !== '/' && !$isPrivate && is_file($projectRoot . '/public' . $path)) {
    return false;
}

// The file name is TestEnvironment::SITE_OVERRIDE_FILE; the class is not loaded yet.
if (!is_file($projectRoot . '/config/test-site.local.php')) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    exit('The test site is switched off. Run "php tools/test-env.php beside" to switch it on.');
}

// The variable is TestEnvironment::SITE_VARIABLE.
putenv('SARRREG_TEST_SITE=1');

// From here on it does what public/index.php does, with one check first.
/** @var \SarrSelectReg\Core\App $app */
$app = require $projectRoot . '/bootstrap.php';

// The settings must really be the test copy's. They are not when this is not a
// development PC with 'app.debug' on: Config::load() then leaves the test
// site's file out, and the request would be answered from the real database.
if ($app->config()->get('app.test_copy') !== true) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    exit("The test site runs only on a development PC with 'app.debug' on. Nothing was read or changed.");
}

$app->run();
