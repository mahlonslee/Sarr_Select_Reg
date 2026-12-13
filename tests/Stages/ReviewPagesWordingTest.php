<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Stages;

use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Plants\Stage;
use SarrSelectReg\Stages\EvidenceService;
use SarrSelectReg\Stages\StageRequest;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * The Moderators' review pages after the wave 3 browser review (DECISIONS
 * D184): the Reviews intro names both lists (W3-28), a request for
 * Registered Cultivar is measured against its own, higher guidelines
 * (W3-29), and a request's page reads cleanly and shows the evidence once
 * when nothing has changed since it was asked (W3-30).
 *
 * SARR-1 "Big Red" is a Cultivar and SARR-2 "Young One" a Select, both added
 * by $grower; $otherGrower asks for the next stage of each.
 */
final class ReviewPagesWordingTest extends ControllerTestCase
{
    private Plant $cultivar;
    private Plant $select;

    public function setUp(): void
    {
        parent::setUp();
        $this->cultivar = $this->plantAt(Stage::Cultivar, 'Big Red');
        $this->select = $this->plantAt(Stage::Select, 'Young One');
    }

    // ---- W3-28: the Reviews intro

    public function testTheReviewsIntroNamesBothLists(): void
    {
        // The intro wraps over several lines of the template: read it as one line.
        $page = (string) preg_replace('/\s+/', ' ', $this->send('GET', '/reviews', $this->moderator)->body());

        $this->assertTrue(str_contains($page, 'in two lists: stage requests'));
        $this->assertTrue(str_contains($page, 'suggested corrections to a record'));
        $this->assertTrue(str_contains($page, 'The count beside Reviews in the menu adds up both.'));
        $this->assertFalse(str_contains($page, 'Requests for a higher stage, and suggestions about the ICPS designation, that are waiting'));
    }

    // ---- W3-29: a second set of guidelines

    public function testEachRequestIsMeasuredAgainstTheStageItAsksFor(): void
    {
        $registered = $this->send('GET', $this->ask($this->cultivar)->path(), $this->moderator)->body();
        $this->assertTrue(str_contains($registered, 'Guidelines for a Registered Cultivar'));
        $this->assertTrue(str_contains($registered, 'Held in at least 10 collections'));
        $this->assertTrue(str_contains($registered, 'Public grow reports from at least 5 growers'));
        $this->assertTrue(str_contains($registered, 'At least 10 public photos'));
        $this->assertFalse(str_contains($registered, 'Guidelines for a Cultivar'));

        $cultivar = $this->send('GET', $this->ask($this->select)->path(), $this->moderator)->body();
        $this->assertTrue(str_contains($cultivar, 'Guidelines for a Cultivar') && str_contains($cultivar, 'Held in at least 3 collections'));
        $this->assertFalse(str_contains($cultivar, 'Guidelines for a Registered Cultivar'));
    }

    public function testTheSummaryNamesItsGuidelinesAndTheStageFollowsThePlant(): void
    {
        $this->assertSame(Stage::Cultivar, EvidenceService::guidelinesFor($this->select));
        $this->assertSame(Stage::RegisteredCultivar, EvidenceService::guidelinesFor($this->cultivar));
        $top = $this->app()->plantStageService()->change($this->admin, $this->cultivar->id, Stage::RegisteredCultivar->value, 'Registered');
        $this->assertSame(Stage::RegisteredCultivar, EvidenceService::guidelinesFor($top), 'Once there, the plant shows what it was measured against.');

        $summary = $this->app()->evidenceService()->summary($this->select);
        $this->assertSame('cultivar', $summary['guidelinesFor']);
    }

    /** A summary kept before D184 names no set: its guidelines were the Cultivar ones. */
    public function testAnOlderKeptSummaryIsReadAsTheCultivarGuidelines(): void
    {
        $made = $this->ask($this->cultivar);
        $older = $made->evidenceAsked;
        unset($older['guidelinesFor']);
        $older['collections'] = 99;
        $this->db->run('UPDATE stage_requests SET evidence_asked = ? WHERE id = ?', [json_encode($older, JSON_THROW_ON_ERROR), $made->id]);

        $page = $this->send('GET', $made->path(), $this->moderator)->body();
        $this->assertTrue(str_contains($page, 'Guidelines for a Registered Cultivar'), 'Today\'s evidence.');
        $this->assertTrue(str_contains($page, 'Evidence when it was asked') && str_contains($page, 'Guidelines for a Cultivar'), 'As kept.');
    }

    // ---- W3-30: the request's page

    public function testTheStatusReadsWithoutASpaceBeforeTheColon(): void
    {
        $page = $this->send('GET', $this->ask($this->cultivar)->path())->body();

        $this->assertTrue(str_contains($page, '<strong>Open</strong><span class="muted">: waiting for a Moderator or Admin to decide</span>'));
        $this->assertFalse(str_contains($page, 'Open</strong> '));
        $this->assertTrue(str_contains($page, '<dl class="facts facts--compact">'), 'A gap above "The reason given".');
    }

    public function testAGuidelineSaysWhatItHasAndWhatItNeeds(): void
    {
        $page = $this->send('GET', $this->ask($this->cultivar)->path())->body();

        $this->assertTrue(str_contains($page, '(1; needs 10)'), 'One collection: the grower\'s own.');
        $this->assertFalse(str_contains($page, ' of 10)'));
    }

    public function testUnchangedEvidenceIsShownOnce(): void
    {
        $made = $this->ask($this->cultivar);

        $page = $this->send('GET', $made->path())->body();
        $this->assertSame(1, substr_count($page, '<h2>Evidence today</h2>'));
        $this->assertTrue(str_contains($page, 'Unchanged since it was asked on'));
        $this->assertFalse(str_contains($page, 'Evidence when it was asked'));
    }

    public function testChangedEvidenceIsShownAsItIsAndAsItWas(): void
    {
        $made = $this->ask($this->cultivar);
        $kept = $made->evidenceAsked;
        $kept['photos'] = 7;
        $this->db->run('UPDATE stage_requests SET evidence_asked = ? WHERE id = ?', [json_encode($kept, JSON_THROW_ON_ERROR), $made->id]);

        $page = $this->send('GET', $made->path())->body();
        $this->assertTrue(str_contains($page, '<h2>Evidence today</h2>') && str_contains($page, '<h2>Evidence when it was asked</h2>'));
        $this->assertFalse(str_contains($page, 'Unchanged since it was asked'));
    }

    public function testOnlyTheNumbersDecideWhetherTwoSummariesAreTheSame(): void
    {
        $now = $this->app()->evidenceService()->summary($this->cultivar);

        $this->assertTrue(EvidenceService::sameNumbers($now, $now));
        $this->assertTrue(EvidenceService::sameNumbers($now, ['guidelines' => []] + $now), 'Guidelines changed on Admin > Settings do not count.');
        $this->assertFalse(EvidenceService::sameNumbers($now, ['votes' => 1] + $now));
        $missing = $now;
        unset($missing['zones']);
        $this->assertFalse(EvidenceService::sameNumbers($now, $missing), 'A number kept before it existed.');
    }

    private function ask(Plant $plant): StageRequest
    {
        return $this->app()->stageRequestService()->ask($this->otherGrower, $plant->id, 'Grown widely.', '');
    }

    /** A plant of the grower's, picked out of the growout and placed at this stage by the Admin. */
    private function plantAt(Stage $stage, string $name): Plant
    {
        $picked = $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => $name, 'clone_name' => $name], []);

        return $this->app()->plantStageService()->change($this->admin, $picked->id, $stage->value, 'Set up for the test');
    }
}
