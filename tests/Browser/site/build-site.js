/**
 * Build the throw-away sites the browser tests look at.
 *
 * Nothing here reads or writes the real site's data. The code is copied out of the
 * project without its settings (config/*.local.php) and without storage/, a new
 * empty database is made in the copy, and the site's own tools fill it:
 *
 *   tools/migrate.php        the tables
 *   tools/test-env.php       the test copy and its five accounts
 *   tools/seed-test-data.php the bulk: 200 crosses, 1,500 growouts, 400 plants
 *   make-records.php         the hand-picked records the tests open by name
 */
import { execFileSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { appendFileSync, cpSync, existsSync, mkdirSync, rmSync, writeFileSync } from 'node:fs';
import { basename, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { PREPARED, PROJECT, RECORDS_FILE, SITES, phpCommand } from './paths.js';

/** What a running site needs. Not storage/ (the real data), docs/ or tests/. */
const CODE = ['bootstrap.php', 'config', 'database', 'public', 'src', 'templates', 'tools'];

/** Make the prepared database and photos again, replacing any earlier ones (about 20 seconds). */
export function prepareData() {
    console.log('Building the test data …');
    rmSync(PREPARED, { recursive: true, force: true });
    copyCode(PREPARED);
    mkdirSync(join(PREPARED, 'storage/logs'), { recursive: true });
    mkdirSync(join(PREPARED, 'storage/database'), { recursive: true });
    writeFileSync(join(PREPARED, 'config/config.local.php'), `<?php

return [
    'app' => ['environment' => 'development', 'debug' => true],
    'security' => ['secret' => '${randomBytes(32).toString('hex')}'],
    'photos' => ['daily_limit' => 0],
];
`);

    php(['tools/migrate.php', 'run']);
    php(['tools/test-env.php', 'beside']);
    // The file "beside" wrote names the copy by its full path. This one finds it beside
    // itself, so the prepared folder can be copied anywhere.
    writeFileSync(join(PREPARED, 'config/test-site.local.php'), `<?php

return \\SarrSelectReg\\Core\\TestEnvironment::overrideValues(dirname(__DIR__) . '/storage/database/test-copy.sqlite', beside: true);
`);
    php(['tools/seed-test-data.php'], true);
    php([fileURLToPath(new URL('make-records.php', import.meta.url)), PREPARED, RECORDS_FILE], true);
}

export function dataIsPrepared() {
    return existsSync(RECORDS_FILE);
}

/**
 * One site: the code with its own copy of the prepared data. Returns its folder.
 *
 * @param {string} name
 * @param {string} [codeFrom] the project as it is now, or the code compare.js kept
 */
export function makeSite(name, codeFrom = PROJECT) {
    const folder = join(SITES, name);
    rmSync(folder, { recursive: true, force: true });
    copyCode(folder, codeFrom);
    for (const file of ['config/config.local.php', 'config/test-site.local.php', 'storage']) {
        cpSync(join(PREPARED, file), join(folder, file), { recursive: true });
    }
    addFonts(folder);

    return folder;
}

/**
 * Give the copy the letters visitors on Windows see. The style sheet asks for Segoe UI
 * and Georgia, which only some computers have; elsewhere another font is wider or
 * narrower, and what fits on one computer would not on the next. Selawik and Gelasio
 * are free fonts with the same letter widths, so they stand in for the two everywhere.
 */
function addFonts(folder) {
    const fonts = [
        ['Segoe UI', 'selawik', 400], ['Segoe UI', 'selawik', 600], ['Segoe UI', 'selawik', 700],
        ['Georgia', 'gelasio', 400], ['Georgia', 'gelasio', 700],
    ];
    mkdirSync(join(folder, 'public/assets/test-fonts'));
    for (const [family, name, weight] of fonts) {
        const file = `${name}-latin-${weight}-normal.woff2`;
        cpSync(join(PROJECT, 'tests/Browser/node_modules/@fontsource', name, 'files', file), join(folder, 'public/assets/test-fonts', file));
        appendFileSync(join(folder, 'public/assets/css/site.css'),
            `\n@font-face { font-family: "${family}"; font-weight: ${weight}; src: url("../test-fonts/${file}") format("woff2"); }`);
    }
}

/** Copy the site's code, without the settings of this computer. */
export function copyCode(folder, codeFrom = PROJECT) {
    mkdirSync(folder, { recursive: true });
    for (const name of CODE) {
        cpSync(join(codeFrom, name), join(folder, name), {
            recursive: true,
            filter: (source) => !basename(source).endsWith('.local.php'),
        });
    }
}

/** Run a PHP script in the prepared folder; forTestSite marks it as one for the test copy. */
function php(args, forTestSite = false) {
    try {
        execFileSync(phpCommand(), args, {
            cwd: PREPARED,
            env: { ...process.env, SARRREG_TEST_SITE: forTestSite ? '1' : '' },
            encoding: 'utf8',
            stdio: 'pipe',
        });
    } catch (error) {
        throw new Error(`php ${args[0]} failed (it needs PHP 8.4 or newer with gd; set PHP=… to choose one).\n${error.stdout ?? ''}${error.stderr ?? error.message}`);
    }
}
