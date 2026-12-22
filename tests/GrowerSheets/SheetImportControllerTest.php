<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\GrowerSheets;

use SarrSelectReg\Core\Response;
use SarrSelectReg\GrowerSheets\SheetImportController;

/** The four pages, from the file to the collection, as an Admin (importing is not open to members by default). */
final class SheetImportControllerTest extends SheetImportTestCase
{
    public function testFromTheFileToTheCollection(): void
    {
        $this->assertPageSays('/my/collection', 'Import a spreadsheet');
        $upload = $this->send('POST', SheetImportController::START, $this->admin, files: MadeUpSheet::formFile(MadeUpSheet::csv(self::SHEET), 'bog <b>.csv'));
        $this->assertRedirect($upload, SheetImportController::COLUMNS);
        $this->assertPageSays(SheetImportController::COLUMNS, 'bog &lt;b&gt;.csv');

        $this->assertRedirect($this->send('POST', SheetImportController::COLUMNS, $this->admin, [
            'match' => ['A' => 'name', 'E' => 'notes', 'F' => ''], 'day_first' => '0', 'notes' => 'private',
        ]), SheetImportController::CHECK);
        $this->assertPageSays(SheetImportController::CHECK, 'Ready to import (3)');

        $this->assertRedirect($this->send('POST', SheetImportController::CHECK, $this->admin, ['choice' => [3 => 'skip']]), SheetImportController::CONFIRM);
        $confirm = $this->assertPageSays(SheetImportController::CONFIRM, 'Import 2 plants');
        $this->assertSame(0, $this->countOf('plants'), 'nothing before the confirmation');

        $this->assertSame(1, preg_match('/name="mark" value="([0-9a-f]{64})"/', $confirm, $mark));
        $this->assertRedirect($this->send('POST', SheetImportController::CONFIRM, $this->admin, ['mark' => $mark[1] ?? '']), '/my/collection');
        $this->assertPageSays('/my/collection', 'Mire King');
        $this->assertSame(2, $this->countOf('plants'));
    }

    public function testMistakesAreShownOnTheirPage(): void
    {
        $empty = $this->send('POST', SheetImportController::START, $this->admin);
        $this->assertSame([422, true], [$empty->status(), str_contains($empty->body(), 'Choose a file.')]);

        $this->startImport();
        $noName = $this->send('POST', SheetImportController::COLUMNS, $this->admin, ['match' => ['B' => 'from_name']]);
        $this->assertSame(422, $noName->status());
        $this->assertTrue(str_contains($noName->body(), 'Choose &quot;Plant name&quot;') || str_contains($noName->body(), 'Say who can read the notes.'));

        $this->matched($this->admin);
        $wrong = $this->send('POST', SheetImportController::CHECK, $this->admin, ['choice' => [2 => 'plant:99']]);
        $this->assertSame([422, true], [$wrong->status(), str_contains($wrong->body(), 'Choose one from the list.')]);
        $this->assertRedirect($this->send('POST', SheetImportController::CONFIRM, $this->admin, ['mark' => 'x']), SheetImportController::CHECK);
        $this->assertSame(0, $this->countOf('plants'));
    }

    public function testAStepLeadsBackToTheOneBeforeIt(): void
    {
        foreach ([SheetImportController::COLUMNS, SheetImportController::CHECK, SheetImportController::CONFIRM] as $path) {
            $this->assertRedirect($this->send('GET', $path, $this->admin), SheetImportController::START, $path);
        }
        $this->startImport();
        foreach ([SheetImportController::CHECK, SheetImportController::CONFIRM] as $path) {
            $this->assertRedirect($this->send('GET', $path, $this->admin), SheetImportController::COLUMNS, $path);
        }
        $this->assertPageSays(SheetImportController::START, 'An import you have not finished');
        $this->assertRedirect($this->send('POST', SheetImportController::START . '/cancel', $this->admin), '/my/collection');
        $this->assertSame(0, $this->countOf('sheet_drafts'));
    }

    public function testAMemberIsNotOfferedWhatTheyMayNotUse(): void
    {
        $this->assertFalse(str_contains($this->send('GET', '/my/collection', $this->grower)->body(), SheetImportController::START));
        $this->assertSame(403, $this->send('GET', SheetImportController::START, $this->grower)->status());
        $this->db->insert('settings', ['setting_key' => 'import.open_to_members', 'value' => '1', 'updated_at' => '2026-01-01 00:00:00']);
        $this->assertSame(200, $this->send('GET', SheetImportController::START, $this->grower)->status());
    }

    private function startImport(): Response
    {
        return $this->send('POST', SheetImportController::START, $this->admin, files: MadeUpSheet::formFile(MadeUpSheet::csv(self::SHEET)));
    }

    /** Open the page as an Admin and look for the words; gives the page's HTML. */
    private function assertPageSays(string $path, string $words): string
    {
        $response = $this->send('GET', $path, $this->admin);
        $this->assertSame(200, $response->status(), $path);
        $this->assertTrue(str_contains($response->body(), $words), "$path does not say: $words");

        return $response->body();
    }
}
