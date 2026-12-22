/**
 * Hold the site before a change to its look beside the site after it.
 *
 *   npm run baseline   keep the code as it is now; do this before the change
 *   npm run compare    open every page in both and list what is drawn differently
 *
 * Both sites get the same freshly made data, so whatever differs comes from the code.
 * Words after "npm run compare --" go to Playwright, e.g. -g "/plants as visitor".
 */
import { spawnSync } from 'node:child_process';
import { existsSync, readFileSync, readdirSync, rmSync } from 'node:fs';
import { createRequire } from 'node:module';
import { dirname, join } from 'node:path';
import { copyCode } from './build-site.js';
import { BASELINE, COVERAGE } from './paths.js';

const [command, ...playwrightOptions] = process.argv.slice(2);

if (command === 'baseline') {
    rmSync(BASELINE, { recursive: true, force: true });
    copyCode(BASELINE);
    console.log(`Kept the code as it is now in ${BASELINE}.\nMake the change, then: npm run compare`);
} else if (command === 'compare') {
    if (!existsSync(BASELINE)) {
        console.error('There is nothing to compare with. Run "npm run baseline" on the code before the change.');
        process.exit(1);
    }
    rmSync(COVERAGE, { recursive: true, force: true });
    const playwright = join(dirname(createRequire(import.meta.url).resolve('@playwright/test/package.json')), 'cli.js');
    const { status } = spawnSync(process.execPath, [playwright, 'test', '--project=compare', ...playwrightOptions], {
        env: { ...process.env, COMPARE: '1' },
        stdio: 'inherit',
    });
    if (!playwrightOptions.some((option) => /^(-g|--grep)/.test(option))) {
        listRulesNeverMet();
    }
    process.exit(status ?? 1);
} else {
    console.error('Use: npm run baseline, or npm run compare');
    process.exit(1);
}

/** Name the rules of the earlier style sheet that no page used: the comparison says nothing about those. */
function listRulesNeverMet() {
    const files = existsSync(COVERAGE) ? readdirSync(COVERAGE) : [];
    if (files.length === 0) {
        return;
    }
    const [first, ...others] = files.map((file) => new Set(JSON.parse(readFileSync(join(COVERAGE, file), 'utf8'))));
    const never = [...first].filter((selector) => others.every((unmet) => unmet.has(selector)));
    console.log(never.length === 0
        ? '\nEvery rule of the earlier style sheet was met by some page.'
        : `\nNot checked: no page here uses these ${never.length} selectors. Look at them by hand when you change them.\n  ${never.join('\n  ')}`);
}
