<?php

declare(strict_types=1);

namespace SarrSelectReg\Core;

/**
 * One incoming web request: its method, its path, and the values sent with it.
 *
 * Controllers read input through this class rather than $_GET / $_POST, so
 * input handling is in one place and requests can be built in tests.
 */
final class Request
{
    /**
     * @param array<string, mixed> $query values from the address (?a=b)
     * @param array<string, mixed> $post  values from a submitted form
     * @param array<string, mixed> $files uploaded files ($_FILES)
     * @param string               $clientIp the visitor's IP address (ClientConnection::address());
     *                                       used only for rate limits and counting photo views
     * @param array<string, string> $headers the request's headers by name, e.g. 'If-None-Match'
     */
    public function __construct(
        private readonly string $method,
        private readonly string $path,
        private readonly array $query = [],
        private readonly array $post = [],
        private readonly array $files = [],
        private readonly string $clientIp = '',
        private readonly bool $tooLarge = false,
        private readonly array $headers = []
    ) {
    }

    /** A request header by name (capitals do not matter); '' when it was not sent. */
    public function header(string $name): string
    {
        foreach ($this->headers as $sent => $value) {
            if (strcasecmp($sent, $name) === 0) {
                return (string) $value;
            }
        }

        return '';
    }

    /**
     * The headers PHP holds in $_SERVER, under their own names:
     * HTTP_IF_NONE_MATCH becomes If-None-Match.
     *
     * @param array<string, mixed> $server
     * @return array<string, string>
     */
    private static function headersFrom(array $server): array
    {
        $headers = [];
        foreach ($server as $key => $value) {
            if (str_starts_with((string) $key, 'HTTP_') && is_string($value)) {
                $name = ucwords(strtolower(str_replace('_', '-', substr((string) $key, strlen('HTTP_')))), '-');
                $headers[$name] = $value;
            }
        }

        return $headers;
    }

    /**
     * Build the request from PHP's globals.
     *
     * $baseUrl is removed from the front of the path, so routes never need to
     * know which folder the site is installed in:
     *   /Sarr_Select_Reg/plants/SARR-000001  ->  /plants/SARR-000001
     *
     * $clientIp comes from Core\ClientConnection, the one place that decides the
     * visitor's address (it knows about trusted proxies); never read REMOTE_ADDR here.
     */
    public static function fromGlobals(string $baseUrl, string $clientIp): self
    {
        $uriPath = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);

        return new self(
            strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')),
            self::normalisePath(rawurldecode($uriPath), $baseUrl),
            $_GET,
            $_POST,
            $_FILES,
            $clientIp,
            // A form that is too large arrives as a POST with a length and no fields at all.
            ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $_POST === [] && $_FILES === []
                && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0,
            self::headersFrom($_SERVER)
        );
    }

    /**
     * Remove the base URL and any trailing slash; always start with "/".
     */
    public static function normalisePath(string $path, string $baseUrl): string
    {
        $baseUrl = rtrim($baseUrl, '/');

        if ($baseUrl !== '' && strcasecmp(substr($path, 0, strlen($baseUrl)), $baseUrl) === 0) {
            $path = substr($path, strlen($baseUrl));
        }

        $path = '/' . trim($path, '/');

        // Requests for the front controller itself are the home page.
        return $path === '/index.php' ? '/' : $path;
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    /** The path with what follows the "?", as it can be put in a link: /corrections/new?kind=plant&id=17. */
    public function address(): string
    {
        return $this->path . ($this->query === [] ? '' : '?' . http_build_query($this->query));
    }

    public function isPost(): bool
    {
        return $this->method === 'POST';
    }

    /**
     * A single text value from the address (?name=value), trimmed.
     */
    public function query(string $name, string $default = ''): string
    {
        $value = $this->query[$name] ?? $default;

        return is_string($value) ? trim($value) : $default;
    }

    /**
     * A single text value from a submitted form, trimmed.
     * Arrays (name="x[]") are ignored here; use postArray() for those.
     */
    public function post(string $name, string $default = ''): string
    {
        $value = $this->post[$name] ?? $default;

        return is_string($value) ? trim($value) : $default;
    }

    /**
     * A list value from a submitted form (name="x[]"). Non-text entries are dropped.
     *
     * @return list<string>
     */
    public function postArray(string $name): array
    {
        $values = $this->post[$name] ?? [];
        if (!is_array($values)) {
            return [];
        }

        return array_values(array_map('trim', array_filter($values, 'is_string')));
    }

    /**
     * A submitted value exactly as sent: a string, a nested array
     * (name="custom[date][year]"), or null when absent. Untrimmed and unchecked:
     * only for code that validates it fully itself, such as FieldValueService.
     */
    public function postValue(string $name): mixed
    {
        return $this->post[$name] ?? null;
    }

    /** True when a checkbox with this name was ticked. */
    public function checked(string $name): bool
    {
        return isset($this->post[$name]) && $this->post[$name] !== '' && $this->post[$name] !== '0';
    }

    /** The visitor's IP address. Never stored as-is (see RateLimiter, PhotoViewCounter). */
    public function clientIp(): string
    {
        return $this->clientIp;
    }

    /** What the visitor is counted under in per-visitor limits (Core\RateLimiter); see ClientConnection::visitorKey(). */
    public function visitorKey(): string
    {
        return ClientConnection::visitorKey($this->clientIp);
    }

    /**
     * A "come back here afterwards" path from the address (?next=/account),
     * accepted only if it is a path inside this site. Anything else, such as
     * an address on another website, gives $default instead.
     */
    public function safeNextPath(string $default = '/'): string
    {
        $next = $this->query('next');
        if ($next === '') {
            $next = $this->post('next');
        }

        // A local path starts with one "/". Backslashes, spaces and control characters are
        // refused too: browsers drop tabs and line breaks, so "/<tab>/evil.example" would
        // otherwise become "//evil.example", another website.
        $isLocalPath = str_starts_with($next, '/') && !str_starts_with($next, '//')
            && !preg_match('/[\x00-\x20\x7F\\\\]/', $next);

        return $isLocalPath ? $next : $default;
    }

    /** @return array<string, mixed> */
    public function files(): array
    {
        return $this->files;
    }

    /**
     * The files sent in one file box, whether it takes one file or several
     * (name="photos[]" multiple). A box left empty gives an empty list.
     *
     * 'error' is one of PHP's UPLOAD_ERR_ numbers; 'path' is where PHP put the
     * file for the length of this request.
     *
     * @return list<array{name: string, path: string, error: int, size: int}>
     */
    public function uploads(string $name): array
    {
        $box = $this->files[$name] ?? null;
        if (!is_array($box) || !isset($box['error'])) {
            return [];
        }
        // PHP gives one file as plain values and several as lists; treat both as lists.
        $column = static fn (string $key): array => array_values((array) ($box[$key] ?? []));
        $uploads = [];
        foreach ($column('error') as $i => $error) {
            if ((int) $error === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $uploads[] = [
                'name'  => basename((string) ($column('name')[$i] ?? '')),
                'path'  => (string) ($column('tmp_name')[$i] ?? ''),
                'error' => (int) $error,
                'size'  => (int) ($column('size')[$i] ?? 0),
            ];
        }

        return $uploads;
    }

    /**
     * True when PHP threw the whole form away because it was larger than the
     * server accepts (post_max_size): nothing of it arrived, not even the
     * CSRF token.
     */
    public function wasTooLarge(): bool
    {
        return $this->tooLarge;
    }
}
