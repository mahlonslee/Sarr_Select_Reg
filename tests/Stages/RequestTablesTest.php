<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Stages;

use SarrSelectReg\Corrections\CorrectionTarget;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Plants\Stage;
use SarrSelectReg\Stages\StageRequest;
use SarrSelectReg\Stages\StageRequestService;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * The request and review pages after the second browser review (DECISIONS
 * D190): the Reviews queue leaves out the Note column of the suggested
 * corrections, My requests leaves out "By", a plant below Select says how it
 * moves on, and the evidence card's numbers have a thousands separator. On a
 * phone each request is a block (D226).
 *
 * SARR-1 "Big Red" is a Cultivar added by $grower; $otherGrower asks for
 * Registered Cultivar.
 */
final class RequestTablesTest extends ControllerTestCase
{
    private Plant $cultivar;

    public function setUp(): void
    {
        parent::setUp();
        $picked = $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Big Red', 'clone_name' => 'Big Red'], []);
        $this->cultivar = $this->app()->plantStageService()->change($this->admin, $picked->id, Stage::Cultivar->value, 'Set up for the test');
    }

    public function testTheReviewQueueShowsNoNoteColumnForSuggestions(): void
    {
        $this->app()->correctionService()->suggest($this->otherGrower, CorrectionTarget::Plant, $this->cultivar->id, 'name', 'Big Red Sunset', 'The label says so.');

        $page = $this->send('GET', '/reviews', $this->moderator)->body();
        $corrections = substr($page, (int) strpos($page, '<h2>Suggested corrections</h2>'));
        $this->assertTrue(str_contains($corrections, '<th scope="col">Status</th>'), 'Status marks the ones the creator declined.');
        $this->assertFalse(str_contains($corrections, '<th scope="col">Note</th>'), 'Empty until a suggestion is decided.');

        // The member's own page still shows the note, where a decision is read.
        $this->assertTrue(str_contains($this->send('GET', '/my/suggestions', $this->otherGrower)->body(), '<th scope="col">Note</th>'));
    }

    public function testMyRequestsHasNoByColumn(): void
    {
        $made = $this->ask();

        $mine = $this->send('GET', '/my/requests', $this->otherGrower)->body();
        $this->assertTrue(str_contains($mine, '>Request 1</a>'));
        $this->assertFalse(str_contains($mine, '<th scope="col">By</th>'), 'It would always name the member.');

        // Elsewhere (a plant's page, beside another request) the table still says who asked.
        $table = $this->app()->view()->partial('partials/request-table', ['requests' => [$made]]);
        $this->assertTrue(str_contains($table, '<th scope="col">By</th>') && str_contains($table, '<td data-label="By">' . $this->otherGrower->displayName . '</td>'));
    }

    public function testARequestIsABlockOnAPhone(): void
    {
        $made = $this->ask();

        $open = $this->send('GET', '/my/requests', $this->otherGrower)->body();
        $this->assertTrue(str_contains($open, '<table class="table list-blocks">'));
        $this->assertTrue(str_contains($open, '<td class="list-blocks__title"><a href="' . $made->path() . '">Request 1</a>'));
        foreach (['Plant', 'Asked', 'For', 'Status'] as $label) {
            $this->assertTrue(str_contains($open, 'data-label="' . $label . '"'), $label);
        }
        $this->assertTrue(str_contains($open, '<td class="list-blocks__empty"></td>'), 'Not decided yet: no note to show.');

        $this->app()->stageRequestService()->decide($this->admin, $made->id, StageRequestService::DECLINE, 'More photos first.');
        $declined = $this->send('GET', '/my/requests', $this->otherGrower)->body();
        $this->assertTrue(str_contains($declined, '<td data-label="Note">More photos first.</td>'));
    }

    public function testAPlantBelowSelectSaysWhoMovesItOn(): void
    {
        $individual = $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Seedling'], []);
        $reader = $this->app()->stageRequestReader();

        $this->assertSame(
            ['SARR-000002 is an Individual Plant Record. Its grower moves it to Candidate and to Select on its page; '
                . 'a request is needed from Select upward, for Cultivar.'],
            $reader->blockers($individual)
        );

        $candidate = $this->app()->plantStageService()->change($this->grower, $individual->id, Stage::Candidate->value, 'Worth watching');
        $this->assertSame(
            ['SARR-000002 is a Candidate. Its grower moves it to Select on its page; a request is needed from Select upward, for Cultivar.'],
            $reader->blockers($candidate)
        );

        $page = $this->send('GET', '/plants/SARR-000002/requests/new', $this->otherGrower)->body();
        $this->assertTrue(str_contains($page, 'Its grower moves it to Select on its page'));
        $this->assertFalse(str_contains($page, ' is: '), 'No form-like colon.');
    }

    public function testTheEvidenceNumbersHaveAThousandsSeparator(): void
    {
        $made = $this->ask();
        $kept = $made->evidenceAsked;
        $kept['photos'] = 2608;
        $kept['collections'] = 1200;
        $this->db->run('UPDATE stage_requests SET evidence_asked = ? WHERE id = ?', [json_encode($kept, JSON_THROW_ON_ERROR), $made->id]);

        $page = $this->send('GET', $made->path(), $this->moderator)->body();
        $this->assertTrue(str_contains($page, '<dd>2,608</dd>'), 'Photos.');
        $this->assertTrue(str_contains($page, '1,200 growing it then'), 'Collections.');

        $card = $this->app()->view()->partial('partials/evidence-summary', ['evidence' => [
            'photos' => 5, 'guidelines' => [['label' => 'Photos', 'needed' => 10, 'have' => 2608, 'met' => true]],
        ]]);
        $this->assertTrue(str_contains($card, '(2,608; needs 10)'), 'A guideline\'s numbers too.');
    }

    private function ask(): StageRequest
    {
        return $this->app()->stageRequestService()->ask($this->otherGrower, $this->cultivar->id, 'Grown widely.', '');
    }
}
