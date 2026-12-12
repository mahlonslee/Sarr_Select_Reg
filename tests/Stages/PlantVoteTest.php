<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Stages;

use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Stages\PlantVoteService;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * Votes of interest in a plant (DECISIONS D88): the rules in
 * PlantVoteService, then the button on the plant page through App::handle().
 * SARR-1 is picked out of GO-1 by $grower.
 */
final class PlantVoteTest extends ControllerTestCase
{
    private PlantVoteService $votes;
    private Plant $plant;

    public function setUp(): void
    {
        parent::setUp();
        $this->votes = $this->app()->plantVoteService();
        $this->plant = $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Big Red'], []);
    }

    public function testAMemberHasOneVoteAndCanTakeItBack(): void
    {
        $this->assertTrue($this->votes->set($this->otherGrower, $this->plant->id, true));
        // Sent twice (a double click): still one vote.
        $this->assertTrue($this->votes->set($this->otherGrower, $this->plant->id, true));
        $this->votes->set($this->moderator, $this->plant->id, true);

        $this->assertSame(['count' => 2, 'canVote' => true, 'voted' => true], $this->votes->summary($this->otherGrower, $this->plant));
        $this->assertSame(['count' => 2, 'canVote' => true, 'voted' => false], $this->votes->summary($this->admin, $this->plant));

        $this->assertFalse($this->votes->set($this->otherGrower, $this->plant->id, false));
        $this->assertFalse($this->votes->set($this->otherGrower, $this->plant->id, false), 'Taking back a vote that is not there changes nothing.');
        $this->assertSame(1, $this->votes->summary(null, $this->plant)['count']);
    }

    public function testNobodyVotesForAPlantTheyAdded(): void
    {
        $this->assertThrows(HttpException::class, fn () => $this->votes->set($this->grower, $this->plant->id, true));
        $this->assertSame(['count' => 0, 'canVote' => false, 'voted' => false], $this->votes->summary($this->grower, $this->plant));
        $this->assertSame(['count' => 0, 'canVote' => false, 'voted' => false], $this->votes->summary(null, $this->plant));
    }

    public function testARemovedPlantKeepsItsVotesAndTakesNoMore(): void
    {
        $this->votes->set($this->otherGrower, $this->plant->id, true);
        $this->app()->plantRemovalService()->remove($this->moderator, $this->plant->id, 'Entered twice');

        $this->assertThrows(HttpException::class, fn () => $this->votes->set($this->admin, $this->plant->id, true));
        $this->assertThrows(HttpException::class, fn () => $this->votes->set($this->otherGrower, $this->plant->id, false));
        $this->assertSame(1, (int) $this->db->fetchValue('SELECT COUNT(*) FROM plant_votes'));
    }

    public function testVotesAreNotWrittenToTheChangeLog(): void
    {
        $before = (int) $this->db->fetchValue('SELECT COUNT(*) FROM change_log');
        $this->votes->set($this->otherGrower, $this->plant->id, true);

        $this->assertSame($before, (int) $this->db->fetchValue('SELECT COUNT(*) FROM change_log'));
    }

    public function testThePlantPageShowsTheCountAndTheRightButton(): void
    {
        $path = $this->plant->path();

        $visitor = $this->send('GET', $path)->body();
        $this->assertTrue(str_contains($visitor, 'No member has voted') && str_contains($visitor, 'Sign in to vote'));
        $this->assertFalse(str_contains($visitor, $path . '/vote'));
        $this->assertFalse(str_contains($this->send('GET', $path, $this->grower)->body(), $path . '/vote'), 'Not offered to the person who added it.');
        $this->assertTrue(str_contains($this->send('GET', $path, $this->otherGrower)->body(), 'I am interested in this plant'));

        $this->assertRedirect($this->send('POST', $path . '/vote', $this->otherGrower, ['vote' => '1']), $path);
        $this->assertTrue(str_contains($this->send('GET', $path)->body(), '1 member has voted'));
        $this->assertTrue(str_contains($this->send('GET', $path, $this->otherGrower)->body(), 'Take my vote back'));

        $this->assertRedirect($this->send('POST', $path . '/vote', $this->otherGrower, ['vote' => '0']), $path);
        $this->assertTrue(str_contains($this->send('GET', $path)->body(), 'No member has voted'));
    }

    public function testTheVoteAddressRefusesThoseWhoMayNotUseIt(): void
    {
        $path = $this->plant->path() . '/vote';

        $this->assertRedirect($this->send('POST', $path, null, ['vote' => '1']), '/sign-in?next=%2F');
        $this->assertSame(403, $this->send('POST', $path, $this->grower, ['vote' => '1'])->status());
        $this->assertSame(400, $this->send('POST', $path, $this->otherGrower, ['vote' => '1'], [], false)->status(), 'No CSRF token.');
        $this->assertSame(404, $this->send('POST', '/plants/SARR-000099/vote', $this->otherGrower, ['vote' => '1'])->status());
        $this->assertSame(405, $this->send('GET', $path, $this->otherGrower)->status());
        $this->assertSame(0, (int) $this->db->fetchValue('SELECT COUNT(*) FROM plant_votes'));
    }
}
