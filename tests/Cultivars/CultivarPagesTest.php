<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Cultivars;

use SarrSelectReg\Core\Response;
use SarrSelectReg\Plants\OtherNameKind;
use SarrSelectReg\Plants\PlantOtherName;
use SarrSelectReg\Stages\StageRequestService;
use SarrSelectReg\Users\User;

/**
 * The cultivar pages, and what other pages say about cultivars (DECISIONS
 * D246 to D249).
 *
 *   CV-1  'Adrian Slack', registered with the ICPS as "Slack Special", no plant; one plant labelled as it
 *   CV-2  'Bris', the plant SARR-2, a Registered Cultivar, also known as "Brissy"
 */
final class CultivarPagesTest extends CultivarTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->app()->cultivarService()->add($this->admin, ['name' => 'Adrian Slack', 'icps_registered' => true, 'icps_name' => 'Slack Special', 'icps_note' => 'CPN 29(4)']);
        $this->app()->plantService()->createDirect($this->grower, ['no_cross' => true, 'name' => 'Tray 4', 'cultivar_label' => 'Adrian Slack'], []);
        $bris = $this->plant('Bris', 'registered_cultivar', 'leucophylla');
        $this->app()->plantOtherNameService()->save($this->grower, $bris->id, [new PlantOtherName('Brissy', OtherNameKind::Label)]);
    }

    public function testTheListShowsEveryCultivarAndItsSearchFindsEachOfItsNames(): void
    {
        $body = $this->open('/cultivars')->body();
        foreach (["&#039;Adrian Slack&#039;", "&#039;Bris&#039;", 'ICPS: Slack Special', 'None confirmed yet', 'SARR-000002'] as $text) {
            $this->assertTrue(str_contains($body, $text), $text);
        }
        $this->assertFalse(str_contains($body, 'href="/cultivars/new"'));
        $this->assertTrue(str_contains($this->open('/cultivars', $this->admin)->body(), 'href="/cultivars/new"'));

        foreach (["'adrian" => 1, 'SPECIAL' => 1, 'brissy' => 2, '2' => 2] as $query => $id) {
            $found = $this->app()->cultivarReader()->listed((string) $query)['rows'];
            $this->assertSame([$id], array_map(static fn (array $row): int => $row['cultivar']->id, $found), (string) $query);
        }
        $this->assertSame([], $this->app()->cultivarReader()->listed('%')['rows']);
        $this->assertTrue(str_contains($this->open('/cultivars', null, ['q' => 'nobody'])->body(), 'No cultivar matches'));
    }

    public function testTheListIsPaged(): void
    {
        $reader = $this->app()->cultivarReader();
        $this->assertSame([['Adrian Slack'], ['Bris']], array_map(
            static fn (int $page): array => array_map(static fn (array $row): string => $row['cultivar']->name, $reader->listed('', $page, 1)['rows']),
            [1, 2]
        ));
    }

    public function testACultivarWithNoPlantSaysSoAndListsThoseLabelledAsIt(): void
    {
        $body = $this->open('/cultivars/CV-000001')->body();
        foreach (['Registered with the ICPS as <strong>Slack Special</strong>', 'CPN 29(4)', 'No plant is confirmed as this cultivar on this site yet', 'Labelled as this (1)', 'SARR-000001'] as $text) {
            $this->assertTrue(str_contains($body, $text), $text);
        }
        $this->assertFalse(str_contains($body, 'Registered here'));
        $this->assertFalse(str_contains($body, 'name="plant_code"'));
        $this->assertTrue(str_contains($this->open('/cultivars/CV-000001', $this->moderator)->body(), 'name="plant_code"'));
    }

    public function testACultivarWithAPlantSaysWhereItIsRegistered(): void
    {
        $body = $this->open('/cultivars/CV-000002', $this->moderator)->body();
        foreach (['Not recorded as registered with the ICPS', 'Registered here', 'Brissy', '/plants/SARR-000002', '/history/cultivar/2'] as $text) {
            $this->assertTrue(str_contains($body, $text), $text);
        }
        $this->assertFalse(str_contains($body, 'name="plant_code"'));
        $this->assertRedirect($this->open('/cultivars/cv-2'), '/cultivars/CV-000002');
        $this->assertSame(404, $this->open('/cultivars/CV-000009')->status());
        $this->assertSame(200, $this->open('/history/cultivar/2', $this->moderator)->status());
    }

    public function testAPlantsPageLinksToItsCultivar(): void
    {
        $labelled = $this->open('/plants/SARR-000001')->body();
        $this->assertTrue(str_contains($labelled, '<dt>Labelled as</dt>') && str_contains($labelled, 'href="/cultivars/CV-000001"'));
        $this->assertFalse(str_contains($labelled, 'registration-label'), 'A label gives no badge.');

        $confirmed = $this->open('/plants/SARR-000002', $this->moderator)->body();
        $this->assertTrue(str_contains($confirmed, '<dt>Confirmed as</dt>') && str_contains($confirmed, 'href="/cultivars/CV-000002"'));
        $this->assertFalse(str_contains($confirmed, 'name="into_code"'), 'It cannot be merged away.');
        $this->assertTrue(str_contains($confirmed, 'cannot be merged away'));
    }

    public function testASearchFindsCultivars(): void
    {
        $this->assertRedirect($this->open('/plants', null, ['q' => 'cv 1']), '/cultivars/CV-000001');
        $this->assertRedirect($this->open('/cultivars', null, ['q' => 'CV-2']), '/cultivars/CV-000002');
        $this->assertTrue(str_contains($this->open('/plants', null, ['q' => 'adrian slack'])->body(), 'href="/cultivars/CV-000001"'));

        $suggested = fn (string $scope): array => array_column(json_decode($this->open('/search/suggest', null, ['q' => 'slack', 'in' => $scope])->body(), true)['suggestions'], 'code');
        $this->assertSame([['CV-000001'], ['CV-000001'], [], []], array_map($suggested, ['records', 'cultivars', 'plants', 'crosses']));
    }

    public function testAReviewerIsToldOfTheRecordAndItsEarlierPlant(): void
    {
        $this->app()->plantStageService()->change($this->admin, 2, 'select', 'Not certain.');
        $second = $this->plant('Bris', 'select');
        $form = $this->open($second->path() . '/requests/new', $this->otherGrower)->body();
        $this->assertTrue(str_contains($form, 'href="/cultivars/CV-000002"') && str_contains($form, 'was its plant before (now: Select)'));

        $request = $this->app()->stageRequestService()->ask($this->otherGrower, $second->id, 'Grown widely.', '');
        $this->assertTrue(str_contains($this->open($request->path(), $this->moderator)->body(), 'was its plant before (now: Select)'));
        $this->app()->stageRequestService()->decide($this->moderator, $request->id, StageRequestService::APPROVE, 'Same clone.');

        $page = $this->open('/cultivars/CV-000002')->body();
        $this->assertTrue(str_contains($page, 'Was its plant before:') && str_contains($page, $second->code()));
        $this->assertFalse(str_contains($this->open($request->path(), $this->moderator)->body(), 'was its plant before'), 'Said only while it is open.');
    }

    public function testApprovingThePlantOfAnIcpsCultivarSaysWhatItBecomes(): void
    {
        $plant = $this->plant('Adrian Slack', 'select');
        $request = $this->app()->stageRequestService()->ask($this->otherGrower, $plant->id, 'Grown widely.', '');
        $page = $this->open($request->path(), $this->moderator)->body();
        $this->assertTrue(str_contains($page, 'It is registered with the ICPS as <strong>Slack Special</strong>'));
        $this->assertTrue((bool) preg_match('/Approving makes SARR-\d+ a Registered Cultivar at once/', $page));

        $app = $this->app($this->moderator);
        $app->stageRequestService()->decide($this->moderator, $request->id, StageRequestService::APPROVE, 'Same clone.');
        $this->assertSame('Registered Cultivar', $this->reread($plant)->stage->label());
    }

    public function testTheFormsSaveAndShowProblems(): void
    {
        $this->assertRedirect($this->send('POST', '/cultivars/new', $this->admin, ['name' => 'Wilkerson Red']), '/cultivars/CV-000003');
        $refused = $this->send('POST', '/cultivars/new', $this->admin, ['name' => 'BRIS', 'originator' => 'Someone']);
        $this->assertSame(422, $refused->status());
        $this->assertTrue(str_contains($refused->body(), 'There is already a cultivar') && str_contains($refused->body(), 'value="Someone"'));
        $this->assertRedirect($this->send('POST', '/cultivars/CV-000003/edit', $this->moderator, ['note' => 'Seen.']), '/cultivars/CV-000003');
        $this->assertSame(422, $this->send('POST', '/cultivars/CV-000001/confirm', $this->moderator, ['plant_code' => 'SARR-1', 'reason' => 'Sure.'])->status());
    }

    /** @param array<string, string> $query */
    private function open(string $path, ?User $user = null, array $query = []): Response
    {
        return $this->send('GET', $path, $user, [], $query);
    }
}
