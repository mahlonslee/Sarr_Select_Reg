<?php

declare(strict_types=1);

namespace SarrSelectReg\Users;

/**
 * Random passwords: for accounts made by command-line tools
 * (tools/create-user.php, tools/test-env.php), and for a member who has
 * forgotten theirs (UserAdminService::issueTemporaryPassword()).
 */
final class TemporaryPassword
{
    /** Letters and digits only, avoiding look-alikes (0/O, 1/l/I), so it can be typed easily. */
    private const ALPHABET = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public static function generate(int $length = 16): string
    {
        $password = '';
        for ($i = 0; $i < $length; $i++) {
            $password .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $password;
    }
}
