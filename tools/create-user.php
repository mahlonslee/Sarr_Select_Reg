<?php

declare(strict_types=1);

/**
 * Create a user account from the command line, with any role.
 *
 * This is how the FIRST Admin is made. There is deliberately no web page for it,
 * so a stranger can never claim the Admin account on a newly hosted site. It is
 * also handy for making test accounts.
 *
 * Usage (from the project folder):
 *   C:\xampp\php\php.exe tools\create-user.php --name="Your Name" --email=you@example.com --role=admin
 *
 * --role is grower (default), moderator or admin.
 * A random temporary password is printed once. Sign in with it, then change it
 * on the My account page.
 */

use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Users\Role;
use SarrSelectReg\Users\TemporaryPassword;

if (PHP_SAPI !== 'cli') {
    exit('Run this from the command line.');
}

/** @var \SarrSelectReg\Core\App $app */
$app = require dirname(__DIR__) . '/bootstrap.php';

$options = getopt('', ['name:', 'email:', 'role::']);
$name = (string) ($options['name'] ?? '');
$email = (string) ($options['email'] ?? '');
$role = Role::tryFrom((string) ($options['role'] ?? 'grower'));

if ($name === '' || $email === '' || $role === null) {
    fwrite(STDERR, "Usage: php tools/create-user.php --name=\"Name\" --email=address [--role=grower|moderator|admin]\n");
    exit(2);
}

$password = TemporaryPassword::generate();

try {
    $user = $app->accountService()->createAccount($name, $email, $password, $password, $role, null);
} catch (ValidationException $error) {
    foreach ($error->errors() as $message) {
        fwrite(STDERR, $message . PHP_EOL);
    }
    exit(1);
}

echo "Created {$user->role->label()} account for {$user->displayName} <{$user->email}>." . PHP_EOL;
echo "Temporary password: $password" . PHP_EOL;
echo 'Sign in with it, then change it on the My account page.' . PHP_EOL;
