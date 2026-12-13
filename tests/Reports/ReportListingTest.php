<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Reports;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Reports\Report;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;
use SarrSelectReg\Users\User;

/**
 * The "latest" report lists of ReportRepository leave out in SQL what a
 * viewer may not read. The rule itself is ReportReader::canSee(); these
 * tests hold the SQL to it, report by report and viewer by viewer.
 *
 * SARR-000001 was picked out of GO-1 by $grower (copy 1); $otherGrower holds
 * copy 2. Each of them wrote one report of every kind about their copy, and
 * $grower about the Growout.
 */
final class ReportListingTest extends ControllerTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $plant = $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Big Red'], []);
        $this->app()->growerCopyService()->add($this->otherGrower, $plant->id);

        $kinds = [
            [],
            ['is_public' => 0],
            ['is_public' => 0, 'is_draft' => 1],
            ['struck_at' => Clock::now(), 'struck_by' => $this->moderator->id, 'struck_reason' => 'Wrong plant'],
            ['is_public' => 0, 'struck_at' => Clock::now(), 'struck_by' => $this->moderator->id, 'struck_reason' => 'Wrong plant'],
        ];
        $subjects = [
            [['grower_copy_id' => 1], $this->grower],
            [['grower_copy_id' => 2], $this->otherGrower],
            [['growout_id' => $this->growout->id], $this->grower],
        ];
        $year = 2010;
        foreach ($kinds as $columns) {
            foreach ($subjects as [$about, $author]) {
                foreach (['note', 'grow_report'] as $kind) {
                    $this->db->insert('reports', $columns + $about + [
                        'kind' => $kind, 'report_date' => (string) $year++, 'body' => 'Text.',
                        'created_by' => $author->id, 'created_at' => Clock::now(),
                    ]);
                }
            }
        }
    }

    public function testTheListsAgreeWithTheRuleForEveryViewer(): void
    {
        $repository = $this->app()->reportRepository();
        $growoutId = $this->growout->id;
        $viewers = [
            'a visitor' => null, 'an author' => $this->grower, 'the other author' => $this->otherGrower,
            'a Moderator' => $this->moderator, 'an Admin' => $this->admin,
        ];

        foreach ($viewers as $name => $viewer) {
            [$id, $moderates] = [$viewer?->id, $viewer !== null && $viewer->canModerate()];
            $this->assertListed(
                $viewer,
                $repository->forPlant(1),
                $repository->latestForPlant(1, $id, $moderates, 1000),
                $repository->countForPlant(1, $id, $moderates),
                "The plant's reports, for $name"
            );
            $this->assertListed(
                $viewer,
                $repository->forGrowout($growoutId),
                $repository->latestForGrowout($growoutId, $id, $moderates, 1000),
                $repository->countForGrowout($growoutId, $id, $moderates),
                "The Growout's reports, for $name"
            );
        }
    }

    public function testTheLimitKeepsTheNewest(): void
    {
        $repository = $this->app()->reportRepository();
        $all = $repository->latestForPlant(1, null, false, 1000);
        $firstTwo = $repository->latestForPlant(1, null, false, 2);

        $this->assertSame(array_slice(self::ids($all), 0, 2), self::ids($firstTwo));
        $this->assertTrue($firstTwo[0]->reportDate->toStored() > $firstTwo[1]->reportDate->toStored(), 'Newest date first.');
    }

    public function testTheServiceCountsOnlyWhatTheViewerMayRead(): void
    {
        $reports = $this->app()->reportReader();
        $visitor = $reports->latestForPlant(null, 1);
        $author = $reports->latestForPlant($this->grower, 1);
        $moderator = $reports->latestForPlant($this->moderator, 1);

        $this->assertSame(4, $visitor['more']->total, 'Two public reports from each of the two growers.');
        $this->assertSame(4 + 8, $author['more']->total, 'And the author\'s own private, draft and struck ones.');
        $this->assertSame(20 - 4, $moderator['more']->total, 'Everything but the four drafts.');
        $this->assertSame(3, count($moderator['items']), 'One batch of a plant\'s reports (D189).');
        $this->assertSame(15, count($reports->latestForPlant($this->moderator, 1, 5)['items']), 'Five batches.');
        $this->assertSame(16, count($reports->latestForPlant($this->moderator, 1, 6)['items']), 'Six batches hold them all.');
    }

    public function testAReportOfAHolderWhoHidesTheirNameSaysNameHidden(): void
    {
        $this->app()->growerCopyService()->update($this->otherGrower, 2, ['show_holder' => false], []);
        $page = $this->send('GET', '/plants/SARR-000001', null, [], ['reports' => '2'])->body();

        // The same short words as under the photos (D182, D189).
        $this->assertTrue(str_contains($page, '· <span class="muted">name hidden</span>'));
        $this->assertFalse(str_contains($page, 'a member who does not show their name'));
        $this->assertFalse(str_contains($page, $this->otherGrower->displayName));
    }

    public function testAReportsPhotosSitInOneRow(): void
    {
        $report = $this->db->run("SELECT id FROM reports WHERE grower_copy_id = 1 AND is_public = 1 AND struck_at IS NULL ORDER BY report_date DESC LIMIT 1")->fetchColumn();
        foreach ([1, 2] as $number) {
            $this->db->insert('photos', [
                'entity_type' => 'report', 'entity_id' => (int) $report, 'file_name' => md5("report photo $number"),
                'width' => 800, 'height' => 600, 'uploaded_by' => $this->grower->id, 'created_at' => Clock::now(),
            ]);
        }
        $page = $this->send('GET', '/plants/SARR-000001', null, [], ['reports' => '2'])->body();

        $this->assertSame(1, substr_count($page, '<ul class="photo-strip photo-strip--row">'), 'The report\'s photos, as one row (D189).');
        $this->assertSame(1, substr_count($page, '<ul class="photo-strip">'), 'The Photos card keeps its rows.');
    }

    public function testTheEvidenceCountsPublicGrowReportsAndTheirGrowers(): void
    {
        $this->assertSame(['reports' => 2, 'growers' => 2], $this->app()->reportRepository()->publicGrowReportsOfPlant(1));
    }

    /**
     * @param list<Report> $every  every report of the subject, newest first
     * @param list<Report> $listed what the SQL list returned
     */
    private function assertListed(?User $viewer, array $every, array $listed, int $count, string $what): void
    {
        $service = $this->app()->reportReader();
        $allowed = array_values(array_filter($every, static fn (Report $report): bool => $service->canSee($viewer, $report)));

        $this->assertSame(self::ids($allowed), self::ids($listed), "$what: the same reports in the same order.");
        $this->assertSame(count($allowed), $count, "$what: the count.");
    }

    /**
     * @param list<Report> $reports
     * @return list<int>
     */
    private static function ids(array $reports): array
    {
        return array_map(static fn (Report $report): int => $report->id, $reports);
    }
}
