<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Plants;

use PDOException;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Plants\IcpsService;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Plants\Stage;
use SarrSelectReg\Stages\IcpsSuggestionService;
use SarrSelectReg\Stages\RequestKind;
use SarrSelectReg\Stages\RequestStatus;
use SarrSelectReg\Stages\StageRequestReader;
use SarrSelectReg\Stages\StageRequestService;
use SarrSelectReg\Stages\StageRules;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * The ICPS designation (DECISIONS D100–D103, D112, D115): an Admin sets,
 * changes and clears it; it makes the plant a Registered Cultivar and keeps
 * it one; a Moderator suggests a change as a request an Admin decides; the
 * registered name is searched. The rules in IcpsService,
 * IcpsSuggestionService and StageRules, then the pages through App::handle().
 *
 * SARR-1 "Big Red" was added by $grower (Gus Grower) and is an Individual
 * Plant Record. $admin is Ada Admin, $moderator Mo Moderator.
 */
final class IcpsDesignationTest extends ControllerTestCase
{
    private IcpsService $icps;
    private IcpsSuggestionService $suggestions;
    private StageRequestService $requests;
    private StageRequestReader $reader;
    private Plant $plant;

    public function setUp(): void
    {
        parent::setUp();
        $this->icps = $this->app()->icpsService();
        $this->suggestions = $this->app()->icpsSuggestionService();
        $this->requests = $this->app()->stageRequestService();
        $this->reader = $this->app()->stageRequestReader();
        $this->plant = $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Big Red', 'clone_name' => 'Big Red'], []);
    }

    // ---- Setting and changing (D100, D102)

    public function testSettingItMakesThePlantARegisteredCultivarAtOnce(): void
    {
        $set = $this->icps->set($this->admin, $this->plant->id, "  Scarlet   Belle ", "CPN 31(2)\n  p. 40");

        $this->assertSame([true, 'Scarlet Belle', 'CPN 31(2) p. 40'], [$set->icpsRegistered, $set->icpsName, $set->icpsNote]);
        $this->assertSame(Stage::RegisteredCultivar, $set->stage, 'Whatever its stage before (D102).');
        $this->assertSame("'Big Red'", $set->name, 'The registered name is kept beside the plant\'s own, which has its marks by stage (D166, D207).');

        $history = $this->app()->plantStageService()->history($this->plant);
        $this->assertSame([Stage::Individual, Stage::RegisteredCultivar, 'ICPS designation set'], [$history[0]->from, $history[0]->to, $history[0]->note]);
        $this->assertSame(
            ['action' => 'icps_set', 'old_value' => null, 'new_value' => 'Scarlet Belle'],
            $this->db->fetchOne("SELECT action, old_value, new_value FROM change_log WHERE entity_type = 'plant' ORDER BY id DESC LIMIT 1")
        );
    }

    public function testChangingTheRegisteredNameLeavesTheStageAlone(): void
    {
        $this->icps->set($this->admin, $this->plant->id, 'Scarlet Belle', '');
        $changed = $this->icps->set($this->admin, $this->plant->id, 'Scarlet Bell', 'CPN 31(2)');

        $this->assertSame(['Scarlet Bell', 'CPN 31(2)', Stage::RegisteredCultivar], [$changed->icpsName, $changed->icpsNote, $changed->stage]);
        $this->assertSame(1, count($this->app()->plantStageService()->history($this->plant)), 'No second stage change.');
    }

    public function testOnlyAnAdminSetsOrClearsIt(): void
    {
        foreach ([$this->moderator, $this->grower, $this->otherGrower] as $notAdmin) {
            $this->assertFalse($this->icps->canSet($notAdmin));
            $this->assertThrows(HttpException::class, fn () => $this->icps->set($notAdmin, $this->plant->id, 'Scarlet Belle', ''));
        }
        $this->assertTrue($this->icps->canSet($this->admin) && !$this->icps->canSet(null));

        $this->icps->set($this->admin, $this->plant->id, 'Scarlet Belle', '');
        $this->assertThrows(HttpException::class, fn () => $this->icps->clear($this->moderator, $this->plant->id, 'select', 'Not registered.'));
        $this->assertTrue($this->reread()->icpsRegistered);
    }

    public function testItNeedsARegisteredNameAndAPlantThatCanBeARegisteredCultivar(): void
    {
        $refused = $this->assertThrows(ValidationException::class, fn () => $this->icps->set($this->admin, $this->plant->id, '  ', str_repeat('x', IcpsService::NOTE_MAX + 1)));
        $this->assertSame(['icps_name', 'icps_note'], array_keys($refused->errors()));

        // The name rule from Cultivar upward (D105): a plant with no name of its own.
        $unnamed = $this->app()->plantService()->pickOut($this->grower, $this->growout->id, [], []);
        $refused = $this->assertThrows(ValidationException::class, fn () => $this->icps->set($this->admin, $unnamed->id, 'Scarlet Belle', ''));
        $this->assertTrue(str_contains($refused->errors()['form'], 'has no name'));
        $this->assertSame([false, Stage::Individual], [$this->reread($unnamed)->icpsRegistered, $this->reread($unnamed)->stage]);

        // A removed record takes no designation.
        $this->app()->plantRemovalService()->remove($this->moderator, $this->plant->id, 'Entered twice');
        $this->assertThrows(ValidationException::class, fn () => $this->icps->set($this->admin, $this->plant->id, 'Scarlet Belle', ''));
    }

    // ---- While it is set (D103, D115)

    public function testNobodyMovesAnIcpsPlantBelowRegisteredCultivar(): void
    {
        $set = $this->icps->set($this->admin, $this->plant->id, 'Scarlet Belle', '');

        $this->assertSame([], StageRules::targets($this->admin, $set));
        $this->assertSame([], StageRules::targets($this->moderator, $set));
        $refused = $this->assertThrows(ValidationException::class, fn () => $this->app()->plantStageService()->change($this->admin, $set->id, 'cultivar', 'Not that good.'));
        $this->assertTrue(str_contains($refused->errors()['stage'], 'has the ICPS designation'));
        $this->assertSame(Stage::RegisteredCultivar, $this->reread()->stage);

        // The database holds the same rule, whatever the code does.
        $this->assertThrows(PDOException::class, fn () => $this->db->run("UPDATE plants SET stage = 'cultivar' WHERE id = ?", [$set->id]));
        $individual = $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Pale One', 'clone_name' => 'Pale One'], []);
        $this->assertThrows(PDOException::class, fn () => $this->db->run("UPDATE plants SET cultivar_id = ?, cultivar_link = 'confirmed' WHERE id = ?", [$set->cultivarId, $individual->id]));
    }

    // ---- Clearing (D115)

    public function testTheAdminWhoClearsItChoosesTheStage(): void
    {
        $this->icps->set($this->admin, $this->plant->id, 'Scarlet Belle', 'CPN 31(2)');

        $refused = $this->assertThrows(ValidationException::class, fn () => $this->icps->clear($this->admin, $this->plant->id, 'nowhere', '  '));
        $this->assertSame(['stage', 'reason'], array_keys($refused->errors()));
        $this->assertTrue($this->reread()->icpsRegistered);

        $cleared = $this->icps->clear($this->admin, $this->plant->id, 'select', 'Set on the wrong record.');
        $this->assertSame([false, null, null, Stage::Select], [$cleared->icpsRegistered, $cleared->icpsName, $cleared->icpsNote, $cleared->stage]);
        $history = $this->app()->plantStageService()->history($this->plant);
        $this->assertSame([Stage::RegisteredCultivar, Stage::Select, 'ICPS designation cleared: Set on the wrong record.'], [$history[0]->from, $history[0]->to, $history[0]->note]);
        // It can be moved by hand again.
        $this->assertTrue(StageRules::targets($this->admin, $cleared) !== []);

        // Nothing to clear a second time.
        $this->assertThrows(ValidationException::class, fn () => $this->icps->clear($this->admin, $this->plant->id, 'select', 'Again.'));
    }

    public function testClearingCanLeaveThePlantARegisteredCultivar(): void
    {
        $this->icps->set($this->admin, $this->plant->id, 'Scarlet Belle', '');
        $cleared = $this->icps->clear($this->admin, $this->plant->id, 'registered_cultivar', 'Registration withdrawn; it stays registered here.');

        $this->assertSame([false, Stage::RegisteredCultivar], [$cleared->icpsRegistered, $cleared->stage]);
        $this->assertSame(1, count($this->app()->plantStageService()->history($this->plant)), 'No stage change to record.');
    }

    public function testSettingItClosesThePlantsOpenRequests(): void
    {
        $this->moveTo($this->plant, Stage::Select);
        $forStage = $this->requests->ask($this->otherGrower, $this->plant->id, 'Grown by four of us.', '');
        $suggestion = $this->suggestions->suggest($this->moderator, $this->plant->id, 'set', 'Scarlet Belle', '', 'It is in the ICPS list.');

        $this->icps->set($this->admin, $this->plant->id, 'Scarlet Belle', '');

        foreach ([$forStage, $suggestion] as $made) {
            $closed = $this->reader->find($made->id);
            $this->assertSame([RequestStatus::Closed, 'The ICPS designation was set by Ada Admin'], [$closed->status, $closed->decisionNoteShown()]);
        }
    }

    // ---- A Moderator's suggestion (D100)

    public function testAModeratorSuggestsAndTheSuggestionWaitsForAnAdmin(): void
    {
        $made = $this->suggestions->suggest($this->moderator, $this->plant->id, 'set', ' Scarlet Belle ', 'CPN 31(2)', "  It is in the ICPS list.\r\nSee the newsletter.  ");

        $this->assertSame([RequestKind::Icps, 'set', 'Scarlet Belle', 'CPN 31(2)'], [$made->kind, $made->icpsAction, $made->icpsName, $made->icpsNote]);
        $this->assertSame([Stage::Individual, Stage::RegisteredCultivar], [$made->from, $made->to]);
        $this->assertSame("It is in the ICPS list.\nSee the newsletter.", $made->reason);
        $this->assertSame('ICPS designation: Scarlet Belle', $made->asksFor());
        $this->assertTrue($made->isOpen() && !$this->reread()->icpsRegistered, 'Nothing changes until an Admin approves.');
        $this->assertSame($made->id, $this->suggestions->open($this->plant)->id);
        $this->assertSame([$made->id], array_map(static fn ($row): int => $row->id, $this->reader->queue($this->admin)['rows']));

        // One open suggestion per plant.
        $this->assertThrows(ValidationException::class, fn () => $this->suggestions->suggest($this->moderator, $this->plant->id, 'set', 'Other', '', 'Again.'));
    }

    public function testOnlyAModeratorSuggestsAndASuggestionNeedsItsParts(): void
    {
        // A grower has no say; an Admin makes the change directly.
        foreach ([$this->grower, $this->admin] as $other) {
            $this->assertFalse($this->suggestions->canSuggest($other));
            $this->assertThrows(HttpException::class, fn () => $this->suggestions->suggest($other, $this->plant->id, 'set', 'Scarlet Belle', '', 'Why.'));
        }
        $this->assertTrue($this->suggestions->canSuggest($this->moderator));

        $cases = [
            ['', 'Scarlet Belle', 'Why.', ['action']],
            ['set', '', 'Why.', ['icps_name']],
            ['set', 'Scarlet Belle', ' ', ['reason']],
            ['clear', '', str_repeat('x', StageRequestService::REASON_MAX + 1), ['reason']],
        ];
        foreach ($cases as [$action, $name, $reason, $fields]) {
            $refused = $this->assertThrows(ValidationException::class, fn () => $this->suggestions->suggest($this->moderator, $this->plant->id, $action, $name, '', $reason));
            $this->assertSame($fields, array_keys($refused->errors()));
        }
        // Clearing is suggested only for a plant that has the designation.
        $refused = $this->assertThrows(ValidationException::class, fn () => $this->suggestions->suggest($this->moderator, $this->plant->id, 'clear', '', '', 'Not registered.'));
        $this->assertTrue(str_contains($refused->errors()['form'], 'no ICPS designation to clear'));
        $this->assertSame(0, (int) $this->db->fetchValue('SELECT COUNT(*) FROM stage_requests'));
    }

    public function testOnlyAnAdminDecidesASuggestion(): void
    {
        $made = $this->suggestions->suggest($this->moderator, $this->plant->id, 'set', 'Scarlet Belle', 'CPN 31(2)', 'It is in the ICPS list.');

        $this->assertFalse($this->reader->canDecide($this->moderator, $made));
        $this->assertTrue(str_contains((string) $this->reader->whyNotDeciding($this->moderator, $made), 'An Admin decides'));
        $this->assertThrows(HttpException::class, fn () => $this->requests->decide($this->moderator, $made->id, 'approve', 'Mine.'));
        // The person who added the plant has no part in it either, unless they are the Admin: the fact is the ICPS's, not theirs.
        $this->assertThrows(HttpException::class, fn () => $this->requests->decide($this->grower, $made->id, 'approve', 'Mine.'));
        $this->assertTrue($this->reader->canDecide($this->admin, $made) && $this->reader->approvalSettles($this->admin, $made));
    }

    public function testApprovingASuggestionSetsTheDesignation(): void
    {
        $made = $this->suggestions->suggest($this->moderator, $this->plant->id, 'set', 'Scarlet Belle', 'CPN 31(2)', 'It is in the ICPS list.');
        $decided = $this->requests->decide($this->admin, $made->id, 'approve', 'Checked against the ICPS list.');

        $this->assertSame([RequestStatus::Approved, 'Ada Admin'], [$decided->status, $decided->decidedByName]);
        $plant = $this->reread();
        $this->assertSame([true, 'Scarlet Belle', 'CPN 31(2)', Stage::RegisteredCultivar], [$plant->icpsRegistered, $plant->icpsName, $plant->icpsNote, $plant->stage]);
        $this->assertSame($made->id, $this->app()->plantStageService()->history($plant)[0]->requestId, 'The stage history names the request.');
    }

    public function testDecliningOrWithdrawingASuggestionChangesNothing(): void
    {
        $made = $this->suggestions->suggest($this->moderator, $this->plant->id, 'set', 'Scarlet Belle', '', 'It is in the ICPS list.');
        $this->assertSame(RequestStatus::Declined, $this->requests->decide($this->admin, $made->id, 'decline', 'Not in the list.')->status);
        $this->assertSame([false, Stage::Individual], [$this->reread()->icpsRegistered, $this->reread()->stage]);

        $again = $this->suggestions->suggest($this->moderator, $this->plant->id, 'set', 'Scarlet Belle', '', 'It is there now.');
        $this->assertSame(RequestStatus::Withdrawn, $this->requests->withdraw($this->moderator, $again->id)->status);
        $this->assertSame(null, $this->suggestions->open($this->plant));
    }

    public function testASuggestionToClearLeavesThePlantARegisteredCultivar(): void
    {
        $this->icps->set($this->admin, $this->plant->id, 'Scarlet Belle', '');
        $made = $this->suggestions->suggest($this->moderator, $this->plant->id, 'clear', '', '', 'The ICPS list names another clone.');
        $this->assertSame('ICPS designation: clear', $made->asksFor());

        $this->requests->decide($this->admin, $made->id, 'approve', 'Agreed.');
        $plant = $this->reread();
        $this->assertSame([false, null, Stage::RegisteredCultivar], [$plant->icpsRegistered, $plant->icpsName, $plant->stage]);
        // The Admin can now move it by hand.
        $this->assertTrue(in_array(Stage::Cultivar, StageRules::targets($this->admin, $plant), true));
    }

    public function testASuggestionAndAStageRequestStandSideBySide(): void
    {
        $select = $this->moveTo($this->plant, Stage::Select);
        $forStage = $this->requests->ask($this->otherGrower, $select->id, 'Grown by four of us.', '');
        $suggestion = $this->suggestions->suggest($this->moderator, $select->id, 'set', 'Scarlet Belle', '', 'It is in the ICPS list.');

        $this->assertSame($forStage->id, $this->reader->open($select)->id, 'The plant page\'s request in progress is the stage request.');
        $this->assertSame($suggestion->id, $this->suggestions->open($select)->id);

        // A declined suggestion is not a decline the next stage request must answer (D108).
        $this->requests->decide($this->admin, $suggestion->id, 'decline', 'Not in the list.');
        $this->assertSame(null, $this->reader->declineToAnswer($select));

        // Moving the plant by hand closes its stage request; a suggestion does not depend on the stage.
        $suggestion = $this->suggestions->suggest($this->moderator, $select->id, 'set', 'Scarlet Belle', '', 'It is there now.');
        $this->moveTo($select, Stage::Candidate);
        $this->assertSame(RequestStatus::Closed, $this->reader->find($forStage->id)->status);
        $this->assertTrue($this->reader->find($suggestion->id)->isOpen());

        // Removing the record closes the suggestion too.
        $this->app()->plantRemovalService()->remove($this->moderator, $select->id, 'Entered twice');
        $this->assertSame(RequestStatus::Closed, $this->reader->find($suggestion->id)->status);
    }

    // ---- Search and the list (D112)

    public function testPlantSearchMatchesTheRegisteredNameAndTheFilterListsIcpsPlants(): void
    {
        $this->icps->set($this->admin, $this->plant->id, 'Scarlet Belle', '');
        $other = $this->moveTo($this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Pale One', 'clone_name' => 'Pale One'], []), Stage::Cultivar);

        $found = $this->send('GET', '/plants', null, [], ['q' => 'scarlet bel'])->body();
        $this->assertTrue(str_contains($found, $this->plant->code()) && !str_contains($found, $other->code()));
        $this->assertTrue(str_contains($this->send('GET', '/plants', null, [], ['q' => 'big red'])->body(), $this->plant->code()), 'Its own name still finds it.');

        $registered = $this->send('GET', '/plants', null, [], ['stage' => 'registered_cultivar'])->body();
        $this->assertTrue(str_contains($registered, $this->plant->code()) && !str_contains($registered, $other->code()));
        $this->assertTrue(str_contains($registered, 'ICPS</span>'), 'The label follows the stage in the list.');

        // Once cleared, the registered name no longer finds it.
        $this->icps->clear($this->admin, $this->plant->id, 'cultivar', 'Set by mistake.');
        $this->assertFalse(str_contains($this->send('GET', '/plants', null, [], ['q' => 'scarlet'])->body(), $this->plant->code()));
    }

    // ---- The pages

    public function testTheIcpsPageIsForAdminsAndModerators(): void
    {
        $page = $this->plant->path() . '/icps';

        $this->assertSame(303, $this->send('GET', $page)->status(), 'A visitor is sent to sign in.');
        $this->assertSame(403, $this->send('GET', $page, $this->grower)->status());
        $this->assertSame(404, $this->send('GET', '/plants/SARR-000099/icps', $this->admin)->status());

        $admins = $this->send('GET', $page, $this->admin)->body();
        $this->assertTrue(str_contains($admins, 'Set the designation') && str_contains($admins, 'makes it a Registered Cultivar at once'));
        $this->assertFalse(str_contains($admins, 'Suggest a change') || str_contains($admins, 'Clear the designation'));
        $moderators = $this->send('GET', $page, $this->moderator)->body();
        $this->assertTrue(str_contains($moderators, 'Suggest a change') && str_contains($moderators, $page . '/suggest') && !str_contains($moderators, 'Set the designation'));

        // The plant page links to it for those two only.
        $this->assertTrue(str_contains($this->send('GET', $this->plant->path(), $this->admin)->body(), '>ICPS designation</a>'));
        $this->assertTrue(str_contains($this->send('GET', $this->plant->path(), $this->moderator)->body(), '>Suggest an ICPS change</a>'));
        $this->assertFalse(str_contains($this->send('GET', $this->plant->path(), $this->grower)->body(), $page));
    }

    public function testAnAdminSetsChangesAndClearsItThroughThePage(): void
    {
        $page = $this->plant->path() . '/icps';
        $set = ['action' => 'set', 'icps_name' => 'Scarlet <Belle>', 'icps_note' => 'CPN 31(2)'];

        $this->assertSame(403, $this->send('POST', $page, $this->moderator, $set)->status());
        $this->assertSame(400, $this->send('POST', $page, $this->admin, $set, [], false)->status(), 'No CSRF token.');
        $refused = $this->send('POST', $page, $this->admin, ['action' => 'set', 'icps_name' => '', 'icps_note' => 'CPN 31(2)']);
        $this->assertSame(422, $refused->status());
        $this->assertTrue(str_contains($refused->body(), 'Enter the name the plant is registered under') && str_contains($refused->body(), 'value="CPN 31(2)"'));
        $this->assertFalse($this->reread()->icpsRegistered);

        $this->assertRedirect($this->send('POST', $page, $this->admin, $set), $this->plant->path());
        $shown = $this->send('GET', $this->plant->path())->body();
        $this->assertTrue(str_contains($shown, 'ICPS</span>') && str_contains($shown, 'Registered with the ICPS as <strong>Scarlet &lt;Belle&gt;</strong>'));
        $this->assertTrue(str_contains($shown, 'Published: CPN 31(2)'));
        $this->assertTrue(
            (bool) preg_match('#Registered Cultivar</span>\s*<span class="registration-label"[^>]*>Registered here</span>\s*<span class="registration-label"[^>]*>ICPS</span>#', $shown),
            'Directly after the stage: this site\'s badge (D207), then the ICPS label (D101).'
        );

        // Now the page offers the change and the clearing, with what is set filled in.
        $admins = $this->send('GET', $page, $this->admin)->body();
        $this->assertTrue(str_contains($admins, 'value="Scarlet &lt;Belle&gt;"') && str_contains($admins, 'Clear the designation'));

        $refused = $this->send('POST', $page, $this->admin, ['action' => 'clear', 'stage' => 'select', 'reason' => '']);
        $this->assertSame(422, $refused->status());
        $this->assertTrue(str_contains($refused->body(), 'Say why the designation is being cleared'));
        $this->assertRedirect($this->send('POST', $page, $this->admin, ['action' => 'clear', 'stage' => 'select', 'reason' => 'Wrong record.']), $this->plant->path());
        $this->assertSame([false, Stage::Select], [$this->reread()->icpsRegistered, $this->reread()->stage]);
        $this->assertFalse(str_contains($this->send('GET', $this->plant->path())->body(), 'ICPS</span>'));
    }

    public function testRegisteredHereFollowsTheStageAndIcpsTheDesignation(): void
    {
        $labels = function (): array {
            preg_match_all('#<span class="registration-label"[^>]*>([^<]+)</span>#', $this->send('GET', '/plants')->body(), $found);

            return $found[1];
        };

        $this->moveTo($this->plant, Stage::Cultivar);
        $this->assertSame([], $labels());
        $this->moveTo($this->plant, Stage::RegisteredCultivar);
        $this->assertSame(['Registered here'], $labels());
        $this->icps->set($this->admin, $this->plant->id, 'Scarlet Belle', '');
        $this->assertSame(['Registered here', 'ICPS'], $labels());
    }

    public function testAModeratorsSuggestionGoesThroughTheQueueToAnAdmin(): void
    {
        $page = $this->plant->path() . '/icps';
        $form = ['action' => 'set', 'icps_name' => 'Scarlet Belle', 'icps_note' => '', 'reason' => 'It is in the ICPS list.'];

        $this->assertSame(403, $this->send('POST', $page . '/suggest', $this->grower, $form)->status());
        $this->assertSame(403, $this->send('POST', $page . '/suggest', $this->admin, $form)->status(), 'An Admin makes the change directly.');
        $refused = $this->send('POST', $page . '/suggest', $this->moderator, ['reason' => ''] + $form);
        $this->assertSame(422, $refused->status());
        $this->assertTrue(str_contains($refused->body(), 'Say why, and where an Admin can check it.') && str_contains($refused->body(), 'value="Scarlet Belle"'));

        $this->assertRedirect($this->send('POST', $page . '/suggest', $this->moderator, $form), '/requests/1');
        $this->assertTrue(str_contains($this->send('GET', $page, $this->moderator)->body(), 'already has an open suggestion'));
        $this->assertTrue(str_contains($this->send('GET', $this->plant->path())->body(), 'suggested a change to the ICPS designation'));

        $queue = $this->send('GET', '/reviews', $this->moderator)->body();
        $this->assertTrue(str_contains($queue, 'ICPS designation: Scarlet Belle') && str_contains($queue, 'An Admin decides a suggestion'));

        $public = $this->send('GET', '/requests/1')->body();
        $this->assertTrue(str_contains($public, 'registered as <strong>Scarlet Belle</strong>') && str_contains($public, 'waiting for an Admin to decide'));
        $this->assertFalse(str_contains($this->send('GET', '/requests/1', $this->moderator)->body(), '/requests/1/decide'));
        $admins = $this->send('GET', '/requests/1', $this->admin)->body();
        $this->assertTrue(str_contains($admins, 'Approve: change the ICPS designation as suggested') && str_contains($admins, 'It also makes the plant a Registered Cultivar.'));

        $this->assertSame(403, $this->send('POST', '/requests/1/decide', $this->moderator, ['decision' => 'approve', 'note' => 'Mine.'])->status());
        $this->assertRedirect($this->send('POST', '/requests/1/decide', $this->admin, ['decision' => 'approve', 'note' => 'Checked.']), '/requests/1');
        $this->assertTrue(str_contains($this->send('GET', $this->plant->path())->body(), 'ICPS</span>'));
        $this->assertTrue(str_contains($this->send('GET', '/my/requests', $this->moderator)->body(), 'ICPS designation: Scarlet Belle'));
    }

    /** Move a plant to a stage as the site's Admin would. */
    private function moveTo(Plant $plant, Stage $stage): Plant
    {
        return $this->app()->plantStageService()->change($this->admin, $plant->id, $stage->value, 'Set up for the test');
    }

    // ---- Found in the review after Phase 7 step 4

    public function testASuggestionThePlantCouldNotTakeIsRefusedWhenItIsMade(): void
    {
        // The designation would make the plant a Registered Cultivar, which needs a name of its own (D105).
        $unnamed = $this->app()->plantService()->pickOut($this->grower, $this->growout->id, [], []);

        $error = $this->assertThrows(
            ValidationException::class,
            fn () => $this->suggestions->suggest($this->moderator, $unnamed->id, 'set', 'Scarlet Belle', '', 'It is in the ICPS list.')
        );
        $this->assertTrue(str_contains($error->errors()['form'], 'has no name'));
        $this->assertSame(null, $this->suggestions->open($unnamed));
        $this->assertTrue(str_contains($this->send('GET', $unnamed->path() . '/icps', $this->moderator)->body(), 'has no name'), 'The page says so in place of the form.');
    }

    public function testApprovingASuggestionThePlantCanNoLongerTakeLeavesItOpen(): void
    {
        $made = $this->suggestions->suggest($this->moderator, $this->plant->id, 'set', 'Scarlet Belle', '', 'It is in the ICPS list.');
        // Since it was made, another plant of the same name became a Cultivar.
        $twin = $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'big  RED', 'clone_name' => 'big  RED'], []);
        $this->app()->plantStageService()->change($this->admin, $twin->id, Stage::Cultivar->value, 'Set up for the test');

        $this->assertThrows(ValidationException::class, fn () => $this->requests->decide($this->admin, $made->id, 'approve', 'Checked.'));
        // The approval was written before the name was asked; the transaction takes it back with everything else.
        $this->assertTrue($this->reader->find($made->id)->isOpen());
        $plant = $this->reread();
        $this->assertSame([false, Stage::Individual], [$plant->icpsRegistered, $plant->stage]);
        $this->assertSame(0, (int) $this->db->fetchValue("SELECT COUNT(*) FROM change_log WHERE entity_type = 'stage_request' AND action = 'approve'"));
    }

    /** The plant (the test's own unless another is given) as it is in the database now. */
    private function reread(?Plant $plant = null): Plant
    {
        return $this->app()->plantRepository()->find(($plant ?? $this->plant)->id);
    }
}
