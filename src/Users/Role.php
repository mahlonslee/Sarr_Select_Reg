<?php

declare(strict_types=1);

namespace SarrSelectReg\Users;

/**
 * The three account roles. Each role can do everything the one before it can.
 *
 *   Grower     keeps their own collection and records, suggests stage changes
 *   Moderator  also maintains shared records and reviews suggestions
 *   Admin      also manages users, the Field Builder and site settings
 *
 * The values match users.role in the database.
 */
enum Role: string
{
    case Grower = 'grower';
    case Moderator = 'moderator';
    case Admin = 'admin';

    /** Name shown to people. */
    public function label(): string
    {
        return match ($this) {
            self::Grower    => 'Grower',
            self::Moderator => 'Moderator',
            self::Admin     => 'Admin',
        };
    }

    /** True when this role has at least the powers of $other. */
    public function atLeast(self $other): bool
    {
        return $this->rank() >= $other->rank();
    }

    private function rank(): int
    {
        return match ($this) {
            self::Grower    => 1,
            self::Moderator => 2,
            self::Admin     => 3,
        };
    }
}
