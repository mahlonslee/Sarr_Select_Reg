<?php

declare(strict_types=1);

namespace SarrSelectReg\Users;

use SarrSelectReg\Core\Csrf;
use SarrSelectReg\Core\Session;

/**
 * Who is signed in for the current request.
 *
 * Only the user's id is kept in the session, with the number of the account's
 * "session epoch" at the moment of signing in. The account is re-read from the
 * database on each request, so a role change or a block takes effect at once.
 * A blocked user is treated as signed out, and so is an account that waits
 * for an Admin's approval or was declined (User::canSignIn(), D148).
 *
 * So is a user whose session epoch has moved on since they signed in: an
 * Admin issued a temporary password for the account (DECISIONS D146), the
 * member changed the password in another browser (D203), or the account was
 * closed. Each ends every sign-in made before it.
 */
final class Auth
{
    private const SESSION_KEY = 'user_id';

    /** The account's session epoch when this session signed in. A session without it signed in under 0. */
    private const EPOCH_KEY = 'session_epoch';

    private ?User $user = null;
    private bool $loaded = false;

    public function __construct(private readonly Session $session, private readonly UserRepository $users)
    {
    }

    /** The signed-in user, or null for a visitor who is not signed in. */
    public function user(): ?User
    {
        if ($this->loaded) {
            return $this->user;
        }
        $this->loaded = true;

        $id = $this->session->get(self::SESSION_KEY);
        if (!is_int($id)) {
            return null;
        }

        $user = $this->users->findById($id);
        if ($user === null || !$user->canSignIn() || $user->sessionEpoch !== (int) $this->session->get(self::EPOCH_KEY, 0)) {
            $this->session->remove(self::SESSION_KEY);
            $this->session->remove(self::EPOCH_KEY);

            return null;
        }

        return $this->user = $user;
    }

    /**
     * Mark $user as signed in. A new session ID is issued, so an ID someone
     * may have planted before sign-in becomes useless, and the form token is
     * dropped, so the next form gets a new one (D161 point 11).
     */
    public function signIn(User $user): void
    {
        $this->session->regenerate();
        $this->session->remove(Csrf::SESSION_KEY);
        $this->session->set(self::SESSION_KEY, $user->id);
        $this->session->set(self::EPOCH_KEY, $user->sessionEpoch);
        $this->user = $user;
        $this->loaded = true;
    }

    public function signOut(): void
    {
        $this->session->clear();
        $this->user = null;
        $this->loaded = true;
    }
}
