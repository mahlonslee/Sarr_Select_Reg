<?php

declare(strict_types=1);

namespace SarrSelectReg\GrowerSheets;

use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Users\User;

/**
 * Who may import a spreadsheet (D235): Admins, and every member once an Admin
 * has switched it on (Settings\Setting::MembersMayImport). Whoever imports
 * does it for their own collection only.
 */
final class ImportAccess
{
    public function __construct(private readonly bool $isOpenToMembers)
    {
    }

    public function allows(?User $user): bool
    {
        return $user !== null && ($user->isAdmin() || $this->isOpenToMembers);
    }

    /** @throws HttpException 403 */
    public function require(User $user): void
    {
        if (!$this->allows($user)) {
            throw HttpException::forbidden('Importing a spreadsheet is not open to members yet. You can add plants one at a time.')
                ->withBackLink('/plants/new', 'Add a plant');
        }
    }
}
