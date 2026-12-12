<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Plants;

use SarrSelectReg\Crosses\GrowoutService;
use SarrSelectReg\Fields\RecordType;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * Individual Plant Record pages, sent through App::handle(). The sample chain
 * (DC-1 > SC-1 > GO-1, added by $grower) comes from ControllerTestCase.
 */
final class PlantControllerTest extends ControllerTestCase
{
    private Plant $picked;
    private Plant $direct;

    public function setUp(): void
    {
        parent::setUp();
        $service = $this->app()->plantService();
        $this->picked = $service->pickOut($this->grower, $this->growout->id, ['name' => 'Big Red'], []);
        $this->direct = $service->createDirect($this->otherGrower, ['no_cross' => true, 'name' => 'Old clone'], []);
    }

    public function testListAndPlantPagesAreOpenToVisitors(): void
    {
        $list = $this->send('GET', '/plants');
        $this->assertSame(200, $list->status());
        $this->assertTrue(str_contains($list->body(), 'SARR-000001') && str_contains($list->body(), 'SARR-000002'));
        $this->assertFalse(str_contains($list->body(), 'Add a plant'), 'No add button for visitors.');

        $show = $this->send('GET', '/plants/SARR-000001');
        $this->assertSame(200, $show->status());
        $this->assertTrue(str_contains($show->body(), 'Big Red'));
        $this->assertTrue(str_contains($show->body(), 'S. flava'), 'The cross parents are shown.');
        $this->assertTrue(str_contains($show->body(), '/growouts/GO-000001'), 'It links back to its growout.');
        $this->assertFalse(str_contains($show->body(), '/plants/SARR-000001/edit'));

        $this->assertTrue(str_contains($this->send('GET', '/plants/SARR-000002')->body(), 'Not from a recorded cross'));
    }

    public function testPrivateCustomFieldsAreHiddenFromVisitorsAndOtherGrowers(): void
    {
        $this->makeField(RecordType::Plant, 'Bench', 'short_text', ['is_public' => false]);
        $this->app()->plantService()->update($this->grower, $this->picked->id, ['name' => 'Big Red'], ['bench' => 'north-seven']);

        $this->assertFalse(str_contains($this->send('GET', '/plants/SARR-000001')->body(), 'north-seven'));
        $this->assertFalse(str_contains($this->send('GET', '/plants/SARR-000001', $this->otherGrower)->body(), 'north-seven'));
        $this->assertTrue(str_contains($this->send('GET', '/plants/SARR-000001', $this->grower)->body(), 'north-seven'));
        $this->assertTrue(str_contains($this->send('GET', '/plants/SARR-000001', $this->moderator)->body(), 'north-seven'));
    }

    public function testUnknownCodesAreNotFoundAndLooseCodesRedirect(): void
    {
        $this->assertSame(404, $this->send('GET', '/plants/SARR-000099')->status());
        $this->assertSame(404, $this->send('GET', '/plants/GO-000001')->status());
        $this->assertSame(404, $this->send('GET', '/growouts/GO-000099/plants/new', $this->grower)->status());
        $this->assertRedirect($this->send('GET', '/plants/sarr-1'), '/plants/SARR-000001');
    }

    public function testSignedOutVisitorsAreSentToSignIn(): void
    {
        $this->assertRedirect($this->send('GET', '/plants/new'), '/sign-in?next=%2Fplants%2Fnew');
        $this->assertRedirect($this->send('GET', '/plants/SARR-000001/edit'), '/sign-in?next=%2Fplants%2FSARR-000001%2Fedit');
        $this->assertRedirect($this->send('GET', '/growouts/GO-000001/plants/new'), '/sign-in?next=%2Fgrowouts%2FGO-000001%2Fplants%2Fnew');
        foreach (['/plants/new', '/plants/SARR-000001/edit', '/growouts/GO-000001/plants/new'] as $path) {
            $this->assertRedirect($this->send('POST', $path, null, ['name' => 'x']), '/sign-in?next=%2F', $path);
        }
        $this->assertSame(2, (int) $this->db->fetchValue('SELECT COUNT(*) FROM plants'));
    }

    public function testPickingOutThroughTheGrowoutPage(): void
    {
        $growoutPage = $this->send('GET', '/growouts/GO-000001', $this->grower)->body();
        $this->assertTrue(str_contains($growoutPage, '/growouts/GO-000001/plants/new'), 'The pick-out button.');
        $this->assertTrue(str_contains($growoutPage, '/plants/SARR-000001'), 'Plants already picked out are listed.');

        $form = $this->send('GET', '/growouts/GO-000001/plants/new', $this->grower);
        $this->assertSame(200, $form->status());
        $this->assertFalse(str_contains($form->body(), 'name="pod_parent"'), 'Parents come from the cross.');

        $response = $this->send('POST', '/growouts/GO-000001/plants/new', $this->grower, ['name' => 'Clone 2', 'picked_date' => ['year' => '2027']]);
        $this->assertRedirect($response, '/plants/SARR-000003');
        $this->assertTrue(str_contains($this->send('GET', '/plants/SARR-000003')->body(), 'Clone 2'));
    }

    public function testAnotherGrowerCannotPickFromTheGrowoutAndSeesNoButton(): void
    {
        $this->assertFalse(str_contains($this->send('GET', '/growouts/GO-000001', $this->otherGrower)->body(), '/growouts/GO-000001/plants/new'), 'No pick-out button.');
        $this->assertSame(403, $this->send('GET', '/growouts/GO-000001/plants/new', $this->otherGrower)->status());
        $this->assertSame(403, $this->send('POST', '/growouts/GO-000001/plants/new', $this->otherGrower, ['name' => 'x'])->status());
        // A Moderator may edit the Growout, but does not pick plants out of it (D53).
        $this->assertSame(403, $this->send('GET', '/growouts/GO-000001/plants/new', $this->moderator)->status());
        $this->assertFalse(str_contains($this->send('GET', '/growouts/GO-000001', $this->moderator)->body(), '/growouts/GO-000001/plants/new'));
    }

    public function testAFullGrowoutOffersNoMorePicks(): void
    {
        $this->app()->growoutService()->update($this->grower, $this->growout->id, [
            'grower' => GrowoutService::GROWER_MEMBER, 'sown_date' => ['year' => '2026'], 'seeds_sown' => '20', 'germinated' => '1',
        ], []);

        $this->assertFalse(str_contains($this->send('GET', '/growouts/GO-000001', $this->grower)->body(), '/growouts/GO-000001/plants/new'));
        $this->assertRedirect($this->send('GET', '/growouts/GO-000001/plants/new', $this->grower), '/growouts/GO-000001');
        $refused = $this->send('POST', '/growouts/GO-000001/plants/new', $this->grower, ['name' => 'One too many']);
        $this->assertSame(422, $refused->status());
        $this->assertTrue(str_contains($refused->body(), 'already have plant records'));
    }

    public function testDirectEntryShowsItsMistakesAndThenSaves(): void
    {
        $this->assertSame(200, $this->send('GET', '/plants/new', $this->grower)->status());

        $bad = $this->send('POST', '/plants/new', $this->grower, ['name' => 'Typed name', 'pod_parent' => 'S. alata']);
        $this->assertSame(422, $bad->status());
        $this->assertTrue(str_contains($bad->body(), 'Typed name'), 'What was typed is kept.');
        $this->assertTrue(str_contains($bad->body(), 'pollen parent'));

        $good = $this->send('POST', '/plants/new', $this->grower, ['pod_parent' => 'S. alata', 'pollen_parent' => 'S. minor']);
        $this->assertRedirect($good, '/plants/SARR-000003');
    }

    public function testEditingIsForWhoeverAddedThePlantAndModerators(): void
    {
        $this->assertSame(403, $this->send('GET', '/plants/SARR-000002/edit', $this->grower)->status());
        $this->assertSame(403, $this->send('POST', '/plants/SARR-000002/edit', $this->grower, ['name' => 'Mine now', 'no_cross' => '1'])->status());

        $this->assertSame(200, $this->send('GET', '/plants/SARR-000002/edit', $this->otherGrower)->status());
        $this->assertModeratorMustGiveAReason('/plants/SARR-000002', $this->otherGrower, ['name' => 'Older clone', 'no_cross' => '1'], 'plant');
        $this->assertSame('Older clone', $this->app()->plantRepository()->find($this->direct->id)->name);
    }

    public function testSearchByIdGoesToTheRecordFromEitherSearchBox(): void
    {
        $this->assertRedirect($this->send('GET', '/plants', null, [], ['q' => 'sarr 2']), '/plants/SARR-000002');
        $this->assertRedirect($this->send('GET', '/crosses', null, [], ['q' => 'SARR-1']), '/plants/SARR-000001');
        $this->assertRedirect($this->send('GET', '/plants', null, [], ['q' => 'GO-1']), '/growouts/GO-000001');
        $this->assertTrue(str_contains($this->send('GET', '/plants', null, [], ['q' => 'SARR-77'])->body(), 'There is no record SARR-000077'));

        $named = $this->send('GET', '/plants', null, [], ['q' => 'old clone'])->body();
        $this->assertTrue(str_contains($named, 'SARR-000002') && !str_contains($named, '/plants/SARR-000001'));
    }

    public function testPlantsIsInTheMenu(): void
    {
        $this->assertTrue(str_contains($this->send('GET', '/')->body(), 'href="/plants"'));
    }
}
