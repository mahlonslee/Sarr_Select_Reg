<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Audit;

use SarrSelectReg\Audit\LoggedKind;
use SarrSelectReg\Fields\RecordType;
use SarrSelectReg\Tests\TestCase;
use SarrSelectReg\Users\Role;
use SarrSelectReg\Users\User;
use SarrSelectReg\Users\UserRepository;

/**
 * The kinds of record the change log knows, and who may read their history.
 */
final class LoggedKindTest extends TestCase
{
    /**
     * Every kind a service writes to the log is a LoggedKind, so the pages can
     * name it and link to it. Read from the source: the ENTITY constants, the
     * kinds written as plain text in a call to record(), and the record types
     * with custom fields (Fields\FieldValueService logs under their names).
     */
    public function testEveryKindTheServicesLogIsKnown(): void
    {
        $written = array_map(static fn (RecordType $type): string => $type->value, RecordType::cases());

        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 2) . '/src'));
        foreach ($files as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $code = (string) file_get_contents($file->getPathname());
            preg_match_all('/const ENTITY = \'([a-z_]+)\'/', $code, $constants);
            preg_match_all('/->record\(\s*[^,]+,\s*\'[a-z_]+\',\s*\'([a-z_]+)\'/', $code, $literals);
            $written = [...$written, ...$constants[1], ...$literals[1]];
        }

        $written = array_values(array_unique($written));
        $this->assertTrue(count($written) >= 13, 'The kinds were found in src/.');
        foreach ($written as $entityType) {
            $this->assertTrue(LoggedKind::tryFrom($entityType) !== null, "Add '$entityType' to Audit\\LoggedKind.");
        }
    }

    public function testAKindIsWrittenInAnAddressWithHyphens(): void
    {
        foreach (LoggedKind::cases() as $kind) {
            $this->assertSame($kind, LoggedKind::fromSlug($kind->slug()));
            $this->assertFalse(str_contains($kind->slug(), '_'));
        }
        $this->assertSame(null, LoggedKind::fromSlug('teapot'));
        $this->assertSame('/history/grower-copy-clone/9', LoggedKind::GrowerCopyClone->historyPathOf(9));
    }

    public function testRecordsAreNamedByTheirPublicIdWhereTheyHaveOne(): void
    {
        $this->assertSame('SARR-000017', LoggedKind::Plant->nameOf(17));
        $this->assertSame('/plants/SARR-000017', LoggedKind::Plant->pathOf(17));
        $this->assertSame('DC-000004', LoggedKind::DirectionalCross->nameOf(4));
        $this->assertSame('Photo 12', LoggedKind::Photo->nameOf(12));
        // A backup's number is the time in its name, in seconds since 1970 (UTC).
        $this->assertSame('Backup 2026-12-08_151341', LoggedKind::Backup->nameOf(1796742821));
        $this->assertSame('/admin/backups', LoggedKind::Backup->pathOf(1796742821));
        // A setting's number is the one Settings\Setting gives it.
        $this->assertSame('Setting: Site name', LoggedKind::Setting->nameOf(1));
        $this->assertSame('Setting 99', LoggedKind::Setting->nameOf(99));
        $this->assertSame('/admin/settings', LoggedKind::Setting->pathOf(1));
        $this->assertSame(null, LoggedKind::User->pathOf(3));
        $this->assertSame(null, LoggedKind::Report->pathOf(3));
    }

    public function testWhoMayReadTheHistoryOfEachKind(): void
    {
        $users = new UserRepository($this->freshDatabase());
        $make = static fn (string $name, Role $role): User => $users->findById(
            $users->create($name, strtolower($name) . '@example.org', self::unusedPasswordHash(), $role)
        );
        $grower = $make('Grower', Role::Grower);
        $moderator = $make('Moderator', Role::Moderator);
        $admin = $make('Admin', Role::Admin);
        $adminOnly = [
            LoggedKind::User, LoggedKind::FieldDefinition, LoggedKind::OptionList, LoggedKind::OptionItem,
            LoggedKind::ClassificationName, LoggedKind::Backup, LoggedKind::Setting,
        ];

        foreach (LoggedKind::cases() as $kind) {
            $this->assertFalse($kind->historyIsOpenTo(null), $kind->value . ': a visitor');
            $this->assertFalse($kind->historyIsOpenTo($grower), $kind->value . ': a Grower');
            $this->assertTrue($kind->historyIsOpenTo($admin), $kind->value . ': an Admin');
            $this->assertSame(!in_array($kind, $adminOnly, true), $kind->historyIsOpenTo($moderator), $kind->value . ': a Moderator');
        }
    }
}
