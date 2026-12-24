/**
 * Build the two test sites and serve them until stopped. Playwright runs this before
 * the tests and stops it afterwards (playwright.config.js, webServer). By hand,
 * `npm run serve` leaves them up to look at in a browser:
 *
 *   http://127.0.0.1:8091  the site the page tests look at
 *   http://127.0.0.1:8092  the site the flow tests change
 *
 * The passwords are in storage/browser-tests/prepared/storage/test-accounts.txt.
 * With KEEP_TEST_DATA=1 the data of the last run is used again, which saves time
 * while writing tests. With COMPARE=1 (set by compare.js) the second site is instead
 * the code as it was before a change, on port 8093.
 */
import { spawn } from 'node:child_process';
import { BASELINE, BEFORE_URL, FLOWS_URL, PAGES_URL, phpCommand } from './paths.js';
import { dataIsPrepared, makeSite, prepareData } from './build-site.js';

const servers = [];

if (process.env.KEEP_TEST_DATA !== '1' || !dataIsPrepared()) {
    prepareData();
}
// The pages site last: Playwright starts the tests when it answers.
const secondUrl = process.env.COMPARE === '1' ? BEFORE_URL : FLOWS_URL;
await serve(secondUrl === BEFORE_URL ? makeSite('before', BASELINE) : makeSite('flows'), secondUrl);
await serve(makeSite('pages'), PAGES_URL);
console.log(`Test sites ready: ${PAGES_URL} and ${secondUrl}`);

for (const signal of ['SIGINT', 'SIGTERM', 'SIGHUP']) {
    process.on(signal, () => {
        servers.forEach((server) => server.kill());
        process.exit(0);
    });
}

/** Start PHP's own web server for one site and wait until it answers. */
async function serve(folder, url) {
    const server = spawn(phpCommand(), [
        // The upload limits public/.htaccess gives Apache, as in tools/test-env.php.
        '-d', 'upload_max_filesize=20M', '-d', 'post_max_size=210M', '-d', 'max_file_uploads=11',
        '-S', new URL(url).host, '-t', 'public', 'tools/test-site-router.php',
    ], {
        cwd: folder,
        // Several pages at once. Windows has no such workers and answers one at a time.
        env: { ...process.env, SARRREG_TEST_SITE: '1', PHP_CLI_SERVER_WORKERS: '4' },
        stdio: 'ignore',
    });
    servers.push(server);
    server.on('exit', (code) => {
        console.error(`The server of ${url} stopped (${code}). Is the port in use?`);
        process.exit(1);
    });

    for (let attempt = 0; attempt < 100; attempt++) {
        await new Promise((done) => setTimeout(done, 200));
        const answer = await fetch(url + '/about').catch(() => null);
        if (answer?.ok) {
            return;
        }
        if (answer) {
            throw new Error(`${url} answered ${answer.status}:\n${(await answer.text()).slice(0, 2000)}`);
        }
    }
    throw new Error(`${url} did not answer.`);
}
