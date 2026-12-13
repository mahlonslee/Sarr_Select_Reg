<?php

declare(strict_types=1);

namespace SarrSelectReg\Core;

/**
 * Sends a visitor who arrives over plain http:// on to the same page over
 * https:// (D179).
 *
 * OFF unless 'security.redirect_to_https' is true. Most hosts offer this as a
 * "force HTTPS" option, which is the better place for it (HOSTING_CHECKLIST
 * 1.9); this setting is for a host that has none.
 *
 * The address sent to is built from 'app.public_url', never from the Host
 * header the browser sent, which anyone can fake. So switching this on also
 * needs 'app.public_url' set to the site's https:// address; settingProblems()
 * stops the site from starting without it.
 *
 * Whether the visitor is on HTTPS is ClientConnection's answer. Behind a proxy
 * that answer is right only once 'proxy.trusted_addresses' lists the proxy;
 * without it every request looks like plain http and every page would send the
 * visitor to itself again, without end.
 */
final class HttpsRedirect
{
    /** 301: "moved for good", so browsers and search engines remember the https address. */
    private const STATUS = 301;

    private function __construct(
        private readonly bool $on,
        private readonly string $publicUrl
    ) {
    }

    public static function fromConfig(Config $config): self
    {
        return new self(
            // Only a real true switches it on, as for 'app.debug'.
            $config->get('security.redirect_to_https', false) === true,
            rtrim((string) $config->get('app.public_url', ''), '/')
        );
    }

    /**
     * Everything wrong with the setting; an empty list when it is usable.
     *
     * @return list<string> one sentence for each problem, naming the settings
     */
    public static function settingProblems(Config $config): array
    {
        $setting = $config->get('security.redirect_to_https', false);
        if (!is_bool($setting)) {
            return ["'security.redirect_to_https' must be true or false."];
        }
        if ($setting && !self::isHttpsSiteAddress((string) $config->get('app.public_url', ''))) {
            return ["'security.redirect_to_https' is on, so 'app.public_url' must be the site's https:// address,"
                . " scheme and host only, such as 'https://registry.example.org'."];
        }

        return [];
    }

    /**
     * The redirect to send instead of the page, or null when the page is to be
     * served as usual (the setting is off, or the visitor is on HTTPS already).
     *
     * @param bool   $secure     ClientConnection::isSecure() for this request
     * @param string $requestUri the address asked for, from the site's root: PHP's
     *                           REQUEST_URI, such as '/plants?page=2'
     */
    public function responseFor(bool $secure, string $requestUri): ?Response
    {
        if (!$this->on || $secure) {
            return null;
        }

        return Response::redirect($this->publicUrl . self::safePath($requestUri), self::STATUS);
    }

    /**
     * The path and query asked for, or '/' when it does not start with a
     * slash or holds a space or control character, so nothing the visitor
     * typed can change where the redirect points or split the header.
     */
    private static function safePath(string $requestUri): string
    {
        if (!str_starts_with($requestUri, '/') || preg_match('/[\x00-\x20\x7F]/', $requestUri) === 1) {
            return '/';
        }

        return $requestUri;
    }

    /** True for 'https://host' or 'https://host:port' (one trailing slash allowed), nothing more. */
    private static function isHttpsSiteAddress(string $url): bool
    {
        $parts = parse_url($url);
        if ($parts === false || strtolower($parts['scheme'] ?? '') !== 'https' || ($parts['host'] ?? '') === '') {
            return false;
        }
        $extras = array_diff(array_keys($parts), ['scheme', 'host', 'port', 'path']);

        return $extras === [] && in_array($parts['path'] ?? '', ['', '/'], true);
    }
}
