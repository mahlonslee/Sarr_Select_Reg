<?php

declare(strict_types=1);

namespace SarrSelectReg\GrowerSheets;

use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Users\User;

/**
 * Who may import a spreadsheet: Moderators and Admins (D235). Whoever imports
 * does it for their own collection only.
 */
final class ImportAccess
{
    public static function allows(?User $user): bool
    {
        return $user !== null && $user->canModerate();
    }

    /** @throws HttpException 403 */
    public static function require(User $user): void
    {
        if (!self::allows($user)) {
            throw HttpException::forbidden('Only Moderators and Admins can import a spreadsheet. You can add plants one at a time.')
                ->withBackLink('/plants/new', 'Add a plant');
        }
    }
}
