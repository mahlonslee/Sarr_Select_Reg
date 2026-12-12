<?php

declare(strict_types=1);

namespace SarrSelectReg\Users;

/**
 * Where an account stands with the Admins (users.approval; DECISIONS D147, D148).
 *
 * Every account is Approved unless the setting "New accounts wait for an
 * Admin's approval" was on when it registered. Only an Approved account can
 * sign in. Blocking is a separate thing (users.is_blocked): it is for a
 * member who was let in and then misused the site.
 */
enum Approval: string
{
    /** The account can be used. */
    case Approved = 'approved';

    /** Registered, and no Admin has decided yet. */
    case Waiting = 'waiting';

    /** An Admin declined it. The account is kept, so its email address cannot register again. */
    case Declined = 'declined';
}
