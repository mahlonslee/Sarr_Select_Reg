<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Crosses;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Core\Response;
use SarrSelectReg\Crosses\SearchSuggestController;
use SarrSelectReg\Crosses\SearchSuggestions;
use SarrSelectReg\Plants\Plant;

/**
 * Partial IDs on /crosses and the suggestions under the search boxes (D171).
 *
 * The sample records of ControllerTestCase: DC-000001 S. flava × S. purpurea,
 * its SC-000001 and GO-000001; and here two plants entered directly,
 * SARR-000001 "Big Red" and SARR-000002 "Red Rocket".
 */
final class SearchSuggestTest extends ControllerTestCase
{
    private Plant $bigRed;

    public function setUp(): void
    {
        parent::setUp();
        $this->bigRed = $this->plant('Big Red');
        $this->plant('Red Rocket');
    }

    // ---- /crosses ---------------------------------------------------------------

    public function testDigitsOnTheCrossesPageListAndLinkEveryKind(): void
    {
        $response = $this->send('GET', '/crosses', null, [], ['q' => '001']);
        $this->assertSame(200, $response->status(), 'Digits alone are a search, not a record ID.');
        $body = $response->body();

        $this->assertTrue(str_contains($body, '1 cross matches “001”.'));
        $this->assertTrue(str_contains($body, 'href="/crosses/DC-000001"'));
        $this->assertTrue(str_contains($body, 'Other records with “001” in their ID'));
        $this->assertTrue(str_contains($body, 'href="/seed-crosses/SC-000001"'));
        $this->assertTrue(str_contains($body, 'href="/growouts/GO-000001"'));
        $this->assertTrue(str_contains($body, 'href="/plants?q=001"'), 'Plants are offered on their own list.');
    }

    public function testAWholeIdStillGoesStraightToItsRecord(): void
    {
        $this->assertRedirect($this->send('GET', '/crosses', null, [], ['q' => 'SC-1']), '/seed-crosses/SC-000001');
        $this->assertRedirect($this->send('GET', '/crosses', null, [], ['q' => 'dc 0001']), '/crosses/DC-000001');
    }

    public function testAMissingIdOnTheCrossesPageListsWhatHoldsItsNumber(): void
    {
        $this->db->run('UPDATE directional_crosses SET id = 1012 WHERE id = ?', [
            $this->app()->directionalCrossService()->create($this->grower, ['pod_parent' => 'S. minor', 'pollen_parent' => 'S. rubra'], [])->id,
        ]);

        $body = $this->send('GET', '/crosses', null, [], ['q' => 'DC-101'])->body();
        $this->assertTrue(str_contains($body, 'There is no record DC-000101.'));
        $this->assertTrue(str_contains($body, 'href="/crosses/DC-001012"'));
        $this->assertFalse(str_contains($body, 'Other records with'), 'A DC- ID names no other kind.');
    }

    public function testTheCrossesSearchBoxAsksForSuggestions(): void
    {
        $this->assertTrue(str_contains($this->send('GET', '/crosses')->body(), 'autocomplete="off" data-suggest="crosses"'));
    }

    // ---- /search/suggest --------------------------------------------------------

    public function testDigitsSuggestEveryKindWithTheExactNumbersFirst(): void
    {
        $response = $this->send('GET', '/search/suggest', null, [], ['q' => '1']);
        $this->assertSame(200, $response->status());
        $this->assertSame('application/json; charset=utf-8', $response->header('Content-Type'));

        $this->assertSame(['SARR-000001', 'DC-000001', 'SC-000001', 'GO-000001'], $this->codes($response));
        $first = $this->suggestions($response)[0];
        $this->assertSame(
            ['code' => 'SARR-000001', 'kind' => 'Plant', 'label' => 'Big Red', 'url' => '/plants/SARR-000001'],
            $first
        );
        $this->assertSame('S. flava × S. purpurea', $this->suggestions($response)[3]['label'], 'A Growout is named by its parents.');
    }

    public function testNamesAndParentsAreSuggestedTakingTurns(): void
    {
        $this->assertSame(['SARR-000002', 'SARR-000001'], $this->codes($this->suggest('red')));
        $this->assertSame(['DC-000001'], $this->codes($this->suggest('flava x')));
        $this->assertSame([], $this->codes($this->suggest('nepenthes')));
    }

    public function testEachBoxSuggestsItsOwnKinds(): void
    {
        $this->assertSame(['SARR-000001'], $this->codes($this->suggest('1', 'plants')));
        $this->assertSame(['DC-000001', 'SC-000001', 'GO-000001'], $this->codes($this->suggest('1', 'crosses')));
        $this->assertSame(['SC-000001'], $this->codes($this->suggest('sc-1', 'records')), 'A prefix keeps to its kind.');
        // An unknown box suggests everything, as the Home box does.
        $this->assertSame(4, count($this->codes($this->suggest('1', 'weeds'))));
    }

    public function testTooLittleTextSuggestsNothing(): void
    {
        $this->assertSame([], $this->codes($this->suggest('r')));
        $this->assertSame([], $this->codes($this->suggest('   ')));
    }

    public function testNoMoreThanEightAreSuggested(): void
    {
        for ($n = 1; $n <= 10; $n++) {
            $this->plant("Red $n");
        }

        $this->assertSame(SearchSuggestions::MAX, count($this->codes($this->suggest('red'))));
    }

    public function testARemovedPlantIsNeverSuggested(): void
    {
        $this->db->run('UPDATE plants SET deleted_at = ?, delete_reason = ? WHERE id = ?', [Clock::now(), 'Duplicate', $this->bigRed->id]);

        $this->assertSame(['SARR-000002'], $this->codes($this->suggest('red')));
        $this->assertSame([], $this->codes($this->suggest('1', 'plants')));
    }

    public function testEveryoneGetsTheSameSuggestionsAndOnlyPublicFields(): void
    {
        $visitor = $this->suggestions($this->suggest('1'));
        $this->assertSame($visitor, $this->suggestions($this->send('GET', '/search/suggest', $this->grower, [], ['q' => '1'])));
        $this->assertSame($visitor, $this->suggestions($this->send('GET', '/search/suggest', $this->moderator, [], ['q' => '1'])));

        foreach ($visitor as $suggestion) {
            $this->assertSame(['code', 'kind', 'label', 'url'], array_keys($suggestion));
        }
        // Who added a record is on its page, but is not needed to find it.
        $this->assertFalse(str_contains($this->suggest('1')->body(), $this->grower->displayName));
    }

    public function testAVisitorAskingTooOftenIsToldToWait(): void
    {
        $limiter = $this->app()->rateLimiter();
        for ($n = 0; $n < SearchSuggestController::RATE_LIMIT; $n++) {
            // send() comes from no address, as a request of the test does.
            $limiter->hit('search_suggest', '');
        }

        $response = $this->suggest('red');
        $this->assertSame(429, $response->status());
        $this->assertSame([], $this->suggestions($response));
        $this->assertSame((string) SearchSuggestController::RATE_WINDOW_SECONDS, $response->header('Retry-After'));
        // The search box itself is not limited.
        $this->assertSame(200, $this->send('GET', '/plants', null, [], ['q' => 'red'])->status());
    }

    // ---- Helpers ----------------------------------------------------------------

    private function plant(string $name): Plant
    {
        return $this->app()->plantService()->createDirect($this->grower, [
            'no_cross' => true, 'name' => $name, 'makeup' => ['class' => '', 'share' => []], 'traits' => [],
        ], []);
    }

    private function suggest(string $query, string $box = 'records'): Response
    {
        return $this->send('GET', '/search/suggest', null, [], ['q' => $query, 'in' => $box]);
    }

    /** @return list<array<string, string>> */
    private function suggestions(Response $response): array
    {
        return json_decode($response->body(), true, 512, JSON_THROW_ON_ERROR)['suggestions'];
    }

    /** @return list<string> */
    private function codes(Response $response): array
    {
        return array_column($this->suggestions($response), 'code');
    }
}
