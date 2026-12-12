<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Core;

use SarrSelectReg\Core\MigrateCommand;
use SarrSelectReg\Tests\TestCase;

/**
 * What `tools\migrate.php` does with the words typed after it: it applies
 * migrations only on the exact word "run".
 */
final class MigrateCommandTest extends TestCase
{
    public function testOnlyTheWordRunAppliesMigrations(): void
    {
        $this->assertSame(MigrateCommand::RUN, MigrateCommand::from(['run']));
    }

    public function testStatusIsReadUnderBothSpellings(): void
    {
        $this->assertSame(MigrateCommand::STATUS, MigrateCommand::from(['status']));
        $this->assertSame(MigrateCommand::STATUS, MigrateCommand::from(['--status']));
    }

    public function testNothingTypedShowsTheUsageAndAppliesNothing(): void
    {
        $this->assertSame(MigrateCommand::USAGE, MigrateCommand::from([]));
    }

    public function testAnythingUnknownIsRefused(): void
    {
        // "--help" is the call that applied a migration by accident on 2026-12-09.
        foreach (['--help', '-h', 'help', '--run', 'RUN', 'Run', 'migrate', '', ' run'] as $word) {
            $this->assertSame(MigrateCommand::REFUSED, MigrateCommand::from([$word]), "'$word' must be refused");
        }
    }

    public function testTwoWordsAtOnceAreRefusedEvenIfOneIsRun(): void
    {
        $this->assertSame(MigrateCommand::REFUSED, MigrateCommand::from(['run', '--help']));
        $this->assertSame(MigrateCommand::REFUSED, MigrateCommand::from(['status', 'run']));
    }

    public function testTheUsageNamesBothCommands(): void
    {
        $usage = MigrateCommand::usage();

        $this->assertTrue(str_contains($usage, 'migrate.php status'));
        $this->assertTrue(str_contains($usage, 'migrate.php run'));
    }
}
