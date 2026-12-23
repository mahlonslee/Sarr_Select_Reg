<?php

declare(strict_types=1);

namespace SarrSelectReg\Core;

/**
 * Who sent this request and how: the visitor's IP address, and whether the
 * visitor's connection is secure (HTTPS).
 *
 * This class is the one place that decides both. Everything that needs either
 * asks here, through Core\App: the rate limiter and the photo-view counter
 * (the address, by way of Request::clientIp()), the session cookie's Secure
 * flag, and the Strict-Transport-Security header.
 *
 * Why it is not simply $_SERVER['REMOTE_ADDR'] and $_SERVER['HTTPS']:
 * some hosts put a proxy or load balancer in front of the site. PHP then sees
 * the proxy's address for every visitor, and plain HTTP even when the visitor
 * uses HTTPS. The proxy passes the real values on in two request headers:
 *
 *   X-Forwarded-For:   the visitor's address (a list when there are several proxies)
 *   X-Forwarded-Proto: 'https' or 'http'
 *
 * Anyone can send those headers, so they are believed ONLY when the request
 * came straight from an address listed in the setting 'proxy.trusted_addresses'
 * (config/config.php). The list is empty by default: the headers are then
 * ignored completely, and a visitor cannot fake an address to dodge the rate
 * limits or pretend the connection is secure.
 *
 * A header that is believed but makes no sense (not an address, an unknown
 * scheme) is ignored too, never an error: the direct value is used instead.
 *
 * The setting itself is checked when a web request starts (settingProblems(),
 * called from App::run()): a mistyped entry would match nothing and leave the
 * site quietly seeing the proxy as every visitor, so the site refuses to start
 * instead and the log names the entry (D179).
 */
final class ClientConnection
{
    /** The first 12 bytes of an IPv4 address written as IPv6 (::ffff:0:0/96). */
    private const IPV4_IN_IPV6_PREFIX = "\0\0\0\0\0\0\0\0\0\0\xFF\xFF";

    private readonly string $address;
    private readonly bool $secure;

    /**
     * @param list<string> $trusted         proxies to believe: IP addresses ('203.0.113.7')
     *                                      or ranges ('10.0.0.0/8', '2001:db8::/32')
     * @param string       $remoteAddress   the address the request came straight from (REMOTE_ADDR)
     * @param bool         $remoteSecure    whether that direct connection is HTTPS
     * @param string       $forwardedFor    the X-Forwarded-For header; '' when not sent
     * @param string       $forwardedProto  the X-Forwarded-Proto header; '' when not sent
     */
    public function __construct(
        private readonly array $trusted,
        string $remoteAddress,
        bool $remoteSecure,
        string $forwardedFor = '',
        string $forwardedProto = ''
    ) {
        $remoteAddress = trim($remoteAddress);

        if ($this->isTrusted($remoteAddress)) {
            $this->address = $this->visitorIn($forwardedFor) ?? $remoteAddress;
            $this->secure = self::schemeIn($forwardedProto) ?? $remoteSecure;
        } else {
            $this->address = $remoteAddress;
            $this->secure = $remoteSecure;
        }
    }

    /**
     * The connection of the current web request.
     *
     * @param array<string, mixed> $server PHP's $_SERVER
     */
    public static function fromServer(Config $config, array $server): self
    {
        $header = static fn (string $key): string => is_string($server[$key] ?? null) ? $server[$key] : '';
        $https = $header('HTTPS');

        return new self(
            self::trustedList($config->get('proxy.trusted_addresses', [])),
            $header('REMOTE_ADDR'),
            $https !== '' && strtolower($https) !== 'off',
            $header('HTTP_X_FORWARDED_FOR'),
            $header('HTTP_X_FORWARDED_PROTO')
        );
    }

    /**
     * Everything wrong with the setting 'proxy.trusted_addresses'; an empty
     * list when it is usable. Left out, null and an empty list are all "no
     * proxy". One address written without the list brackets is accepted
     * (D140 (6)), and so is a range of everything ('0.0.0.0/0', D140 (7)).
     *
     * @return list<string> one sentence for each problem, naming the setting
     */
    public static function settingProblems(Config $config): array
    {
        $setting = $config->get('proxy.trusted_addresses', []);
        if ($setting === null) {
            return [];
        }
        if (is_string($setting)) {
            $setting = [$setting];
        }
        if (!is_array($setting)) {
            return ["'proxy.trusted_addresses' must be a list of IP addresses or ranges, not "
                . get_debug_type($setting) . '.'];
        }

        $problems = [];
        foreach ($setting as $entry) {
            if (!is_string($entry)) {
                $problems[] = "'proxy.trusted_addresses' holds " . get_debug_type($entry)
                    . ', where an IP address or range was expected.';
            } elseif (self::rangeOf(trim($entry)) === null) {
                $problems[] = "'proxy.trusted_addresses' holds '" . $entry . "', which is not an IP address"
                    . " ('203.0.113.7') or range ('10.0.0.0/8'). A host name cannot be used.";
            }
        }

        return $problems;
    }

    /** The visitor's IP address. Never stored as-is (see RateLimiter, PhotoViewCounter). */
    public function address(): string
    {
        return $this->address;
    }

    /**
     * What a per-visitor limit counts $address under (D204). An IPv4 address
     * is itself. An IPv6 address is its network, the first 64 bits
     * ('2001:db8:1:2::/64'): one connection is usually given a whole /64, so
     * its visitor could otherwise take a new address for every attempt.
     * An IPv4 address written as IPv6 ('::ffff:203.0.113.7') counts as the
     * IPv4 address, or every IPv4 visitor would share one network.
     * Text that is not an IP address is returned unchanged.
     */
    public static function visitorKey(string $address): string
    {
        $bytes = self::bytes(trim($address));
        if ($bytes === null) {
            return $address;
        }
        if (str_starts_with($bytes, self::IPV4_IN_IPV6_PREFIX)) {
            $bytes = substr($bytes, strlen(self::IPV4_IN_IPV6_PREFIX));
        }
        if (strlen($bytes) === 4) {
            return (string) inet_ntop($bytes);
        }

        return inet_ntop(substr($bytes, 0, 8) . str_repeat("\0", 8)) . '/64';
    }

    /** True when the visitor reaches the site over HTTPS. */
    public function isSecure(): bool
    {
        return $this->secure;
    }

    /**
     * The setting as a list of texts. One address written without the list
     * brackets is accepted; anything that is not text is dropped.
     *
     * @return list<string>
     */
    private static function trustedList(mixed $setting): array
    {
        if (is_string($setting)) {
            $setting = [$setting];
        }
        if (!is_array($setting)) {
            return [];
        }

        return array_values(array_filter(array_map(
            static fn (mixed $entry): string => is_string($entry) ? trim($entry) : '',
            $setting
        ), static fn (string $entry): bool => $entry !== ''));
    }

    /** True when $address is a proxy the setting lists. Always false with the setting off. */
    private function isTrusted(string $address): bool
    {
        foreach ($this->trusted as $entry) {
            if (self::matches($address, $entry)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The visitor's address from an X-Forwarded-For header, or null when the
     * header is missing or any part of it is not an IP address.
     *
     * Each proxy adds the address it received the request from to the END of
     * the list, so the list reads: visitor, first proxy, second proxy, ...
     * Only the entries our own proxies added can be believed; whatever stands
     * to their left may have been typed in by the visitor. So read from the
     * right, pass over the trusted proxies, and take the first address that is
     * not one of them. If every entry is a trusted proxy, the leftmost is the
     * origin of the request.
     */
    private function visitorIn(string $forwardedFor): ?string
    {
        if (trim($forwardedFor) === '') {
            return null;
        }

        $chain = [];
        foreach (explode(',', $forwardedFor) as $entry) {
            $address = self::normalised(trim($entry));
            if ($address === null) {
                return null;
            }
            $chain[] = $address;
        }

        foreach (array_reverse($chain) as $address) {
            if (!$this->isTrusted($address)) {
                return $address;
            }
        }

        return $chain[0];
    }

    /**
     * True for 'https', false for 'http', null (not usable) for anything else,
     * a list of several values included.
     */
    private static function schemeIn(string $forwardedProto): ?bool
    {
        return match (strtolower(trim($forwardedProto))) {
            'https' => true,
            'http'  => false,
            default => null,
        };
    }

    /**
     * Does $address equal the trusted entry, or lie inside it when the entry
     * is a range ('10.0.0.0/8': the first 8 bits must be the same)? An entry
     * or address that is not valid matches nothing.
     */
    private static function matches(string $address, string $entry): bool
    {
        $range = self::rangeOf($entry);
        $addressBytes = self::bytes($address);
        // An IPv4 address is 4 bytes and an IPv6 address 16: the two never match each other.
        if ($range === null || $addressBytes === null || strlen($addressBytes) !== strlen($range['network'])) {
            return false;
        }
        ['network' => $networkBytes, 'bits' => $bits] = $range;

        // Compare the whole bytes first, then the leading bits of the next byte.
        $wholeBytes = intdiv($bits, 8);
        if (substr($addressBytes, 0, $wholeBytes) !== substr($networkBytes, 0, $wholeBytes)) {
            return false;
        }
        $restBits = $bits % 8;
        if ($restBits === 0) {
            return true;
        }
        $mask = (0xFF << (8 - $restBits)) & 0xFF;

        return (ord($addressBytes[$wholeBytes]) & $mask) === (ord($networkBytes[$wholeBytes]) & $mask);
    }

    /**
     * A trusted entry read as a range: the network's raw bytes and how many
     * leading bits must match. A single address is a range of all its bits.
     * Null when the entry is neither ('proxy.example.org', '10.0.0.0/33').
     *
     * @return array{network: string, bits: int}|null
     */
    private static function rangeOf(string $entry): ?array
    {
        [$network, $bits] = array_pad(explode('/', $entry, 2), 2, null);

        $networkBytes = self::bytes(trim($network));
        if ($networkBytes === null) {
            return null;
        }

        $allBits = strlen($networkBytes) * 8;
        if ($bits === null) {
            return ['network' => $networkBytes, 'bits' => $allBits];
        }
        if (!ctype_digit($bits) || (int) $bits > $allBits) {
            return null;
        }

        return ['network' => $networkBytes, 'bits' => (int) $bits];
    }

    /** An IP address as its raw bytes (4 or 16), or null when it is not an IP address. */
    private static function bytes(string $address): ?string
    {
        if (filter_var($address, FILTER_VALIDATE_IP) === false) {
            return null;
        }
        $bytes = inet_pton($address);

        return $bytes === false ? null : $bytes;
    }

    /**
     * An IP address in its one standard spelling, so the same IPv6 address
     * written two ways is one visitor; null when it is not an IP address.
     */
    private static function normalised(string $address): ?string
    {
        $bytes = self::bytes($address);
        $text = $bytes === null ? false : inet_ntop($bytes);

        return $text === false ? null : $text;
    }
}
