<?php

declare(strict_types=1);

/**
 * Switch the site between the real database and a throw-away test copy.
 *
 * Usage (from the project folder):
 *   C:\xampp\php\php.exe tools\test-env.php on       copy the real database, add test accounts, use the copy
 *   C:\xampp\php\php.exe tools\test-env.php beside   the same copy, but for a test site at a second address;
 *                                                    the site itself stays on the real database
 *   C:\xampp\php\php.exe tools\test-env.php serve    run the test site (after "beside"); Ctrl+C stops it
 *   C:\xampp\php\php.exe tools\test-env.php off      go back to the real database, delete the copy
 *   C:\xampp\php\php.exe tools\test-env.php status   say which database the site is using
 *
 * "on" and "beside" make these test accounts in the copy only (passwords in
 * storage/test-accounts.txt): Test Admin, Test Moderator, Test Grower A,
 * Test Grower B, Test Blocked Grower. Every page that uses the copy shows a
 * "Test copy" banner.
 *
 * Use "beside" when the real site must stay usable while testing: the test site
 * is at http://localhost:8081/ and the real one where it always is. "serve" runs
 * PHP's own web server for it, which answers one request at a time: enough for
 * checking pages, not a measure of speed under load.
 *
 * The real database is only read (to copy it). Always run "off" when testing is
 * finished, even if a test failed, and stop "serve". How it works:
 * SarrSelectReg\Core\TestEnvironment.
 *
 * A development tool: "on", "beside" and "serve" are refused unless this is a
 * development PC with 'app.debug' on (Core\Environment), so never on a public host.
 */

use SarrSelectReg\Core\App;
use SarrSelectReg\Core\Config;
use SarrSelectReg\Core\Environment;
use SarrSelectReg\Core\TestEnvironment;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Users\TestAccounts;

if (PHP_SAPI !== 'cli') {
    exit('Run this from the command line.');
}

$projectRoot = dirname(__DIR__);

// This tool switches the copy on and off; it never works on it. So the test
// site's variable means nothing here: without this, a window with
// SARRREG_TEST_SITE=1 set and no copy on could not run "beside" to make one
// (Config::load() refuses that case for every other tool).
putenv('SARRREG_TEST_SITE'); // unset; the name is TestEnvironment::SITE_VARIABLE

/** @var App $app */
$app = require $projectRoot . '/bootstrap.php';

$environment = TestEnvironment::forProject($projectRoot);
$command = $argv[1] ?? '';

try {
    // Making or serving a test copy is for a development PC only. "off" and
    // "status" always run, so a copy can be removed wherever one is found.
    if (in_array($command, ['on', 'beside', 'serve'], true)) {
        Environment::fromConfig($app->config())->assertDevelopmentTools('tools/test-env.php ' . $command);
    }

    exit(match ($command) {
        'on'     => switchOn($environment, $projectRoot),
        'beside' => switchOn($environment, $projectRoot, beside: true),
        'serve'  => serveTestSite($environment, $projectRoot),
        'off'    => switchOff($environment),
        'status' => showStatus($environment),
        default  => showUsage(),
    });
} catch (\Throwable $error) {
    fwrite(STDERR, 'Stopped: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}

/**
 * Copy the database, add the test accounts to the copy, then point the site at it;
 * or, with $beside, leave the site alone and point the test site at it.
 */
function switchOn(TestEnvironment $environment, string $projectRoot, bool $beside = false): int
{
    // Refuses, changing nothing, when a copy is already in use; so that case is not cleaned up below.
    $environment->copyRealDatabase();

    $copyApp = null;
    try {
        // An App wired to the copy only; the site itself is not switched over until the end.
        $config = Config::load($projectRoot . '/config', withTestEnvironment: false)
            ->with(['database' => ['path' => $environment->copyPath()]]);
        if (!TestEnvironment::samePath((string) $config->require('database.path'), $environment->copyPath())) {
            throw new \RuntimeException('Could not point the account tools at the test copy.');
        }
        $copyApp = new App($config);

        try {
            $created = (new TestAccounts($copyApp->accountService(), $copyApp->userAdminService()))->create();
        } catch (ValidationException $error) {
            throw new \RuntimeException('Test accounts could not be made: ' . implode(' ', $error->errors()));
        }

        file_put_contents($environment->accountsFile(), TestAccounts::toText($created), LOCK_EX);
        $environment->activate($beside);
    } catch (\Throwable $error) {
        // Any failure (a missing table in the copy, for one) leaves nothing half made,
        // and says so plainly: a later command must not think the copy is in use.
        $copyApp = null; // close the copy first: Windows cannot delete an open file
        gc_collect_cycles();
        $environment->deactivate();
        throw new \RuntimeException(
            $error->getMessage() . PHP_EOL
                . 'The test copy is NOT on' . ($beside ? ' (no test site)' : '')
                . ': the half-made copy was deleted and nothing was switched over to it.',
            0,
            $error
        );
    }

    echo $beside
        ? 'Test site READY, beside the real site, which still uses the real database.' . PHP_EOL
            . 'The test site uses ' . $environment->copyPath() . PHP_EOL
            . 'Start it with "tools\\test-env.php serve"; it is then at ' . TestEnvironment::siteAddress() . '/' . PHP_EOL
        : 'Test copy ON. The site now uses ' . $environment->copyPath() . PHP_EOL;
    echo count($created) . ' test accounts made; passwords in ' . $environment->accountsFile() . PHP_EOL;
    echo 'Run "tools\\test-env.php off" when testing is finished.' . PHP_EOL;

    return 0;
}

/**
 * Run the test site with PHP's own web server until it is stopped (Ctrl+C).
 * The upload limits are those public/.htaccess gives Apache (DECISIONS D46).
 */
function serveTestSite(TestEnvironment $environment, string $projectRoot): int
{
    if (!$environment->isBeside()) {
        fwrite(STDERR, 'There is no test site to run. Run "tools\\test-env.php beside" first.' . PHP_EOL);

        return 1;
    }

    echo 'Test site at ' . TestEnvironment::siteAddress() . '/ (Ctrl+C stops it; "off" deletes the copy).' . PHP_EOL;

    // A list, not one string, so no shell reads it and paths with spaces are safe.
    $server = proc_open([
        PHP_BINARY,
        '-d', 'upload_max_filesize=20M',
        '-d', 'post_max_size=210M',
        '-d', 'max_file_uploads=11',
        '-S', TestEnvironment::SITE_HOST . ':' . TestEnvironment::SITE_PORT,
        '-t', $projectRoot . '/public',
        $projectRoot . '/tools/test-site-router.php',
    ], [STDIN, STDOUT, STDERR], $pipes);

    return is_resource($server) ? proc_close($server) : 1;
}

/** Point the site back at the real database and delete the test files. */
function switchOff(TestEnvironment $environment): int
{
    $deleted = $environment->deactivate();

    echo 'Test copy OFF. The site uses the real database: ' . $environment->realDatabasePath() . PHP_EOL;
    echo $deleted === []
        ? 'Nothing to delete.' . PHP_EOL
        : 'Deleted: ' . implode(', ', array_map('basename', $deleted)) . PHP_EOL;

    return 0;
}

function showStatus(TestEnvironment $environment): int
{
    echo $environment->isOn()
        ? 'Test copy ON. The site uses ' . $environment->copyPath() . PHP_EOL
        : 'Test copy OFF. The site uses the real database: ' . $environment->realDatabasePath() . PHP_EOL;
    if ($environment->isBeside()) {
        echo 'Test site READY at ' . TestEnvironment::siteAddress() . '/ (when "serve" is running); it uses '
            . $environment->copyPath() . PHP_EOL;
    }

    return 0;
}

function showUsage(): int
{
    fwrite(STDERR, 'Usage: php tools/test-env.php on|beside|serve|off|status' . PHP_EOL);

    return 2;
}
