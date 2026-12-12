<?php

declare(strict_types=1);

namespace SarrSelectReg\Core;

/**
 * Reads what was typed after `tools\migrate.php` and says what the tool should do.
 *
 * The tool changes the database, so it acts only on an exact word. Anything it
 * does not know (`--help`, a typing slip, two words at once) is refused and
 * nothing is applied. Before this class, any call other than `--status`
 * applied every pending migration: on 2026-12-09 `--help` applied one to the
 * real database by accident.
 *
 * Kept apart from the tool's file so the rule can be tested without a database.
 */
final class MigrateCommand
{
    /** Apply every pending migration. */
    public const RUN = 'run';

    /** List applied, pending and changed files; change nothing. */
    public const STATUS = 'status';

    /** Nothing was typed: show how to use the tool; change nothing. */
    public const USAGE = 'usage';

    /** Something unknown was typed: refuse; change nothing. */
    public const REFUSED = 'refused';

    /**
     * @param list<string> $arguments What followed the file's name on the command line.
     * @return string One of the constants above.
     */
    public static function from(array $arguments): string
    {
        if ($arguments === []) {
            return self::USAGE;
        }
        if (count($arguments) > 1) {
            return self::REFUSED;
        }

        return match ($arguments[0]) {
            'run' => self::RUN,
            // `--status` is the older spelling, kept so written instructions still work.
            'status', '--status' => self::STATUS,
            default => self::REFUSED,
        };
    }

    /** The lines shown when nothing, or something unknown, was typed. */
    public static function usage(): string
    {
        return implode(PHP_EOL, [
            'Usage (from the project folder):',
            '  C:\xampp\php\php.exe tools\migrate.php status   list applied, pending and changed files',
            '  C:\xampp\php\php.exe tools\migrate.php run      apply everything pending',
            '',
            '"run" changes the database in use. Try a new migration on a copy first',
            '(tools\test-env.php) and back up before running it on real records.',
        ]) . PHP_EOL;
    }
}
