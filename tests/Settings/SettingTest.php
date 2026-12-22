<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Settings;

use SarrSelectReg\Settings\InvalidSetting;
use SarrSelectReg\Settings\Setting;
use SarrSelectReg\Settings\SettingKind;
use SarrSelectReg\Tests\TestCase;

/**
 * The list of settings an Admin can change (Settings\Setting): which they
 * are, the number each is logged under, and what each accepts.
 */
final class SettingTest extends TestCase
{
    /** D141, choice 2: these six, the seventh of step 5b (D147), the three of D184, and no other. A new one is a decision, so it is added here by hand. */
    public function testTheListIsTheOneTheOwnerChose(): void
    {
        $this->assertSame([
            'app.name'                                        => 1,
            'evidence.cultivar.collections'                   => 2,
            'evidence.cultivar.report_growers'                => 3,
            'evidence.cultivar.photos'                        => 4,
            'review.registered_cultivar.moderator_approvals'  => 5,
            'review.registered_cultivar.admin_alone'          => 6,
            'accounts.approve_new'                            => 7,
            // D184 (W3-29): the higher guidelines for a Registered Cultivar.
            'evidence.registered_cultivar.collections'        => 8,
            'evidence.registered_cultivar.report_growers'     => 9,
            'evidence.registered_cultivar.photos'             => 10,
            // D192: how to reach an Admin, on the Privacy page.
            'app.admin_contact'                               => 11,
            // D235: who may import a spreadsheet.
            'import.open_to_members'                          => 12,
        ], array_column(
            array_map(static fn (Setting $setting): array => [$setting->value, $setting->number()], Setting::cases()),
            1,
            0
        ), 'A number in the change log is never changed or reused.');

        foreach (Setting::cases() as $setting) {
            $this->assertSame($setting, Setting::fromNumber($setting->number()));
            $this->assertTrue($setting->label() !== '' && $setting->help() !== '');
        }
        $this->assertSame(null, Setting::fromNumber(99));
    }

    /** The built-in values are the ones config/config.php ships with. */
    public function testTheBuiltInValuesMatchTheConfigFile(): void
    {
        $config = require dirname(__DIR__, 2) . '/config/config.php';

        foreach (Setting::cases() as $setting) {
            $value = $config;
            foreach (explode('.', $setting->value) as $part) {
                $value = $value[$part];
            }
            $this->assertSame($setting->builtIn(), $value, $setting->value);
        }
    }

    public function testAGuidelineIsAWholeNumberFromOneToNineHundredAndNinetyNine(): void
    {
        foreach ([Setting::EvidenceCollections, Setting::EvidenceReportGrowers, Setting::EvidencePhotos,
                  Setting::RegisteredCollections, Setting::RegisteredReportGrowers, Setting::RegisteredPhotos] as $setting) {
            $this->assertSame(SettingKind::WholeNumber, $setting->kind());
            $this->assertSame(1, $setting->read('1'));
            $this->assertSame(12, $setting->read(' 12 '));
            $this->assertSame(999, $setting->read('999'));

            foreach (['', '0', '1000', '-3', '2.5', '3 plants', 'three', '1e2', '99999999999999999999'] as $refused) {
                $message = $this->refusal($setting, $refused);
                $this->assertSame('Enter a whole number from 1 to 999.', $message, "'$refused'");
            }
        }
    }

    public function testOneOrTwoModeratorsApprove(): void
    {
        $this->assertSame(1, Setting::ModeratorApprovals->read('1'));
        $this->assertSame(2, Setting::ModeratorApprovals->read('2'));

        foreach (['0', '3', '', 'two'] as $refused) {
            $this->assertSame('Enter a whole number from 1 to 2.', $this->refusal(Setting::ModeratorApprovals, $refused));
        }
        $this->assertSame('Two different Moderators', Setting::ModeratorApprovals->inWords(2));
    }

    public function testAnAdminAloneIsYesOrNo(): void
    {
        $this->assertSame(true, Setting::AdminAlone->read('1'));
        $this->assertSame(false, Setting::AdminAlone->read('0'));
        foreach (['', 'yes', 'true', '2'] as $refused) {
            $this->assertSame('Choose Yes or No.', $this->refusal(Setting::AdminAlone, $refused));
        }
        $this->assertSame(['1', '0'], [Setting::AdminAlone->toText(true), Setting::AdminAlone->toText(false)]);
        $this->assertSame(['Yes', 'No'], [Setting::AdminAlone->inWords(true), Setting::AdminAlone->inWords(false)]);
    }

    /** D147, D202: on unless an Admin (or a config file) switches it off. */
    public function testNewAccountsWaitingForApprovalIsYesOrNoAndOnByDefault(): void
    {
        $setting = Setting::ApproveNewAccounts;

        $this->assertSame(SettingKind::YesNo, $setting->kind());
        $this->assertSame(true, $setting->builtIn());
        $this->assertSame(true, $setting->fromConfig(null));
        $this->assertSame([true, false], [$setting->read('1'), $setting->read('0')]);
        $this->assertSame('Choose Yes or No.', $this->refusal($setting, 'on'));
        $this->assertSame(['Yes', 'No'], [$setting->inWords(true), $setting->inWords(false)]);
    }

    public function testTheSiteNameIsOneLineNotEmptyAndNotTooLong(): void
    {
        $this->assertSame('Pitcher Plant Registry', Setting::SiteName->read("  Pitcher   Plant\nRegistry "));
        $this->assertSame(str_repeat('é', 80), Setting::SiteName->read(str_repeat('é', 80)), 'Counted in characters, not bytes.');

        $this->assertSame('Enter a name; it cannot be empty.', $this->refusal(Setting::SiteName, ''));
        $this->assertSame('Enter a name; it cannot be empty.', $this->refusal(Setting::SiteName, "  \n "));
        $this->assertSame('Use at most 80 characters.', $this->refusal(Setting::SiteName, str_repeat('a', 81)));
    }

    /** A mistake in a config file cannot give the site a value the page would refuse. */
    public function testAValueFromAConfigFileIsBroughtInsideTheLimits(): void
    {
        $this->assertSame(2, Setting::ModeratorApprovals->fromConfig(5));
        $this->assertSame(1, Setting::ModeratorApprovals->fromConfig(0));
        $this->assertSame(2, Setting::ModeratorApprovals->fromConfig(null), 'Missing: the built-in value.');
        $this->assertSame(999, Setting::EvidencePhotos->fromConfig(5000));
        $this->assertSame(4, Setting::EvidencePhotos->fromConfig('4'));
        $this->assertSame(false, Setting::AdminAlone->fromConfig(0));
        $this->assertSame(true, Setting::AdminAlone->fromConfig(null));
        $this->assertSame('My registry', Setting::SiteName->fromConfig(' My registry '));
        $this->assertSame('Sarracenia Selection & Registry', Setting::SiteName->fromConfig(''));
        $this->assertSame('Sarracenia Selection & Registry', Setting::SiteName->fromConfig(['a list']));
    }

    /** The message a setting refuses $text with; fails when it is accepted. */
    private function refusal(Setting $setting, string $text): string
    {
        try {
            $setting->read($text);
        } catch (InvalidSetting $refusal) {
            return $refusal->getMessage();
        }

        return "'$text' was accepted";
    }

    public function testHowToReachAnAdminIsAPublicTextOfUpTo300Characters(): void
    {
        $this->assertSame(Setting::ADMIN_CONTACT_MAX_LENGTH, Setting::AdminContact->maxLength());
        $this->assertSame(Setting::SITE_NAME_MAX_LENGTH, Setting::SiteName->maxLength());
        $this->assertSame(str_repeat('a', 300), Setting::AdminContact->read(str_repeat('a', 300)));
        $this->assertSame('Use at most 300 characters.', $this->refusal(Setting::AdminContact, str_repeat('a', 301)));
        $this->assertTrue(str_starts_with($this->refusal(Setting::AdminContact, ' '), 'Enter some text'));
        $this->assertSame('Ask any Moderator or Admin of the registry.', Setting::AdminContact->builtIn(), 'No address is made up (D192).');
    }
}
