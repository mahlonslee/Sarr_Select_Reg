<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Core;

use SarrSelectReg\Core\App;
use SarrSelectReg\Core\ClientConnection;
use SarrSelectReg\Core\Config;
use SarrSelectReg\Core\Response;
use SarrSelectReg\Tests\TestCase;

/**
 * The trusted proxy setting ('proxy.trusted_addresses', Core\ClientConnection):
 * the X-Forwarded-For and X-Forwarded-Proto headers are believed only from a
 * listed proxy, and ignored from everyone else, so a visitor cannot fake an
 * address or a secure connection.
 *
 * The addresses are from the ranges set aside for examples (203.0.113.x and
 * 198.51.100.x stand for visitors; 10.x for the host's proxies).
 */
final class ClientConnectionTest extends TestCase
{
    private const PROXY = '10.0.0.5';
    private const VISITOR = '203.0.113.9';

    // --- The setting off (the default) ---

    public function testWithTheSettingOffTheHeadersAreIgnored(): void
    {
        $connection = new ClientConnection([], self::PROXY, false, self::VISITOR, 'https');

        $this->assertSame(self::PROXY, $connection->address());
        $this->assertFalse($connection->isSecure());
    }

    public function testWithTheSettingOffTheDirectConnectionDecides(): void
    {
        $connection = new ClientConnection([], self::VISITOR, true, '198.51.100.1', 'http');

        $this->assertSame(self::VISITOR, $connection->address());
        $this->assertTrue($connection->isSecure(), 'A header cannot switch a secure connection off either.');
    }

    public function testTheDefaultConfigTrustsNoProxy(): void
    {
        $defaults = require dirname(__DIR__, 2) . '/config/config.php';
        $this->assertSame([], $defaults['proxy']['trusted_addresses']);

        $connection = ClientConnection::fromServer(Config::fromArray($defaults), $this->server(self::PROXY));
        $this->assertSame(self::PROXY, $connection->address());
        $this->assertFalse($connection->isSecure());
    }

    // --- On, and the request comes from a trusted proxy ---

    public function testATrustedProxyGivesTheVisitorsAddressAndScheme(): void
    {
        $connection = new ClientConnection([self::PROXY], self::PROXY, false, self::VISITOR, 'https');

        $this->assertSame(self::VISITOR, $connection->address());
        $this->assertTrue($connection->isSecure());
    }

    public function testATrustedProxyCanSayTheVisitorIsOnPlainHttp(): void
    {
        // The proxy itself reaches PHP over HTTPS; the visitor reached the proxy without.
        $connection = new ClientConnection([self::PROXY], self::PROXY, true, self::VISITOR, 'http');

        $this->assertFalse($connection->isSecure());
    }

    public function testAProxyIsTrustedByRangeToo(): void
    {
        $inRange = new ClientConnection(['10.0.0.0/8'], '10.200.3.4', false, self::VISITOR, 'https');
        $this->assertSame(self::VISITOR, $inRange->address());

        // A range that does not end on a whole byte: 10.0.0.0/12 is 10.0.x.x to 10.15.x.x.
        $inside = new ClientConnection(['10.0.0.0/12'], '10.15.255.1', false, self::VISITOR);
        $outside = new ClientConnection(['10.0.0.0/12'], '10.16.0.1', false, self::VISITOR);
        $this->assertSame(self::VISITOR, $inside->address());
        $this->assertSame('10.16.0.1', $outside->address());
    }

    public function testIpv6ProxiesAndVisitorsWork(): void
    {
        $connection = new ClientConnection(['2001:db8:aa::/48'], '2001:db8:aa::1', false, '2001:DB8:0:0:0:0:0:99', 'https');

        $this->assertSame('2001:db8::99', $connection->address(), 'One spelling for one address.');
        $this->assertTrue($connection->isSecure());
    }

    public function testAnIpv6VisitorIsLimitedByTheFirst64Bits(): void
    {
        $key = ClientConnection::visitorKey('2001:db8:1:2::1');

        $this->assertSame('2001:db8:1:2::/64', $key);
        $this->assertSame($key, ClientConnection::visitorKey('2001:DB8:1:2:ffff:ffff:ffff:ffff'), 'Another address of the same network.');
        $this->assertTrue($key !== ClientConnection::visitorKey('2001:db8:1:3::1'), 'The next network is another visitor.');
    }

    public function testAnIpv4VisitorIsLimitedByTheWholeAddress(): void
    {
        $this->assertSame('203.0.113.9', ClientConnection::visitorKey('203.0.113.9'));
        // Written as IPv6, as some servers do: the same visitor, and not one network for all of IPv4.
        $this->assertSame('203.0.113.9', ClientConnection::visitorKey('::ffff:203.0.113.9'));
        $this->assertSame('203.0.113.10', ClientConnection::visitorKey('::ffff:cb00:710a'));
    }

    public function testTextThatIsNotAnAddressIsItsOwnVisitorKey(): void
    {
        foreach (['', 'unknown', 'fe80::1%eth0'] as $text) {
            $this->assertSame($text, ClientConnection::visitorKey($text));
        }
    }

    public function testInAChainTheAddressBeforeOurProxiesIsTheVisitor(): void
    {
        // visitor -> 10.0.0.7 (outer proxy) -> 10.0.0.5 (inner proxy) -> PHP
        $connection = new ClientConnection(['10.0.0.0/8'], self::PROXY, false, self::VISITOR . ', 10.0.0.7');

        $this->assertSame(self::VISITOR, $connection->address());
    }

    public function testAnAddressTheVisitorTypedIntoTheChainIsNotBelieved(): void
    {
        // The visitor sent "X-Forwarded-For: 198.51.100.1" to look like someone else;
        // the proxy added the visitor's real address after it.
        $connection = new ClientConnection([self::PROXY], self::PROXY, false, '198.51.100.1, ' . self::VISITOR);

        $this->assertSame(self::VISITOR, $connection->address());
    }

    public function testAChainOfOnlyTrustedProxiesGivesItsFirstAddress(): void
    {
        $connection = new ClientConnection(['10.0.0.0/8'], self::PROXY, false, '10.0.0.9, 10.0.0.7');

        $this->assertSame('10.0.0.9', $connection->address());
    }

    public function testATrustedProxyThatSendsNoHeadersIsItselfTheVisitor(): void
    {
        $connection = new ClientConnection([self::PROXY], self::PROXY, true);

        $this->assertSame(self::PROXY, $connection->address());
        $this->assertTrue($connection->isSecure());
    }

    // --- On, but the request comes from somewhere else ---

    public function testFromAnUntrustedAddressTheHeadersAreIgnored(): void
    {
        $connection = new ClientConnection([self::PROXY, '10.1.0.0/16'], self::VISITOR, false, '198.51.100.1', 'https');

        $this->assertSame(self::VISITOR, $connection->address());
        $this->assertFalse($connection->isSecure());
    }

    public function testAnIpv4RangeNeverMatchesAnIpv6SenderOrTheOtherWayRound(): void
    {
        $six = new ClientConnection(['0.0.0.0/0'], '2001:db8::1', false, self::VISITOR);
        $four = new ClientConnection(['::/0'], self::PROXY, false, self::VISITOR);

        $this->assertSame('2001:db8::1', $six->address());
        $this->assertSame(self::PROXY, $four->address());
    }

    // --- Headers and settings that make no sense: ignored, never an error ---

    public function testAMalformedForwardedForIsIgnored(): void
    {
        $malformed = [
            'unknown',
            'not an address',
            self::VISITOR . ':8080',
            self::VISITOR . ', unknown',
            'unknown, ' . self::VISITOR,
            self::VISITOR . ',',
            ',',
            '999.1.1.1',
            "203.0.113.9\r\nX-Injected: 1",
            '<script>alert(1)</script>',
            str_repeat('1.2.3.4, ', 5000) . 'x',
        ];

        foreach ($malformed as $header) {
            $connection = new ClientConnection([self::PROXY], self::PROXY, false, $header, 'https');

            $this->assertSame(self::PROXY, $connection->address(), 'Header: ' . substr($header, 0, 40));
            $this->assertTrue($connection->isSecure(), 'The scheme header stands on its own.');
        }
    }

    public function testAMalformedForwardedProtoIsIgnored(): void
    {
        foreach (['ftp', 'https, http', 'yes', '1', 'https://', "https\r\nX: 1"] as $header) {
            $onHttp = new ClientConnection([self::PROXY], self::PROXY, false, self::VISITOR, $header);
            $onHttps = new ClientConnection([self::PROXY], self::PROXY, true, self::VISITOR, $header);

            $this->assertFalse($onHttp->isSecure(), 'Header: ' . $header);
            $this->assertTrue($onHttps->isSecure(), 'Header: ' . $header);
            $this->assertSame(self::VISITOR, $onHttp->address(), 'The address header stands on its own.');
        }
    }

    public function testTheSchemeMayBeWrittenInCapitalsOrWithSpaces(): void
    {
        $connection = new ClientConnection([self::PROXY], self::PROXY, false, '', ' HTTPS ');

        $this->assertTrue($connection->isSecure());
    }

    public function testAMalformedTrustedEntryMatchesNothing(): void
    {
        foreach (['', 'proxy.example.org', '10.0.0.0/33', '10.0.0.0/-1', '10.0.0.0/x', '10.0.0/8', '*'] as $entry) {
            $connection = new ClientConnection([$entry], self::PROXY, false, self::VISITOR, 'https');

            $this->assertSame(self::PROXY, $connection->address(), 'Entry: ' . $entry);
            $this->assertFalse($connection->isSecure(), 'Entry: ' . $entry);
        }
    }

    public function testARequestWithNoAddressAtAllIsNeverTrusted(): void
    {
        // The command line has no REMOTE_ADDR.
        $connection = new ClientConnection(['0.0.0.0/0', '::/0'], '', false, self::VISITOR, 'https');

        $this->assertSame('', $connection->address());
        $this->assertFalse($connection->isSecure());
    }

    // --- Read from PHP's $_SERVER and the config ---

    public function testFromServerReadsTheSettingAndTheHeaders(): void
    {
        $config = Config::fromArray(['proxy' => ['trusted_addresses' => ['10.0.0.0/8']]]);

        $viaProxy = ClientConnection::fromServer($config, $this->server(self::PROXY));
        $this->assertSame(self::VISITOR, $viaProxy->address());
        $this->assertTrue($viaProxy->isSecure());

        $direct = ClientConnection::fromServer($config, $this->server('198.51.100.20'));
        $this->assertSame('198.51.100.20', $direct->address());
        $this->assertFalse($direct->isSecure());
    }

    public function testFromServerKnowsADirectHttpsConnection(): void
    {
        $config = Config::fromArray([]);

        $this->assertTrue(ClientConnection::fromServer($config, ['REMOTE_ADDR' => self::VISITOR, 'HTTPS' => 'on'])->isSecure());
        // IIS says 'off' where Apache says nothing.
        $this->assertFalse(ClientConnection::fromServer($config, ['REMOTE_ADDR' => self::VISITOR, 'HTTPS' => 'off'])->isSecure());
        $this->assertFalse(ClientConnection::fromServer($config, ['REMOTE_ADDR' => self::VISITOR])->isSecure());
        $this->assertSame('', ClientConnection::fromServer($config, [])->address(), 'The command line: no address, no error.');
    }

    public function testASettingOfTheWrongKindIsReadSafely(): void
    {
        // One address written without the list brackets is accepted.
        $oneText = Config::fromArray(['proxy' => ['trusted_addresses' => self::PROXY]]);
        $this->assertSame(self::VISITOR, ClientConnection::fromServer($oneText, $this->server(self::PROXY))->address());

        // Anything else trusts nobody.
        foreach ([true, 1, null, [true, 10, ['10.0.0.5']]] as $setting) {
            $config = Config::fromArray(['proxy' => ['trusted_addresses' => $setting]]);
            $this->assertSame(self::PROXY, ClientConnection::fromServer($config, $this->server(self::PROXY))->address());
        }
    }

    // --- The setting is checked when a web request starts (D179) ---

    public function testAUsableSettingHasNoProblems(): void
    {
        $usable = [
            'left out'          => [],
            'empty list'        => ['proxy' => ['trusted_addresses' => []]],
            'null'              => ['proxy' => ['trusted_addresses' => null]],
            'one address, bare' => ['proxy' => ['trusted_addresses' => self::PROXY]],
            'addresses, ranges' => ['proxy' => ['trusted_addresses' => [self::PROXY, ' 10.0.0.0/8 ', '2001:db8::/32', '::1']]],
            'everything'        => ['proxy' => ['trusted_addresses' => ['0.0.0.0/0', '::/0']]],
        ];
        foreach ($usable as $case => $values) {
            $this->assertSame([], ClientConnection::settingProblems(Config::fromArray($values)), $case);
        }
    }

    public function testEachMistypedEntryIsNamed(): void
    {
        $entries = ['proxy.example.org', '10.0.0.0/33', '10.0.0.0/-1', '10.0.0.0/x', '10.0.0/8', '*', '', '::/129'];
        $config = Config::fromArray(['proxy' => ['trusted_addresses' => array_merge([self::PROXY], $entries)]]);

        $problems = ClientConnection::settingProblems($config);

        $this->assertSame(count($entries), count($problems), 'One problem for each bad entry; the good one passes.');
        foreach ($entries as $index => $entry) {
            $this->assertTrue(str_contains($problems[$index], "'" . $entry . "'"), 'Named: ' . $entry);
            $this->assertTrue(str_contains($problems[$index], "'proxy.trusted_addresses'"), 'Names the setting.');
        }
    }

    public function testASettingOrEntryOfTheWrongKindIsAProblem(): void
    {
        foreach ([true, 1, 1.5] as $setting) {
            $config = Config::fromArray(['proxy' => ['trusted_addresses' => $setting]]);
            $this->assertSame(1, count(ClientConnection::settingProblems($config)), get_debug_type($setting));
        }

        $config = Config::fromArray(['proxy' => ['trusted_addresses' => [true, 10, ['10.0.0.5'], self::PROXY]]]);
        $this->assertSame(3, count(ClientConnection::settingProblems($config)));
    }

    public function testEveryEntryTheCheckAcceptsIsOneThatCanMatch(): void
    {
        // The check and the matching read an entry the same way (rangeOf()).
        foreach (['10.0.0.5', '10.0.0.0/8', '10.0.0.5/32', '10.0.0.0/0'] as $entry) {
            $config = Config::fromArray(['proxy' => ['trusted_addresses' => [$entry]]]);
            $this->assertSame([], ClientConnection::settingProblems($config), $entry);
            $this->assertSame(self::VISITOR, ClientConnection::fromServer($config, $this->server(self::PROXY))->address(), $entry);
        }
    }

    // --- Everything that needs the address or the scheme asks this one place ---

    public function testTheAppAnswersFromTheSettingAndTheRequest(): void
    {
        $kept = $_SERVER;
        try {
            $_SERVER = $this->server(self::PROXY);

            $trusting = new App(Config::fromArray(['proxy' => ['trusted_addresses' => [self::PROXY]]]));
            $this->assertSame(self::VISITOR, $trusting->connection()->address());
            $this->assertTrue($trusting->connection()->isSecure());

            $default = new App(Config::fromArray([]));
            $this->assertSame(self::PROXY, $default->connection()->address());
            $this->assertFalse($default->connection()->isSecure());
        } finally {
            $_SERVER = $kept;
        }
    }

    public function testStrictTransportSecurityIsSentOnlyOnASecureConnection(): void
    {
        $this->assertSame('max-age=15552000', Response::securityHeaders(true)['Strict-Transport-Security'] ?? null);
        $this->assertFalse(isset(Response::securityHeaders(false)['Strict-Transport-Security']));
    }

    public function testNoOtherCodeReadsTheAddressOrTheSchemeForItself(): void
    {
        // A second place that reads these would not know about trusted proxies.
        $source = dirname(__DIR__, 2) . '/src';
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if ($file->getExtension() !== 'php' || $file->getFilename() === 'ClientConnection.php') {
                continue;
            }
            $code = (string) file_get_contents($file->getPathname());
            foreach (["'REMOTE_ADDR'", "'HTTPS'", 'X_FORWARDED', 'X-Forwarded'] as $word) {
                $this->assertFalse(str_contains($code, $word), $file->getFilename() . ' reads ' . $word . ' itself.');
            }
        }
    }

    /**
     * $_SERVER for a request that came straight from $sender and carries both
     * forwarded headers, saying: visitor 203.0.113.9, over HTTPS.
     *
     * @return array<string, string>
     */
    private function server(string $sender): array
    {
        return [
            'REMOTE_ADDR'            => $sender,
            'HTTP_X_FORWARDED_FOR'   => self::VISITOR,
            'HTTP_X_FORWARDED_PROTO' => 'https',
        ];
    }
}
