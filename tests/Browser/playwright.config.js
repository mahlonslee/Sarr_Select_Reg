/**
 * Settings of the browser tests. How to run them: README.md in this folder.
 *
 *   setup    signs each role in once and keeps the sign-ins
 *   pages    opens every main page as each role, at every width, in both themes
 *   flows    does what members do (register, add a cross, ask for a stage), on its own copy of the site
 *   compare  holds every page beside the same page before a change (npm run baseline, npm run compare)
 */
import { defineConfig } from '@playwright/test';
import { FLOWS_URL, PAGES_URL, REPORT, RESULTS } from './site/paths.js';

export default defineConfig({
    testDir: './specs',
    outputDir: RESULTS,
    fullyParallel: true,
    // PHP's own web server is shared by all of them; more workers only wait for it.
    workers: 4,
    timeout: 60_000,
    reporter: [['list'], ['html', { outputFolder: REPORT, open: 'never' }]],
    use: {
        browserName: 'chromium',
        timezoneId: 'America/Los_Angeles',
        locale: 'en-US',
        screenshot: 'only-on-failure',
        trace: 'off',
    },
    webServer: {
        command: 'node site/serve.js',
        url: PAGES_URL + '/about',
        timeout: 180_000,
        reuseExistingServer: false,
        gracefulShutdown: { signal: 'SIGTERM', timeout: 5_000 },
        stdout: 'pipe',
    },
    projects: [
        { name: 'setup', testMatch: 'sign-in.setup.js' },
        { name: 'pages', testMatch: 'pages/*.spec.js', dependencies: ['setup'], use: { baseURL: PAGES_URL } },
        { name: 'flows', testMatch: 'flows/*.spec.js', use: { baseURL: FLOWS_URL } },
        // A second try, because Chromium may stall on so many records; a real difference is there both times.
        { name: 'compare', testMatch: 'compare/*.spec.js', dependencies: ['setup'], retries: 1 },
    ],
});
