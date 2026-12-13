<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Collections;

use SarrSelectReg\Collections\GrowerCopy;
use SarrSelectReg\Collections\GrowerCopyClone;
use SarrSelectReg\Fields\RecordType;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * Grower copy pages, sent through App::handle(). The sample chain (DC-1 >
 * SC-1 > GO-1, added by $grower) comes from ControllerTestCase.
 *
 * $plant is SARR-000001, picked out of GO-1 by $grower, which gave $grower
 * copy 1 of it (/copies/1). $clone is clone 1, listed in that copy.
 */
final class CollectionControllerTest extends ControllerTestCase
{
    private Plant $plant;
    private GrowerCopy $copy;
    private GrowerCopyClone $clone;

    public function setUp(): void
    {
        parent::setUp();
        $this->plant = $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Big Red'], []);
        $this->copy = $this->app()->growerCopyRepository()->findFor($this->plant->id, $this->grower->id);
        $this->clone = $this->app()->growerCopyCloneService()->add($this->grower, $this->copy->id, 'bog bed');
    }

    public function testThePlantPageSaysHowManyCollectionsHoldItAndNamesTheHolders(): void
    {
        $page = $this->send('GET', '/plants/SARR-000001')->body();
        $this->assertTrue(str_contains($page, 'Held in 1 collection.'));
        $this->assertTrue(str_contains($page, 'href="/copies/1">Gus Grower</a>'), 'The holder is named and linked (D40).');
        $this->assertFalse(str_contains($page, 'I grow this plant'), 'Nothing to add for a visitor.');

        $this->app()->growerCopyService()->add($this->otherGrower, $this->plant->id);
        $this->app()->growerCopyService()->update($this->grower, $this->copy->id, ['show_holder' => false], []);
        $page = $this->send('GET', '/plants/SARR-000001')->body();
        $this->assertTrue(str_contains($page, 'Held in 2 collections: 1 shows their name, 1 does not.'), 'One sentence (D189).');
        $this->assertTrue(str_contains($page, 'Olive Other'));
        $this->assertFalse(str_contains($page, 'href="/copies/1"'), 'A holder who is not named is not linked either.');
    }

    public function testAnEndedCopyIsNotCounted(): void
    {
        $this->app()->growerCopyService()->end($this->grower, $this->copy->id, ['ended_date' => ['year' => '2026']]);

        $this->assertTrue(str_contains($this->send('GET', '/plants/SARR-000001')->body(), 'Not recorded in any collection yet.'));
        $this->assertTrue(str_contains($this->send('GET', '/plants/SARR-000001', $this->grower)->body(), 'My record (no longer held)'));
    }

    public function testIGrowThisPlantAddsACopyAndOpensItsDetails(): void
    {
        $plantPage = $this->send('GET', '/plants/SARR-000001', $this->otherGrower)->body();
        $this->assertTrue(str_contains($plantPage, 'action="/plants/SARR-000001/copies/new"'));
        $this->assertFalse(str_contains($this->send('GET', '/plants/SARR-000001', $this->grower)->body(), '/copies/new'), 'Already in the collection.');

        $this->assertRedirect($this->send('POST', '/plants/SARR-000001/copies/new', $this->otherGrower), '/copies/2/edit');
        $this->assertSame($this->otherGrower->id, $this->app()->growerCopyRepository()->find(2)->userId);

        // A second click adds nothing and leads to the copy that exists.
        $this->assertRedirect($this->send('POST', '/plants/SARR-000001/copies/new', $this->otherGrower), '/copies/2');
        $this->assertSame(2, (int) $this->db->fetchValue('SELECT COUNT(*) FROM grower_copies'));

        // A Moderator adds a copy for themselves like anyone else, never for another member (D36).
        $this->assertRedirect($this->send('POST', '/plants/SARR-000001/copies/new', $this->moderator, ['user_id' => (string) $this->admin->id]), '/copies/3/edit');
        $this->assertSame($this->moderator->id, $this->app()->growerCopyRepository()->find(3)->userId);

        $this->assertSame(404, $this->send('POST', '/plants/SARR-000099/copies/new', $this->otherGrower)->status());
    }

    public function testTheCopyPageIsOpenToVisitorsWithoutTheToolsToChangeIt(): void
    {
        $page = $this->send('GET', '/copies/1');
        $this->assertSame(200, $page->status());
        $this->assertTrue(str_contains($page->body(), 'Big Red') && str_contains($page->body(), 'Gus Grower') && str_contains($page->body(), 'bog bed'));
        $this->assertFalse(str_contains($page->body(), '<form'), 'No forms for a visitor.');
        $this->assertFalse(str_contains($this->send('GET', '/copies/1', $this->otherGrower)->body(), '/copies/1/'), 'Nor for another grower.');

        foreach ([$this->grower, $this->moderator] as $user) {
            $own = $this->send('GET', '/copies/1', $user)->body();
            $this->assertTrue(str_contains($own, '/copies/1/edit') && str_contains($own, '/copies/1/end') && str_contains($own, '/copies/1/clones/1/end'));
        }

        $this->assertSame(404, $this->send('GET', '/copies/99')->status());
        $this->assertSame(404, $this->send('GET', '/copies/abc')->status());
    }

    public function testAHolderWhoIsNotNamedIsNotNamedOnTheCopyPageEither(): void
    {
        $this->app()->growerCopyService()->update($this->grower, $this->copy->id, ['show_holder' => false], []);

        $this->assertFalse(str_contains($this->send('GET', '/copies/1')->body(), 'Gus Grower'));
        $this->assertFalse(str_contains($this->send('GET', '/copies/1', $this->otherGrower)->body(), 'Gus Grower'));
        // The header shows the signed-in holder's own name, so look for the page's own wording.
        $this->assertTrue(str_contains($this->send('GET', '/copies/1', $this->grower)->body(), 'name not shown to others'));
        $this->assertTrue(str_contains($this->send('GET', '/copies/1', $this->moderator)->body(), 'Gus Grower'));
    }

    public function testPrivateCustomFieldsAreSeenOnlyByThoseWhoMayChangeTheCopy(): void
    {
        $this->makeField(RecordType::GrowerCopy, 'Bench', 'short_text', ['is_public' => false]);
        $this->makeField(RecordType::GrowerCopy, 'Setup', 'short_text');
        $this->app()->growerCopyService()->update($this->grower, $this->copy->id, ['show_holder' => true], ['bench' => 'north-seven', 'setup' => 'open-bog']);

        $visitor = $this->send('GET', '/copies/1')->body();
        $this->assertTrue(str_contains($visitor, 'open-bog') && !str_contains($visitor, 'north-seven'));
        $this->assertFalse(str_contains($this->send('GET', '/copies/1', $this->otherGrower)->body(), 'north-seven'));
        $this->assertTrue(str_contains($this->send('GET', '/copies/1', $this->grower)->body(), 'north-seven'));
        $this->assertTrue(str_contains($this->send('GET', '/copies/1', $this->moderator)->body(), 'north-seven'));
    }

    public function testSignedOutVisitorsAreSentToSignInAndChangeNothing(): void
    {
        $this->assertRedirect($this->send('GET', '/my/collection'), '/sign-in?next=%2Fmy%2Fcollection');
        $this->assertRedirect($this->send('GET', '/copies/1/edit'), '/sign-in?next=%2Fcopies%2F1%2Fedit');

        $before = $this->snapshot();
        foreach ($this->postAddresses() as $path => $post) {
            $this->assertRedirect($this->send('POST', $path, null, $post), '/sign-in?next=%2F', $path);
        }
        $this->assertRedirect($this->send('POST', '/plants/SARR-000001/copies/new'), '/sign-in?next=%2F');
        $this->assertSame($before, $this->snapshot());
    }

    public function testAnotherGrowerIsRefusedOnEveryAddressThatChangesACopy(): void
    {
        $this->assertSame(403, $this->send('GET', '/copies/1/edit', $this->otherGrower)->status());

        $before = $this->snapshot();
        foreach ($this->postAddresses() as $path => $post) {
            $this->assertSame(403, $this->send('POST', $path, $this->otherGrower, $post)->status(), $path);
        }
        $this->assertSame($before, $this->snapshot());
    }

    public function testEveryPostNeedsTheFormToken(): void
    {
        $before = $this->snapshot();
        foreach ($this->postAddresses() + ['/plants/SARR-000001/copies/new' => []] as $path => $post) {
            $this->assertSame(400, $this->send('POST', $path, $this->otherGrower, $post, [], false)->status(), $path);
            $this->assertSame(400, $this->send('POST', $path, $this->grower, $post, [], false)->status(), $path);
        }
        $this->assertSame($before, $this->snapshot());
    }

    public function testTheHolderAndAModeratorCanUseEveryAddress(): void
    {
        foreach ([$this->grower, $this->moderator] as $user) {
            $who = $user->displayName;
            // Anyone but the holder gives a reason with every change (D61).
            $why = $user->id === $this->grower->id ? [] : ['reason' => 'Corrected for the holder'];
            $this->assertSame(200, $this->send('GET', '/copies/1/edit', $user)->status(), $who);

            $this->assertRedirect($this->send('POST', '/copies/1/edit', $user, ['from_name' => "From $who", 'show_holder' => '1'] + $why), '/copies/1', $who);
            $this->assertSame("From $who", $this->app()->growerCopyRepository()->find(1)->receivedFrom());

            $this->assertRedirect($this->send('POST', '/copies/1/clones', $user, ['label' => "Pot of $who"] + $why), '/copies/1', $who);
            $this->assertRedirect($this->send('POST', '/copies/1/clones/1/edit', $user, ['label' => "Bog of $who"] + $why), '/copies/1', $who);
            $this->assertRedirect($this->send('POST', '/copies/1/clones/1/end', $user, ['ended_date' => ['year' => '2026'], 'ended_note' => 'split up'] + $why), '/copies/1', $who);
            $clone = $this->app()->growerCopyRepository()->findClone(1);
            $this->assertSame("Bog of $who", $clone->label);
            $this->assertFalse($clone->isGrowing(), $who);
            $this->assertRedirect($this->send('POST', '/copies/1/clones/1/reopen', $user, $why), '/copies/1', $who);
            $this->assertTrue($this->app()->growerCopyRepository()->findClone(1)->isGrowing(), $who);

            $this->assertRedirect($this->send('POST', '/copies/1/end', $user, ['ended_date' => ['year' => '2026']] + $why), '/copies/1', $who);
            $this->assertFalse($this->app()->growerCopyRepository()->find(1)->isGrowing(), $who);
            $this->assertRedirect($this->send('POST', '/copies/1/reopen', $user, $why), '/copies/1', $who);
            $this->assertTrue($this->app()->growerCopyRepository()->find(1)->isGrowing(), $who);
        }
        $this->assertSame(3, count($this->app()->growerCopyRepository()->clones(1)));
    }

    public function testAMistakeOnTheEditFormIsShownAndWhatWasTypedIsKept(): void
    {
        $bad = $this->send('POST', '/copies/1/edit', $this->grower, [
            'from_user_id' => (string) $this->otherGrower->id, 'from_name' => 'Typed nursery', 'show_holder' => '1',
        ]);
        $this->assertSame(422, $bad->status());
        $this->assertTrue(str_contains($bad->body(), 'Typed nursery') && str_contains($bad->body(), 'not both'));
        $this->assertSame(null, $this->app()->growerCopyRepository()->find(1)->receivedFrom());

        // A missing date on "no longer held" comes back as a message on the copy's page.
        $this->assertRedirect($this->send('POST', '/copies/1/end', $this->grower, ['ended_note' => 'died']), '/copies/1');
        $this->assertTrue($this->app()->growerCopyRepository()->find(1)->isGrowing());
    }

    public function testTheNoteOnAnEndedHoldingIsForSignedInMembersOnly(): void
    {
        // D161 point 7: visitors see only that it was ended.
        $this->send('POST', '/copies/1/clones', $this->grower, ['label' => 'Pot one']);
        $this->send('POST', '/copies/1/clones/1/end', $this->grower, ['ended_date' => ['year' => '2026'], 'ended_note' => 'split up']);
        $this->assertRedirect($this->send('POST', '/copies/1/end', $this->grower, ['ended_date' => ['year' => '2026'], 'ended_note' => 'died over winter']), '/copies/1');

        $visitor = $this->send('GET', '/copies/1')->body();
        $this->assertSame(2, substr_count($visitor, 'No longer held, 2026'));
        $this->assertFalse(str_contains($visitor, 'died over winter'));
        $this->assertFalse(str_contains($visitor, 'split up'));

        $member = $this->send('GET', '/copies/1', $this->moderator)->body();
        $this->assertTrue(str_contains($member, 'No longer held, 2026: died over winter'));
        $this->assertTrue(str_contains($member, 'No longer held, 2026: split up'));
    }

    public function testAModeratorIsAskedForAReasonOnEveryFormOfSomeoneElsesCopy(): void
    {
        // The holder is not asked; a Moderator is, on the page's forms and on the edit form (D61).
        $this->assertFalse(str_contains($this->send('GET', '/copies/1', $this->grower)->body(), 'name="reason"'));
        $this->assertFalse(str_contains($this->send('GET', '/copies/1/edit', $this->grower)->body(), 'name="reason"'));
        $this->assertTrue(substr_count($this->send('GET', '/copies/1', $this->moderator)->body(), 'name="reason"') >= 4);
        $this->assertTrue(str_contains($this->send('GET', '/copies/1/edit', $this->moderator)->body(), 'name="reason"'));

        // Without one nothing changes: the edit form comes back, the small forms answer with a message.
        $before = $this->snapshot();
        $this->assertSame(422, $this->send('POST', '/copies/1/edit', $this->moderator, ['from_name' => 'Someone else'])->status());
        foreach ($this->postAddresses() as $path => $form) {
            if ($path !== '/copies/1/edit') {
                $this->assertRedirect($this->send('POST', $path, $this->moderator, $form), '/copies/1', $path);
            }
        }
        $this->assertSame($before, $this->snapshot());
    }

    public function testEndingTheLastCloneThroughThePageEndsTheCopyAndSaysSo(): void
    {
        $this->assertRedirect($this->send('POST', '/copies/1/clones/1/end', $this->grower, ['ended_date' => ['year' => '2026']]), '/copies/1');
        $this->assertFalse($this->app()->growerCopyRepository()->find(1)->isGrowing(), 'D59');
        $this->assertTrue(str_contains($this->send('GET', '/plants/SARR-000001')->body(), 'Not recorded in any collection yet.'));
    }

    public function testModeratorsAreToldTheHoldersWhoDoNotShowTheirName(): void
    {
        $this->app()->growerCopyService()->update($this->grower, 1, ['show_holder' => false], []);

        $forOthers = $this->send('GET', '/plants/SARR-000001', $this->otherGrower)->body();
        $this->assertTrue(str_contains($forOthers, 'Held in 1 collection, by a member who does not show their name.'));
        $this->assertFalse(str_contains($forOthers, 'name not shown to others'));

        $forModerator = $this->send('GET', '/plants/SARR-000001', $this->moderator)->body();
        $this->assertTrue(str_contains($forModerator, 'Gus Grower</a> <span class="muted">(name not shown to others)</span>'), 'D62');
        $this->assertFalse(str_contains($forModerator, 'member who does not show their name'));
    }

    public function testOnlyTheHolderIsOfferedTheChoiceToShowTheirName(): void
    {
        $this->assertTrue(str_contains($this->send('GET', '/copies/1/edit', $this->grower)->body(), 'name="show_holder"'));
        $this->assertFalse(str_contains($this->send('GET', '/copies/1/edit', $this->moderator)->body(), 'name="show_holder"'));
    }

    public function testMyCollectionListsTheMembersOwnCopiesAndIsInTheirMenu(): void
    {
        $other = $this->app()->plantService()->createDirect($this->otherGrower, ['no_cross' => true, 'name' => 'Olive only', 'grows_it' => true], []);

        $mine = $this->send('GET', '/my/collection', $this->grower);
        $this->assertSame(200, $mine->status());
        $this->assertTrue(str_contains($mine->body(), '/plants/SARR-000001') && str_contains($mine->body(), 'href="/copies/1"'));
        $this->assertFalse(str_contains($mine->body(), $other->code()), "Not another member's plants.");
        $this->assertTrue(str_contains($mine->body(), 'href="/my/collection"'), 'In the menu when signed in.');

        $this->assertFalse(str_contains($this->send('GET', '/')->body(), '/my/collection'), 'Not in a visitor\'s menu.');
        $this->assertTrue(str_contains($this->send('GET', '/my/collection', $this->moderator)->body(), 'Nothing here yet'));
    }

    public function testPickingOutAndDirectEntryThroughTheirFormsAddTheCopy(): void
    {
        $this->assertRedirect($this->send('POST', '/growouts/GO-000001/plants/new', $this->grower, ['name' => 'Clone 2']), '/plants/SARR-000002');
        $this->assertTrue($this->app()->growerCopyRepository()->findFor(2, $this->grower->id) !== null, 'Picked out: a copy (D37).');

        $form = $this->send('GET', '/plants/new', $this->otherGrower)->body();
        $this->assertTrue(str_contains($form, 'name="grows_it" value="1" checked'), 'Ticked by default (D37).');
        $this->assertFalse(str_contains($this->send('GET', '/growouts/GO-000001/plants/new', $this->grower)->body(), 'name="grows_it"'));

        $this->assertRedirect($this->send('POST', '/plants/new', $this->otherGrower, ['no_cross' => '1', 'grows_it' => '1']), '/plants/SARR-000003');
        $this->assertTrue($this->app()->growerCopyRepository()->findFor(3, $this->otherGrower->id) !== null);
        $this->assertRedirect($this->send('POST', '/plants/new', $this->otherGrower, ['no_cross' => '1']), '/plants/SARR-000004');
        $this->assertSame(null, $this->app()->growerCopyRepository()->findFor(4, $this->otherGrower->id), 'Unticked: no copy.');

        // A mistake on the direct-entry form keeps the box as it was sent.
        $bad = $this->send('POST', '/plants/new', $this->otherGrower, ['pod_parent' => 'S. alata'])->body();
        $this->assertFalse(str_contains($bad, 'name="grows_it" value="1" checked'));
    }

    public function testTheCopyOfARemovedPlantLeadsToThePlantsAddress(): void
    {
        $this->app()->plantRemovalService()->remove($this->moderator, $this->plant->id, 'Made by mistake');

        $this->assertRedirect($this->send('GET', '/copies/1'), '/plants/SARR-000001');
        $this->assertSame(403, $this->send('GET', '/copies/1/edit', $this->grower)->status());
        $this->assertSame(403, $this->send('POST', '/copies/1/end', $this->grower, ['ended_date' => ['year' => '2026']])->status());
        $this->assertSame(403, $this->send('POST', '/plants/SARR-000001/copies/new', $this->otherGrower)->status());
        $this->assertFalse(str_contains($this->send('GET', '/my/collection', $this->grower)->body(), 'SARR-000001'));
    }

    public function testTheCrossPagesListThePlantsThatComeFromThem(): void
    {
        $plants = $this->app()->plantService();
        $removed = $plants->pickOut($this->grower, $this->growout->id, ['name' => 'Gone one'], []);
        $this->app()->plantRemovalService()->remove($this->moderator, $removed->id, 'Made by mistake');
        $direct = $plants->createDirect($this->grower, ['pod_parent' => 'S. flava', 'pollen_parent' => 'S. purpurea', 'name' => 'Loose one'], []);

        foreach (['/crosses/DC-000001', '/seed-crosses/SC-000001'] as $path) {
            $page = $this->send('GET', $path)->body();
            $this->assertTrue(str_contains($page, 'Plants from this cross'), $path);
            $this->assertTrue(str_contains($page, '/plants/SARR-000001') && str_contains($page, 'Big Red'), $path);
            $this->assertTrue(str_contains($page, 'Individual Plant Record') && str_contains($page, '/growouts/GO-000001'), "$path: stage and Growout");
            $this->assertFalse(str_contains($page, 'Gone one'), "$path: removed plants are left out");
            $this->assertFalse(str_contains($page, $direct->code()), "$path: only plants from its Growouts");
        }

        // A second Seed Cross of the same cross has no plants of its own.
        $second = $this->app()->seedCrossService()->create($this->grower, $this->cross, ['made_by' => 'member', 'cross_date' => ['year' => '2026']], []);
        $this->assertFalse(str_contains($this->send('GET', $second->path())->body(), 'SARR-000001'));
    }

    /**
     * Every address that changes copy 1 or its clone, with a form that would
     * succeed for someone allowed to send it.
     *
     * @return array<string, array<string, mixed>> path => form values
     */
    private function postAddresses(): array
    {
        $ended = ['ended_date' => ['year' => '2026'], 'ended_note' => 'gone'];

        return [
            '/copies/1/edit'            => ['from_name' => 'Someone else', 'show_holder' => '1'],
            '/copies/1/end'             => $ended,
            '/copies/1/reopen'          => [],
            '/copies/1/clones'          => ['label' => 'pot 2'],
            '/copies/1/clones/1/edit'   => ['label' => 'renamed'],
            '/copies/1/clones/1/end'    => $ended,
            '/copies/1/clones/1/reopen' => [],
        ];
    }

    /** Everything a refused request must leave alone, as one comparable value. */
    private function snapshot(): string
    {
        return json_encode([
            $this->db->fetchAll('SELECT * FROM grower_copies ORDER BY id'),
            $this->db->fetchAll('SELECT * FROM grower_copy_clones ORDER BY id'),
            $this->db->fetchValue('SELECT COUNT(*) FROM change_log'),
        ], JSON_THROW_ON_ERROR);
    }
}
