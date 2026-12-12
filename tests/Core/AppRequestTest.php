<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Core;

use SarrSelectReg\Core\Csrf;
use SarrSelectReg\Tests\Crosses\ControllerTestCase;

/**
 * What App::handle() itself refuses before any controller runs: forms without
 * a valid security token, the wrong method for an address, unknown addresses.
 */
final class AppRequestTest extends ControllerTestCase
{
    private const NEW_CROSS = ['pod_parent' => 'S. alata', 'pollen_parent' => 'S. minor'];

    public function testAPostWithoutTheFormTokenIsRefusedAndSavesNothing(): void
    {
        $response = $this->send('POST', '/crosses/new', $this->grower, self::NEW_CROSS, [], false);

        $this->assertSame(400, $response->status());
        $this->assertSame(1, $this->crossCount(), 'Only the sample cross exists.');
    }

    public function testAPostWithAWrongFormTokenIsRefused(): void
    {
        foreach (['not-the-token', ''] as $token) {
            $post = self::NEW_CROSS + [Csrf::FIELD_NAME => $token];
            $this->assertSame(400, $this->send('POST', '/crosses/new', $this->grower, $post, [], false)->status());
        }
        // A token sent as a list (csrf[]=...) is not a token either.
        $post = self::NEW_CROSS + [Csrf::FIELD_NAME => ['x']];
        $this->assertSame(400, $this->send('POST', '/crosses/new', $this->grower, $post, [], false)->status());

        $this->assertSame(1, $this->crossCount());
    }

    public function testTheTokenIsCheckedBeforeAnyoneIsAskedToSignIn(): void
    {
        $this->assertSame(400, $this->send('POST', '/sign-out', null, [], [], false)->status());
        $this->assertSame(400, $this->send('POST', '/admin/lists', $this->admin, ['name' => 'Species'], [], false)->status());
        $this->assertSame(0, (int) $this->db->fetchValue("SELECT COUNT(*) FROM option_lists WHERE name = 'Species'"));
    }

    public function testTheSamePostWithTheTokenIsAccepted(): void
    {
        $this->assertSame(303, $this->send('POST', '/crosses/new', $this->grower, self::NEW_CROSS)->status());
        $this->assertSame(2, $this->crossCount());
    }

    public function testTheWrongMethodForAnAddressIsRefusedAndNamesTheRightOne(): void
    {
        $response = $this->send('GET', '/sign-out', $this->grower);

        $this->assertSame(405, $response->status());
        $this->assertSame('POST', $response->header('Allow'));
        $this->assertSame(405, $this->send('POST', '/about')->status());
    }

    public function testUnknownAddressesAreNotFound(): void
    {
        $this->assertSame(404, $this->send('GET', '/no-such-page')->status());
        $this->assertSame(404, $this->send('GET', '/crosses/DC-000001/extra')->status());
        // Not found comes first: there is no form here whose token could be wrong.
        $this->assertSame(404, $this->send('POST', '/no-such-page', null, [], [], false)->status());
    }

    private function crossCount(): int
    {
        return (int) $this->db->fetchValue('SELECT COUNT(*) FROM directional_crosses');
    }
}
