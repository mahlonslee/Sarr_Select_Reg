<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Corrections;

use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Corrections\CorrectionService;
use SarrSelectReg\Corrections\CorrectionSuggestion;
use SarrSelectReg\Corrections\CorrectionTarget;
use SarrSelectReg\Crosses\GrowoutService;
use SarrSelectReg\Crosses\SeedCrossService;
use SarrSelectReg\Stages\RequestStatus;

/**
 * "Make this change": a suggested correction made through the record's own
 * edit form, `?suggestion=<id>` (DECISIONS D162 (5a); build step 3 of
 * docs/SUGGEST_CORRECTION_PLAN.md; Corrections\AppliesCorrections).
 *
 * In the set-up $grower added the cross, Seed Cross, Growout and SARR-1, so
 * is the creator of all four; $otherGrower suggests.
 */
final class CorrectionApplyTest extends CorrectionTestCase
{
    /**
     * Each of the four forms: the banner, the form posting back to the same
     * suggestion, and a saved change accepting it, with the change-log entry
     * on the record naming it.
     */
    public function testTheCreatorMakesTheChangeThroughEachOfTheFourForms(): void
    {
        $cases = [
            [CorrectionTarget::Plant, $this->plant->id, $this->plant->path(), 'name', 'Big Red Sunset', ['name' => 'Big Red Sunset']],
            [CorrectionTarget::DirectionalCross, $this->cross->id, $this->cross->path(), 'pod_parent', 'S. flava var. rubricorpora',
                ['pod_parent' => 'S. flava var. rubricorpora', 'pollen_parent' => 'S. purpurea']],
            [CorrectionTarget::SeedCross, $this->seedCross->id, $this->seedCross->path(), 'seed_count', '150',
                ['made_by' => SeedCrossService::MADE_BY_MEMBER, 'cross_date' => ['year' => '2025'], 'seed_count' => '150']],
            [CorrectionTarget::Growout, $this->growout->id, $this->growout->path(), 'germinated', '12',
                ['grower' => GrowoutService::GROWER_MEMBER, 'sown_date' => ['year' => '2026'], 'seeds_sown' => '20', 'germinated' => '12']],
        ];

        foreach ($cases as [$target, $id, $path, $field, $value, $form]) {
            $made = $this->suggest($target, $id, $field, $value);
            $query = ['suggestion' => (string) $made->id];

            $page = $this->send('GET', $path . '/edit', $this->grower, [], $query);
            $this->assertSame(200, $page->status(), $target->value);
            $this->assertTrue(str_contains($page->body(), 'Making suggested correction ' . $made->id), $target->value . ': the banner');
            $this->assertTrue(str_contains($page->body(), 'action="' . $path . '/edit?suggestion=' . $made->id . '"'), $target->value . ': posts back to it');
            $this->assertFalse(str_contains($page->body(), 'name="reason"'), $target->value . ': the creator gives no reason');

            $this->assertRedirect($this->send('POST', $path . '/edit', $this->grower, $form, $query), $path, $target->value);
            $accepted = $this->reader->find($made->id);
            $this->assertSame(RequestStatus::Approved, $accepted->status, $target->value);
            $this->assertSame($this->grower->id, $accepted->decidedBy, $target->value);
            $this->assertSame(CorrectionService::APPLIED_NOTE, $accepted->decisionNote, $target->value);
            $record = $this->reader->record($target, $id);
            $this->assertSame($value, $this->reader->valueNow($accepted, $record), $target->value . ': the record changed');

            $logged = $this->db->fetchOne(
                "SELECT field, note FROM change_log WHERE entity_type = ? AND entity_id = ? AND action = 'correction_applied'",
                [$target->value, $id]
            );
            $this->assertSame($field, $logged['field'] ?? null, $target->value);
            $this->assertTrue(str_contains((string) $logged['note'], 'Suggested correction ' . $made->id . ' '), $target->value . ': names the suggestion');
        }
        $this->assertSame(4, count(array_filter($this->loggedActions(), static fn (string $a): bool => $a === 'accept')));
    }

    public function testAModeratorFindsTheReasonFilledIn(): void
    {
        $made = $this->suggestName();
        $query = ['suggestion' => (string) $made->id];
        $edit = $this->plant->path() . '/edit';

        $page = $this->send('GET', $edit, $this->moderator, [], $query)->body();
        $this->assertTrue(str_contains($page, 'value="Correction suggested by Olive Other"'), 'Filled in, to keep or change.');

        // Changed by the Moderator: what they typed is kept.
        $this->assertRedirect($this->send('POST', $edit, $this->moderator, [
            'name' => 'Big Red Sunset', 'reason' => 'Correction suggested by Olive Other, checked against the label',
        ], $query), $this->plant->path());
        $this->assertSame(RequestStatus::Approved, $this->reader->find($made->id)->status);
        $this->assertSame($this->moderator->id, $this->reader->find($made->id)->decidedBy);
        $this->assertSame(
            ['Correction suggested by Olive Other, checked against the label'],
            $this->db->fetchColumn("SELECT note FROM change_log WHERE entity_type = 'plant' AND action = 'moderator_edit'")
        );
    }

    public function testAFailedFormLeavesItOpenAndTheRecordAsItWas(): void
    {
        $made = $this->suggest(CorrectionTarget::Growout, $this->growout->id, 'germinated', '12');
        $query = ['suggestion' => (string) $made->id];

        // More germinated than sown: the Growout's own check refuses it.
        $refused = $this->send('POST', $this->growout->path() . '/edit', $this->grower, [
            'grower' => GrowoutService::GROWER_MEMBER, 'sown_date' => ['year' => '2026'], 'seeds_sown' => '20', 'germinated' => '25',
        ], $query);
        $this->assertSame(422, $refused->status());
        $this->assertTrue(str_contains($refused->body(), 'Making suggested correction ' . $made->id), 'The banner stays.');
        $this->assertTrue(str_contains($refused->body(), '/edit?suggestion=' . $made->id . '"'), 'So does the suggestion in the address.');
        $this->assertSame(RequestStatus::Open, $this->reader->find($made->id)->status);
        $this->assertSame(10, $this->app()->growoutRepository()->find($this->growout->id)->germinated);
        $this->assertSame(['create'], $this->loggedActions());
    }

    public function testSavingNothingLeavesItOpenAndGoesToItsPage(): void
    {
        $made = $this->suggestName();

        $response = $this->send('POST', $this->plant->path() . '/edit', $this->grower, ['name' => 'Big Red'], ['suggestion' => (string) $made->id]);
        $this->assertRedirect($response, $made->path());
        $this->assertSame(RequestStatus::Open, $this->reader->find($made->id)->status);
    }

    public function testASuggestionThatDoesNotFitIsRefused(): void
    {
        $edit = $this->plant->path() . '/edit';
        $forTheGrowout = $this->suggest(CorrectionTarget::Growout, $this->growout->id, 'germinated', '12');
        $withdrawn = $this->suggestName();
        $this->corrections->withdraw($this->otherGrower, $withdrawn->id);
        $declined = $this->suggest(CorrectionTarget::Plant, $this->plant->id, 'picked_date', '2027');
        $this->corrections->declineAsCreator($this->grower, $declined->id, 'The date is right.');
        $change = ['name' => 'Big Red Sunset'];

        foreach (['GET', 'POST'] as $method) {
            $send = fn ($s, $user) => $this->send($method, $edit, $user, $method === 'POST' ? $change : [], ['suggestion' => (string) $s]);
            $this->assertSame(400, $send($forTheGrowout->id, $this->grower)->status(), "$method: another record");
            $this->assertSame(403, $send($withdrawn->id, $this->grower)->status(), "$method: one that has ended");
            $this->assertSame(403, $send($declined->id, $this->grower)->status(), "$method: the creator has had their say");
            $this->assertSame(404, $send(999, $this->grower)->status(), "$method: none");
            $this->assertSame(404, $send('abc', $this->grower)->status(), "$method: not a number");
        }
        $this->assertSame('Big Red', $this->app()->plantRepository()->find($this->plant->id)->name, 'Nothing was saved.');

        // A Moderator may still make the change after the creator's decline (D162 (6a)).
        $this->assertSame(200, $this->send('GET', $edit, $this->moderator, [], ['suggestion' => (string) $declined->id])->status());
    }

    /** The service checks again inside its transaction: a refusal there undoes the record's change too. */
    public function testTheRecordAndTheSuggestionChangeTogetherOrNotAtAll(): void
    {
        $forTheGrowout = $this->suggest(CorrectionTarget::Growout, $this->growout->id, 'germinated', '12');

        $this->assertThrows(HttpException::class, fn () => $this->app()->plantService()->update(
            $this->grower,
            $this->plant->id,
            ['name' => 'Big Red Sunset'],
            [],
            $this->corrections->toApply($forTheGrowout->id)
        ));
        $this->assertSame('Big Red', $this->app()->plantRepository()->find($this->plant->id)->name);
        $this->assertSame(RequestStatus::Open, $this->reader->find($forTheGrowout->id)->status);
        $this->assertSame(0, (int) $this->db->fetchValue("SELECT COUNT(*) FROM change_log WHERE entity_type = 'plant' AND action <> 'create'"));
    }

    public function testTheHomePageCountsOpenSuggestionsWithTheRequests(): void
    {
        $this->suggestName();

        $home = $this->send('GET', '/', $this->moderator)->body();
        $this->assertTrue(str_contains($home, '<strong>1</strong>') && str_contains($home, 'request waiting for review'));
    }

    private function suggest(CorrectionTarget $target, int $id, string $field, string $value): CorrectionSuggestion
    {
        return $this->corrections->suggest($this->otherGrower, $target, $id, $field, $value, 'The label on the pot says so.');
    }
}
