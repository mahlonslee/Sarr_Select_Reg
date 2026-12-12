<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Reports;

use SarrSelectReg\Collections\GrowerCopy;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Fields\RecordType;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Reports\Report;
use SarrSelectReg\Reports\ReportDetails;
use SarrSelectReg\Reports\ReportKind;
use SarrSelectReg\Reports\ReportReader;
use SarrSelectReg\Reports\ReportService;
use SarrSelectReg\Reports\ReportVisibility;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * The rules for notes and grow reports (DECISIONS D42-D44, D55-D58). The sample chain
 * comes from ControllerTestCase: DC-1 > SC-1 > GO-1, all added by $grower.
 *
 * $plant is SARR-000001, picked out of GO-1 by $grower; $copy is $grower's
 * copy of it.
 */
final class ReportServiceTest extends ControllerTestCase
{
    private const NOTE = ['report_date' => ['year' => '2026', 'month' => '6'], 'body' => 'First pitchers opened.'];

    private ReportService $reports;
    private ReportReader $reader;
    private Plant $plant;
    private GrowerCopy $copy;

    public function setUp(): void
    {
        parent::setUp();
        $this->reports = $this->app()->reportService();
        $this->reader = $this->app()->reportReader();
        $this->plant = $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Big Red'], []);
        $this->copy = $this->app()->growerCopyRepository()->findFor($this->plant->id, $this->grower->id);
    }

    public function testTheHolderWritesOnTheirCopyAndNobodyElse(): void
    {
        $note = $this->reports->addToCopy($this->grower, $this->copy->id, ReportKind::Note, self::NOTE, []);

        $this->assertSame(ReportKind::Note, $note->kind);
        $this->assertSame('Jun 2026', $note->reportDate->format());
        $this->assertSame('First pitchers opened.', $note->body);
        $this->assertTrue($note->isPublic(), 'Public unless marked otherwise (D44).');
        $this->assertSame('/copies/1', $note->parentPath());
        $this->assertSame('Note on SARR-000001', $this->db->fetchValue("SELECT note FROM change_log WHERE entity_type = 'report' AND action = 'create'"));

        // Not another grower, and not a Moderator either: a copy's report is its holder's (D42).
        foreach ([$this->otherGrower, $this->moderator, $this->admin] as $user) {
            $refused = $this->assertThrows(HttpException::class, fn () => $this->reports->addToCopy($user, $this->copy->id, ReportKind::Note, self::NOTE, []));
            $this->assertSame(403, $refused->status(), $user->displayName);
        }
        $this->assertSame(404, $this->assertThrows(HttpException::class, fn () => $this->reports->addToCopy($this->grower, 99, ReportKind::Note, self::NOTE, []))->status());
        $this->assertSame(1, $this->count());
    }

    public function testTheHolderCanStillWriteOnACopyTheyNoLongerHold(): void
    {
        $this->app()->growerCopyService()->end($this->grower, $this->copy->id, ['ended_date' => ['year' => '2026']]);

        $note = $this->reports->addToCopy($this->grower, $this->copy->id, ReportKind::Note, ['report_date' => ['year' => '2026'], 'body' => 'Lost to rot.'], []);
        $this->assertSame('Lost to rot.', $note->body);
    }

    public function testWhoeverMayEditAGrowoutWritesOnIt(): void
    {
        $report = $this->reports->addToGrowout($this->grower, $this->growout->id, ReportKind::GrowReport, self::NOTE, []);
        $this->assertSame('/growouts/GO-000001', $report->parentPath());
        $this->assertFalse($report->isAboutCopy());
        $this->reports->addToGrowout($this->moderator, $this->growout->id, ReportKind::Note, self::NOTE, []);

        $refused = $this->assertThrows(HttpException::class, fn () => $this->reports->addToGrowout($this->otherGrower, $this->growout->id, ReportKind::Note, self::NOTE, []));
        $this->assertSame(403, $refused->status());
        $this->assertSame(404, $this->assertThrows(HttpException::class, fn () => $this->reports->addToGrowout($this->grower, 99, ReportKind::Note, self::NOTE, []))->status());
        $this->assertSame(2, $this->count());
    }

    public function testAReportNeedsADateAndSomethingToSay(): void
    {
        $errorsFor = fn (ReportKind $kind, array $input, array $custom = []): array => $this->assertThrows(
            ValidationException::class,
            fn () => $this->reports->addToCopy($this->grower, $this->copy->id, $kind, $input, $custom)
        )->errors();

        $this->assertTrue(isset($errorsFor(ReportKind::Note, ['body' => 'No date.'])['report_date']));
        $this->assertTrue(isset($errorsFor(ReportKind::Note, ['report_date' => ['month' => '4'], 'body' => 'x'])['report_date']));
        $this->assertTrue(isset($errorsFor(ReportKind::Note, ['report_date' => ['year' => '2026'], 'body' => "  \n "])['body']));
        $this->assertTrue(isset($errorsFor(ReportKind::GrowReport, ['report_date' => ['year' => '2026']])['body']));
        $this->assertTrue(isset($errorsFor(ReportKind::Note, ['report_date' => ['year' => '2026'], 'body' => str_repeat('n', ReportDetails::BODY_MAX + 1)])['body']));
        $this->assertSame(0, $this->count());

        // Line breaks inside the text are kept.
        $note = $this->reports->addToCopy($this->grower, $this->copy->id, ReportKind::Note, ['report_date' => ['year' => '2026'], 'body' => " Line one\r\nLine two \n"], []);
        $this->assertSame("Line one\nLine two", $note->body);
    }

    public function testOnlyAGrowReportCarriesCustomFields(): void
    {
        $this->makeField(RecordType::Report, 'Vigour', 'whole_number', ['is_required' => true]);

        // A note never asks for them, even a required one (D43).
        $note = $this->reports->addToCopy($this->grower, $this->copy->id, ReportKind::Note, self::NOTE, ['vigour' => '4']);
        $this->assertSame([], $this->app()->fieldValueService()->load(RecordType::Report, $note->id));

        $missing = $this->assertThrows(ValidationException::class, fn () => $this->reports->addToCopy($this->grower, $this->copy->id, ReportKind::GrowReport, self::NOTE, []));
        $this->assertTrue(isset($missing->errors()['custom.vigour']));

        // The fields can say it all: no text needed.
        $report = $this->reports->addToCopy($this->grower, $this->copy->id, ReportKind::GrowReport, ['report_date' => ['year' => '2026']], ['vigour' => '4']);
        $this->assertSame(null, $report->body);
        $this->assertSame(4, $this->app()->fieldValueService()->load(RecordType::Report, $report->id)['vigour']);

        $this->assertTrue($this->reports->update($this->grower, $report->id, ['report_date' => ['year' => '2026']], ['vigour' => '5']));
        $this->assertSame(5, $this->app()->fieldValueService()->load(RecordType::Report, $report->id)['vigour']);
    }

    public function testAPrivateReportIsSeenByItsAuthorModeratorsAndAdmins(): void
    {
        $private = $this->reports->addToCopy($this->grower, $this->copy->id, ReportKind::Note, self::NOTE + ['visibility' => 'private'], []);
        $public = $this->reports->addToCopy($this->grower, $this->copy->id, ReportKind::Note, self::NOTE, []);

        $this->assertSame(ReportVisibility::PrivateToStaff, $private->visibility);
        foreach ([null, $this->otherGrower] as $viewer) {
            $this->assertFalse($this->reader->canSee($viewer, $private));
            $this->assertTrue($this->reader->canSee($viewer, $public));
            $this->assertSame([$public->id], $this->idsVisibleTo($viewer));
        }
        foreach ([$this->grower, $this->moderator, $this->admin] as $viewer) {
            $this->assertTrue($this->reader->canSee($viewer, $private), $viewer->displayName);
            $this->assertSame([$public->id, $private->id], $this->idsVisibleTo($viewer));
        }
    }

    public function testTheAuthorModeratorsAndAdminsEditAReport(): void
    {
        $note = $this->reports->addToCopy($this->grower, $this->copy->id, ReportKind::Note, self::NOTE, []);

        $refused = $this->assertThrows(HttpException::class, fn () => $this->reports->update($this->otherGrower, $note->id, ['report_date' => ['year' => '2026'], 'body' => 'Taken over.'], []));
        $this->assertSame(403, $refused->status());
        $this->assertFalse($this->reports->update($this->grower, $note->id, self::NOTE, []), 'Nothing changed.');

        $this->assertTrue($this->reports->update($this->grower, $note->id, ['report_date' => ['year' => '2026', 'month' => '7'], 'body' => 'Second flush.', 'visibility' => 'private'], []));
        $this->assertTrue($this->reports->update($this->moderator, $note->id, ['report_date' => ['year' => '2026', 'month' => '7'], 'body' => 'Second flush of pitchers.', 'visibility' => 'private', 'reason' => 'Spelled out'], []));

        $saved = $this->find($note);
        $this->assertSame('Second flush of pitchers.', $saved->body);
        $this->assertSame('Jul 2026', $saved->reportDate->format());
        $this->assertSame(ReportVisibility::PrivateToStaff, $saved->visibility);
        $this->assertSame($this->grower->id, $saved->createdBy, 'A Moderator\'s edit does not change the author.');
        $this->assertSame(ReportKind::Note, $saved->kind);
        $this->assertSame(2, (int) $this->db->fetchValue("SELECT COUNT(*) FROM change_log WHERE entity_type = 'report' AND action = 'edit' AND field = 'body'"));
    }

    public function testAModeratorOrAdminMustSayWhyTheyChangeSomeoneElsesReport(): void
    {
        $note = $this->reports->addToCopy($this->grower, $this->copy->id, ReportKind::Note, self::NOTE, []);
        $change = ['report_date' => ['year' => '2026', 'month' => '6'], 'body' => 'Tidied.'];

        $this->assertFalse($this->reader->needsReason($this->grower, $note));
        foreach ([$this->moderator, $this->admin] as $user) {
            $this->assertTrue($this->reader->needsReason($user, $note));
            $missing = $this->assertThrows(ValidationException::class, fn () => $this->reports->update($user, $note->id, $change + ['reason' => '  '], []));
            $this->assertTrue(isset($missing->errors()['reason']), $user->displayName);
        }
        $long = $this->assertThrows(ValidationException::class, fn () => $this->reports->update($this->moderator, $note->id, $change + ['reason' => str_repeat('x', ReportService::REASON_MAX + 1)], []));
        $this->assertTrue(isset($long->errors()['reason']));
        // Every problem is reported at once: the missing text and the missing reason.
        $both = $this->assertThrows(ValidationException::class, fn () => $this->reports->update($this->moderator, $note->id, ['report_date' => ['year' => '2026'], 'body' => ''], []));
        $this->assertTrue(isset($both->errors()['reason'], $both->errors()['body']));
        $this->assertSame('First pitchers opened.', $this->find($note)->body);

        $this->assertTrue($this->reports->update($this->moderator, $note->id, $change + ['reason' => ' Fixed  a typo '], []));
        $this->assertSame('Fixed a typo', $this->db->fetchValue("SELECT note FROM change_log WHERE entity_type = 'report' AND action = 'moderator_edit'"));

        // Only the author makes a report a draft: it would leave every Moderator's sight (D58).
        $hidden = $this->assertThrows(ValidationException::class, fn () => $this->reports->update($this->moderator, $note->id, $change + ['reason' => 'Hide it', 'visibility' => 'draft'], []));
        $this->assertTrue(isset($hidden->errors()['visibility']));
        $this->assertTrue($this->find($note)->isPublic());

        // A reason with no change leaves no entry; the author's own change needs none.
        $this->assertFalse($this->reports->update($this->admin, $note->id, $change + ['reason' => 'Nothing really'], []));
        $this->assertTrue($this->reports->update($this->grower, $note->id, ['report_date' => ['year' => '2026', 'month' => '6'], 'body' => 'Mine again.'], []));
        $this->assertSame(1, (int) $this->db->fetchValue("SELECT COUNT(*) FROM change_log WHERE entity_type = 'report' AND action = 'moderator_edit'"));
    }

    public function testAGrowReportCoversAPeriodAndANoteOneDate(): void
    {
        // One date alone is the period (D55).
        $year = $this->reports->addToCopy($this->grower, $this->copy->id, ReportKind::GrowReport, ['report_date' => ['year' => '2026'], 'body' => 'A good year.'], []);
        $this->assertSame(null, $year->endDate);
        $this->assertSame('2026', $year->period());

        $season = $this->reports->addToCopy($this->grower, $this->copy->id, ReportKind::GrowReport, [
            'report_date' => ['year' => '2026', 'month' => '3'], 'report_end_date' => ['year' => '2026', 'month' => '10'], 'body' => 'Spring to autumn.',
        ], []);
        $this->assertSame('Mar 2026 – Oct 2026', $season->period());
        $this->assertSame(['year' => '2026', 'month' => '10'], array_intersect_key(ReportDetails::toFormInput($season)['report_end_date'], ['year' => 1, 'month' => 1]));

        $backwards = $this->assertThrows(ValidationException::class, fn () => $this->reports->addToCopy($this->grower, $this->copy->id, ReportKind::GrowReport, [
            'report_date' => ['year' => '2026', 'month' => '6'], 'report_end_date' => ['year' => '2025'], 'body' => 'Backwards.',
        ], []));
        $this->assertTrue(isset($backwards->errors()['report_end_date']));

        // The end can be taken away again, and a note never has one.
        $this->assertTrue($this->reports->update($this->grower, $season->id, ['report_date' => ['year' => '2026', 'month' => '3'], 'body' => 'Spring to autumn.'], []));
        $this->assertSame(null, $this->find($season)->endDate);
        $note = $this->reports->addToCopy($this->grower, $this->copy->id, ReportKind::Note, self::NOTE + ['report_end_date' => ['year' => '2027']], []);
        $this->assertSame(null, $note->endDate);
    }

    public function testADraftIsSeenAndChangedByItsAuthorOnly(): void
    {
        $draft = $this->reports->addToCopy($this->grower, $this->copy->id, ReportKind::Note, self::NOTE + ['visibility' => 'draft'], []);

        $this->assertTrue($draft->isDraft());
        $this->assertFalse($draft->isPublic());
        $this->assertSame([0, 1], array_map('intval', array_values($this->db->fetchOne('SELECT is_public, is_draft FROM reports WHERE id = ?', [$draft->id]))));
        foreach ([null, $this->otherGrower, $this->moderator, $this->admin] as $viewer) {
            $this->assertFalse($this->reader->canSee($viewer, $draft));
            $this->assertFalse($this->reader->canEdit($viewer, $draft));
            $this->assertFalse($this->reader->canStrike($viewer, $draft));
            $this->assertSame([], $this->idsVisibleTo($viewer));
        }
        foreach ([$this->moderator, $this->admin] as $user) {
            $this->assertSame(403, $this->assertThrows(HttpException::class, fn () => $this->reports->update($user, $draft->id, self::NOTE + ['reason' => 'Looking'], []))->status());
            $this->assertSame(403, $this->assertThrows(HttpException::class, fn () => $this->reports->strike($user, $draft->id, 'Looking'))->status());
            $this->assertSame(403, $this->assertThrows(HttpException::class, fn () => $this->reports->changeKind($user, $draft->id, ReportKind::GrowReport, 'Looking'))->status());
        }
        $this->assertSame([$draft->id], $this->idsVisibleTo($this->grower));
        $this->assertTrue($this->reader->canEdit($this->grower, $draft));

        // Published by its author, it is an ordinary report; anything unknown is public.
        $this->assertTrue($this->reports->update($this->grower, $draft->id, self::NOTE + ['visibility' => 'nonsense'], []));
        $this->assertTrue($this->find($draft)->isPublic());
        $this->assertSame([$draft->id], $this->idsVisibleTo(null));
    }

    public function testTheLabelIsChangedWithANoteInTheLog(): void
    {
        $note = $this->reports->addToCopy($this->grower, $this->copy->id, ReportKind::Note, self::NOTE, []);

        // The note saying why is required from everyone, the author included (D56).
        foreach ([$this->grower, $this->moderator] as $user) {
            $missing = $this->assertThrows(ValidationException::class, fn () => $this->reports->changeKind($user, $note->id, ReportKind::GrowReport, ' '));
            $this->assertTrue(isset($missing->errors()['note']), $user->displayName);
        }
        $this->assertSame(403, $this->assertThrows(HttpException::class, fn () => $this->reports->changeKind($this->otherGrower, $note->id, ReportKind::GrowReport, 'Mine now'))->status());
        $this->assertTrue(isset($this->assertThrows(ValidationException::class, fn () => $this->reports->changeKind($this->grower, $note->id, ReportKind::Note, 'Same'))->errors()['form']));
        $this->assertSame(ReportKind::Note, $this->find($note)->kind);

        $report = $this->reports->changeKind($this->grower, $note->id, ReportKind::GrowReport, ' It sums up  the season ');
        $this->assertSame(ReportKind::GrowReport, $report->kind);
        $logged = $this->db->fetchOne("SELECT old_value, new_value, note FROM change_log WHERE entity_type = 'report' AND action = 'relabel' AND field = 'kind'");
        $this->assertSame(['note', 'grow_report', 'It sums up the season'], array_values($logged));

        // Back to a note, by a Moderator: the end of the period goes, and the log keeps it.
        $this->reports->update($this->grower, $note->id, ['report_date' => ['year' => '2026', 'month' => '3'], 'report_end_date' => ['year' => '2026', 'month' => '9'], 'body' => 'Season.'], []);
        $back = $this->reports->changeKind($this->moderator, $note->id, ReportKind::Note, 'One event, not a season');
        $this->assertSame(ReportKind::Note, $back->kind);
        $this->assertSame(null, $back->endDate);
        $this->assertSame(1, (int) $this->db->fetchValue("SELECT COUNT(*) FROM change_log WHERE entity_type = 'report' AND action = 'relabel' AND field = 'report_end_date' AND new_value IS NULL"));
    }

    public function testAGrowReportWithoutTextCannotBecomeANote(): void
    {
        $this->makeField(RecordType::Report, 'Vigour', 'whole_number');
        $report = $this->reports->addToCopy($this->grower, $this->copy->id, ReportKind::GrowReport, ['report_date' => ['year' => '2026']], ['vigour' => '4']);

        $refused = $this->assertThrows(ValidationException::class, fn () => $this->reports->changeKind($this->grower, $report->id, ReportKind::Note, 'Not a summary'));
        $this->assertTrue(isset($refused->errors()['form']));
        $this->assertSame(ReportKind::GrowReport, $this->find($report)->kind);

        // A struck-out entry is closed to this too.
        $this->reports->strike($this->moderator, $report->id, 'Wrong plant');
        $this->assertSame(403, $this->assertThrows(HttpException::class, fn () => $this->reports->changeKind($this->moderator, $report->id, ReportKind::Note, 'Late'))->status());
    }

    public function testAModeratorStrikesAReportOutWithAReasonAndItIsKept(): void
    {
        $note = $this->reports->addToCopy($this->grower, $this->copy->id, ReportKind::Note, self::NOTE, []);

        $this->assertSame(403, $this->assertThrows(HttpException::class, fn () => $this->reports->strike($this->grower, $note->id, 'My own'))->status());
        $this->assertTrue(isset($this->assertThrows(ValidationException::class, fn () => $this->reports->strike($this->moderator, $note->id, '  '))->errors()['reason']));
        $this->assertFalse($this->find($note)->isStruck());

        $this->reports->strike($this->moderator, $note->id, ' Wrong  plant ');
        $struck = $this->find($note);
        $this->assertTrue($struck->isStruck());
        $this->assertSame('Wrong plant', $struck->struckReason);
        $this->assertSame('Mo Moderator', $struck->struckByName);
        $this->assertSame('First pitchers opened.', $struck->body, 'Nothing is deleted (D42).');
        $this->assertSame('Wrong plant', $this->db->fetchValue("SELECT note FROM change_log WHERE entity_type = 'report' AND action = 'strike'"));

        // Hidden from the public; still seen by its author and by Moderators, but closed to changes.
        $this->assertSame([], $this->idsVisibleTo(null));
        $this->assertSame([], $this->idsVisibleTo($this->otherGrower));
        $this->assertSame([$note->id], $this->idsVisibleTo($this->grower));
        $this->assertSame([$note->id], $this->idsVisibleTo($this->admin));
        foreach ([$this->grower, $this->moderator] as $user) {
            $this->assertFalse($this->reader->canEdit($user, $struck));
            $this->assertSame(403, $this->assertThrows(HttpException::class, fn () => $this->reports->update($user, $note->id, self::NOTE, []))->status());
        }
        $this->assertTrue(isset($this->assertThrows(ValidationException::class, fn () => $this->reports->strike($this->admin, $note->id, 'Again'))->errors()['form']));
    }

    public function testAHolderWhoIsNotNamedIsNotNamedAsTheAuthor(): void
    {
        $this->reports->addToCopy($this->grower, $this->copy->id, ReportKind::Note, self::NOTE, []);
        $this->app()->growerCopyService()->update($this->grower, $this->copy->id, ['show_holder' => false], []);
        $list = fn ($viewer): array => $this->reader->visibleTo($viewer, $this->app()->reportRepository()->forPlant($this->plant->id));

        $this->assertSame(null, $list(null)[0]['author'], 'D40 holds on the plant page too.');
        $this->assertSame(null, $list($this->otherGrower)[0]['author']);
        $this->assertSame('Gus Grower', $list($this->grower)[0]['author']);
        $this->assertSame('Gus Grower', $list($this->moderator)[0]['author']);
    }

    public function testReportsAreListedNewestDateFirst(): void
    {
        $spring = $this->reports->addToCopy($this->grower, $this->copy->id, ReportKind::Note, ['report_date' => ['year' => '2026', 'month' => '3'], 'body' => 'Spring.'], []);
        $autumn = $this->reports->addToCopy($this->grower, $this->copy->id, ReportKind::Note, ['report_date' => ['year' => '2026', 'month' => '10'], 'body' => 'Autumn.'], []);
        $older = $this->reports->addToCopy($this->grower, $this->copy->id, ReportKind::Note, ['report_date' => ['year' => '2025'], 'body' => 'Last year.'], []);

        $this->assertSame([$autumn->id, $spring->id, $older->id], $this->idsVisibleTo(null));
    }

    public function testReportsOfARemovedPlantsCopiesAreLocked(): void
    {
        $note = $this->reports->addToCopy($this->grower, $this->copy->id, ReportKind::Note, self::NOTE, []);
        $this->app()->plantRemovalService()->remove($this->moderator, $this->plant->id, 'Made by mistake');

        foreach ([
            fn () => $this->reports->addToCopy($this->grower, $this->copy->id, ReportKind::Note, self::NOTE, []),
            fn () => $this->reports->update($this->grower, $note->id, ['report_date' => ['year' => '2026'], 'body' => 'Changed.'], []),
            fn () => $this->reports->strike($this->moderator, $note->id, 'Tidying'),
        ] as $attempt) {
            $this->assertSame(403, $this->assertThrows(HttpException::class, $attempt)->status());
        }
        $this->assertSame('First pitchers opened.', $this->find($note)->body);
    }

    public function testAReportThatCannotBeLoggedIsNotSaved(): void
    {
        $this->makeField(RecordType::Report, 'Vigour', 'whole_number');
        // Make the log entry impossible to write, as a fault at that point would.
        $this->db->run("CREATE TRIGGER fail_log BEFORE INSERT ON change_log WHEN NEW.entity_type = 'report' BEGIN SELECT RAISE(ABORT, 'no log'); END");

        $this->assertThrows(\Throwable::class, fn () => $this->reports->addToCopy($this->grower, $this->copy->id, ReportKind::GrowReport, self::NOTE, ['vigour' => '4']));

        $this->assertSame(0, $this->count(), 'All or nothing.');
        $this->assertSame(0, (int) $this->db->fetchValue('SELECT COUNT(*) FROM field_values'));
    }

    private function find(Report $report): Report
    {
        return $this->app()->reportRepository()->find($report->id);
    }

    private function count(): int
    {
        return (int) $this->db->fetchValue('SELECT COUNT(*) FROM reports');
    }

    /** @return list<int> the ids of the copy's reports this viewer may read, in list order */
    private function idsVisibleTo(mixed $viewer): array
    {
        $items = $this->reader->visibleTo($viewer, $this->app()->reportRepository()->forCopy($this->copy->id));

        return array_map(static fn (array $item): int => $item['report']->id, $items);
    }
}
