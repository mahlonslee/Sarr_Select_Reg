<?php

declare(strict_types=1);

namespace SarrSelectReg\Core;

/**
 * Thrown by Config::load() when a command or request is marked as the test
 * site's (TestEnvironment::SITE_VARIABLE is 1) but no test copy is switched on.
 *
 * Without this the settings would quietly be the real ones, and a tool meant
 * for the copy (tools/migrate.php, for one) would change the real database.
 * bootstrap.php turns it into a plain refusal before anything is opened.
 */
final class TestSiteNotOnException extends \RuntimeException
{
    public static function create(): self
    {
        $variable = TestEnvironment::SITE_VARIABLE;

        return new self(
            "$variable=1 is set, which asks for the test copy of the database, but no test copy is switched on. "
            . 'Nothing was read or changed. Switch the test copy on with "tools\\test-env.php beside" '
            . '(or "on") and check that it says READY or ON; or, to work on the real database, '
            . "run the command in a window where $variable is not set (PowerShell: Remove-Item Env:$variable)."
        );
    }
}
