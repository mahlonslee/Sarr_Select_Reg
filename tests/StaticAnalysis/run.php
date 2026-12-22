<?php

declare(strict_types=1);

/**
 * Look for mistakes in the site's code without running it, with PHPStan
 * (https://phpstan.org). A tool for developers: the site never loads it.
 *
 * Usage (from the project folder):
 *   C:\xampp\php\php.exe tests\StaticAnalysis\run.php            check the code
 *   C:\xampp\php\php.exe tests\StaticAnalysis\run.php baseline   accept today's messages (see README.md)
 *
 * PHPStan is one file. The first run downloads it into storage/static-analysis/,
 * and it is used only while its SHA-256 checksum is the one written here.
 *
 * Exits with 0 when nothing new was found, 1 when something was, 2 when the
 * check could not run.
 */

/** To move to a newer PHPStan, change both lines (README.md says how). */
const PHPSTAN_VERSION = '2.4.0';
const PHPSTAN_SHA256 = '1c11abdb3f030d51decea6c533be6d1f7145c672a06bb1213e466857c2a57b76';

/** Enough for the whole project; PHP's usual 128 MB is not. */
const MEMORY_LIMIT = '1G';

if (PHP_SAPI !== 'cli') {
    exit('Run this from the command line.');
}

exit(main(array_slice($argv, 1)));

/** @param list<string> $arguments what was typed after the file's name */
function main(array $arguments): int
{
    if ($arguments !== [] && $arguments !== ['baseline']) {
        fwrite(STDERR, 'Usage: php tests/StaticAnalysis/run.php [baseline]' . PHP_EOL);

        return 2;
    }

    try {
        $phpstan = phpstanFile(dirname(__DIR__, 2) . '/storage/static-analysis');
    } catch (RuntimeException $problem) {
        fwrite(STDERR, $problem->getMessage() . PHP_EOL);

        return 2;
    }

    // register_argc_argv: PHPStan goes by it to know whether a tool has its $argv, and php.ini files differ.
    $command = [
        PHP_BINARY, '-d', 'memory_limit=' . MEMORY_LIMIT, '-d', 'register_argc_argv=1', $phpstan,
        'analyse', '--configuration=' . __DIR__ . '/phpstan.neon', '--no-progress',
    ];
    if ($arguments === ['baseline']) {
        $command[] = '--generate-baseline=' . __DIR__ . '/baseline.neon';
        $command[] = '--allow-empty-baseline';
    }

    $process = proc_open($command, [STDIN, STDOUT, STDERR], $pipes);

    return $process === false ? 2 : proc_close($process);
}

/**
 * The path of the PHPStan file, downloaded first when it is not there yet.
 *
 * @throws RuntimeException when it cannot be fetched or is not the expected file
 */
function phpstanFile(string $folder): string
{
    $file = $folder . '/phpstan-' . PHPSTAN_VERSION . '.phar';
    if (is_file($file)) {
        if (hash_file('sha256', $file) !== PHPSTAN_SHA256) {
            throw new RuntimeException("$file is not the expected PHPStan file (its checksum differs). Delete it and run this again.");
        }

        return $file;
    }

    $address = 'https://github.com/phpstan/phpstan/releases/download/' . PHPSTAN_VERSION . '/phpstan.phar';
    echo "Downloading PHPStan $address" . PHP_EOL;
    $bytes = @file_get_contents($address);
    if ($bytes === false) {
        throw new RuntimeException("PHPStan could not be downloaded. Fetch it with a browser from\n  $address\nand save it as\n  $file");
    }
    if (hash('sha256', $bytes) !== PHPSTAN_SHA256) {
        throw new RuntimeException('What was downloaded is not the expected PHPStan file (its checksum differs). Nothing was kept or run.');
    }

    if (!is_dir($folder) && !mkdir($folder, 0775, true)) {
        throw new RuntimeException("Cannot make the folder $folder.");
    }
    if (file_put_contents($file, $bytes) !== strlen($bytes)) {
        @unlink($file);
        throw new RuntimeException("Cannot write $file.");
    }

    return $file;
}
