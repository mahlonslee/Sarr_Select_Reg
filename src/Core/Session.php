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
 *   new Session($cookieName, $cookiePath, $secureCookie, $idleSeconds, $savePath)
 *                                          the real PHP session, for the site
 *   Session::inMemory([...])               values kept in this object only, for
 *                                          tests and command-line tools; no
 *                                          cookie, no PHP session functions
 *
 * A session left unused for longer than $idleSeconds is emptied at its next
 * page, which signs the visitor out (D202). The site does this itself rather
 * than leave it to PHP's clean-up of old files, which runs only now and then
 * and on some hosts not at all.
 */
final class Session
{
    /** Where the time of the session's last page is kept (a Unix time). */
    private const LAST_ACTIVE_KEY = '_last_active';

    /** @var array<string, mixed>|null the values when this is an in-memory session; null for the real PHP session */
    private ?array $memory = null;

    /**
     * @param bool   $secureCookie whether the visitor uses HTTPS (ClientConnection::isSecure());
     *                             the cookie is then marked Secure, so the browser never sends
     *                             it over plain HTTP
     * @param int    $idleSeconds  how long the session lasts unused; 0 = until PHP cleans it up
     * @param string $savePath     folder for the session files ('session.save_path' in the
     *                             config); '' = PHP's own, which may be shared with other sites
     */
    public function __construct(
        private readonly string $cookieName,
        private readonly string $cookiePath,
        private readonly bool $secureCookie = false,
        private readonly int $idleSeconds = 0,
        private readonly string $savePath = ''
    ) {
    }

    /**
     * A session that keeps its values in this object, never in a PHP session.
     *
     * @param array<string, mixed> $values      starting values, e.g. ['user_id' => 3] for "signed in as user 3"
     * @param int                  $idleSeconds as for the real session; used by expireIfIdle()
     */
    public static function inMemory(array $values = [], int $idleSeconds = 0): self
    {
        $session = new self('', '', false, $idleSeconds);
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
        if ($this->savePath !== '') {
            // The site's own folder (D202). Some hosts switch PHP's clean-up
            // off and clean only their shared folder, so it is switched on here.
            if (!is_dir($this->savePath)) {
                mkdir($this->savePath, 0700, true);
            }
            session_save_path($this->savePath);
            ini_set('session.gc_probability', '1');
            ini_set('session.gc_divisor', '100');
        }
        if ($this->idleSeconds > 0) {
            // Files of sessions unused this long are deleted when PHP cleans up.
            ini_set('session.gc_maxlifetime', (string) $this->idleSeconds);
        }
        session_name($this->cookieName);
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => $this->cookiePath === '' ? '/' : $this->cookiePath . '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure'   => $this->secureCookie,
        ]);
        session_start();
        $this->expireIfIdle(time());
    }

    /**
     * Empty the session when its last page was more than the idle time
     * before $now, then note $now as its last page. The real session calls
     * this as it starts; tests call it on an in-memory one.
     *
     * @param int $now a Unix time
     */
    public function expireIfIdle(int $now): void
    {
        if ($this->idleSeconds <= 0) {
            return;
        }
        $lastActive = $this->get(self::LAST_ACTIVE_KEY);
        if (is_int($lastActive) && $now - $lastActive > $this->idleSeconds) {
            $this->clear();
        }
        $this->set(self::LAST_ACTIVE_KEY, $now);
    }

    /**
     * Save the session and let go of its file before long work. PHP lets one
     * page at a time use a session, so without this the member's other pages
     * wait until the work is done. The next get() or set() opens it again and
     * reads it afresh. Does nothing for an in-memory session.
     */
    public function release(): void
    {
        if ($this->memory === null && session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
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
