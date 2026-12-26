<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Plants;

use SarrSelectReg\Core\Csrf;
use SarrSelectReg\Core\Request;
use SarrSelectReg\Core\Response;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Integrity\PlantNameCheck;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Plants\PlantInput;
use SarrSelectReg\Plants\Stage;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * Quotation marks in plant names follow the stage (D166, D207; NAME_MARKS_PLAN.md
 * sections 1 to 3): none below Cultivar, single marks around the clone name
 * from Cultivar upward, rewritten with every stage change;
 * from Cultivar upward a plant needs a clone name its name holds; typed marks
 * are taken out on saving; names are compared and searched without marks.
 */
final class NameMarksStageTest extends ControllerTestCase
{
    private const MADE = ['species_or_hybrid' => 'flava', 'clone_name' => 'Kimber Red Ruffles'];

    // ---- The name by stage

    public function testAMoveByHandMarksTheCloneNameAndAMoveDownTakesTheMarksOff(): void
    {
        $plant = $this->pick(self::MADE);
        $this->assertSame('Sarracenia flava Kimber Red Ruffles', $plant->name);

        $this->assertSame('Sarracenia flava Kimber Red Ruffles', $this->place($plant, Stage::Select)->name);
        $this->assertSame("Sarracenia flava 'Kimber Red Ruffles'", $this->place($plant, Stage::Cultivar)->name);
        $this->assertSame("Sarracenia flava 'Kimber Red Ruffles'", $this->place($plant, Stage::RegisteredCultivar)->name, 'Single marks there too (D207).');
        $moved = $this->place($plant, Stage::Select);
        $this->assertSame('Sarracenia flava Kimber Red Ruffles', $moved->name);
        $this->assertSame('sarracenia flava kimber red ruffles', $this->db->fetchValue('SELECT name_key FROM plants WHERE id = ?', [$plant->id]), 'The key never holds marks.');
    }

    public function testAStageChangeLogsTheStageOnlyNotTheNameThatFollowsFromIt(): void
    {
        $plant = $this->place($this->pick(self::MADE), Stage::Cultivar);

        $fields = $this->db->fetchColumn("SELECT field FROM change_log WHERE entity_type = 'plant' AND entity_id = ? AND action = 'stage'", [$plant->id]);
        $this->assertSame(['stage'], $fields);
        $this->assertSame(0, (int) $this->db->fetchValue("SELECT COUNT(*) FROM change_log WHERE entity_type = 'plant' AND entity_id = ? AND field = 'name'", [$plant->id]));
    }

    public function testAnApprovedRequestMarksTheName(): void
    {
        $plant = $this->place($this->pick(self::MADE), Stage::Select);
        $requests = $this->app()->stageRequestService();
        $asked = $requests->ask($this->otherGrower, $plant->id, 'Grown by four of us.', '');
        $requests->decide($this->moderator, $asked->id, 'approve', 'Well documented.');

        $this->assertSame("Sarracenia flava 'Kimber Red Ruffles'", $this->reread($plant)->name);
    }

    public function testTheIcpsDesignationMarksTheNameAndClearingItTakesTheMarksOff(): void
    {
        $plant = $this->place($this->pick(self::MADE), Stage::Select);
        $icps = $this->app()->icpsService();

        $set = $icps->set($this->admin, $plant->id, "  'Kimber Red Ruffles'  ", 'Registered 2026.');
        $this->assertSame("Sarracenia flava 'Kimber Red Ruffles'", $set->name);
        $this->assertSame('Kimber Red Ruffles', $set->icpsName, 'Typed marks are taken out of the registered name.');

        $cleared = $icps->clear($this->admin, $plant->id, Stage::Select->value, 'Entered by mistake.');
        $this->assertSame('Sarracenia flava Kimber Red Ruffles', $cleared->name);
    }

    public function testInATypedNameTheCloneNameFoundOnceIsMarkedWhereItIs(): void
    {
        $plant = $this->pick(['name' => 'Flava MK F195 Kimber Red Ruffles', 'clone_name' => 'kimber red ruffles']);

        $this->assertSame("Flava MK F195 'Kimber Red Ruffles'", $this->place($plant, Stage::Cultivar)->name);
    }

    public function testAnEditAtCultivarKeepsTheMarksForTheStage(): void
    {
        $plant = $this->place($this->pick(['name' => 'Flava Big Red', 'clone_name' => 'Big Red']), Stage::Cultivar);
        $this->assertSame("Flava 'Big Red'", $plant->name);

        $this->update($plant, ['name' => 'Flava var. ornata Big Red', 'clone_name' => 'Big Red']);
        $this->assertSame("Flava var. ornata 'Big Red'", $this->reread($plant)->name);
        // The edit form shows the typed name without the site's marks, so saving it unchanged changes nothing.
        $this->assertSame('Flava var. ornata Big Red', PlantInput::toFormInput($this->reread($plant))['name']);
    }

    public function testANameStoredWithDoubleMarksIsListedAndPutRightByAnUnchangedSave(): void
    {
        // As a Registered Cultivar was stored before D207.
        $plant = $this->place($this->pick(self::MADE), Stage::RegisteredCultivar);
        $this->db->run('UPDATE plants SET name = ? WHERE id = ?', ['Sarracenia flava "Kimber Red Ruffles"', $plant->id]);
        $listed = fn (): array => PlantNameCheck::finding($this->db->fetchAll('SELECT ' . PlantNameCheck::COLUMNS . ' FROM plants'))->problems;
        $this->assertSame(1, count($listed()));

        $old = $this->reread($plant);
        $this->app()->plantService()->update($this->admin, $plant->id, PlantInput::toFormInput($old) + ['reason' => 'Single marks (D207).'], []);

        $this->assertSame("Sarracenia flava 'Kimber Red Ruffles'", $this->reread($plant)->name);
        $this->assertSame([], $listed());
    }

    // ---- The clone name from Cultivar upward

    public function testAPlantWithoutACloneNameIsNotMovedToCultivar(): void
    {
        $plant = $this->pick(['name' => 'Flava Big Red']);

        $this->assertRefused($plant, Stage::Cultivar, 'has no clone name');
        $this->assertRefused($plant, Stage::RegisteredCultivar, 'has no clone name');
        $this->assertSame(Stage::Select, $this->place($plant, Stage::Select)->stage, 'Below Cultivar no clone name is needed.');
    }

    public function testACloneNameTwiceOrNotInTheTypedNameIsRefused(): void
    {
        $twice = $this->pick(['name' => 'Flava Pastel x Pastel', 'clone_name' => 'Pastel']);
        $this->assertRefused($twice, Stage::Cultivar, 'is in the name of ' . $twice->code() . ', "Flava Pastel x Pastel", 2 times');

        $missing = $this->pick(['name' => 'Flava Goldie', 'clone_name' => 'Pastel']);
        $this->assertRefused($missing, Stage::Cultivar, 'is not in the typed full name');

        // Inside another word is not the clone name either.
        $inside = $this->pick(['name' => 'Flava Pastels', 'clone_name' => 'Pastel']);
        $this->assertRefused($inside, Stage::Cultivar, 'is not in the typed full name');
    }

    public function testACultivarCannotLoseItsCloneNameOrHaveItLeftOutOfItsName(): void
    {
        $plant = $this->place($this->pick(self::MADE), Stage::Cultivar);

        $lost = $this->assertThrows(ValidationException::class, fn () => $this->update($plant, ['species_or_hybrid' => 'flava']));
        \assert($lost instanceof ValidationException);
        $this->assertSame(['clone_name'], array_keys($lost->errors()));

        $left = $this->assertThrows(ValidationException::class, fn () => $this->update($plant, self::MADE + ['name' => 'Flava Goldie']));
        \assert($left instanceof ValidationException);
        $this->assertTrue(str_contains($left->errors()['clone_name'], 'is not in the typed full name'));
        $this->assertSame("Sarracenia flava 'Kimber Red Ruffles'", $this->reread($plant)->name, 'Nothing was saved.');
    }

    // ---- Comparing and searching without marks

    public function testSameNameIsFoundAcrossStages(): void
    {
        $cultivar = $this->place($this->pick(['name' => 'Flava Pastel', 'clone_name' => 'Pastel']), Stage::Cultivar);
        $individual = $this->pick(['name' => 'flava  PASTEL']);

        $this->assertSame([$cultivar->id], array_map(static fn (Plant $p): int => $p->id, $this->app()->plantService()->sameNamed($individual)));
        // And the rule from Cultivar upward sees them as one name.
        $this->assertRefused($this->pick(['name' => 'Flava Pastel', 'clone_name' => 'Pastel']), Stage::Cultivar, 'is already that of ' . $cultivar->code());
    }

    public function testASearchWithMarksTypedFindsTheName(): void
    {
        $this->place($this->pick(['name' => 'Flava Pastel', 'clone_name' => 'Pastel']), Stage::Cultivar);

        foreach (["'Pastel'", '"Pastel"', "flava 'pastel'", '“Pastel”'] as $typed) {
            $found = array_map(static fn (Plant $p): ?string => $p->name, $this->app()->plantSearch()->plantsNamed($typed)['rows']);
            $this->assertSame(["Flava 'Pastel'"], $found, $typed);
        }
    }

    // ---- Marks typed in the forms

    public function testMarksTypedInTheFormAreTakenOutAndThePageSaysSo(): void
    {
        $post = ['name' => "Flava 'Kimber's Sister'", 'clone_name' => '"Kimber\'s Sister"', 'pod_parent' => 'S. flava "Red"', 'pollen_parent' => 'S. minor'];
        [, $messages] = $this->post('/plants/new', $post);

        $plant = $this->app()->plantRepository()->find(1);
        $this->assertSame(["Flava Kimber's Sister", "Kimber's Sister", 'S. flava Red'], [$plant?->name, $plant?->cloneName, $plant?->typedPodParent]);
        $this->assertTrue(in_array('The quotation marks you typed were left out; the site adds them from the plant\'s stage.', array_column($messages, 'message'), true));

        [, $plain] = $this->post('/plants/new', ['name' => "Kimber's Sister", 'no_cross' => '1']);
        $this->assertSame([], array_filter(array_column($plain, 'message'), static fn (string $m): bool => str_contains($m, 'quotation marks')), 'An apostrophe is not a mark.');
    }

    public function testMarksTypedInACrossParentAreTakenOut(): void
    {
        $cross = $this->app()->directionalCrossService()->create($this->grower, ['pod_parent' => 'S. flava ‘Pastel’', 'pollen_parent' => "S. leucophylla 'Tarnok'"], []);

        $this->assertSame(['S. flava Pastel', 'S. leucophylla Tarnok'], [$cross->podParent, $cross->pollenParent]);
    }

    public function testTheFormHelpSaysNotToTypeMarks(): void
    {
        $page = $this->send('GET', '/plants/new', $this->grower)->body();

        $this->assertTrue(str_contains($page, 'Do not type quotation marks: the site puts the clone name in single marks from Cultivar upward'));
    }

    // ---- Helpers

    /** @param array<string, mixed> $input */
    private function pick(array $input): Plant
    {
        return $this->app()->plantService()->pickOut($this->grower, $this->growout->id, $input, []);
    }

    private function place(Plant $plant, Stage $stage): Plant
    {
        return $this->app()->plantStageService()->change($this->admin, $plant->id, $stage->value, 'Set up for the test');
    }

    /** @param array<string, mixed> $input */
    private function update(Plant $plant, array $input): bool
    {
        return $this->app()->plantService()->update($this->grower, $plant->id, $input, []);
    }

    private function assertRefused(Plant $plant, Stage $stage, string $saying): void
    {
        $refused = $this->assertThrows(ValidationException::class, fn () => $this->place($plant, $stage));
        \assert($refused instanceof ValidationException);
        $this->assertTrue(str_contains($refused->errors()['stage'] ?? '', $saying), $refused->errors()['stage'] ?? '');
        $this->assertSame($plant->stage, $this->reread($plant)->stage);
    }

    /**
     * Send a form as the grower; return the answer and the messages it left for the next page.
     *
     * @param array<string, mixed> $post
     * @return array{0: Response, 1: list<array{type: string, message: string}>}
     */
    private function post(string $path, array $post): array
    {
        $app = $this->app($this->grower);
        $post[Csrf::FIELD_NAME] = $app->csrf()->token();
        $response = $app->handle(new Request('POST', $path, [], $post, [], '', false, ['User-Agent' => self::BROWSER]));

        return [$response, $app->flash()->takeAll()];
    }

    private function reread(Plant $plant): Plant
    {
        return $this->app()->plantRepository()->find($plant->id) ?? throw new \LogicException('The plant is gone.');
    }
}
