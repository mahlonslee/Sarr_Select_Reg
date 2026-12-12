<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Core;

use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\Migrator;
use SarrSelectReg\Tests\TestCase;

final class MigratorTest extends TestCase
{
    private string $folder;
    private Database $db;

    public function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/sarrreg_migrations_' . bin2hex(random_bytes(4));
        mkdir($this->folder);
        file_put_contents($this->folder . '/0001_first.sql', 'CREATE TABLE a (id INTEGER PRIMARY KEY);');
        file_put_contents($this->folder . '/0002_second.sql', 'CREATE TABLE b (id INTEGER PRIMARY KEY);');
        file_put_contents($this->folder . '/notes.txt', 'Not a migration; must be ignored.');

        $this->db = new Database(':memory:');
    }

    public function tearDown(): void
    {
        array_map('unlink', glob($this->folder . '/*') ?: []);
        rmdir($this->folder);
    }

    public function testAppliesFilesInOrderOnlyOnce(): void
    {
        $migrator = new Migrator($this->db, $this->folder);

        $this->assertSame(['0001_first.sql', '0002_second.sql'], $migrator->migrate());
        $this->assertSame([], $migrator->migrate(), 'Second run must do nothing');
        $this->assertTrue($this->db->tableExists('a'));
        $this->assertTrue($this->db->tableExists('b'));
    }

    public function testAMisnamedSqlFileStopsTheRunInsteadOfBeingSkipped(): void
    {
        file_put_contents($this->folder . '/0003_Add_Column.sql', 'CREATE TABLE c (id INTEGER);');
        $migrator = new Migrator($this->db, $this->folder);

        $error = $this->assertThrows(\RuntimeException::class, fn () => $migrator->migrate());
        $this->assertTrue(str_contains($error->getMessage(), '0003_Add_Column.sql'));
        $this->assertFalse($this->db->tableExists('a'), 'Nothing applied.');
    }

    public function testAFailingFileChangesNothingAndStopsTheRun(): void
    {
        file_put_contents($this->folder . '/0003_broken.sql', 'CREATE TABLE c (id INTEGER); THIS IS NOT SQL;');
        file_put_contents($this->folder . '/0004_after.sql', 'CREATE TABLE d (id INTEGER);');
        $migrator = new Migrator($this->db, $this->folder);

        $this->assertThrows(\PDOException::class, fn () => $migrator->migrate());

        $this->assertFalse($this->db->tableExists('c'), 'The broken file must be rolled back');
        $this->assertFalse($this->db->tableExists('d'), 'Later files must not run');
        $this->assertSame(['0003_broken.sql', '0004_after.sql'], $migrator->pending());
    }

    public function testAnAppliedFileThatWasEditedStopsTheRun(): void
    {
        $migrator = $this->migratorWithChecksums();
        file_put_contents($this->folder . '/0004_later.sql', 'CREATE TABLE d (id INTEGER);');
        $this->assertSame([], $migrator->changed());

        file_put_contents($this->folder . '/0001_first.sql', 'CREATE TABLE a (id INTEGER PRIMARY KEY, extra TEXT);');

        $this->assertSame(['0001_first.sql'], $migrator->changed());
        $error = $this->assertThrows(\RuntimeException::class, fn () => $migrator->migrate());
        $this->assertTrue(str_contains($error->getMessage(), '0001_first.sql'));
        $this->assertFalse($this->db->tableExists('d'), 'Nothing is applied while a file is changed.');

        // Put back as it was, the run goes on.
        file_put_contents($this->folder . '/0001_first.sql', 'CREATE TABLE a (id INTEGER PRIMARY KEY);');
        $this->assertSame(['0004_later.sql'], $migrator->migrate());
    }

    public function testAnAppliedFileThatIsMissingStopsTheRun(): void
    {
        $migrator = $this->migratorWithChecksums();
        unlink($this->folder . '/0002_second.sql');

        $this->assertSame(['0002_second.sql'], $migrator->changed());
        $this->assertThrows(\RuntimeException::class, fn () => $migrator->migrate());
    }

    public function testWindowsLineEndingsAreNotAChange(): void
    {
        file_put_contents($this->folder . '/0004_lines.sql', "CREATE TABLE d (\n id INTEGER\n);\n");
        $migrator = $this->migratorWithChecksums();

        file_put_contents($this->folder . '/0004_lines.sql', "CREATE TABLE d (\r\n id INTEGER\r\n);\r\n");

        $this->assertSame([], $migrator->changed());
    }

    public function testFilesAppliedBeforeChecksumsWereKeptGetOneAndAreCheckedFromThenOn(): void
    {
        $migrator = new Migrator($this->db, $this->folder);
        $migrator->migrate();
        // No checksum column yet: an edit cannot be noticed.
        file_put_contents($this->folder . '/0001_first.sql', 'CREATE TABLE a (id INTEGER PRIMARY KEY); -- tidied');
        $this->assertSame([], $migrator->changed());

        $this->addChecksumMigration();
        $this->assertSame(['0003_add_checksums.sql'], $migrator->migrate());
        $this->assertSame(0, (int) $this->db->fetchValue('SELECT COUNT(*) FROM schema_migrations WHERE checksum IS NULL'));

        file_put_contents($this->folder . '/0002_second.sql', 'CREATE TABLE b (id INTEGER);');
        $this->assertSame(['0002_second.sql'], $migrator->changed());
    }

    public function testTheRealMigrationsApplyToAnEmptyDatabase(): void
    {
        $migrator = new Migrator($this->db, dirname(__DIR__, 2) . '/database/migrations');

        $migrator->migrate();

        $this->assertSame([], $migrator->pending());
        $this->assertSame([], $migrator->changed());
        $this->assertSame(0, (int) $this->db->fetchValue('SELECT COUNT(*) FROM schema_migrations WHERE checksum IS NULL'));
    }

    /** The two sample files plus the checksum column, all applied. */
    private function migratorWithChecksums(): Migrator
    {
        $this->addChecksumMigration();
        $migrator = new Migrator($this->db, $this->folder);
        $migrator->migrate();

        return $migrator;
    }

    /** The same statement as the real migration that starts checksum keeping. */
    private function addChecksumMigration(): void
    {
        file_put_contents($this->folder . '/0003_add_checksums.sql', 'ALTER TABLE schema_migrations ADD COLUMN checksum TEXT;');
    }
}
