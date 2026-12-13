<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Pages;

use SarrSelectReg\Tests\Crosses\ControllerTestCase;
use SarrSelectReg\Users\AccountRetention;
use SarrSelectReg\Users\UserAdminService;

/**
 * The Privacy page (D186): open to everyone, quoting the periods the code
 * uses, and linked from every page's footer and from About.
 */
final class PrivacyPageTest extends ControllerTestCase
{
    public function testAnyoneCanReadItAndItQuotesTheCodesOwnPeriods(): void
    {
        $response = $this->send('GET', '/privacy');
        $page = $response->body();

        $this->assertSame(200, $response->status());
        $this->assertTrue(str_contains($page, '<h1>Privacy</h1>'));
        $this->assertTrue(str_contains($page, AccountRetention::DECLINED_KEPT));
        $this->assertTrue(str_contains($page, AccountRetention::WAITING_KEPT));
        $this->assertTrue(str_contains($page, UserAdminService::CLOSED_NAME));
        $this->assertTrue(str_contains($page, 'GPS location'));
        $this->assertTrue(str_contains($page, 'not legal advice'));
    }

    public function testTheFooterAndAboutLinkToIt(): void
    {
        $this->assertTrue(str_contains($this->send('GET', '/')->body(), 'href="/privacy"'));
        $about = $this->send('GET', '/about')->body();
        $this->assertTrue(substr_count($about, 'href="/privacy"') >= 2, 'The footer and the "What is public" section.');
    }

    public function testItShowsHowToReachAnAdminAsTheAdminsSetIt(): void
    {
        $this->assertTrue(str_contains($this->send('GET', '/privacy')->body(), 'Ask any Moderator or Admin of the registry.'));

        $page = $this->app(null, ['app' => [
            'name' => 'Test site', 'base_url' => '', 'debug' => false, 'timezone' => 'UTC',
            'display_timezone' => 'America/Los_Angeles', 'admin_contact' => 'Write to the Admins at the grower forum.',
        ]])->handle(new \SarrSelectReg\Core\Request('GET', '/privacy', [], [], [], '', false, ['User-Agent' => self::BROWSER]))->body();
        $this->assertTrue(str_contains($page, 'Write to the Admins at the grower forum.'));
    }
}
