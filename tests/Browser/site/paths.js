/**
 * Where things are. Everything the browser tests make goes in one folder that Git
 * ignores and the web server never serves: storage/browser-tests/. Deleting that
 * folder is always safe; the next run makes it again.
 */
import { existsSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

export const PROJECT = resolve(dirname(fileURLToPath(import.meta.url)), '../../..');
export const WORK = join(PROJECT, 'storage/browser-tests');

/** The made-up database and photos, built once and copied for each run. */
export const PREPARED = join(WORK, 'prepared');
/** The sites being served, each a copy of the code with a copy of the prepared data. */
export const SITES = join(WORK, 'sites');
/** One signed-in browser state for each role. */
export const SIGN_INS = join(WORK, 'sign-ins');
/** The site's code as it was when `npm run baseline` kept it. */
export const BASELINE = join(WORK, 'baseline');
/** What the comparison met of the style sheet, one file for each page and role. */
export const COVERAGE = join(WORK, 'coverage');
export const RESULTS = join(WORK, 'results');
export const REPORT = join(WORK, 'report');

/** The names make-records.php gave its records, and the test accounts' passwords. */
export const RECORDS_FILE = join(PREPARED, 'records.json');
export const ACCOUNTS_FILE = join(PREPARED, 'storage/test-accounts.txt');

/**
 * Two copies of the site: the page tests only look at theirs, so its records stay
 * the same however many tests run at once; the flow tests change records in the other.
 */
export const PAGES_URL = 'http://127.0.0.1:8091';
export const FLOWS_URL = 'http://127.0.0.1:8092';
/** The site as it was kept by `npm run baseline`; served only while comparing. */
export const BEFORE_URL = 'http://127.0.0.1:8093';

/** The php command: PHP=… when set, XAMPP's on a Windows PC, otherwise the one on the path. */
export function phpCommand() {
    const xampp = 'C:\\xampp\\php\\php.exe';

    return process.env.PHP || (process.platform === 'win32' && existsSync(xampp) ? xampp : 'php');
}
