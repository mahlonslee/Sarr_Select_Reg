<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Plants;

use SarrSelectReg\Fields\RecordType;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * The cards of a plant's page (D159, PLANT_PAGE_PLAN.md step 1): the header,
 * Identity, Origin, More details and the foot line, and that the new layout
 * shows each viewer exactly what the old one did.
 *
 * SARR-000001 "Big Red" is picked out of GO-1 by $grower (who may edit it);
 * SARR-000002 has no name and no cross, and is added by $otherGrower. The
 * viewers are a visitor (null), $otherGrower (signed in, not the editor of
 * SARR-000001), $grower (its editor) and $moderator.
 */
final class PlantPageCardsTest extends ControllerTestCase
{
    private const PAGE = '/plants/SARR-000001';
    private const UNNAMED_PAGE = '/plants/SARR-000002';

    private Plant $picked;

    public function setUp(): void
    {
        parent::setUp();
        $service = $this->app()->plantService();
        $this->picked = $service->pickOut($this->grower, $this->growout->id, ['name' => 'Big Red'], []);
        $service->createDirect($this->otherGrower, ['no_cross' => true], []);
    }

    // ---- The order of the page ----------------------------------------------

    public function testTheCardsComeInTheirOrder(): void
    {
        $this->makeField(RecordType::Plant, 'Bench', 'short_text');
        $this->saveCustom(['bench' => 'north-seven']);
        $page = $this->send('GET', self::PAGE, $this->moderator)->body();

        $marks = [
            // Stage under Origin (D189, R2-6 c), not last as in the mock-up.
            'class="card plant-header"', '<h2>Identity</h2>', '<h2>Origin</h2>', '<h2>Stage</h2>', '<h2>More details</h2>',
            '<h2>Photos</h2>', '<h2>Notes and grow reports</h2>', '<h2>Collections</h2>', '<h2>Evidence</h2>', '<h2>Moderator tools</h2>', 'class="record-foot"',
        ];
        $last = -1;
        foreach ($marks as $mark) {
            $at = strpos($page, $mark);
            $this->assertTrue($at !== false && $at > $last, "$mark is missing or out of order.");
            $last = (int) $at;
        }
        $this->assertSame(1, substr_count($page, '<h1'), 'One main heading, in the header card.');
    }

    // ---- The header card -----------------------------------------------------

    public function testTheHeaderShowsTheIdTheNameAndTheStage(): void
    {
        $header = self::header($this->send('GET', self::PAGE)->body());

        $this->assertTrue(str_contains($header, '<span class="plant-header__code">SARR-000001</span>'));
        $this->assertTrue(str_contains($header, 'Big Red'));
        $this->assertTrue(str_contains($header, 'class="stage-pill stage-pill--1">Individual Plant Record</span>'));
    }

    public function testAPlantWithNoNameIsHeadedNotNamed(): void
    {
        $page = $this->send('GET', self::UNNAMED_PAGE)->body();

        $this->assertTrue(str_contains(self::header($page), 'Not named'));
        $this->assertTrue(str_contains(self::oneLine(self::card($page, 'Identity')), '<dt>Name</dt> <dd><span class="muted">Not named</span></dd>'));
    }

    public function testWithNoPhotoAGreySquareHoldsThePlace(): void
    {
        $header = self::header($this->send('GET', self::PAGE)->body());

        $this->assertTrue(str_contains($header, 'plant-header__photo--none'));
        $this->assertFalse(str_contains($header, '<img'));
    }

    public function testTheMainPhotoIsAThumbnailThatOpensThePhoto(): void
    {
        $this->db->insert('photos', [
            'entity_type' => 'grower_copy', 'entity_id' => 1, 'file_name' => md5('photo'), 'width' => 800, 'height' => 600,
            'is_public' => 1, 'uploaded_by' => $this->grower->id, 'created_at' => '2020-01-01 00:00:00',
        ]);
        $header = self::oneLine(self::header($this->send('GET', self::PAGE)->body()));

        $this->assertTrue(str_contains($header, '<a class="plant-header__photo" href="/photos/1/view"> <img src="/photos/1/thumb"'));
        $this->assertFalse(str_contains($header, 'plant-header__photo--none'));
    }

    public function testTheEditButtonIsOnlyForThoseWhoMayEdit(): void
    {
        foreach ([null, $this->otherGrower] as $viewer) {
            $this->assertFalse(str_contains($this->send('GET', self::PAGE, $viewer)->body(), self::PAGE . '/edit'));
        }
        foreach ([$this->grower, $this->moderator] as $viewer) {
            $this->assertTrue(str_contains(self::header($this->send('GET', self::PAGE, $viewer)->body()), 'href="' . self::PAGE . '/edit"'));
        }
    }

    // ---- Identity and Origin -------------------------------------------------

    public function testIdentityHoldsTheNameAndOriginHoldsParentsSourceAndDate(): void
    {
        $page = $this->send('GET', self::PAGE)->body();
        $identity = self::card($page, 'Identity');
        $origin = self::card($page, 'Origin');

        $this->assertTrue(str_contains($identity, '<dt>Name</dt>') && str_contains($identity, 'Big Red'));
        $this->assertFalse(str_contains($identity, 'Pod parent'));

        $this->assertTrue(str_contains($origin, '<dt>Pod parent</dt>') && str_contains($origin, 'S. flava'));
        $this->assertTrue(str_contains($origin, '<dt>Pollen parent</dt>') && str_contains($origin, 'S. purpurea'));
        $this->assertTrue(str_contains($origin, '<dt>From</dt>') && str_contains($origin, 'href="/growouts/GO-000001"'));
        $this->assertTrue(str_contains($origin, '<dt>Picked out</dt>'));
        $this->assertFalse(str_contains($origin, 'Added by'), 'That line moved to the foot.');
    }

    public function testOriginIsShownForAPlantWithNoCross(): void
    {
        $origin = self::oneLine(self::card($this->send('GET', self::UNNAMED_PAGE)->body(), 'Origin'));

        $this->assertTrue(str_contains($origin, '<dt>Parents</dt> <dd><span class="muted">Not from a recorded cross</span></dd>'));
        $this->assertTrue(str_contains($origin, 'Entered directly, with no Growout'));
        $this->assertTrue(str_contains($origin, '<dt>Picked out or acquired</dt> <dd><span class="muted">Not recorded</span></dd>'));
    }

    public function testTheParentRecordFormsStayInOriginForTheEditorOnly(): void
    {
        $this->assertFalse(str_contains($this->send('GET', self::PAGE)->body(), 'Parent plant records'));
        $this->assertFalse(str_contains($this->send('GET', self::PAGE, $this->otherGrower)->body(), 'Parent plant records'));
        $this->assertTrue(str_contains(self::card($this->send('GET', self::PAGE, $this->grower)->body(), 'Origin'), '<h3>Parent plant records</h3>'));
    }

    // ---- Custom fields in their cards ---------------------------------------

    public function testACustomFieldIsDrawnInTheCardItsSectionNames(): void
    {
        $this->makeField(RecordType::Plant, 'Kind of plant', 'short_text', ['section' => 'Identity']);
        $this->makeField(RecordType::Plant, 'Wild locale', 'short_text', ['section' => 'origin']);
        $this->makeField(RecordType::Plant, 'Bench', 'short_text', ['section' => 'Greenhouse']);
        $this->makeField(RecordType::Plant, 'Ploidy', 'short_text', ['section' => 'Traits']);
        $this->makeField(RecordType::Plant, 'Nickname', 'short_text');
        $this->saveCustom([
            'kind_of_plant' => 'Seed-grown individual', 'wild_locale' => 'Okaloosa Co.', 'bench' => 'north-seven',
            'ploidy' => 'diploid', 'nickname' => 'Reddy',
        ]);

        $page = $this->send('GET', self::PAGE)->body();
        $identity = self::card($page, 'Identity');
        $origin = self::card($page, 'Origin');
        $more = self::oneLine(self::card($page, 'More details'));

        $this->assertTrue(str_contains($identity, '<dt>Kind of plant</dt>') && str_contains($identity, 'Seed-grown individual'));
        $this->assertFalse(str_contains($identity, '<h3>'), 'No heading inside the card: the card is the heading.');
        $this->assertTrue(str_contains($origin, '<dt>Wild locale</dt>') && str_contains($origin, 'Okaloosa Co.'), 'Capitals do not matter.');

        $this->assertTrue(str_contains($more, '<h3>Greenhouse</h3>') && str_contains($more, 'north-seven'), 'Grouped by its section, as before.');
        $this->assertTrue(str_contains(self::card($page, 'Traits'), '<dt>Ploidy</dt>') && !str_contains($more, 'diploid'), 'In the Traits card, not under More details.');
        $this->assertTrue(str_contains($more, 'Reddy'), 'A field with no section.');
        foreach (['Seed-grown individual', 'Okaloosa Co.'] as $elsewhere) {
            $this->assertFalse(str_contains($more, $elsewhere));
        }
        foreach (['Seed-grown individual', 'Okaloosa Co.', 'north-seven', 'diploid', 'Reddy'] as $value) {
            $this->assertSame(1, substr_count($page, $value), "$value is drawn once.");
        }
    }

    public function testMoreDetailsIsHiddenWhenThereIsNothingInIt(): void
    {
        $this->makeField(RecordType::Plant, 'Wild locale', 'short_text', ['section' => 'Origin']);
        $this->makeField(RecordType::Plant, 'Bench', 'short_text');
        $this->saveCustom(['wild_locale' => 'Okaloosa Co.']);

        $this->assertFalse(str_contains($this->send('GET', self::PAGE, $this->grower)->body(), 'More details'));
    }

    public function testAnEmptyCustomFieldAddsNoRowToItsCard(): void
    {
        $this->makeField(RecordType::Plant, 'Wild locale', 'short_text', ['section' => 'Origin']);

        $this->assertFalse(str_contains($this->send('GET', self::PAGE, $this->grower)->body(), 'Wild locale'));
    }

    /** Who sees a private custom field is unchanged, whichever card draws it. */
    public function testAPrivateFieldInACardIsSeenOnlyByThoseWhoSawItBefore(): void
    {
        $this->makeField(RecordType::Plant, 'Source note', 'short_text', ['section' => 'Origin', 'is_public' => false]);
        $this->makeField(RecordType::Plant, 'Bench', 'short_text', ['is_public' => false]);
        $this->saveCustom(['source_note' => 'swap-with-Pat', 'bench' => 'north-seven']);

        foreach ([null, $this->otherGrower] as $viewer) {
            $page = $this->send('GET', self::PAGE, $viewer)->body();
            $this->assertFalse(str_contains($page, 'swap-with-Pat') || str_contains($page, 'Source note'));
            $this->assertFalse(str_contains($page, 'north-seven') || str_contains($page, 'More details'), 'A card with only private rows is not drawn.');
            $this->assertFalse(str_contains($page, '(private)'));
        }
        foreach ([$this->grower, $this->moderator, $this->admin] as $viewer) {
            $page = $this->send('GET', self::PAGE, $viewer)->body();
            $this->assertTrue(str_contains(self::card($page, 'Origin'), 'swap-with-Pat <span class="muted small">(private)</span>'), 'Marked as private.');
            $this->assertTrue(str_contains(self::card($page, 'More details'), 'north-seven <span class="muted small">(private)</span>'));
        }
    }

    // ---- The foot line -------------------------------------------------------

    public function testTheFootSaysWhoAddedThePlantToEveryViewer(): void
    {
        foreach ([null, $this->otherGrower, $this->grower, $this->moderator] as $viewer) {
            $foot = self::oneLine(self::foot($this->send('GET', self::PAGE, $viewer)->body()));
            $this->assertTrue(str_contains($foot, 'Added by <a href="/growers/' . $this->grower->id . '">Gus Grower</a>, '), 'A listed grower is a link.');
            $this->assertFalse(str_contains($foot, 'last changed'), 'Never changed: nothing is said.');
        }
    }

    public function testAnAdderWhoIsNotOnTheGrowersListIsNamedWithoutALink(): void
    {
        $this->db->run('UPDATE users SET list_on_growers = 0 WHERE id = ?', [$this->grower->id]);
        $foot = self::foot($this->send('GET', self::PAGE)->body());

        $this->assertTrue(str_contains($foot, 'Added by Gus Grower, '));
        $this->assertFalse(str_contains($foot, '/growers/'));
    }

    public function testLastChangedIsSaidOnceTheRecordWasChanged(): void
    {
        $this->app()->plantService()->update($this->moderator, $this->picked->id, ['name' => 'Bigger Red', 'reason' => 'Spelling.'], []);

        foreach ([null, $this->grower] as $viewer) {
            $foot = self::oneLine(self::foot($this->send('GET', self::PAGE, $viewer)->body()));
            $this->assertTrue(str_contains($foot, '· last changed by Mo Moderator, '));
        }
    }

    public function testTheHistoryLinkSitsInTheFootForModeratorsAndAdminsOnly(): void
    {
        foreach ([null, $this->otherGrower, $this->grower] as $viewer) {
            $this->assertFalse(str_contains($this->send('GET', self::PAGE, $viewer)->body(), 'History of changes'));
        }
        foreach ([$this->moderator, $this->admin] as $viewer) {
            $this->assertTrue(str_contains(self::foot($this->send('GET', self::PAGE, $viewer)->body()), 'History of changes'));
        }
    }

    // ---- The Stage card (D189) ------------------------------------------------

    public function testTheStageHistoryIsAListInBlocksOnAPhone(): void
    {
        $this->app()->plantStageService()->change($this->grower, $this->picked->id, 'candidate', 'Darkest veining in the batch');
        $stage = self::card($this->send('GET', self::PAGE)->body(), 'Stage');

        // .list-blocks (D181): the date, From and To share a line, each value after its column's name.
        $this->assertTrue(str_contains($stage, '<table class="table list-blocks">'), 'The shared phone layout, no rules of its own.');
        $this->assertTrue(str_contains($stage, '<td class="list-blocks__count" data-label="From">Individual Plant Record</td>'));
        $this->assertTrue(str_contains($stage, 'data-label="To">Candidate</td>'));
        $this->assertTrue(str_contains($stage, '<td data-label="By">Gus Grower</td>'));
        $this->assertTrue(str_contains($stage, 'Darkest veining in the batch'));
    }

    // ---- Helpers -------------------------------------------------------------

    /** Save custom field values on SARR-000001 as its editor, keeping its name. */
    private function saveCustom(array $values): void
    {
        $this->app()->plantService()->update($this->grower, $this->picked->id, ['name' => 'Big Red'], $values);
    }

    /** The header card's HTML. */
    private static function header(string $page): string
    {
        return self::sectionFrom($page, 'class="card plant-header"');
    }

    /** The HTML of the card with this <h2>, up to the end of its section. */
    private static function card(string $page, string $title): string
    {
        return self::sectionFrom($page, "<h2>$title</h2>");
    }

    /** From the foot line to the end of the page's main part. */
    private static function foot(string $page): string
    {
        $start = strpos($page, 'class="record-foot"');
        if ($start === false) {
            return '';
        }

        return substr($page, $start, (int) strpos($page, '</main>', $start) - $start);
    }

    /** From a mark to the next "</section>"; empty when the mark is not on the page. */
    private static function sectionFrom(string $page, string $mark): string
    {
        $start = strpos($page, $mark);
        if ($start === false) {
            return '';
        }

        return substr($page, $start, (int) strpos($page, '</section>', $start) - $start);
    }

    /** HTML with every run of white space made one space, so a line break in a template does not matter. */
    private static function oneLine(string $html): string
    {
        return (string) preg_replace('/\s+/', ' ', $html);
    }
}
