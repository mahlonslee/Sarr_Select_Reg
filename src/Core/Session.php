<?php

declare(strict_types=1);

namespace SarrSelectReg\Core;

/**
 * The visitor's session: small values kept between page loads (who is signed
 * in, the form security token, one-time messages).
 *
 * All session access goes through this class instead of $_SESSION directly.
 *
 * Two kinds:
 *   new Session($cookieName, $cookiePath, $secureCookie)
 *                                          the real PHP session, for the site
 *   Session::inMemory([...])               values kept in this object only, for
 *                                          tests and command-line tools; no
 *                                          cookie, no PHP session functions
 */
final class Session
{
    /** The values when this is an in-memory session; null for the real PHP session. */
    private ?array $memory = null;

    /**
     * @param bool $secureCookie whether the visitor uses HTTPS (ClientConnection::isSecure());
     *                           the cookie is then marked Secure, so the browser never sends
     *                           it over plain HTTP
     */
    public function __construct(
        private readonly string $cookieName,
        private readonly string $cookiePath,
        private readonly bool $secureCookie = false
    ) {
    }

    /**
     * A session that keeps its values in this object, never in a PHP session.
     *
     * @param array<string, mixed> $values starting values, e.g. ['user_id' => 3] for "signed in as user 3"
     */
    public static function inMemory(array $values = []): self
    {
        $session = new self('', '');
        $session->memory = $values;

        return $session;
    }

    /**
     * Start the PHP session if it has not started yet. Does nothing for an
     * in-memory session.
     *
     * The cookie is HttpOnly (JavaScript cannot read it), SameSite=Lax (other
     * sites cannot use it to submit forms) and Secure when served over HTTPS.
     */
    public function start(): void
    {
        if ($this->memory !== null || session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        // Strict mode (D124): PHP accepts only a session number it gave out
        // itself. An unknown one sent by a browser is never adopted; the
        // visitor gets a new number instead. PHP's own default is off.
        ini_set('session.use_strict_mode', '1');
        session_name($this->cookieName);
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => $this->cookiePath === '' ? '/' : $this->cookiePath . '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure'   => $this->secureCookie,
        ]);
        session_start();
    }

    public function get(string $key, mixed $default = null): mixed
    {
        if ($this->memory !== null) {
            return $this->memory[$key] ?? $default;
        }
        $this->start();

        return $_SESSION[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        if ($this->memory !== null) {
            $this->memory[$key] = $value;

            return;
        }
        $this->start();
        $_SESSION[$key] = $value;
    }

    public function remove(string $key): void
    {
        if ($this->memory !== null) {
            unset($this->memory[$key]);

            return;
        }
        $this->start();
        unset($_SESSION[$key]);
    }

    /** Read a value and remove it in one step. */
    public function pull(string $key, mixed $default = null): mixed
    {
        $value = $this->get($key, $default);
        $this->remove($key);

        return $value;
    }

    /**
     * Give the session a new ID. Call this on sign-in and sign-out so an old
     * session ID can never be reused by someone else ("session fixation").
     * An in-memory session has no ID, so there is nothing to do.
     */
    public function regenerate(): void
    {
        if ($this->memory !== null) {
            return;
        }
        $this->start();
        session_regenerate_id(true);
    }

    /** Remove everything from the session (used on sign-out). */
    public function clear(): void
    {
        if ($this->memory !== null) {
            $this->memory = [];

            return;
        }
        $this->start();
        $_SESSION = [];
        $this->regenerate();
    }
}
