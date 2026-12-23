<?php

declare(strict_types=1);

/**
 * Example per-computer settings.
 *
 * Copy this file to config.local.php and keep only the values you need to
 * change. Anything not listed here falls back to config.php.
 *
 * As written, the values are a public host's, and the site does not start until
 * 'secret' is filled in: a copy forgotten on a host shows visitors nothing.
 * On a development PC, change 'environment' and 'debug' as described below.
 */

return [
    'app' => [
        // On a public host this MUST be 'production': the site then refuses to
        // start unless 'debug' is false and 'secret' below is a strong one, and
        // the test copy and its tools (tools\test-env.php) cannot be used.
        // On a development PC: 'development' (also what is used when this line
        // is left out).
        'environment' => 'production',

        // Must be false on a public host. On a development PC: true, to show
        // error details on screen and to use the test copy and its tools.
        'debug' => false,
    ],

    'security' => [
        // Required. A random text of at least 32 characters, different on every
        // computer or host, and never shared. Make one with:
        //   C:\xampp\php\php.exe -r "echo bin2hex(random_bytes(32));"
        'secret' => '',

        // Only for a host with no "force HTTPS" option of its own: send visitors
        // who type http:// on to https://. Needs 'app.public_url' (in 'app') set to
        // the site's https:// address (for example 'https://registry.example.org'),
        // and behind a proxy the 'proxy' setting below; see config/config.php.
        // 'redirect_to_https' => true,
    ],

    // Only for a host that puts a proxy or load balancer in front of the site.
    // Leave this out on a PC and on ordinary hosting. A host needs it when
    //   - every visitor seems to have the same address (sign-in is refused for
    //     everyone after a few wrong passwords by anyone), or
    //   - the site is reached over https:// but does not know it (the sign-in
    //     cookie is not marked Secure).
    // List the address or range the host's proxy connects from (the host's
    // documentation or support names it), for example:
    //   'proxy' => ['trusted_addresses' => ['10.0.0.0/8']],
    // The visitor's address and http/https are then read from the proxy's
    // X-Forwarded-For and X-Forwarded-Proto headers. List only the proxy:
    // anyone who can connect from a listed address can pretend to be any visitor.
    // A mistyped entry (a host name, '10.0.0.0/33') stops the site, and the
    // error log (storage/logs/php-errors.log) says which entry it was.
    'proxy' => [
        'trusted_addresses' => [],
    ],
];
