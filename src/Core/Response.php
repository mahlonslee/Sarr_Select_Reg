<?php

declare(strict_types=1);

namespace SarrSelectReg\Core;

/**
 * What the site sends back for one request: a status code, headers and a body.
 *
 * Controllers return a Response instead of echoing output or calling header()
 * directly. That keeps output in one place and makes controllers testable.
 */
final class Response
{
    /** @param array<string, string> $headers */
    public function __construct(
        private readonly string $body = '',
        private readonly int $status = 200,
        private readonly array $headers = []
    ) {
    }

    public static function html(string $body, int $status = 200): self
    {
        return new self($body, $status, ['Content-Type' => 'text/html; charset=utf-8']);
    }

    /**
     * Data for a page's own script (the search suggestions), as JSON. Only
     * what the script asks for, never a page: the browser does not show it.
     *
     * @param array<mixed> $data
     */
    public static function json(array $data, int $status = 200): self
    {
        return new self(
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            $status,
            ['Content-Type' => 'application/json; charset=utf-8']
        );
    }

    /**
     * Send the browser to another address. Used after every successful form
     * submission (the "post / redirect / get" pattern), so reloading the page
     * never submits the form twice.
     */
    public static function redirect(string $url, int $status = 303): self
    {
        return new self('', $status, ['Location' => $url]);
    }

    public function status(): int
    {
        return $this->status;
    }

    public function body(): string
    {
        return $this->body;
    }

    public function header(string $name): ?string
    {
        return $this->headers[$name] ?? null;
    }

    /**
     * Return a copy with extra headers added.
     *
     * @param array<string, string> $headers
     */
    public function withHeaders(array $headers): self
    {
        return new self($this->body, $this->status, array_merge($this->headers, $headers));
    }

    /**
     * Send the response to the browser.
     *
     * @param bool $secureConnection whether the visitor uses HTTPS (ClientConnection::isSecure())
     */
    public function send(bool $secureConnection): void
    {
        http_response_code($this->status);

        foreach (array_merge(self::securityHeaders($secureConnection), $this->headers) as $name => $value) {
            header($name . ': ' . $value);
        }

        echo $this->body;
    }

    /**
     * Browser protections sent with every page.
     *
     * The Content-Security-Policy allows scripts, styles and images only from
     * this site. That is why the site has no inline <script> or style="" code:
     * everything lives in public/assets/.
     *
     * Strict-Transport-Security ("use HTTPS only from now on") is sent only to
     * a visitor who is on HTTPS already; browsers ignore it over plain HTTP.
     *
     * @return array<string, string>
     */
    public static function securityHeaders(bool $secureConnection): array
    {
        $headers = [
            'X-Content-Type-Options'  => 'nosniff',
            'X-Frame-Options'         => 'SAMEORIGIN',
            'Referrer-Policy'         => 'strict-origin-when-cross-origin',
            // worker-src: the HEIC converter (assets/vendor/heic-to) does its work in a
            // background worker that it starts from a blob: address.
            'Content-Security-Policy' => "default-src 'self'; img-src 'self' data: blob:; worker-src 'self' blob:; "
                . "object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'",
        ];

        if ($secureConnection) {
            $headers['Strict-Transport-Security'] = 'max-age=15552000';
        }

        return $headers;
    }
}
