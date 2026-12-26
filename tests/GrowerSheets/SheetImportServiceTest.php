<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\GrowerSheets;

use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\GrowerSheets\CheckedRow;
use SarrSelectReg\GrowerSheets\ColumnTargets;
use SarrSelectReg\GrowerSheets\RowNotImported;
use SarrSelectReg\GrowerSheets\SheetDraftRepository;
use SarrSelectReg\Plants\OtherNameKind;
use SarrSelectReg\Plants\PlantOtherName;
use SarrSelectReg\Plants\PlantOtherNameRepository;
use SarrSelectReg\Users\User;

/** The steps of an import and its promises (D233 to D235). */
final class SheetImportServiceTest extends SheetImportTestCase
{
    /** Every table an import writes to. */
    private const TABLES = ['plants', 'grower_copies', 'reports', 'import_ledger', 'change_log'];

    // ---- Matching and the rehearsal ---------------------------------------

    public function testTheHeadingsProposeWhatTheyClearlySay(): void
    {
        $this->service()->upload($this->moderator, MadeUpSheet::upload(MadeUpSheet::csv([
            ['Clone name', 'Vendor', 'Location', 'S. flava', 'Leuco %', 'Notes', 'Comments', 'Cultivar'], ['Bog Star'],
        ])));
        $table = $this->draft($this->moderator)->table();
        $proposed = $this->app()->columnTargets()->proposedFor($table);
        $this->assertSame(ColumnTargets::NAME, $proposed['A']);
        $this->assertSame(ColumnTargets::FROM_NAME, $proposed['B']);
        $this->assertFalse(isset($proposed['C']), 'a location may be a wild place or a bench');
        $this->assertSame([ColumnTargets::NOTES, ColumnTargets::NOTES], [$proposed['F'], $proposed['G']], 'notes may be several columns');
        $this->assertFalse(isset($proposed['H']), 'the name is taken by the first column that asks for it');
        $this->assertTrue(str_starts_with($proposed['E'] ?? '', 'species:'), 'a short form growers use');
    }

    public function testCheckingTheRowsAddsNothing(): void
    {
        $before = array_map($this->countOf(...), self::TABLES);
        $plan = $this->matched($this->moderator);
        $this->assertSame($before, array_map($this->countOf(...), self::TABLES));
        $this->assertSame([2, 3, 4], self::numbers($plan->ready()));
        $this->assertSame([], $plan->withProblems());
    }

    public function testProblemsAreFoundByTheSitesOwnRules(): void
    {
        $plan = $this->matched($this->moderator, [
            ['Name', 'Source'],
            ['', 'A nursery'],
            [str_repeat('long ', 60), 'A nursery'],
            ['Fen Light', str_repeat('long ', 60)],
            ['Bog Star', 'A nursery'],
        ]);
        $this->assertSame([2, 3, 4], self::numbers($plan->withProblems()));
        $this->assertSame('The row has no plant name.', $plan->withProblems()[0]->problem);
        $this->assertSame([5], self::numbers($plan->toImport()), 'a row with a problem does not hold up the others');
    }

    public function testTheColumnsMustMakeSense(): void
    {
        $this->service()->upload($this->moderator, MadeUpSheet::upload(MadeUpSheet::csv(self::SHEET)));
        $draft = $this->draft($this->moderator);
        $refusedFor = function (array $matches, string $notes) use ($draft): array {
            $error = $this->assertThrows(ValidationException::class, fn () => $this->service()->matchColumns($this->moderator, $draft, $matches, false, $notes));

            return array_keys($error instanceof ValidationException ? $error->errors() : []);
        };
        $this->assertSame(['match'], $refusedFor(['B' => ColumnTargets::FROM_NAME], 'public'), 'no name');
        $this->assertSame(['match.B'], $refusedFor(['A' => ColumnTargets::NAME, 'B' => ColumnTargets::NAME], 'public'), 'the name twice');
        $this->assertSame(['match.B'], $refusedFor(['A' => ColumnTargets::NAME, 'B' => 'password_hash'], 'public'), 'no such choice');
        $this->assertSame(['notes'], $refusedFor(['A' => ColumnTargets::NAME], ''), 'who reads the notes is asked, not assumed');
        $this->assertSame(['notes'], $refusedFor(['A' => ColumnTargets::NAME], 'draft'));
    }

    // ---- Importing ----------------------------------------------------------

    public function testAnImportMakesThePlantsInTheMembersOwnCollection(): void
    {
        $plan = $this->matched($this->moderator);
        $this->service()->import($this->moderator, $plan->mark());

        $rows = $this->db->fetchAll(
            'SELECT p.name, p.created_by, gc.user_id, gc.from_name, gc.acquired_date, gc.number_received, r.body, r.is_public
               FROM plants p JOIN grower_copies gc ON gc.plant_id = p.id LEFT JOIN reports r ON r.grower_copy_id = gc.id ORDER BY p.id'
        );
        $this->assertSame(['Bog Star', 'Fen Light', 'Mire King'], array_column($rows, 'name'));
        $this->assertSame([$this->moderator->id], array_values(array_unique([...array_column($rows, 'created_by'), ...array_column($rows, 'user_id')])));
        $this->assertSame(['A nursery', '2024-04-05', 2, 'Tall, late.'], [$rows[0]['from_name'], $rows[0]['acquired_date'], $rows[0]['number_received'], $rows[0]['body']]);
        // What could not be read is kept in the note, under the heading of its column.
        $this->assertSame('Date received in the sheet: "last spring"', $rows[1]['body']);
        $this->assertSame('Qty in the sheet: "a few"', $rows[2]['body']);
        $this->assertSame([0], array_values(array_unique(array_column($rows, 'is_public'))), 'the notes are private, as chosen');
        $this->assertFalse(str_contains((string) json_encode($rows), '25'), 'a column left out is not imported');
        $this->assertSame(null, $this->service()->draftOf($this->moderator), 'the uploaded text is deleted');
    }

    public function testTheGenerationIsImported(): void
    {
        $plan = $this->matched($this->moderator, [
            ['Name', 'Pod parent', 'Pollen parent', 'Generation'],
            ['Bog Star', 'Fen', 'Mire', 'F1'],
            ['Fen Light', 'Fen', 'Mire', 'BC1 to Fen'],
            ['Mire King', '', '', 'bc2'],
        ]);
        $this->assertSame([], $plan->withProblems());
        $this->service()->import($this->moderator, $plan->mark());

        $rows = $this->db->fetchAll('SELECT p.generation, p.backcross_to, r.body FROM plants p
            JOIN grower_copies gc ON gc.plant_id = p.id LEFT JOIN reports r ON r.grower_copy_id = gc.id ORDER BY p.id');
        $this->assertSame(['f1', null, 'bc2'], array_column($rows, 'generation'));
        $this->assertSame([null, null, null], array_column($rows, 'backcross_to'));
        $this->assertSame([null, 'Generation in the sheet: "BC1 to Fen"', null], array_column($rows, 'body'));
    }

    public function testASecondPressAndTheSameFileMakeNothingTwice(): void
    {
        $path = MadeUpSheet::csv(self::SHEET);
        $import = function () use ($path): string {
            $this->service()->upload($this->moderator, MadeUpSheet::upload($path));
            $this->service()->matchColumns($this->moderator, $this->draft($this->moderator), ['A' => ColumnTargets::NAME], false, 'public');

            return $this->plan($this->moderator)->mark();
        };
        $mark = $import();
        $this->service()->import($this->moderator, $mark);
        $this->assertThrows(RowNotImported::class, fn () => $this->service()->import($this->moderator, $mark));

        $import();
        $plan = $this->plan($this->moderator);
        $this->assertSame([2, 3, 4], self::numbers($plan->importedBefore()));
        $this->assertSame([], $plan->toImport());
        $this->assertSame(3, $this->countOf('plants'));
    }

    public function testNothingIsMadeWhenOneRowIsRefused(): void
    {
        $plan = $this->matched($this->moderator);
        // Something that goes wrong only now, at the last row.
        $this->db->run("CREATE TRIGGER refuse_king BEFORE INSERT ON plants WHEN NEW.name = 'Mire King' BEGIN SELECT RAISE(ABORT, 'refused'); END");
        $this->assertThrows(\Throwable::class, fn () => $this->service()->import($this->moderator, $plan->mark()));
        $this->assertSame([0, 0, 0], [$this->countOf('plants'), $this->countOf('grower_copies'), $this->countOf('import_ledger')]);
        $this->assertTrue($this->service()->draftOf($this->moderator) !== null, 'the import can be tried again');
    }

    public function testWhatChangedSinceTheConfirmPageIsNotImported(): void
    {
        $plan = $this->matched($this->moderator);
        $this->addPlant($this->otherGrower, 'Bog Star');
        $this->assertThrows(RowNotImported::class, fn () => $this->service()->import($this->moderator, $plan->mark()));
        $this->assertSame(1, $this->countOf('plants'));
        $this->assertSame([2], self::numbers($this->plan($this->moderator)->toDecide()), 'the new duplicate is shown');
    }

    // ---- Possible duplicates (D234) -------------------------------------------

    public function testAPossibleDuplicateIsLeftOutUntilTheMemberDecides(): void
    {
        $plantId = $this->addPlant($this->otherGrower, "Leucophylla 'Bog Star'", 'Bog Star');
        $plan = $this->matched($this->moderator);
        [$row] = $plan->toDecide();
        $this->assertSame([2, true], [$row->row->number, $row->choice->isLeftOut()]);
        $this->assertSame(['skip', "plant:$plantId", 'new'], array_keys($row->options()));

        $this->service()->choose($this->moderator, $plan, [2 => "plant:$plantId"]);
        $plan = $this->plan($this->moderator);
        $this->assertSame([1, 2], [$plan->addedPlants(), $plan->newPlants()]);
        $this->service()->import($this->moderator, $plan->mark());

        $this->assertSame(3, $this->countOf('plants'), 'no second record of Bog Star');
        $copy = $this->db->fetchOne('SELECT * FROM grower_copies WHERE plant_id = ? AND user_id = ?', [$plantId, $this->moderator->id]);
        $this->assertSame('A nursery', $copy['from_name'] ?? null);
        $this->assertSame($this->otherGrower->id, $this->db->fetchValue('SELECT created_by FROM plants WHERE id = ?', [$plantId]));
    }

    public function testAPossibleDuplicateIsFoundByItsOtherName(): void
    {
        $plantId = $this->addPlant($this->otherGrower, 'Marsh Star');
        new PlantOtherNameRepository($this->db)->create($plantId, new PlantOtherName('Bog Star', OtherNameKind::Label), $this->otherGrower->id);
        [$row] = $this->matched($this->moderator)->toDecide();
        $this->assertSame(['skip', "plant:$plantId", 'new'], array_keys($row->options()));
        $this->assertTrue(str_contains(
            $this->app()->view()->partial('imports/rows', ['rows' => [$row], 'sent' => [], 'errors' => []]),
            '(also known as Bog Star)'
        ));
    }

    /** The ICPS name is the confirmed plant's; one only labelled as the cultivar is not that plant (D248). */
    public function testAnIcpsNameFindsThePlantOfTheCultivarNotOneLabelledAsIt(): void
    {
        $admin = $this->admin;
        $cultivar = $this->app()->cultivarService()->add($admin, ['name' => 'Marsh Star', 'icps_registered' => true, 'icps_name' => 'Bog Star']);
        $this->app()->cultivarLinkService()->label($admin, $this->app()->plantRepository()->find($this->addPlant($this->otherGrower, 'Tray 4')), $cultivar);
        $this->assertSame([], $this->matched($this->moderator)->toDecide());

        $plant = $this->app()->plantService()->createDirect($this->otherGrower, ['no_cross' => true, 'clone_name' => 'Marsh Star'], []);
        $this->app()->cultivarService()->confirm($admin, $cultivar->id, $plant->code(), 'The breeder says so.');
        $this->assertSame(['skip', "plant:{$plant->id}", 'new'], array_keys($this->matched($this->moderator)->toDecide()[0]->options()));
    }

    public function testAPlantInTheMembersOwnCollectionIsNotOfferedAgain(): void
    {
        $this->addPlant($this->moderator, 'Bog Star');
        [$row] = $this->matched($this->moderator)->toDecide();
        $this->assertSame(['skip', 'new'], array_keys($row->options()));
    }

    public function testTheSameNameTwiceInTheSheetIsAsked(): void
    {
        $plan = $this->matched($this->moderator, [['Name', 'Qty'], ['Bog Star', '1'], ['S. "bog star"', '2']]);
        $this->assertSame([2], self::numbers($plan->toImport()));
        $this->assertSame(2, $plan->toDecide()[0]->sameAsRow);
    }

    public function testSeedIsNeverTheSamePlant(): void
    {
        $this->addPlant($this->otherGrower, 'Bog Star');
        $plan = $this->matched($this->moderator, [['Name', 'Received as'], ['Bog Star', 'seed'], ['Bog Star', 'Seed']]);
        $this->assertSame([[], 2], [$plan->toDecide(), $plan->newPlants()]);
    }

    public function testOnlyChoicesOnOfferAreTaken(): void
    {
        $plantId = $this->addPlant($this->otherGrower, 'Bog Star');
        $unrelated = $this->addPlant($this->otherGrower, 'Quite Different');
        $plan = $this->matched($this->moderator, [['Name', 'Qty'], ['Bog Star', '1'], ['Bog star', '1']]);
        foreach ([[2 => "plant:$unrelated"], [2 => ['new']], [2 => "plant:$plantId", 3 => "plant:$plantId"]] as $choices) {
            $this->assertThrows(ValidationException::class, fn () => $this->service()->choose($this->moderator, $plan, $choices));
        }
    }

    // ---- Who may, and what is kept (D235) -------------------------------------

    public function testOnlyModeratorsAndAdminsMayImport(): void
    {
        $upload = MadeUpSheet::upload(MadeUpSheet::csv(self::SHEET));
        $this->assertThrows(HttpException::class, fn () => $this->service()->upload($this->grower, $upload));
        $this->service()->upload($this->moderator, $upload);
        $this->service()->upload($this->admin, $upload);
        $this->assertSame(2, $this->countOf('sheet_drafts'));
    }

    public function testAnImportNobodyGoesOnWithIsDeleted(): void
    {
        $this->matched($this->moderator);
        $this->matched($this->admin);
        $old = gmdate('Y-m-d H:i:s', time() - (SheetDraftRepository::KEPT_DAYS * 86400 + 60));
        $this->db->run('UPDATE sheet_drafts SET updated_at = ? WHERE user_id = ?', [$old, $this->moderator->id]);
        $this->assertSame(null, $this->service()->draftOf($this->moderator));
        $this->assertTrue($this->service()->draftOf($this->admin) !== null);
    }

    public function testClosingAnAccountDeletesItsImport(): void
    {
        $this->matched($this->moderator);
        $this->app()->users()->erase($this->moderator->id, 'Former member');
        $this->assertSame(0, $this->countOf('sheet_drafts'));
    }

    // ---- Helpers ----------------------------------------------------------------

    private function addPlant(User $by, string $name, string $cloneName = ''): int
    {
        return $this->app()->plantService()->createDirect($by, [
            'name' => $name, 'clone_name' => $cloneName, 'no_cross' => '1', 'grows_it' => '1', 'makeup' => [], 'traits' => [],
        ], [])->id;
    }

    /**
     * @param list<CheckedRow> $rows
     * @return list<int>
     */
    private static function numbers(array $rows): array
    {
        return array_map(static fn (CheckedRow $row): int => $row->row->number, $rows);
    }
}
