<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Reports;

use SarrSelectReg\Fields\RecordType;
use SarrSelectReg\Reports\ReportKind;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * Note and grow report pages, sent through App::handle(). The sample chain
 * (DC-1 > SC-1 > GO-1, added by $grower) comes from ControllerTestCase.
 *
 * SARR-000001 was picked out of GO-1 by $grower, who holds copy 1 of it.
 * Report 1 is $grower's public note on that copy; report 2 is $grower's
 * public note on GO-1.
 */
final class ReportControllerTest extends ControllerTestCase
{
    private const FORM = ['report_date' => ['year' => '2026', 'month' => '6'], 'body' => 'Typed text.', 'kind' => 'note'];

    public function setUp(): void
    {
        parent::setUp();
        $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Big Red'], []);
        $reports = $this->app()->reportService();
        $reports->addToCopy($this->grower, 1, ReportKind::Note, ['report_date' => ['year' => '2026', 'month' => '5'], 'body' => 'Copy note text.'], []);
        $reports->addToGrowout($this->grower, $this->growout->id, ReportKind::Note, ['report_date' => ['year' => '2026', 'month' => '5'], 'body' => 'Batch note text.'], []);
    }

    public function testReportsAreShownOnTheCopyGrowoutAndPlantPages(): void
    {
        $copyPage = $this->send('GET', '/copies/1')->body();
        $this->assertTrue(str_contains($copyPage, 'Copy note text.') && str_contains($copyPage, 'May 2026'));
        $this->assertFalse(str_contains($copyPage, 'Batch note text.'));
        $this->assertFalse(str_contains($copyPage, '/reports/'), 'Nothing to add, edit or strike for a visitor.');

        $growoutPage = $this->send('GET', '/growouts/GO-000001')->body();
        $this->assertTrue(str_contains($growoutPage, 'Batch note text.') && !str_contains($growoutPage, 'Copy note text.'));

        // The plant page gathers the reports of its copies, each linked to that copy.
        $plantPage = $this->send('GET', '/plants/SARR-000001')->body();
        $this->assertTrue(str_contains($plantPage, 'Copy note text.') && str_contains($plantPage, 'href="/copies/1">their record of this plant'));
        $this->assertFalse(str_contains($plantPage, 'Batch note text.'));
        $this->assertFalse(str_contains($plantPage, '/reports/new'), 'Reports are added on the copy, not on the plant.');
    }

    public function testPrivateAndStruckReportsAreHiddenOnEveryPage(): void
    {
        $reports = $this->app()->reportService();
        $reports->addToCopy($this->grower, 1, ReportKind::Note, ['report_date' => ['year' => '2026'], 'body' => 'Private thoughts.', 'visibility' => 'private'], []);
        $reports->strike($this->moderator, 1, 'Wrong plant');

        foreach ([null, $this->otherGrower] as $viewer) {
            foreach (['/copies/1', '/plants/SARR-000001'] as $path) {
                $page = $this->send('GET', $path, $viewer)->body();
                $this->assertFalse(str_contains($page, 'Private thoughts.') || str_contains($page, 'Copy note text.'), $path);
            }
        }
        foreach ([$this->grower, $this->moderator] as $viewer) {
            $page = $this->send('GET', '/copies/1', $viewer)->body();
            $this->assertTrue(str_contains($page, 'Private thoughts.') && str_contains($page, 'Copy note text.'), $viewer->displayName);
            $this->assertTrue(str_contains($page, 'Struck out by Mo Moderator') && str_contains($page, 'Wrong plant'));
            $this->assertFalse(str_contains($page, '/reports/1/edit'), 'A struck entry is closed.');
        }
    }

    public function testTheButtonsFollowWhoMayUseThem(): void
    {
        $holder = $this->send('GET', '/copies/1', $this->grower)->body();
        $this->assertTrue(str_contains($holder, '/copies/1/reports/new') && str_contains($holder, 'kind=grow-report') && str_contains($holder, '/reports/1/edit'));
        $this->assertFalse(str_contains($holder, '/reports/1/strike'));

        $moderator = $this->send('GET', '/copies/1', $this->moderator)->body();
        $this->assertFalse(str_contains($moderator, '/copies/1/reports/new'), 'A copy\'s reports are written by its holder.');
        $this->assertTrue(str_contains($moderator, '/reports/1/edit') && str_contains($moderator, '/reports/1/strike'));

        $this->assertFalse(str_contains($this->send('GET', '/copies/1', $this->otherGrower)->body(), '/reports/'));
        $this->assertTrue(str_contains($this->send('GET', '/growouts/GO-000001', $this->moderator)->body(), '/growouts/GO-000001/reports/new'));
        $this->assertFalse(str_contains($this->send('GET', '/growouts/GO-000001', $this->otherGrower)->body(), '/reports/'));
    }

    public function testTheFormStartsWithTodayAndShowsCustomFieldsOnlyForAGrowReport(): void
    {
        $this->makeField(RecordType::Report, 'Vigour', 'whole_number');

        $note = $this->send('GET', '/copies/1/reports/new', $this->grower);
        $this->assertSame(200, $note->status());
        $this->assertTrue(str_contains($note->body(), 'value="' . gmdate('Y') . '"') || str_contains($note->body(), 'value="' . ((int) gmdate('Y') - 1) . '"'), 'This year, in the viewer\'s zone.');
        $this->assertFalse(str_contains($note->body(), 'Vigour'));

        $report = $this->send('GET', '/growouts/GO-000001/reports/new', $this->grower, [], ['kind' => 'grow-report'])->body();
        $this->assertTrue(str_contains($report, 'Vigour') && str_contains($report, 'name="kind" value="grow-report"'));

        // An unknown kind in the address is a note.
        $this->assertTrue(str_contains($this->send('GET', '/copies/1/reports/new', $this->grower, [], ['kind' => 'essay'])->body(), 'name="kind" value="note"'));
    }

    public function testAddingAndEditingThroughTheForms(): void
    {
        $this->makeField(RecordType::Report, 'Vigour', 'whole_number');

        $this->assertRedirect($this->send('POST', '/copies/1/reports/new', $this->grower, self::FORM), '/copies/1');
        $this->assertRedirect($this->send('POST', '/growouts/GO-000001/reports/new', $this->moderator, [
            'kind' => 'grow-report', 'report_date' => ['year' => '2026'], 'body' => '', 'custom' => ['vigour' => '4'], 'visibility' => 'private',
            'report_end_date' => ['year' => '2027'],
        ]), '/growouts/GO-000001');
        $added = $this->app()->reportRepository()->find(4);
        $this->assertSame(ReportKind::GrowReport, $added->kind);
        $this->assertFalse($added->isPublic());
        $this->assertSame('2026 – 2027', $added->period());
        $this->assertTrue(str_contains($this->send('GET', '/growouts/GO-000001', $this->moderator)->body(), '2026 – 2027'));
        $this->assertTrue(str_contains($this->send('GET', '/growouts/GO-000001', $this->moderator)->body(), 'Vigour'));

        $this->assertSame(200, $this->send('GET', '/reports/1/edit', $this->grower)->status());
        $this->assertRedirect($this->send('POST', '/reports/1/edit', $this->grower, ['report_date' => ['year' => '2026'], 'body' => "Line one\nLine two"]), '/copies/1');
        $this->assertSame("Line one\nLine two", $this->app()->reportRepository()->find(1)->body);
        // The kind is not changed by an edit, whatever the form sends.
        $this->assertRedirect($this->send('POST', '/reports/2/edit', $this->moderator, ['kind' => 'grow-report', 'report_date' => ['year' => '2026'], 'body' => 'Corrected.', 'reason' => 'Typo']), '/growouts/GO-000001');
        $this->assertSame(ReportKind::Note, $this->app()->reportRepository()->find(2)->kind);
    }

    public function testAModeratorIsAskedForAReasonOnTheEditPage(): void
    {
        $this->assertFalse(str_contains($this->send('GET', '/reports/1/edit', $this->grower)->body(), 'name="reason"'));
        $this->assertTrue(str_contains($this->send('GET', '/reports/1/edit', $this->moderator)->body(), 'name="reason"'));

        $bad = $this->send('POST', '/reports/1/edit', $this->moderator, ['report_date' => ['year' => '2026'], 'body' => 'Moderated text.']);
        $this->assertSame(422, $bad->status());
        $this->assertTrue(str_contains($bad->body(), 'Moderated text.') && str_contains($bad->body(), 'Say why you are changing this'));
        $this->assertSame('Copy note text.', $this->app()->reportRepository()->find(1)->body);
    }

    public function testADraftIsShownToItsAuthorOnly(): void
    {
        $this->assertRedirect($this->send('POST', '/copies/1/reports/new', $this->grower, ['body' => 'Half written.', 'visibility' => 'draft'] + self::FORM), '/copies/1');

        foreach ([null, $this->otherGrower, $this->moderator, $this->admin] as $viewer) {
            foreach (['/copies/1', '/plants/SARR-000001'] as $path) {
                $this->assertFalse(str_contains($this->send('GET', $path, $viewer)->body(), 'Half written.'), $path);
            }
        }
        $this->assertSame(404, $this->send('GET', '/reports/3/edit', $this->moderator)->status());
        $this->assertSame(404, $this->send('POST', '/reports/3/strike', $this->moderator, ['reason' => 'Looking'])->status());
        $page = $this->send('GET', '/copies/1', $this->grower)->body();
        $this->assertTrue(str_contains($page, 'Half written.') && str_contains($page, 'draft, only you see it'));
        $this->assertTrue(str_contains($this->send('GET', '/reports/3/edit', $this->grower)->body(), 'value="draft" checked'));
    }

    public function testTheLabelIsChangedFromTheEditPage(): void
    {
        $this->assertTrue(str_contains($this->send('GET', '/reports/1/edit', $this->grower)->body(), '/reports/1/kind'));

        // Without the note nothing changes, and a message says why.
        $this->assertRedirect($this->send('POST', '/reports/1/kind', $this->grower, ['to' => 'grow-report', 'note' => '']), '/reports/1/edit');
        $this->assertSame(ReportKind::Note, $this->app()->reportRepository()->find(1)->kind);

        $this->assertRedirect($this->send('POST', '/reports/1/kind', $this->grower, ['to' => 'grow-report', 'note' => 'It is a season summary']), '/reports/1/edit');
        $this->assertSame(ReportKind::GrowReport, $this->app()->reportRepository()->find(1)->kind);
        $this->assertTrue(str_contains($this->send('GET', '/reports/1/edit', $this->grower)->body(), 'name="report_end_date[year]"'));

        $this->assertRedirect($this->send('POST', '/reports/1/kind', $this->moderator, ['to' => 'note', 'note' => 'One event']), '/reports/1/edit');
        $this->assertSame(ReportKind::Note, $this->app()->reportRepository()->find(1)->kind);
        $this->assertSame(404, $this->send('POST', '/reports/99/kind', $this->grower, ['to' => 'note', 'note' => 'x'])->status());
    }

    public function testAMistakeIsShownAndWhatWasTypedIsKept(): void
    {
        $bad = $this->send('POST', '/copies/1/reports/new', $this->grower, ['kind' => 'note', 'body' => 'Kept text.']);
        $this->assertSame(422, $bad->status());
        $this->assertTrue(str_contains($bad->body(), 'Kept text.') && str_contains($bad->body(), 'at least the year'));

        $bad = $this->send('POST', '/reports/1/edit', $this->grower, ['report_date' => ['year' => '2026'], 'body' => '']);
        $this->assertSame(422, $bad->status());
        $this->assertSame('Copy note text.', $this->app()->reportRepository()->find(1)->body);

        // A strike without a reason comes back as a message; nothing is struck.
        $this->assertRedirect($this->send('POST', '/reports/1/strike', $this->moderator, ['reason' => '']), '/copies/1');
        $this->assertFalse($this->app()->reportRepository()->find(1)->isStruck());
    }

    public function testADateSentAsAListIsAMistakeNotAnError(): void
    {
        // A hand-made request: the year box sent as a list. The form comes back
        // with the message, the date boxes empty and the text kept.
        $bad = $this->send('POST', '/copies/1/reports/new', $this->grower, [
            'kind' => 'note', 'report_date' => ['year' => ['2026'], 'month' => ['6']], 'body' => 'Kept text.',
        ]);
        $this->assertSame(422, $bad->status());
        $this->assertTrue(str_contains($bad->body(), 'Enter the date in the boxes given.') && str_contains($bad->body(), 'Kept text.'));
    }

    public function testSignedOutVisitorsAreSentToSignInAndChangeNothing(): void
    {
        $this->assertRedirect($this->send('GET', '/copies/1/reports/new'), '/sign-in?next=%2Fcopies%2F1%2Freports%2Fnew');
        $this->assertRedirect($this->send('GET', '/reports/1/edit'), '/sign-in?next=%2Freports%2F1%2Fedit');

        $before = $this->snapshot();
        foreach ($this->postAddresses() as $path => $post) {
            $this->assertRedirect($this->send('POST', $path, null, $post), '/sign-in?next=%2F', $path);
        }
        $this->assertSame($before, $this->snapshot());
    }

    public function testAnotherGrowerIsRefusedOnEveryAddress(): void
    {
        foreach (['/copies/1/reports/new', '/growouts/GO-000001/reports/new', '/reports/1/edit', '/reports/2/edit'] as $path) {
            $this->assertSame(403, $this->send('GET', $path, $this->otherGrower)->status(), $path);
        }

        $before = $this->snapshot();
        foreach ($this->postAddresses() as $path => $post) {
            $this->assertSame(403, $this->send('POST', $path, $this->otherGrower, $post)->status(), $path);
        }
        // The author may not strike out, not even their own entry.
        $this->assertSame(403, $this->send('POST', '/reports/1/strike', $this->grower, ['reason' => 'Mine'])->status());
        // A Moderator edits and strikes, but does not write on someone else's copy.
        $this->assertSame(403, $this->send('GET', '/copies/1/reports/new', $this->moderator)->status());
        $this->assertSame(403, $this->send('POST', '/copies/1/reports/new', $this->moderator, self::FORM)->status());
        $this->assertSame($before, $this->snapshot());
    }

    public function testEveryPostNeedsTheFormToken(): void
    {
        $before = $this->snapshot();
        foreach ($this->postAddresses() as $path => $post) {
            $this->assertSame(400, $this->send('POST', $path, $this->moderator, $post, [], false)->status(), $path);
            $this->assertSame(400, $this->send('POST', $path, $this->grower, $post, [], false)->status(), $path);
        }
        $this->assertSame($before, $this->snapshot());
    }

    public function testAModeratorStrikesOutThroughThePage(): void
    {
        $this->assertRedirect($this->send('POST', '/reports/2/strike', $this->moderator, ['reason' => 'Not about this batch']), '/growouts/GO-000001');

        $this->assertTrue($this->app()->reportRepository()->find(2)->isStruck());
        $this->assertFalse(str_contains($this->send('GET', '/growouts/GO-000001')->body(), 'Batch note text.'));
        $this->assertSame(403, $this->send('GET', '/reports/2/edit', $this->grower)->status());
    }

    public function testAReportTheMemberMayNotReadIsNotFoundOnEveryAddress(): void
    {
        $this->db->run('UPDATE reports SET is_public = 0 WHERE id = 1');
        $words = 'There is no note or grow report at that address.';
        $this->assertTrue(str_contains($this->send('GET', '/reports/99/edit', $this->otherGrower)->body(), $words), 'A number never used.');

        $hidden = $this->send('GET', '/reports/1/edit', $this->otherGrower);
        $this->assertSame(404, $hidden->status());
        $this->assertTrue(str_contains($hidden->body(), $words), 'The same words.');
        foreach (['edit' => self::FORM, 'kind' => ['to' => 'grow-report', 'note' => 'x'], 'strike' => ['reason' => 'x'], 'photos/new' => []] as $page => $post) {
            $this->assertSame(404, $this->send('POST', "/reports/1/$page", $this->otherGrower, $post)->status(), $page);
        }
        $this->assertSame(404, $this->send('GET', '/reports/1/photos/new', $this->otherGrower)->status());
        $this->assertSame(200, $this->send('GET', '/reports/1/edit', $this->moderator)->status(), 'A Moderator may read a private one.');
    }

    public function testUnknownAddressesAreNotFound(): void
    {
        $this->assertSame(404, $this->send('GET', '/reports/99/edit', $this->grower)->status());
        $this->assertSame(404, $this->send('GET', '/reports/abc/edit', $this->grower)->status());
        $this->assertSame(404, $this->send('GET', '/copies/99/reports/new', $this->grower)->status());
        $this->assertSame(404, $this->send('GET', '/growouts/GO-000099/reports/new', $this->grower)->status());
        $this->assertSame(404, $this->send('POST', '/reports/99/strike', $this->moderator, ['reason' => 'x'])->status());
    }

    /**
     * Every address that adds or changes a report, with a form that would
     * succeed for someone allowed to send it.
     *
     * @return array<string, array<string, mixed>> path => form values
     */
    private function postAddresses(): array
    {
        return [
            '/copies/1/reports/new'           => self::FORM,
            '/growouts/GO-000001/reports/new' => self::FORM,
            '/reports/1/edit'                 => self::FORM,
            '/reports/2/edit'                 => self::FORM,
            '/reports/1/kind'                 => ['to' => 'grow-report', 'note' => 'Because'],
            '/reports/2/kind'                 => ['to' => 'grow-report', 'note' => 'Because'],
            '/reports/1/strike'               => ['reason' => 'Because'],
            '/reports/2/strike'               => ['reason' => 'Because'],
        ];
    }

    /** Everything a refused request must leave alone, as one comparable value. */
    private function snapshot(): string
    {
        return json_encode([
            $this->db->fetchAll('SELECT * FROM reports ORDER BY id'),
            $this->db->fetchValue('SELECT COUNT(*) FROM change_log'),
        ], JSON_THROW_ON_ERROR);
    }
}
