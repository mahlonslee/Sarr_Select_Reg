<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Stages;

use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Reports\ReportKind;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * The evidence summary of a plant and the Cultivar guidelines (DECISIONS
 * D84, D85). SARR-1 is picked out of GO-1 by $grower, who so holds the
 * first copy (D37).
 */
final class EvidenceTest extends ControllerTestCase
{
    private Plant $plant;

    public function setUp(): void
    {
        parent::setUp();
        $this->plant = $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Big Red'], []);
    }

    public function testItCountsCollectionsZonesReportsAndVotesThatEveryoneMaySee(): void
    {
        $copies = $this->app()->growerCopyService();
        $reports = $this->app()->reportService();
        $own = $this->app()->growerCopyRepository()->findFor($this->plant->id, $this->grower->id);
        $backup = $copies->add($this->otherGrower, $this->plant->id);
        // The same zone typed two ways is one zone; a member with none adds none.
        $this->db->updateById('users', $this->grower->id, ['growing_zone' => 'USDA 8a']);
        $this->db->updateById('users', $this->otherGrower->id, ['growing_zone' => ' usda 8A ']);

        $report = ['report_date' => ['year' => '2026'], 'body' => 'Strong spring pitchers.'];
        $reports->addToCopy($this->grower, $own->id, ReportKind::GrowReport, $report + ['visibility' => 'public'], []);
        $reports->addToCopy($this->grower, $own->id, ReportKind::GrowReport, $report + ['visibility' => 'public'], []);
        $reports->addToCopy($this->otherGrower, $backup->id, ReportKind::GrowReport, $report + ['visibility' => 'private'], []);
        $reports->addToCopy($this->otherGrower, $backup->id, ReportKind::Note, $report + ['visibility' => 'public'], []);
        $this->app()->plantVoteService()->set($this->moderator, $this->plant->id, true);

        $evidence = $this->app()->evidenceService()->summary($this->plant);

        $this->assertSame(2, $evidence['collections']);
        $this->assertSame(1, $evidence['zones']);
        $this->assertSame(2, $evidence['growReports'], 'Private reports and notes are not counted.');
        $this->assertSame(1, $evidence['reportGrowers']);
        $this->assertSame(0, $evidence['photos']);
        $this->assertSame(1, $evidence['votes']);
        $this->assertSame(gmdate('Y'), $evidence['firstYear']);
    }

    public function testTheGuidelinesAreMarkedMetOrNotFromTheSettings(): void
    {
        $this->app()->growerCopyService()->add($this->otherGrower, $this->plant->id);
        $this->app()->growerCopyService()->add($this->moderator, $this->plant->id);

        $guidelines = $this->app()->evidenceService()->summary($this->plant)['guidelines'];

        $this->assertSame(['label' => 'Held in at least 3 collections', 'needed' => 3, 'have' => 3, 'met' => true], $guidelines[0]);
        $this->assertSame([false, false], [$guidelines[1]['met'], $guidelines[2]['met']]);
    }

    public function testACopyNoLongerHeldIsNotCounted(): void
    {
        $this->db->run("UPDATE grower_copies SET ended_date = '2026' WHERE plant_id = ?", [$this->plant->id]);

        $evidence = $this->app()->evidenceService()->summary($this->plant);
        $this->assertSame([0, 0], [$evidence['collections'], $evidence['zones']]);
    }

    public function testThePlantPageShowsTheEvidenceToEveryone(): void
    {
        $page = $this->send('GET', $this->plant->path())->body();

        $this->assertTrue(str_contains($page, 'Guidelines for a Cultivar'));
        $this->assertTrue(str_contains($page, 'Held in at least 3 collections'));
        $this->assertTrue(str_contains($page, '1 growing it now'));
    }
}
