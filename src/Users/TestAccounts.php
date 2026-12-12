<?php

declare(strict_types=1);

namespace SarrSelectReg\Users;

/**
 * The fixed set of test accounts that tools/test-env.php makes in the test copy
 * of the database: one of each role, a second Grower (to check that growers
 * cannot edit each other's records) and a blocked Grower.
 *
 * Only ever pass services built on the test copy. tools/test-env.php checks
 * that before calling create().
 */
final class TestAccounts
{
    /**
     * Who to create: [display name, email, role, blocked?].
     * The .test domain is reserved, so these addresses can never belong to anyone.
     */
    private const ACCOUNTS = [
        ['Test Admin',          'test-admin@example.test',     Role::Admin,     false],
        ['Test Moderator',      'test-moderator@example.test', Role::Moderator, false],
        ['Test Grower A',       'test-grower-a@example.test',  Role::Grower,    false],
        ['Test Grower B',       'test-grower-b@example.test',  Role::Grower,    false],
        ['Test Blocked Grower', 'test-blocked@example.test',   Role::Grower,    true],
    ];

    public function __construct(
        private readonly AccountService $accounts,
        private readonly UserAdminService $userAdmin
    ) {
    }

    /**
     * Create every test account with a random password. The blocked one is
     * blocked by the test Admin, through the same rules as the Admin pages.
     *
     * @return list<array{name: string, email: string, role: string, blocked: bool, password: string}>
     */
    public function create(): array
    {
        $created = [];
        $admin = null;

        foreach (self::ACCOUNTS as [$name, $email, $role, $blocked]) {
            $password = TemporaryPassword::generate();
            $user = $this->accounts->createAccount($name, $email, $password, $password, $role, null);
            $admin ??= $user->isAdmin() ? $user : null;

            if ($blocked) {
                if ($admin === null) {
                    throw new \LogicException('The test Admin must be created before the blocked account.');
                }
                $this->userAdmin->block($admin, $user->id, 'Test account: blocked on purpose.');
            }

            $created[] = [
                'name'     => $name,
                'email'    => $email,
                'role'     => $role->label(),
                'blocked'  => $blocked,
                'password' => $password,
            ];
        }

        return $created;
    }

    /**
     * The accounts as a plain-text list for storage/test-accounts.txt.
     *
     * @param list<array{name: string, email: string, role: string, blocked: bool, password: string}> $created
     */
    public static function toText(array $created): string
    {
        $lines = [
            'Test accounts in the TEST COPY of the database only.',
            'Made by tools/test-env.php on; this file is deleted by tools/test-env.php off.',
            '',
        ];
        foreach ($created as $account) {
            $lines[] = sprintf(
                '%-20s %-10s %-30s %s%s',
                $account['name'],
                $account['role'],
                $account['email'],
                $account['password'],
                $account['blocked'] ? '   (blocked)' : ''
            );
        }

        return implode(PHP_EOL, $lines) . PHP_EOL;
    }
}
