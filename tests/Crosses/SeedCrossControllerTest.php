<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Crosses;

use SarrSelectReg\Crosses\SeedCrossService;

/**
 * Seed Cross pages, sent through App::handle().
 */
final class SeedCrossControllerTest extends ControllerTestCase
{
    public function testShowPageIsOpenToVisitors(): void
    {
        $response = $this->send('GET', '/seed-crosses/SC-000001');

        $this->assertSame(200, $response->status());
        $this->assertTrue(str_contains($response->body(), 'SC-000001'));
    }

    public function testUnknownCodesAreNotFound(): void
    {
        $this->assertSame(404, $this->send('GET', '/seed-crosses/SC-000099')->status());
        $this->assertSame(404, $this->send('GET', '/seed-crosses/DC-000001')->status());
        $this->assertSame(404, $this->send('GET', '/seed-crosses/SC-000099/edit', $this->grower)->status());
        // The parent cross of a new seed cross must exist too.
        $this->assertSame(404, $this->send('GET', '/crosses/DC-000099/seed-crosses/new', $this->grower)->status());
        $this->assertSame(404, $this->send('POST', '/crosses/DC-000099/seed-crosses/new', $this->grower, $this->validInput())->status());
    }

    public function testNonStandardCodesRedirectToTheStandardCode(): void
    {
        $this->assertRedirect($this->send('GET', '/seed-crosses/sc-1'), '/seed-crosses/SC-000001');
    }

    public function testSignedOutVisitorsAreSentToSignIn(): void
    {
        $this->assertRedirect(
            $this->send('GET', '/crosses/DC-000001/seed-crosses/new'),
            '/sign-in?next=%2Fcrosses%2FDC-000001%2Fseed-crosses%2Fnew'
        );
        $this->assertRedirect($this->send('GET', '/seed-crosses/SC-000001/edit'), '/sign-in?next=%2Fseed-crosses%2FSC-000001%2Fedit');
        $this->assertRedirect($this->send('POST', '/crosses/DC-000001/seed-crosses/new', null, $this->validInput()), '/sign-in?next=%2F');
        $this->assertRedirect($this->send('POST', '/seed-crosses/SC-000001/edit', null, $this->validInput()), '/sign-in?next=%2F');
    }

    public function testNewFormOpensForASignedInGrower(): void
    {
        $this->assertSame(200, $this->send('GET', '/crosses/DC-000001/seed-crosses/new', $this->otherGrower)->status());
    }

    public function testCreateAddsASeedCrossAndRedirectsToIt(): void
    {
        $response = $this->send('POST', '/crosses/DC-000001/seed-crosses/new', $this->otherGrower, $this->validInput());

        $this->assertRedirect($response, '/seed-crosses/SC-000002');
        $this->assertSame(200, $this->send('GET', '/seed-crosses/SC-000002')->status());
    }

    public function testCreateWithInvalidInputGives422(): void
    {
        $response = $this->send('POST', '/crosses/DC-000001/seed-crosses/new', $this->grower, [
            'made_by' => SeedCrossService::MADE_BY_MEMBER, 'seed_count' => 'lots',
        ]);

        $this->assertSame(422, $response->status());
        $this->assertSame(1, (int) $this->db->fetchValue('SELECT COUNT(*) FROM seed_crosses'), 'Nothing was saved.');
    }

    public function testEditFormIsOnlyForTheCreatorModeratorsAndAdmins(): void
    {
        $this->assertSame(200, $this->send('GET', '/seed-crosses/SC-000001/edit', $this->grower)->status());
        $this->assertSame(200, $this->send('GET', '/seed-crosses/SC-000001/edit', $this->moderator)->status());
        $this->assertSame(403, $this->send('GET', '/seed-crosses/SC-000001/edit', $this->otherGrower)->status());
    }

    public function testAGrowerCannotUpdateAnotherGrowersSeedCrossButAModeratorCan(): void
    {
        $change = $this->validInput(['seed_count' => '77']);

        $this->assertSame(403, $this->send('POST', '/seed-crosses/SC-000001/edit', $this->otherGrower, $change)->status());
        $this->assertSame(null, $this->app()->seedCrossRepository()->find($this->seedCross->id)->seedCount, 'Unchanged.');

        $this->assertModeratorMustGiveAReason('/seed-crosses/SC-000001', $this->grower, $change, 'seed_cross');
        $this->assertSame(77, $this->app()->seedCrossRepository()->find($this->seedCross->id)->seedCount);
    }

    public function testUpdateWithInvalidInputGives422(): void
    {
        $response = $this->send('POST', '/seed-crosses/SC-000001/edit', $this->grower, $this->validInput(['made_by' => SeedCrossService::MADE_BY_OTHER, 'made_by_name' => '']));

        $this->assertSame(422, $response->status());
    }

    /**
     * A valid seed cross form submission.
     *
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function validInput(array $overrides = []): array
    {
        return $overrides + [
            'made_by' => SeedCrossService::MADE_BY_MEMBER, 'made_by_name' => '',
            'cross_date' => ['year' => '2026', 'month' => '5'], 'harvest_date' => [], 'seed_count' => '',
        ];
    }
}
