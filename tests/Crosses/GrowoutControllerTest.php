<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Crosses;

use SarrSelectReg\Crosses\GrowoutService;

/**
 * Growout pages, including losses and the Moderator-only strike-out,
 * sent through App::handle().
 */
final class GrowoutControllerTest extends ControllerTestCase
{
    public function testShowPageIsOpenToVisitors(): void
    {
        $response = $this->send('GET', '/growouts/GO-000001');

        $this->assertSame(200, $response->status());
        $this->assertTrue(str_contains($response->body(), 'GO-000001'));
    }

    public function testUnknownCodesAreNotFound(): void
    {
        $this->assertSame(404, $this->send('GET', '/growouts/GO-000099')->status());
        $this->assertSame(404, $this->send('GET', '/growouts/SC-000001')->status());
        $this->assertSame(404, $this->send('GET', '/growouts/GO-000099/edit', $this->grower)->status());
        $this->assertSame(404, $this->send('GET', '/seed-crosses/SC-000099/growouts/new', $this->grower)->status());
        $this->assertSame(404, $this->send('POST', '/growouts/GO-000099/losses', $this->grower, $this->validLoss())->status());
    }

    public function testNonStandardCodesRedirectToTheStandardCode(): void
    {
        $this->assertRedirect($this->send('GET', '/growouts/go-1'), '/growouts/GO-000001');
    }

    public function testSignedOutVisitorsAreSentToSignIn(): void
    {
        $this->assertRedirect(
            $this->send('GET', '/seed-crosses/SC-000001/growouts/new'),
            '/sign-in?next=%2Fseed-crosses%2FSC-000001%2Fgrowouts%2Fnew'
        );
        $this->assertRedirect($this->send('GET', '/growouts/GO-000001/edit'), '/sign-in?next=%2Fgrowouts%2FGO-000001%2Fedit');
        $this->assertRedirect($this->send('POST', '/seed-crosses/SC-000001/growouts/new', null, $this->validInput()), '/sign-in?next=%2F');
        $this->assertRedirect($this->send('POST', '/growouts/GO-000001/edit', null, $this->validInput()), '/sign-in?next=%2F');
        $this->assertRedirect($this->send('POST', '/growouts/GO-000001/losses', null, $this->validLoss()), '/sign-in?next=%2F');
        $this->assertRedirect($this->send('POST', '/growouts/GO-000001/losses/1/strike', null, ['reason' => 'x']), '/sign-in?next=%2F');
    }

    public function testNewFormOpensForASignedInGrower(): void
    {
        $this->assertSame(200, $this->send('GET', '/seed-crosses/SC-000001/growouts/new', $this->otherGrower)->status());
    }

    public function testCreateAddsAGrowoutAndRedirectsToIt(): void
    {
        $response = $this->send('POST', '/seed-crosses/SC-000001/growouts/new', $this->otherGrower, $this->validInput());

        $this->assertRedirect($response, '/growouts/GO-000002');
        $this->assertSame(200, $this->send('GET', '/growouts/GO-000002')->status());
    }

    public function testCreateWithInvalidInputGives422(): void
    {
        // No sown date, and more seeds germinated than sown.
        $response = $this->send('POST', '/seed-crosses/SC-000001/growouts/new', $this->grower, [
            'grower' => GrowoutService::GROWER_MEMBER, 'seeds_sown' => '5', 'germinated' => '9',
        ]);

        $this->assertSame(422, $response->status());
        $this->assertSame(1, (int) $this->db->fetchValue('SELECT COUNT(*) FROM growouts'), 'Nothing was saved.');
    }

    public function testEditFormIsOnlyForTheCreatorModeratorsAndAdmins(): void
    {
        $this->assertSame(200, $this->send('GET', '/growouts/GO-000001/edit', $this->grower)->status());
        $this->assertSame(200, $this->send('GET', '/growouts/GO-000001/edit', $this->moderator)->status());
        $this->assertSame(403, $this->send('GET', '/growouts/GO-000001/edit', $this->otherGrower)->status());
    }

    public function testAGrowerCannotUpdateAnotherGrowersGrowoutButAModeratorCan(): void
    {
        $change = $this->validInput(['seeds_sown' => '40', 'germinated' => '12']);

        $this->assertSame(403, $this->send('POST', '/growouts/GO-000001/edit', $this->otherGrower, $change)->status());
        $this->assertSame(20, $this->app()->growoutRepository()->find($this->growout->id)->seedsSown, 'Unchanged.');

        $this->assertModeratorMustGiveAReason('/growouts/GO-000001', $this->grower, $change, 'growout');
        $this->assertSame(40, $this->app()->growoutRepository()->find($this->growout->id)->seedsSown);
    }

    public function testUpdateWithInvalidInputGives422(): void
    {
        $response = $this->send('POST', '/growouts/GO-000001/edit', $this->grower, $this->validInput(['seeds_sown' => 'many']));

        $this->assertSame(422, $response->status());
    }

    public function testLossesCanBeAddedByTheCreatorButNotAnotherGrower(): void
    {
        $this->assertRedirect($this->send('POST', '/growouts/GO-000001/losses', $this->grower, $this->validLoss()), '/growouts/GO-000001');
        $this->assertSame(1, count($this->app()->growoutRepository()->losses($this->growout->id)));

        $this->assertSame(403, $this->send('POST', '/growouts/GO-000001/losses', $this->otherGrower, $this->validLoss())->status());
        $this->assertSame(1, count($this->app()->growoutRepository()->losses($this->growout->id)));
    }

    public function testAnInvalidLossIsRefusedWithAMessageAndNothingSaved(): void
    {
        // A page reload follows the redirect, so the error is a flash message, not a 422.
        $response = $this->send('POST', '/growouts/GO-000001/losses', $this->grower, $this->validLoss(['lost' => '0']));

        $this->assertRedirect($response, '/growouts/GO-000001');
        $this->assertSame(0, count($this->app()->growoutRepository()->losses($this->growout->id)));
    }

    public function testAGrowerCannotStrikeOutALossButAModeratorCan(): void
    {
        $this->send('POST', '/growouts/GO-000001/losses', $this->grower, $this->validLoss());
        $loss = $this->app()->growoutRepository()->losses($this->growout->id)[0];
        $path = "/growouts/GO-000001/losses/{$loss->id}/strike";

        // Even the growout's own creator may not: it is a moderation action.
        $this->assertSame(403, $this->send('POST', $path, $this->grower, ['reason' => 'typo'])->status());
        $this->assertFalse($this->app()->growoutRepository()->findLoss($loss->id)->isStruck(), 'Still counted.');

        $this->assertRedirect($this->send('POST', $path, $this->moderator, ['reason' => 'typo']), '/growouts/GO-000001');
        $this->assertTrue($this->app()->growoutRepository()->findLoss($loss->id)->isStruck(), 'Now struck out.');
    }

    public function testStrikingOutNeedsAReasonAndARealEntry(): void
    {
        $this->send('POST', '/growouts/GO-000001/losses', $this->grower, $this->validLoss());
        $loss = $this->app()->growoutRepository()->losses($this->growout->id)[0];

        // No reason: flash message and the entry still counts.
        $this->send('POST', "/growouts/GO-000001/losses/{$loss->id}/strike", $this->moderator, ['reason' => '  ']);
        $this->assertFalse($this->app()->growoutRepository()->findLoss($loss->id)->isStruck());

        $this->assertSame(404, $this->send('POST', '/growouts/GO-000001/losses/999/strike', $this->moderator, ['reason' => 'x'])->status());
        $this->assertSame(404, $this->send('POST', '/growouts/GO-000001/losses/abc/strike', $this->moderator, ['reason' => 'x'])->status());
    }

    /**
     * A valid growout form submission.
     *
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function validInput(array $overrides = []): array
    {
        return $overrides + [
            'grower' => GrowoutService::GROWER_MEMBER, 'grower_name' => '',
            'sown_date' => ['year' => '2026', 'month' => '2'], 'seeds_sown' => '30', 'germinated' => '15',
        ];
    }

    /**
     * A valid loss form submission.
     *
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function validLoss(array $overrides = []): array
    {
        return $overrides + ['loss_date' => ['year' => '2026', 'month' => '3'], 'lost' => '2', 'note' => 'damping off'];
    }
}
