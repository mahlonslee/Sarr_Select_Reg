<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Stages;

use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Plants\Stage;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * When no stage can be asked for, the form page says what the member can do
 * about it: read the open request, or have the plant's clone name filled in
 * (its Edit page for whoever may edit the plant, a suggested correction for
 * anyone else). SARR-1 "Big Red" is picked out of GO-1 by $grower, with no
 * clone name, and made a Select.
 */
final class StageRequestBlockerLinksTest extends ControllerTestCase
{
    private Plant $plant;

    public function setUp(): void
    {
        parent::setUp();
        $picked = $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => 'Big Red'], []);
        $this->plant = $this->app()->plantStageService()->change($this->admin, $picked->id, Stage::Select->value, 'Set up for the test');
    }

    public function testAMemberWhoCannotEditThePlantIsOfferedASuggestionNotTheEditPage(): void
    {
        $page = self::oneLine($this->send('GET', $this->plant->path() . '/requests/new', $this->otherGrower)->body());

        $this->assertTrue(str_contains($page, 'SARR-000001 needs a clone name that its name holds once'), 'The blocker says what is missing.');
        $this->assertFalse(str_contains($page, 'Edit page'), 'They have no Edit page.');
        $this->assertTrue(str_contains($page, 'Only the member who added the plant, a Moderator or an Admin can change its name.'));
        $this->assertTrue(
            str_contains($page, 'href="/corrections/new?kind=plant&amp;id=1&amp;field=name">Suggest the clone name as a correction</a>'),
            'The suggestion form opens with the name chosen.'
        );
        $this->assertFalse(str_contains($page, $this->plant->path() . '/edit'));
    }

    public function testWhoeverMayEditThePlantGetsTheRulesOwnWordsAndALinkToTheEditPage(): void
    {
        foreach ([$this->grower, $this->moderator] as $editor) {
            $page = self::oneLine($this->send('GET', $this->plant->path() . '/requests/new', $editor)->body());

            $this->assertTrue(str_contains($page, 'SARR-000001 has no clone name.'), $editor->displayName);
            $this->assertTrue(str_contains($page, 'href="/plants/SARR-000001/edit">Edit SARR-000001</a> to fill in its clone name.'), $editor->displayName);
            $this->assertFalse(str_contains($page, 'Suggest the clone name'), $editor->displayName);
        }
    }

    public function testANameThatAnotherCultivarHasIsGivenAsTheReasonToEveryone(): void
    {
        $plants = $this->app()->plantService();
        $plants->update($this->grower, $this->plant->id, ['name' => 'Big Red', 'clone_name' => 'Big Red'], []);
        $twin = $plants->createDirect($this->otherGrower, ['name' => 'Big Red', 'clone_name' => 'Big Red', 'no_cross' => '1'], []);
        $this->app()->plantStageService()->change($this->admin, $twin->id, Stage::Cultivar->value, 'Set up for the test');

        foreach ([[$this->otherGrower, 'Suggest another name as a correction'], [$this->grower, 'Edit SARR-000001</a> to give it another name.']] as [$member, $offer]) {
            $page = self::oneLine($this->send('GET', $this->plant->path() . '/requests/new', $member)->body());
            $this->assertTrue(str_contains($page, "is already that of {$twin->code()}, a Cultivar."), $member->displayName);
            $this->assertTrue(str_contains($page, $offer), $member->displayName);
            $this->assertFalse(str_contains($page, 'needs a clone name') || str_contains($page, 'fill in its clone name'), $member->displayName);
        }
    }

    public function testARemovedPlantIsNotNamedOnThePagesAboutIt(): void
    {
        $this->app()->plantRemovalService()->remove($this->moderator, $this->plant->id, 'Made by mistake');

        foreach ([[$this->plant->path() . '/requests/new', []], ['/corrections/new', ['kind' => 'plant', 'id' => '1']]] as [$address, $query]) {
            $page = $this->send('GET', $address, $this->otherGrower, [], $query)->body();
            $this->assertTrue(str_contains($page, 'SARR-000001') && str_contains($page, 'removed'), $address);
            $this->assertFalse(str_contains($page, 'Big Red'), "$address does not name it.");
        }
    }

    public function testAPlantWithAnOpenRequestLinksToThatRequest(): void
    {
        $this->app()->plantService()->update($this->grower, $this->plant->id, ['name' => 'Big Red', 'clone_name' => 'Big Red'], []);
        $made = $this->app()->stageRequestService()->ask($this->grower, $this->plant->id, 'Grown by four of us.', '');

        $page = self::oneLine($this->send('GET', $this->plant->path() . '/requests/new', $this->otherGrower)->body());

        $this->assertTrue(str_contains($page, 'SARR-000001 already has an open request.'));
        $this->assertTrue(str_contains($page, 'Gus Grower asked for Cultivar in request ' . $made->id . ':'));
        $this->assertTrue(str_contains($page, 'href="/requests/' . $made->id . '">Read the open request</a>'));
        $this->assertFalse(str_contains($page, 'Suggest the clone name'), 'Only one blocker is shown, and it is not the name.');
    }

    public function testThePageWithoutABlockerHasNoneOfTheseLinks(): void
    {
        $this->app()->plantService()->update($this->grower, $this->plant->id, ['name' => 'Big Red', 'clone_name' => 'Big Red'], []);

        $page = $this->send('GET', $this->plant->path() . '/requests/new', $this->otherGrower)->body();

        $this->assertTrue(str_contains($page, 'name="reason"'), 'The form is shown.');
        $this->assertFalse(str_contains($page, 'Read the open request') || str_contains($page, 'Suggest the clone name'));
    }

    /** The text with every run of spaces and line breaks as one space. */
    private static function oneLine(string $html): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $html));
    }
}
