<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Crosses;

use SarrSelectReg\Crosses\CrossSearch;

/**
 * Directional Cross pages and the /crosses search, sent through App::handle().
 */
final class DirectionalCrossControllerTest extends ControllerTestCase
{
    public function testListAndShowPagesAreOpenToVisitors(): void
    {
        $list = $this->send('GET', '/crosses');
        $this->assertSame(200, $list->status());
        $this->assertTrue(str_contains($list->body(), 'DC-000001'), 'The list shows the sample cross.');

        $show = $this->send('GET', '/crosses/DC-000001');
        $this->assertSame(200, $show->status());
        $this->assertTrue(str_contains($show->body(), 'S. flava'), 'The page names the pod parent.');
    }

    public function testTheOverviewIsShownAPageAtATime(): void
    {
        // With the sample cross (DC-1) that makes one more than a page holds.
        $service = $this->app()->directionalCrossService();
        for ($n = 1; $n <= CrossSearch::PER_PAGE; $n++) {
            $service->create($this->grower, ['pod_parent' => "Pod $n", 'pollen_parent' => 'Pollen flava'], []);
        }

        $first = $this->send('GET', '/crosses')->body();
        $this->assertTrue(str_contains($first, 'Page 1 of 2'));
        $this->assertTrue(str_contains($first, 'href="/crosses?page=2"'), 'A link to the next page.');
        $this->assertFalse(str_contains($first, '/crosses/DC-000001"'), 'The oldest cross is not on page 1.');

        $second = $this->send('GET', '/crosses', null, [], ['page' => '2'])->body();
        $this->assertTrue(str_contains($second, 'Page 2 of 2'));
        $this->assertTrue(str_contains($second, '/crosses/DC-000001"'));
        $this->assertTrue(str_contains($second, 'href="/crosses"'), 'Previous goes to the plain address.');

        // Nonsense in the address shows page 1; a search keeps its text in the links.
        $this->assertTrue(str_contains($this->send('GET', '/crosses', null, [], ['page' => 'x'])->body(), 'Page 1 of 2'));
        $search = $this->send('GET', '/crosses', null, [], ['q' => 'flava'])->body();
        $this->assertTrue(str_contains($search, '51 crosses match'));
        $this->assertTrue(str_contains($search, 'href="/crosses?q=flava&amp;page=2"'));
    }

    public function testAShortListHasNoPageLinks(): void
    {
        $this->assertFalse(str_contains($this->send('GET', '/crosses')->body(), 'class="pagination"'));
    }

    public function testUnknownOrMalformedCodesAreNotFound(): void
    {
        $this->assertSame(404, $this->send('GET', '/crosses/DC-000099')->status());
        $this->assertSame(404, $this->send('GET', '/crosses/nonsense')->status());
        // A code of another record type is not a cross code.
        $this->assertSame(404, $this->send('GET', '/crosses/SC-000001')->status());
        $this->assertSame(404, $this->send('GET', '/crosses/DC-000099/edit', $this->grower)->status());
        $this->assertSame(404, $this->send('POST', '/crosses/DC-000099/edit', $this->grower, [
            'pod_parent' => 'A', 'pollen_parent' => 'B',
        ])->status());
    }

    public function testNonStandardCodesRedirectToTheStandardCode(): void
    {
        $this->assertRedirect($this->send('GET', '/crosses/dc-1'), '/crosses/DC-000001');
        $this->assertRedirect($this->send('GET', '/crosses/DC-1'), '/crosses/DC-000001');
        // Without the hyphen the code is not recognised at all.
        $this->assertSame(404, $this->send('GET', '/crosses/DC000001')->status());
    }

    public function testSignedOutVisitorsAreSentToSignIn(): void
    {
        $signIn = '/sign-in?next=%2Fcrosses%2Fnew';
        $this->assertRedirect($this->send('GET', '/crosses/new'), $signIn);

        // After a POST there is no page worth returning to, so "next" is the home page.
        $home = '/sign-in?next=%2F';
        $this->assertRedirect($this->send('POST', '/crosses/new', null, ['pod_parent' => 'A', 'pollen_parent' => 'B']), $home);
        $this->assertRedirect($this->send('GET', '/crosses/DC-000001/edit'), '/sign-in?next=%2Fcrosses%2FDC-000001%2Fedit');
        $this->assertRedirect($this->send('POST', '/crosses/DC-000001/edit', null, ['pod_parent' => 'A', 'pollen_parent' => 'B']), $home);
    }

    public function testPostWithoutAValidTokenIsRefused(): void
    {
        $response = $this->send('POST', '/crosses/new', $this->grower, ['pod_parent' => 'A', 'pollen_parent' => 'B'], [], false);
        $this->assertSame(400, $response->status());
        $this->assertSame(1, (int) $this->db->fetchValue('SELECT COUNT(*) FROM directional_crosses'), 'Nothing was saved.');
    }

    public function testNewFormOpensForASignedInGrower(): void
    {
        $this->assertSame(200, $this->send('GET', '/crosses/new', $this->grower)->status());
    }

    public function testCreateRecordsACrossAndRedirectsToIt(): void
    {
        $response = $this->send('POST', '/crosses/new', $this->grower, [
            'pod_parent' => 'S. leucophylla', 'pollen_parent' => 'S. minor',
        ]);

        $this->assertRedirect($response, '/crosses/DC-000002');
        $this->assertSame(200, $this->send('GET', '/crosses/DC-000002')->status());
    }

    public function testCreateWithInvalidInputGivesTheFormBackWith422(): void
    {
        $response = $this->send('POST', '/crosses/new', $this->grower, ['pod_parent' => '', 'pollen_parent' => '']);

        $this->assertSame(422, $response->status());
        $this->assertSame(1, (int) $this->db->fetchValue('SELECT COUNT(*) FROM directional_crosses'), 'Nothing was saved.');
    }

    public function testCreatingAnExistingCrossAgainGives422(): void
    {
        // Capitals, spacing and "x" do not make a cross different (DECISIONS D9).
        $response = $this->send('POST', '/crosses/new', $this->grower, [
            'pod_parent' => 's.  FLAVA', 'pollen_parent' => 'S. Purpurea',
        ]);

        $this->assertSame(422, $response->status());
        $this->assertTrue(str_contains($response->body(), 'DC-000001'), 'The form points at the existing cross.');
    }

    public function testEditFormIsOnlyForTheCreatorModeratorsAndAdmins(): void
    {
        $this->assertSame(200, $this->send('GET', '/crosses/DC-000001/edit', $this->grower)->status());
        $this->assertSame(200, $this->send('GET', '/crosses/DC-000001/edit', $this->moderator)->status());
        $this->assertSame(200, $this->send('GET', '/crosses/DC-000001/edit', $this->admin)->status());
        $this->assertSame(403, $this->send('GET', '/crosses/DC-000001/edit', $this->otherGrower)->status());
    }

    public function testAGrowerCannotUpdateAnotherGrowersCrossButAModeratorCan(): void
    {
        $change = ['pod_parent' => 'S. alata', 'pollen_parent' => 'S. rubra'];

        $this->assertSame(403, $this->send('POST', '/crosses/DC-000001/edit', $this->otherGrower, $change)->status());
        $this->assertSame('S. flava', $this->app()->directionalCrossRepository()->find($this->cross->id)->podParent, 'Unchanged.');

        $this->assertModeratorMustGiveAReason('/crosses/DC-000001', $this->grower, $change, 'directional_cross');
        $this->assertSame('S. alata', $this->app()->directionalCrossRepository()->find($this->cross->id)->podParent);
    }

    public function testUpdateWithInvalidInputGives422(): void
    {
        $response = $this->send('POST', '/crosses/DC-000001/edit', $this->grower, ['pod_parent' => '', 'pollen_parent' => 'S. rubra']);

        $this->assertSame(422, $response->status());
        $this->assertSame('S. flava', $this->app()->directionalCrossRepository()->find($this->cross->id)->podParent, 'Unchanged.');
    }

    public function testReciprocalCanBeLinkedOnlyByAModerator(): void
    {
        $this->send('POST', '/crosses/new', $this->grower, ['pod_parent' => 'S. purpurea', 'pollen_parent' => 'S. flava']);

        $this->assertSame(403, $this->send('POST', '/crosses/DC-000001/reciprocal', $this->grower, ['reciprocal_code' => 'DC-000002'])->status());
        $this->assertRedirect(
            $this->send('POST', '/crosses/DC-000001/reciprocal', $this->moderator, ['reciprocal_code' => 'DC-000002', 'reason' => 'Typed differently']),
            '/crosses/DC-000001'
        );
        $this->assertSame(2, $this->app()->directionalCrossRepository()->find($this->cross->id)->reciprocalId);
    }

    // ---- Search on /crosses -------------------------------------------------

    public function testSearchByAnExistingIdGoesStraightToTheRecord(): void
    {
        $this->assertRedirect($this->send('GET', '/crosses', null, [], ['q' => 'dc 1']), '/crosses/DC-000001');
        $this->assertRedirect($this->send('GET', '/crosses', null, [], ['q' => 'SC-1']), '/seed-crosses/SC-000001');
        $this->assertRedirect($this->send('GET', '/crosses', null, [], ['q' => 'go000001']), '/growouts/GO-000001');
    }

    public function testSearchByAnUnknownIdShowsThePageWithoutRedirecting(): void
    {
        $response = $this->send('GET', '/crosses', null, [], ['q' => 'DC-000099']);

        $this->assertSame(200, $response->status());
        $this->assertTrue(str_contains($response->body(), 'DC-000099'), 'The page says which ID was not found.');
    }

    public function testSearchByNameFindsMatchingCrosses(): void
    {
        $found = $this->send('GET', '/crosses', null, [], ['q' => 'FLAVA x']);
        $this->assertSame(200, $found->status());
        $this->assertTrue(str_contains($found->body(), 'DC-000001'));

        $none = $this->send('GET', '/crosses', null, [], ['q' => 'minor']);
        $this->assertSame(200, $none->status());
        $this->assertFalse(str_contains($none->body(), 'DC-000001'));
    }
}
