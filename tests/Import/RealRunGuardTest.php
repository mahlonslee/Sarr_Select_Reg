<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Import;

use SarrSelectReg\Backups\Backup;
use SarrSelectReg\Core\TestEnvironment;
use SarrSelectReg\Import\RealRunGuard;
use SarrSelectReg\Import\RehearsalRecords;
use SarrSelectReg\Import\SheetSource;
use SarrSelectReg\Tests\Fields\FieldsTestCase;

/**
 * Every refusal of the real run (tools\import-sheet.php --real, RealRunGuard)
 * and the rehearsal record it needs (RehearsalRecords). Nothing here opens
 * the real database: the guard is handed what the tool would find.
 */
final class RealRunGuardTest extends FieldsTestCase
{
    private const NOW = '2026-12-10 20:00:00';
    private const ROWS = 503;

    private string $folder;

    public function setUp(): void
    {
        parent::setUp();
        $this->folder = str_replace('\\', '/', sys_get_temp_dir()) . '/sarr-import-guard-' . bin2hex(random_bytes(4));
        mkdir($this->folder . '/config', 0775, true);
    }

    public function tearDown(): void
    {
        foreach (array_merge(glob($this->folder . '/*/*') ?: [], glob($this->folder . '/*') ?: []) as $path) {
            is_dir($path) ? rmdir($path) : unlink($path);
        }
        @rmdir($this->folder);
        putenv(TestEnvironment::SITE_VARIABLE);
        parent::tearDown();
    }

    public function testEverySafeguardMetMeansNoRefusal(): void
    {
        $this->assertSame([], $this->refusals());
    }

    public function testASheetNeverRehearsedOrChangedSinceIsRefused(): void
    {
        $this->assertTrue(str_contains($this->refusals(rehearsal: null)[0], 'never rehearsed'));
        $this->assertSame(['The rehearsal had 503 rows; the file has 504 now.'], $this->refusals(rowCount: 504, typed: RealRunGuard::confirmWords(504)));
    }

    public function testTheBackupMustBeOfTheRealDataVerifiedAndFresh(): void
    {
        $this->assertTrue(str_contains($this->refusals(backup: null)[0], 'There is no data backup'));
        $this->assertTrue(str_contains($this->refusals(backup: new Backup('2026-12-10_195500', null, null, []))[0], 'is not verified'));
        $this->assertTrue(str_contains($this->refusals(backup: new Backup('2026-12-10_195500', null, self::NOW, ['A file is missing.']))[0], 'is not verified'));
        $this->assertTrue(str_contains($this->refusals(backup: self::backup('2026-12-10_194959'))[0], 'more than 10 minutes old'));
        $this->assertSame([], $this->refusals(backup: self::backup('2026-12-10_195000')), 'Ten minutes to the second is still fresh.');
        $this->assertTrue(str_contains($this->refusals(realData: false)[0], 'not of the real data'));
    }

    public function testTheHolderMustBeTheOwnersAdminAccount(): void
    {
        $this->assertSame(["Name the owner's own account with --holder=EMAIL."], $this->refusals(holder: 'none'));
        $this->assertTrue(str_contains($this->refusals(holder: 'grower')[0], 'is not an Admin who can sign in'));
    }

    public function testTheConfirmingWordsMustBeTypedExactly(): void
    {
        $this->assertSame('IMPORT 503 ROWS INTO THE REAL DATABASE', RealRunGuard::confirmWords(self::ROWS));
        foreach (['', 'yes', 'import 503 rows into the real database', 'IMPORT 502 ROWS INTO THE REAL DATABASE'] as $typed) {
            $this->assertTrue(str_contains($this->refusals(typed: $typed)[0], 'confirming words were not typed'), "\"$typed\" is refused.");
        }
    }

    public function testEachSafeguardIsReportedNotOnlyTheFirst(): void
    {
        $this->assertSame(4, count($this->refusals(rehearsal: null, backup: null, holder: 'none', typed: '')));
    }

    public function testWithoutRealTheToolStillWritesOnlyTheTestCopy(): void
    {
        $environment = $this->environment();

        $refusal = RealRunGuard::placeRefusal($environment, $this->folder . '/real.sqlite', false);
        $this->assertTrue(str_contains((string) $refusal, 'Without --real this tool never writes to the real database.'));

        touch($this->folder . '/config/' . TestEnvironment::SITE_OVERRIDE_FILE);
        $this->assertTrue(str_contains((string) RealRunGuard::placeRefusal($environment, $this->folder . '/real.sqlite', false), 'is using the real database'));
        $this->assertSame(null, RealRunGuard::placeRefusal($environment, $this->folder . '/copy.sqlite', false));
    }

    public function testWithRealOnlyTheRealDatabaseWithTheTestCopyOff(): void
    {
        $environment = $this->environment();
        $this->assertSame(null, RealRunGuard::placeRefusal($environment, $this->folder . '/real.sqlite', true));
        $this->assertTrue(str_contains((string) RealRunGuard::placeRefusal($environment, $this->folder . '/copy.sqlite', true), 'must be the real one'));

        putenv(TestEnvironment::SITE_VARIABLE . '=1');
        $this->assertTrue(str_contains((string) RealRunGuard::placeRefusal($environment, $this->folder . '/real.sqlite', true), 'must be off'));
        putenv(TestEnvironment::SITE_VARIABLE);

        foreach ([TestEnvironment::OVERRIDE_FILE, TestEnvironment::SITE_OVERRIDE_FILE] as $file) {
            touch($this->folder . '/config/' . $file);
            $this->assertTrue(str_contains((string) RealRunGuard::placeRefusal($environment, $this->folder . '/real.sqlite', true), 'must be off'), $file);
            unlink($this->folder . '/config/' . $file);
        }
    }

    public function testARehearsalIsFoundOnlyForTheSameFileAndSheet(): void
    {
        $records = new RehearsalRecords($this->folder . '/rehearsals');
        $source = new SheetSource(str_repeat('ab', 32), 'DB Sample.xlsx', 'Sarracenia');
        $this->assertSame(null, $records->find($source));

        $records->save($source, self::ROWS, 498, 'report.txt', self::NOW);

        $this->assertSame(['rows' => 503, 'plants' => 498, 'made_at' => self::NOW],
            array_intersect_key((array) $records->find($source), ['rows' => 0, 'plants' => 0, 'made_at' => 0]));
        $this->assertSame(null, $records->find(new SheetSource(str_repeat('ac', 32), 'DB Sample.xlsx', 'Sarracenia')), 'A changed file is a new file.');
        $this->assertSame(null, $records->find(new SheetSource(str_repeat('ab', 32), 'DB Sample.xlsx', 'Other')));
    }

    /** The name is only for people to read; the rehearsal is known by the file's fingerprint. */
    public function testARehearsalOfAFileWhoseNameIsNotUtf8IsFoundToo(): void
    {
        $records = new RehearsalRecords($this->folder . '/rehearsals');
        $source = new SheetSource(str_repeat('ab', 32), "Pla\xF1ts.xlsx", 'Sarracenia');
        $records->save($source, self::ROWS, 498, 'report.txt', self::NOW);

        $this->assertSame(498, $records->find($source)['plants'] ?? null);
    }

    /**
     * The guard's answer with everything right except what is named.
     *
     * @param Backup|false|null $backup false: a verified backup made five minutes ago; null: no backup
     * @return list<string>
     */
    private function refusals(
        ?array $rehearsal = ['rows' => self::ROWS, 'made_at' => '2026-12-10 18:00:00'],
        int $rowCount = self::ROWS,
        Backup|false|null $backup = false,
        bool $realData = true,
        string $holder = 'admin',
        ?string $typed = null
    ): array {
        return RealRunGuard::refusals(
            $rehearsal,
            $rowCount,
            $backup === false ? self::backup('2026-12-10_195500') : $backup,
            $realData,
            match ($holder) { 'admin' => $this->admin, 'grower' => $this->grower, default => null },
            $typed ?? RealRunGuard::confirmWords(self::ROWS),
            self::NOW
        );
    }

    /** A verified backup with the given name, which is the time it was made. */
    private static function backup(string $name): Backup
    {
        return new Backup($name, null, self::NOW, []);
    }

    private function environment(): TestEnvironment
    {
        return new TestEnvironment($this->folder . '/config', $this->folder . '/real.sqlite', $this->folder . '/copy.sqlite', $this->folder . '/accounts.txt');
    }
}
