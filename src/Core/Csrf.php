<?php

declare(strict_types=1);

namespace SarrSelectReg\Core;

/**
 * Protection against cross-site request forgery (CSRF).
 *
 * Every form on the site includes a hidden secret token (View::csrfField()).
 * App::handle() rejects any POST whose token does not match the visitor's
 * session, so another website cannot submit forms on a signed-in user's behalf.
 */
final class Csrf
{
    /** Name of the hidden form field that carries the token. */
    public const FIELD_NAME = '_csrf';

    /**
     * Where the token is kept in the session. Users\Auth::signIn() removes it,
     * so a token seen before sign-in is useless after it (D161 point 11);
     * signing out clears the whole session.
     */
    public const SESSION_KEY = 'csrf_token';

    public function __construct(private readonly Session $session)
    {
    }

    /** The visitor's token, created on first use. */
    public function token(): string
    {
        $token = $this->session->get(self::SESSION_KEY);

        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            $this->session->set(self::SESSION_KEY, $token);
        }

        return $token;
    }

    /** True when the submitted token matches (compared in constant time). */
    public function isValid(string $submittedToken): bool
    {
        $token = $this->session->get(self::SESSION_KEY);

        return is_string($token) && $token !== '' && hash_equals($token, $submittedToken);
    }
}
