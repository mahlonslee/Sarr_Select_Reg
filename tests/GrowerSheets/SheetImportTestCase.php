<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\GrowerSheets;

use SarrSelectReg\GrowerSheets\SheetDraft;
use SarrSelectReg\GrowerSheets\SheetImportService;
use SarrSelectReg\GrowerSheets\SheetPlan;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;
use SarrSelectReg\Users\User;

/** What the tests of the import share: a made-up sheet and the steps up to checking its rows. */
abstract class SheetImportTestCase extends ControllerTestCase
{
    /** The sheet most tests import. The site knows none of its names. */
    protected const SHEET = [
        ['Plant', 'Source', 'Date received', 'Qty', 'Comments', 'Price'],
        ['Bog Star', 'A nursery', '4/5/2024', '2', 'Tall, late.', '25'],
        ['Fen Light', '', 'last spring', '', '', '10'],
        ['Mire King', 'A friend', '2023', 'a few', '', ''],
    ];

    public function tearDown(): void
    {
        MadeUpSheet::cleanUp();
        parent::tearDown();
    }

    /** The service as it is once an Admin has opened importing to members. */
    protected function service(): SheetImportService
    {
        return $this->app(settings: ['import' => ['open_to_members' => true]])->sheetImportService();
    }

    /**
     * Upload a sheet and match its columns as the site proposes, with the given changes.
     *
     * @param list<list<string>>    $rows
     * @param array<string, string> $matches column => target key
     */
    protected function matched(User $member, array $rows = self::SHEET, array $matches = [], string $notes = 'private'): SheetPlan
    {
        $this->service()->upload($member, MadeUpSheet::upload(MadeUpSheet::csv($rows)));
        $draft = $this->draft($member);
        $proposed = $this->app()->columnTargets()->proposedFor($draft->table());
        $this->service()->matchColumns($member, $draft, $matches + $proposed, false, $notes);

        return $this->plan($member);
    }

    protected function draft(User $member): SheetDraft
    {
        return $this->service()->draftOf($member) ?? $this->fail('No import in progress.');
    }

    protected function plan(User $member): SheetPlan
    {
        return $this->service()->planOf($member, $this->draft($member)) ?? $this->fail('The columns are not matched.');
    }

    /** How many rows a table has. */
    protected function countOf(string $table): int
    {
        return (int) $this->db->fetchValue("SELECT COUNT(*) FROM $table");
    }
}
