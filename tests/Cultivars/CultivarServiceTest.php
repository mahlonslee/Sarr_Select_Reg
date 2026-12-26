<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Cultivars;

use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Plants\Stage;
use SarrSelectReg\Stages\RequestStatus;

/** Adding and changing cultivar records by hand, and confirming the plant of one (DECISIONS D249). */
final class CultivarServiceTest extends CultivarTestCase
{
    private const SLACK = ['name' => '"Adrian  Slack"', 'icps_registered' => true, 'icps_name' => 'Adrian Slack', 'icps_note' => 'CPN 29(4)'];

    // ---- Adding --------------------------------------------------------------

    public function testAnAdminAddsACultivarWithNoPlant(): void
    {
        $service = $this->app()->cultivarService();
        $added = $service->add($this->admin, self::SLACK + [
            'originator' => ' A.  Grower ', 'published_in' => 'Carnivorous Plant Newsletter 29(4)', 'published_date' => ['year' => '2000', 'month' => '12'], 'note' => "One.\nTwo.",
        ]);

        $this->assertSame(
            ['CV-000001', "'Adrian Slack'", true, 'A. Grower', 'Carnivorous Plant Newsletter 29(4), Dec 2000', "One.\nTwo."],
            [$added->code(), $added->quotedName(), $added->icpsRegistered, $added->originator, $added->publication(), $added->note]
        );
        foreach ([$this->moderator, $this->grower] as $notAdmin) {
            $this->assertThrows(HttpException::class, fn () => $service->add($notAdmin, ['name' => 'Another']));
        }
        $this->assertSame(1, $this->cultivarCount());
    }

    public function testEveryProblemIsShownAtItsBox(): void
    {
        $this->app()->cultivarService()->add($this->admin, self::SLACK);
        $problems = fn (array $input): array => array_keys($this->assertThrows(ValidationException::class, fn () => $this->app()->cultivarService()->add($this->admin, $input))->errors());

        $this->assertSame(['name', 'icps_name', 'originator', 'published_date'], $problems([
            'name' => ' ', 'icps_registered' => true, 'originator' => str_repeat('x', 151), 'published_date' => ['year' => '20'],
        ]));
        $this->assertSame(['name'], $problems(['name' => 'ADRIAN SLACK']));
        $this->assertSame(['name'], $problems(['name' => str_repeat('x', 61)]));
        $this->assertSame(['name'], $problems(['name' => ['a', 'list']]));
    }

    // ---- Changing ------------------------------------------------------------

    public function testModeratorsChangeTheDetailsAndOnlyAnAdminTheName(): void
    {
        $service = $this->app()->cultivarService();
        $id = $service->add($this->admin, self::SLACK)->id;

        // The name and the registration are not read from a Moderator's form.
        $this->assertTrue($service->update($this->moderator, $id, ['name' => 'Else', 'originator' => 'A. Grower']));
        $changed = $this->cultivar('CV-1');
        $this->assertSame(['Adrian Slack', 'A. Grower', true, 'CPN 29(4)'], [$changed->name, $changed->originator, $changed->icpsRegistered, $changed->icpsNote]);
        $this->assertFalse($service->update($this->moderator, $id, ['originator' => 'A. Grower']));
        $this->assertThrows(HttpException::class, fn () => $service->update($this->grower, $id, ['originator' => 'Me']));

        $this->assertTrue($service->update($this->admin, $id, ['name' => 'Slack', 'originator' => 'A. Grower']));
        $changed = $this->cultivar('CV-1');
        $this->assertSame(['Slack', 'slack', false, null, null], [$changed->name, $changed->nameKey, $changed->icpsRegistered, $changed->icpsName, $changed->icpsNote]);
        $this->assertSame(
            ['edit name', 'icps_clear icps_name', 'edit icps_note'],
            $this->db->fetchColumn("SELECT action || ' ' || field FROM change_log WHERE entity_type = 'cultivar' AND user_id = ? AND field <> 'originator' ORDER BY id LIMIT 3 OFFSET 2", [$this->admin->id])
        );
    }

    public function testWithAPlantTheNameIsThePlants(): void
    {
        $plant = $this->plant('Goldie', 'cultivar');
        $service = $this->app()->cultivarService();
        $this->assertFalse($service->canChangeName($this->admin, $this->cultivar('Goldie')));
        $this->assertTrue($service->update($this->admin, 1, ['name' => 'Else', 'icps_registered' => true, 'icps_name' => 'Else', 'note' => 'Seen.']));
        $this->assertSame(['Goldie', false, 'Seen.'], [$this->cultivar('CV-1')->name, $this->cultivar('CV-1')->icpsRegistered, $this->cultivar('CV-1')->note]);

        $form = $this->send('GET', '/cultivars/CV-000001/edit', $this->admin)->body();
        $this->assertTrue(!str_contains($form, 'name="icps_name"') && str_contains($form, $plant->path() . '/icps'));
    }

    // ---- Confirming ----------------------------------------------------------

    public function testAModeratorConfirmsThePlantOfAnIcpsCultivar(): void
    {
        $this->app()->cultivarService()->add($this->admin, self::SLACK);
        $plant = $this->plant('Adrian Slack', 'select');
        $request = $this->app()->stageRequestService()->ask($this->otherGrower, $plant->id, 'Grown widely.', '');

        $confirmed = $this->app()->cultivarService()->confirm($this->moderator, 1, 'sarr-' . $plant->id, 'From the breeder.');

        $this->assertSame([Stage::RegisteredCultivar, true, "Confirmed as 'Adrian Slack' (CV-000001)"], [$confirmed->stage, $confirmed->icpsRegistered, $confirmed->cultivarLine()]);
        $history = $this->app()->plantStageService()->history($confirmed);
        $this->assertSame("Confirmed as 'Adrian Slack' (CV-000001): From the breeder.", $history[0]->note);
        $this->assertSame(RequestStatus::Closed, $this->app()->stageRequestReader()->find($request->id)?->status);
        $again = $this->assertThrows(ValidationException::class, fn () => $this->app()->cultivarService()->confirm($this->admin, 1, $plant->code(), 'Again.'));
        $this->assertSame(['form'], array_keys($again->errors()));
    }

    public function testWhatCannotBeConfirmed(): void
    {
        $service = $this->app()->cultivarService();
        $service->add($this->admin, self::SLACK);
        $service->add($this->admin, ['name' => 'Local One']);
        $right = $this->plant('Adrian Slack');
        $own = $this->plant('Adrian Slack', by: $this->moderator);
        $removed = $this->plant('Adrian Slack');
        $this->app()->plantRemovalService()->remove($this->admin, $removed->id, 'Entered twice');
        $refusals = [
            [1, 'SARR-99', 'There is no plant'], [1, 'x', 'Enter the ID'], [1, $removed->code(), 'has been removed'],
            [1, $own->code(), 'another Moderator or an Admin'], [1, $this->plant('Slack')->code(), 'Make it'],
            [1, $this->plant('Goldie', 'cultivar')->code(), 'of another cultivar'], [2, $right->code(), 'by a request for Cultivar'],
        ];
        foreach ($refusals as [$cultivarId, $code, $why]) {
            $refused = $this->assertThrows(ValidationException::class, fn () => $service->confirm($this->moderator, $cultivarId, $code, 'Sure.'));
            $this->assertTrue(str_contains($refused->getMessage(), $why), "$code: " . $refused->getMessage());
        }
        $this->assertThrows(ValidationException::class, fn () => $service->confirm($this->moderator, 1, $right->code(), ' '));
        $this->assertThrows(HttpException::class, fn () => $service->confirm($this->grower, 1, $right->code(), 'Sure.'));
        $this->assertSame(Stage::Individual, $this->reread($right)->stage);
    }
}
