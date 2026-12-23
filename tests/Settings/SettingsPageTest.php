<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Settings;

use SarrSelectReg\Core\Config;
use SarrSelectReg\Core\Csrf;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\Request;
use SarrSelectReg\Core\Response;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Plants\Stage;
use SarrSelectReg\Settings\Setting;
use SarrSelectReg\Settings\Settings;
use SarrSelectReg\Settings\SettingsRepository;
use SarrSelectReg\Stages\RequestStatus;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;
use SarrSelectReg\Users\Role;
use SarrSelectReg\Users\User;
use SarrSelectReg\Users\UserRepository;

/**
 * Admin > Settings (/admin/settings): who may see and use it, each setting
 * saved and read back by the part of the site that uses it, the checks, the
 * change-log entries, "Back to the default", and which of the three places a
 * value comes from wins.
 */
final class SettingsPageTest extends ControllerTestCase
{
    private const NAME = 'app.name';
    private const COLLECTIONS = 'evidence.cultivar.collections';
    private const GROWERS = 'evidence.cultivar.report_growers';
    private const PHOTOS = 'evidence.cultivar.photos';
    private const RC_COLLECTIONS = 'evidence.registered_cultivar.collections';
    private const RC_GROWERS = 'evidence.registered_cultivar.report_growers';
    private const RC_PHOTOS = 'evidence.registered_cultivar.photos';
    private const APPROVALS = 'review.registered_cultivar.moderator_approvals';
    private const ADMIN_ALONE = 'review.registered_cultivar.admin_alone';

    /** A Cultivar: its evidence is measured against the guidelines for a Registered Cultivar (D184). */
    private Plant $plant;

    /** A Select: its evidence is measured against the guidelines for a Cultivar (D84). */
    private Plant $select;

    public function setUp(): void
    {
        parent::setUp();
        $this->plant = $this->plantAt(Stage::Cultivar, 'Big Red');
        $this->select = $this->plantAt(Stage::Select, 'Little Green');
    }

    // ---- Who

    public function testOnlyAnAdminSeesAndUsesThePage(): void
    {
        $actions = [
            ['GET', '/admin/settings', []],
            ['POST', '/admin/settings', ['settings' => [self::NAME => 'Taken over']]],
            ['POST', '/admin/settings/reset', ['setting' => self::NAME]],
        ];

        foreach ($actions as [$method, $path, $post]) {
            $next = $method === 'POST' ? '/' : $path;
            $this->assertRedirect($this->send($method, $path, null, $post), '/sign-in?' . http_build_query(['next' => $next]), "$method $path");
            foreach ([$this->grower, $this->moderator] as $user) {
                $this->assertSame(403, $this->send($method, $path, $user, $post)->status(), "$method $path as {$user->role->value}");
            }
        }
        $this->assertSame([], $this->stored());
        $this->assertSame([], $this->logged());

        $this->assertSame(200, $this->send('GET', '/admin/settings', $this->admin)->status());
    }

    /** The rule is the service's too, whichever page calls it. */
    public function testTheServiceRefusesAnyoneButAnAdmin(): void
    {
        $service = $this->app()->settingsAdminService();

        foreach ([$this->grower, $this->moderator] as $user) {
            $this->assertThrows(HttpException::class, static fn () => $service->save($user, [self::NAME => 'Taken over']));
            $this->assertThrows(HttpException::class, static fn () => $service->backToDefault($user, self::NAME));
        }
        $this->assertSame([], $this->stored());
    }

    public function testAFormWithoutItsTokenChangesNothing(): void
    {
        $this->assertSame(400, $this->send('POST', '/admin/settings', $this->admin, ['settings' => [self::NAME => 'X']], [], false)->status());
        $this->assertSame(400, $this->send('POST', '/admin/settings/reset', $this->admin, ['setting' => self::NAME], [], false)->status());
        $this->assertSame([], $this->stored());
    }

    // ---- The page

    public function testThePageShowsEverySettingWithItsValueAndDefault(): void
    {
        $page = $this->send('GET', '/admin/settings', $this->admin)->body();

        foreach (Setting::cases() as $setting) {
            $this->assertContains('name="settings[' . $setting->value . ']"', $page);
            $this->assertContains(htmlspecialchars($setting->label()), $page);
        }
        $this->assertContains('value="Test site"', $page);
        $this->assertContains('Default: Two different Moderators.', $page);
        $this->assertContains('<option value="2" selected>', $page);
        $this->assertFalse(str_contains($page, 'Back to the default'), 'Nothing has been changed yet.');
        // Nothing that stays in the files is offered.
        foreach (['secret', 'debug', 'backups.keep', 'base_url', 'trusted_addresses'] as $kept) {
            $this->assertFalse(str_contains($page, $kept), $kept);
        }
    }

    public function testTheAdminHomeHasACardAndTheMenuALink(): void
    {
        $home = $this->send('GET', '/admin', $this->admin)->body();
        $this->assertContains('href="/admin/settings"', $home);
        $this->assertContains('All at their defaults', $home);

        $this->save([self::PHOTOS => '5']);
        $this->assertContains('1 changed from the default', $this->send('GET', '/admin', $this->admin)->body());
    }

    // ---- Each setting, saved and read back where it is used

    public function testTheSiteNameShowsOnEveryPageAtOnce(): void
    {
        [$response, $flash] = $this->save([self::NAME => '  Pitcher Plant   Registry ']);

        $this->assertRedirect($response, '/admin/settings');
        $this->assertSame('success', $flash[0]['type']);
        $this->assertContains('Saved: Site name.', $flash[0]['message']);

        $home = $this->send('GET', '/')->body();
        $this->assertContains('– Pitcher Plant Registry</title>', $home);
        $this->assertContains('<h1>Pitcher Plant Registry</h1>', $home);
        $this->assertFalse(str_contains($home, 'Test site'));
        $this->assertContains('Pitcher Plant Registry</a>', $this->send('GET', '/sign-in')->body());
    }

    public function testTheCultivarGuidelinesShowOnAPlantsEvidenceAtOnce(): void
    {
        $before = array_column($this->app()->evidenceService()->summary($this->select)['guidelines'], 'needed');
        $this->assertSame([3, 2, 3], $before, 'The built-in guidelines (D84).');

        $this->save([self::COLLECTIONS => '5', self::GROWERS => '4', self::PHOTOS => '9']);

        $guidelines = $this->app()->evidenceService()->summary($this->select)['guidelines'];
        $this->assertSame([5, 4, 9], array_column($guidelines, 'needed'));
        $page = $this->send('GET', '/plants/' . $this->select->code(), $this->moderator)->body();
        $this->assertContains('Guidelines for a Cultivar', $page);
        $this->assertContains('Held in at least 5 collections', $page);
        $this->assertContains('Public grow reports from at least 4 growers', $page);
        $this->assertContains('At least 9 public photos', $page);

        $this->assertSame([10, 5, 10], array_column($this->app()->evidenceService()->summary($this->plant)['guidelines'], 'needed'), 'A Cultivar is measured against the other set.');
    }

    public function testTheRegisteredCultivarGuidelinesShowOnACultivarsEvidenceAtOnce(): void
    {
        $before = array_column($this->app()->evidenceService()->summary($this->plant)['guidelines'], 'needed');
        $this->assertSame([10, 5, 10], $before, 'The built-in guidelines for a Registered Cultivar (D184).');

        [, $flash] = $this->save([self::RC_COLLECTIONS => '20', self::RC_GROWERS => '8', self::RC_PHOTOS => '25']);
        $this->assertContains('Public photos, for Registered Cultivar', $flash[0]['message']);

        $this->assertSame([20, 8, 25], array_column($this->app()->evidenceService()->summary($this->plant)['guidelines'], 'needed'));
        $page = $this->send('GET', '/plants/' . $this->plant->code(), $this->moderator)->body();
        $this->assertContains('Guidelines for a Registered Cultivar', $page);
        $this->assertContains('Held in at least 20 collections', $page);
        $this->assertContains('Public grow reports from at least 8 growers', $page);
        $this->assertContains('At least 25 public photos', $page);

        $this->assertSame([3, 2, 3], array_column($this->app()->evidenceService()->summary($this->select)['guidelines'], 'needed'), 'The Cultivar set is untouched.');
    }

    public function testTheApprovalRuleIsTheOneSavedOnThePage(): void
    {
        $request = $this->app()->stageRequestService()->ask($this->otherGrower, $this->plant->id, 'In thirty collections.', '');
        $this->assertFalse($this->app()->stageRequestReader()->approvalSettles($this->moderator, $request));
        $this->assertTrue($this->app()->stageRequestReader()->approvalSettles($this->admin, $request));

        $this->save([self::APPROVALS => '1', self::ADMIN_ALONE => '0']);
        $this->assertTrue($this->app()->stageRequestReader()->approvalSettles($this->moderator, $request));

        $this->save([self::APPROVALS => '2']);
        $this->assertFalse($this->app()->stageRequestReader()->approvalSettles($this->moderator, $request));
        $this->assertFalse($this->app()->stageRequestReader()->approvalSettles($this->admin, $request), 'An Admin no longer approves alone.');

        // Through the service: the Admin's approval is now the first of two.
        $first = $this->app()->stageRequestService()->decide($this->admin, $request->id, 'approve', 'One.');
        $this->assertTrue($first->isOpen() && $first->awaitsSecondApproval());
    }

    // ---- A rule changed while a request is open

    /**
     * Two Moderators were needed and one has approved; the rule is then
     * changed to one. The request stays open with its first approval, the
     * first approver still cannot approve again, and the next approval, by
     * someone else, settles it.
     */
    public function testARequestWithAFirstApprovalKeepsItWhenTheRuleChangesToOne(): void
    {
        $second = $this->secondModerator();
        $requests = $this->app()->stageRequestService();
        $request = $requests->ask($this->otherGrower, $this->plant->id, 'In thirty collections.', '');
        $requests->decide($this->moderator, $request->id, 'approve', 'Seen in three climates.');

        $this->save([self::APPROVALS => '1']);

        $open = $this->app()->stageRequestReader()->find($request->id);
        $this->assertTrue($open->isOpen() && $open->awaitsSecondApproval(), 'Changing the rule decides nothing.');
        $this->assertSame($this->moderator->id, $open->firstApprovedBy);
        $this->assertSame(Stage::Cultivar, $this->app()->plantRepository()->find($this->plant->id)->stage);

        $this->assertFalse($this->app()->stageRequestReader()->canDecide($this->moderator, $open), 'The first approver takes no further part.');
        // The same approval sent again counts once, as before (a double click); it does not settle the request.
        $again = $this->app()->stageRequestService()->decide($this->moderator, $request->id, 'approve', 'Again.');
        $this->assertTrue($again->isOpen() && $again->firstApprovedBy === $this->moderator->id);
        $this->assertSame(Stage::Cultivar, $this->app()->plantRepository()->find($this->plant->id)->stage);
        $this->assertThrows(
            HttpException::class,
            fn () => $this->app()->stageRequestService()->decide($this->moderator, $request->id, 'decline', 'On second thoughts.')
        );

        $decided = $this->app()->stageRequestService()->decide($second, $request->id, 'approve', 'Agreed.');
        $this->assertSame(RequestStatus::Approved, $decided->status);
        $this->assertSame(Stage::RegisteredCultivar, $this->app()->plantRepository()->find($this->plant->id)->stage);
    }

    /** The first approver can still take the approval back after the rule changed (D110). */
    public function testAFirstApprovalCanStillBeTakenBackAfterTheRuleChanges(): void
    {
        $requests = $this->app()->stageRequestService();
        $request = $requests->ask($this->otherGrower, $this->plant->id, 'In thirty collections.', '');
        $requests->decide($this->moderator, $request->id, 'approve', 'Seen in three climates.');
        $this->save([self::APPROVALS => '1']);

        $this->app()->stageRequestService()->takeBackApproval($this->moderator, $request->id);

        $open = $this->app()->stageRequestReader()->find($request->id);
        $this->assertTrue($open->isOpen() && $open->firstApprovedBy === null);
        // Under the new rule that same Moderator's approval now settles it.
        $this->assertSame(
            RequestStatus::Approved,
            $this->app()->stageRequestService()->decide($this->moderator, $request->id, 'approve', 'Now alone.')->status
        );
    }

    /** One Moderator was enough; the rule is changed to two while a request waits. The next approval is the first of two. */
    public function testAnOpenRequestNeedsTwoApprovalsOnceTheRuleAsksForTwo(): void
    {
        $this->save([self::APPROVALS => '1']);
        $request = $this->app()->stageRequestService()->ask($this->otherGrower, $this->plant->id, 'In thirty collections.', '');
        $this->save([self::APPROVALS => '2']);

        $first = $this->app()->stageRequestService()->decide($this->moderator, $request->id, 'approve', 'One.');
        $this->assertTrue($first->isOpen() && $first->awaitsSecondApproval());
        $this->assertSame(
            RequestStatus::Approved,
            $this->app()->stageRequestService()->decide($this->secondModerator(), $request->id, 'approve', 'Two.')->status
        );
    }

    // ---- The checks

    public function testARefusedValueIsShownBesideItsFieldAndNothingIsSaved(): void
    {
        $typed = [
            self::NAME => '', self::COLLECTIONS => '0', self::GROWERS => 'two', self::PHOTOS => '7',
            self::APPROVALS => '3', self::ADMIN_ALONE => 'maybe',
        ];
        $app = $this->app($this->admin);
        $response = $this->handle($app, 'POST', '/admin/settings', ['settings' => $typed, Csrf::FIELD_NAME => $app->csrf()->token()]);

        $this->assertSame(422, $response->status());
        $page = $response->body();
        $this->assertContains('Nothing was saved.', $page);
        $this->assertContains('Enter a name; it cannot be empty.', $page);
        $this->assertContains('Enter a whole number from 1 to 999.', $page);
        $this->assertContains('Enter a whole number from 1 to 2.', $page);
        $this->assertContains('Choose Yes or No.', $page);
        $this->assertSame(5, substr_count($page, 'form-field__error'));
        // What was typed is still in the form, the good value too.
        $this->assertContains('value="two"', $page);
        $this->assertContains('value="7"', $page);

        $this->assertSame([], $this->stored(), 'The good value is not saved either.');
        $this->assertSame([], $this->logged());
    }

    public function testASiteNameThatIsTooLongIsRefused(): void
    {
        $this->assertThrows(
            ValidationException::class,
            fn () => $this->app()->settingsAdminService()->save($this->admin, [self::NAME => str_repeat('a', 81)])
        );
        $this->assertThrows(
            ValidationException::class,
            fn () => $this->app()->settingsAdminService()->save($this->admin, [self::NAME => ['a', 'list']])
        );
        $this->assertSame([], $this->stored());
    }

    public function testAKeyThatIsNotOnTheListIsNeverSaved(): void
    {
        [, $flash] = $this->save(['security.secret' => 'x', 'backups.keep' => '1', 'app.debug' => '1']);

        $this->assertSame('info', $flash[0]['type']);
        $this->assertSame([], $this->stored());

        $this->assertSame(404, $this->send('POST', '/admin/settings/reset', $this->admin, ['setting' => 'security.secret'])->status());
    }

    // ---- A Registered Cultivar never needs less than a Cultivar

    public function testAGuidelineForARegisteredCultivarCannotBeLowerThanTheOneForACultivar(): void
    {
        $save = fn (array $values) => $this->app()->settingsAdminService()->save($this->admin, $values);

        $below = $this->assertThrows(ValidationException::class, static fn () => $save([self::RC_PHOTOS => '2', self::NAME => 'New name']));
        $this->assertSame([self::RC_PHOTOS => 'This cannot be lower than the same guideline for a Cultivar, which is 3.'], $below->errors());
        $above = $this->assertThrows(ValidationException::class, static fn () => $save([self::GROWERS => '6']));
        $this->assertSame([self::GROWERS => 'This cannot be higher than the same guideline for a Registered Cultivar, which is 5.'], $above->errors());
        $this->assertSame([], $this->stored(), 'Nothing is saved, the good value neither.');

        $save([self::RC_PHOTOS => '3']);
        $save([self::GROWERS => '6', self::RC_GROWERS => '7']);
        $this->assertSame([self::RC_PHOTOS => '3', self::GROWERS => '6', self::RC_GROWERS => '7'], $this->stored(), 'Equal is allowed, and both may move together.');
    }

    public function testBackToTheDefaultIsRefusedWhenItWouldBreakTheRule(): void
    {
        $this->save([self::PHOTOS => '15', self::RC_PHOTOS => '20']);

        $response = $this->send('POST', '/admin/settings/reset', $this->admin, ['setting' => self::RC_PHOTOS]);

        $this->assertSame(422, $response->status());
        $this->assertContains('This cannot be lower than the same guideline for a Cultivar, which is 15.', $response->body());
        $this->assertSame([self::PHOTOS => '15', self::RC_PHOTOS => '20'], $this->stored());
    }

    /** The config files are not checked, so a pair that breaks the rule there must not block the other settings. */
    public function testAPairTheFilesSetWrongDoesNotStopAnotherSettingFromBeingSaved(): void
    {
        $service = $this->app(null, ['evidence' => ['cultivar' => ['photos' => 30]]])->settingsAdminService();

        $this->assertSame([Setting::SiteName], $service->save($this->admin, [self::NAME => 'New name', self::PHOTOS => '30', self::RC_PHOTOS => '10']));
        $this->assertThrows(ValidationException::class, fn () => $service->save($this->admin, [self::RC_PHOTOS => '11']));
        $this->assertSame([Setting::RegisteredPhotos], $service->save($this->admin, [self::RC_PHOTOS => '30']));
    }

    // ---- The change log

    public function testEachChangeIsLoggedWithTheOldAndTheNewValue(): void
    {
        $this->save([self::NAME => 'Pitcher Plant Registry', self::PHOTOS => '5', self::ADMIN_ALONE => '0', self::COLLECTIONS => '3']);

        $entries = $this->logged();
        $this->assertSame(3, count($entries), 'Collections was 3 already, so it is not logged.');
        $byField = array_column($entries, null, 'field');
        $this->assertSame(['Test site', 'Pitcher Plant Registry'], [$byField[self::NAME]['old_value'], $byField[self::NAME]['new_value']]);
        $this->assertSame(['3', '5'], [$byField[self::PHOTOS]['old_value'], $byField[self::PHOTOS]['new_value']]);
        $this->assertSame(['Yes', 'No'], [$byField[self::ADMIN_ALONE]['old_value'], $byField[self::ADMIN_ALONE]['new_value']]);
        foreach ($entries as $entry) {
            $this->assertSame([$this->admin->id, 'edit'], [(int) $entry['user_id'], $entry['action']]);
            $this->assertSame(Setting::from($entry['field'])->number(), (int) $entry['entity_id']);
        }
        $this->assertSame([self::NAME, self::PHOTOS, self::ADMIN_ALONE], array_keys($this->stored()), 'Only what changed has a row.');
    }

    public function testSavingTheSameValuesAgainChangesAndLogsNothing(): void
    {
        $this->save([self::PHOTOS => '5']);
        [, $flash] = $this->save([self::PHOTOS => '5', self::NAME => 'Test site']);

        $this->assertSame('info', $flash[0]['type']);
        $this->assertContains('Nothing was changed', $flash[0]['message']);
        $this->assertSame(1, count($this->logged()));
    }

    public function testTheChangeLogNamesTheSettingAndItsHistoryIsForAdmins(): void
    {
        $this->save([self::PHOTOS => '5']);
        $history = '/history/setting/' . Setting::EvidencePhotos->number();

        $log = $this->send('GET', '/admin/change-log', $this->admin, [], ['kind' => 'setting'])->body();
        $this->assertContains('Setting: Public photos', $log);
        $this->assertContains($history, $log);
        $this->assertContains('href="/admin/settings"', $log);

        $this->assertSame(200, $this->send('GET', $history, $this->admin)->status());
        $this->assertSame(403, $this->send('GET', $history, $this->moderator)->status());
    }

    // ---- Back to the default

    public function testBackToTheDefaultRemovesTheSavedValueAndIsLogged(): void
    {
        $this->save([self::PHOTOS => '5', self::NAME => 'Pitcher Plant Registry']);
        $page = $this->send('GET', '/admin/settings', $this->admin)->body();
        $this->assertSame(2, substr_count($page, '>Back to the default</button>'), 'Offered for the two that were changed.');
        $this->assertContains('name="setting" value="' . self::PHOTOS . '"', $page);

        [$response, $flash] = $this->post('/admin/settings/reset', ['setting' => self::PHOTOS]);

        $this->assertRedirect($response, '/admin/settings');
        $this->assertSame('success', $flash[0]['type']);
        $this->assertContains('Public photos is back to its default: 3.', $flash[0]['message']);
        $this->assertSame([self::NAME], array_keys($this->stored()));
        $this->assertSame(3, $this->app()->evidenceService()->summary($this->select)['guidelines'][2]['needed']);

        $entry = $this->logged()[2];
        $this->assertSame(
            ['reset', self::PHOTOS, '5', '3', 'Back to the default.', Setting::EvidencePhotos->number()],
            [$entry['action'], $entry['field'], $entry['old_value'], $entry['new_value'], $entry['note'], (int) $entry['entity_id']]
        );

        // Asked again (a double click): nothing more happens.
        [, $flash] = $this->post('/admin/settings/reset', ['setting' => self::PHOTOS]);
        $this->assertSame('info', $flash[0]['type']);
        $this->assertSame(3, count($this->logged()));
    }

    // ---- Where a value comes from

    /** config.php, then config.local.php, then what an Admin saved: the later wins. */
    public function testTheLaterOfTheThreeSourcesWins(): void
    {
        $folder = sys_get_temp_dir() . '/sarr-settings-' . bin2hex(random_bytes(4));
        mkdir($folder);
        $write = static fn (string $file, array $values) => file_put_contents(
            "$folder/$file",
            '<?php return ' . var_export($values, true) . ';'
        );

        try {
            $write('config.php', ['app' => ['name' => 'From config', 'clone_name' => 'From config'], 'evidence' => ['cultivar' => ['collections' => 3, 'photos' => 3]]]);
            $settings = new Settings(Config::load($folder), new SettingsRepository($this->db));
            $this->assertSame('From config', $settings->get(Setting::SiteName));
            $this->assertSame(3, $settings->get(Setting::EvidencePhotos));
            $this->assertSame(2, $settings->get(Setting::EvidenceReportGrowers), 'In no file: the built-in value.');

            $write('config.local.php', ['app' => ['name' => 'From local', 'clone_name' => 'From local'], 'evidence' => ['cultivar' => ['photos' => 6]]]);
            $settings = new Settings(Config::load($folder), new SettingsRepository($this->db));
            $this->assertSame('From local', $settings->get(Setting::SiteName));
            $this->assertSame(6, $settings->get(Setting::EvidencePhotos));
            $this->assertSame(3, $settings->get(Setting::EvidenceCollections), 'Not in the local file: config.php still gives it.');
            $this->assertFalse($settings->isChanged(Setting::SiteName));

            (new SettingsRepository($this->db))->save(self::NAME, 'From the page');
            $settings->forget();
            $this->assertSame('From the page', $settings->get(Setting::SiteName));
            $this->assertTrue($settings->isChanged(Setting::SiteName));
            $this->assertSame('From local', $settings->default(Setting::SiteName), 'What "Back to the default" returns to.');
            $this->assertSame(6, $settings->get(Setting::EvidencePhotos));
        } finally {
            foreach (glob("$folder/*.php") ?: [] as $file) {
                unlink($file);
            }
            rmdir($folder);
        }
    }

    /** A row changed by hand to something the setting would refuse is ignored; the default is used. */
    public function testAStoredValueTheSettingWouldRefuseIsIgnored(): void
    {
        $rows = new SettingsRepository($this->db);
        $rows->save(self::APPROVALS, '7');
        $rows->save(self::NAME, '   ');
        $rows->save(self::PHOTOS, 'many');

        $settings = $this->app()->settings();
        $this->assertSame(2, $settings->int(Setting::ModeratorApprovals));
        $this->assertSame('Test site', $settings->string(Setting::SiteName));
        $this->assertSame(3, $settings->int(Setting::EvidencePhotos));
        $this->assertFalse($settings->isChanged(Setting::EvidencePhotos));
        $this->assertSame(200, $this->send('GET', '/', null)->status());
    }

    // ---- One way in

    /**
     * These settings are read through Settings only, so a change on the page
     * reaches every reader: no file under src/ or templates/ asks the config
     * for one of them (or for the part of the config that holds them).
     */
    public function testNothingReadsTheseSettingsStraightFromTheConfig(): void
    {
        $parts = [];
        foreach (Setting::cases() as $setting) {
            $pieces = explode('.', $setting->value);
            // 'evidence.cultivar.photos' is also reached through 'evidence.cultivar' and 'evidence'.
            for ($length = count($pieces); $length >= 1; $length--) {
                $parts[implode('.', array_slice($pieces, 0, $length))] = true;
            }
        }
        // 'app' holds other settings too, but nothing has a reason to ask for the whole of it.
        $keys = implode('|', array_map(static fn (string $key): string => preg_quote($key, '/'), array_keys($parts)));
        $pattern = '/(?:get|require)\(\s*[\'"](?:' . $keys . ')[\'"]/';

        $found = [];
        foreach ($this->phpFiles(['src', 'templates']) as $path => $code) {
            if (preg_match($pattern, $code) === 1) {
                $found[] = $path;
            }
        }

        $this->assertSame([], $found, 'Ask App::settings() for these settings, not the config.');
        $this->assertSame(1, preg_match($pattern, "\$config->get('evidence.cultivar', [])"), 'The check finds a direct read.');
        $this->assertSame(1, preg_match($pattern, '$this->config->require("app.name")'));
    }

    /** Only the classes under src/Settings/ touch the table `settings`. */
    public function testOnlyTheSettingsClassesTouchTheTable(): void
    {
        // The SQL word in either case; the table's name as it is written, in lower case.
        $pattern = '/\b(?i:FROM|INTO|UPDATE|JOIN)\s+settings\b/';

        $found = [];
        foreach ($this->phpFiles(['src', 'templates', 'tools']) as $path => $code) {
            if (preg_match($pattern, $code) === 1 && !str_contains($path, 'src/Settings/')) {
                $found[] = $path;
            }
        }

        $this->assertSame([], $found);
        $this->assertSame(1, preg_match($pattern, (string) file_get_contents(dirname(__DIR__, 2) . '/src/Settings/SettingsRepository.php')));
    }

    // ---- Helpers

    /**
     * Save settings from the page as the Admin.
     *
     * @param array<string, string> $typed the typed text by setting key
     * @return array{0: Response, 1: list<array{type: string, message: string}>}
     */
    private function save(array $typed): array
    {
        return $this->post('/admin/settings', ['settings' => $typed]);
    }

    /**
     * Send a form as the Admin and return the answer with the messages it
     * left for the next page.
     *
     * @param array<string, mixed> $post
     * @return array{0: Response, 1: list<array{type: string, message: string}>}
     */
    private function post(string $path, array $post): array
    {
        $app = $this->app($this->admin);
        $response = $this->handle($app, 'POST', $path, $post + [Csrf::FIELD_NAME => $app->csrf()->token()]);

        return [$response, $app->flash()->takeAll()];
    }

    /** @param array<string, mixed> $post */
    private function handle(\SarrSelectReg\Core\App $app, string $method, string $path, array $post = []): Response
    {
        return $app->handle(new Request($method, $path, [], $post, [], '', false, ['User-Agent' => self::BROWSER]));
    }

    /** A plant of the grower's, picked out of the growout and placed at this stage by the Admin. */
    private function plantAt(Stage $stage, string $name): Plant
    {
        $picked = $this->app()->plantService()->pickOut($this->grower, $this->growout->id, ['name' => $name, 'clone_name' => $name], []);

        return $this->app()->plantStageService()->change($this->admin, $picked->id, $stage->value, 'Set up for the test');
    }

    private function secondModerator(): User
    {
        $users = new UserRepository($this->db);

        return $users->findById($users->create('May Moderator', 'may@example.org', self::unusedPasswordHash(), Role::Moderator));
    }

    /** @return array<string, string> what the table holds, by key, in the order saved */
    private function stored(): array
    {
        return array_column($this->db->fetchAll('SELECT setting_key, value FROM settings ORDER BY rowid'), 'value', 'setting_key');
    }

    /** @return list<array<string, mixed>> the change-log entries about settings */
    private function logged(): array
    {
        return $this->db->fetchAll("SELECT * FROM change_log WHERE entity_type = 'setting' ORDER BY id");
    }

    /**
     * Every PHP file under the given project folders, with its code.
     *
     * @param list<string> $folders
     * @return array<string, string> the code by path, with forward slashes
     */
    private function phpFiles(array $folders): array
    {
        $files = [];
        foreach ($folders as $folder) {
            $entries = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 2) . '/' . $folder));
            foreach ($entries as $entry) {
                if ($entry->isFile() && $entry->getExtension() === 'php') {
                    $files[str_replace('\\', '/', $entry->getPathname())] = (string) file_get_contents($entry->getPathname());
                }
            }
        }

        return $files;
    }

    private function assertContains(string $needle, string $haystack): void
    {
        $this->assertTrue(str_contains($haystack, $needle), "Expected to find '$needle' in: " . substr($haystack, 0, 3000));
    }
}
