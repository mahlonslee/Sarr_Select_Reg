/**
 * Every page of support/pages.js, before a change and after it, at both sides of every
 * width where the layout changes: each element must stand in the same place with the
 * same styles. For work that must not change how the site looks, such as tidying the
 * style sheet. When a change of look is meant, read the list: it should name that and
 * nothing else.
 */
import { mkdirSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { expect, test } from '@playwright/test';
import { BEFORE_URL, COVERAGE, PAGES_URL } from '../../site/paths.js';
import { signInOf } from '../../support/accounts.js';
import { differences, record, unmetSelectors } from '../../support/drawn.js';
import { open } from '../../support/open-page.js';
import { ERROR_PAGES, PAGES } from '../../support/pages.js';
import { STATES } from '../../support/states.js';
import { COMPARE_WIDTHS, HEIGHT } from '../../support/widths.js';

const DIFFERENCES_SHOWN = 25;

const views = [
    ...PAGES.flatMap(({ path, roles }) => roles.map((role) => ({ name: `${path} as ${role}`, path, role }))),
    ...ERROR_PAGES.map(({ path, role }) => ({ name: `${path} as ${role} (an error page)`, path, role })),
    ...STATES,
];

test.setTimeout(90_000);

for (const { name, path, role, settings = {}, widths = COMPARE_WIDTHS, act } of views) {
    test(name, async ({ browser }, testInfo) => {
        const pages = await Promise.all([BEFORE_URL, PAGES_URL].map((baseURL) => browser.newPage({
            baseURL, storageState: signInOf(role, baseURL), colorScheme: 'light', viewport: { width: widths[0], height: HEIGHT }, ...settings,
        })));
        const both = (action) => Promise.all(pages.map(action));
        const found = new Map();
        const compare = async (when) => {
            if (settings.javaScriptEnabled !== false) {
                await both((page) => page.evaluate(afterNextDrawing));
            }
            const before = await record(pages[0]);
            const after = await record(pages[1]);
            for (const difference of differences(before, after)) {
                found.set(difference, [...(found.get(difference) ?? []), when]);
            }
        };

        await both((page) => open(page, path));
        // The Backups page names the site's folder, which is another one for each site.
        await pages[0].locator('main').evaluate((main) => {
            const texts = document.createTreeWalker(main, NodeFilter.SHOW_TEXT);
            while (texts.nextNode()) {
                texts.currentNode.data = texts.currentNode.data.replace(/([\\/]sites[\\/])before/g, '$1pages');
            }
        });
        // Pictures further down load when they are scrolled to; ask for all of them now.
        await both((page) => page.evaluate(() => Promise.all([...document.images].map((image) => {
            image.loading = 'eager';
            return image.decode().catch(() => null);
        }))));
        if (act) {
            await both(act);
        }

        for (const width of widths) {
            await both((page) => page.setViewportSize({ width, height: HEIGHT }));
            await compare(`${width}px`);
        }
        if (!act) {
            await both((page) => switchTheme(page, 'dark'));
            await compare('dark');
            for (const states of [['hover'], ['focus', 'focus-visible', 'focus-within'], ['active']]) {
                const letGo = await both((page) => force(page, states));
                await compare(`dark, ${states[0]}`);
                await Promise.all(letGo.map((done) => done()));
            }
            await both((page) => switchTheme(page, 'light'));
            await both((page) => page.evaluate(() => document.querySelectorAll('details').forEach((details) => { details.open = true; })));
            for (const width of [375, 1280]) {
                await both((page) => page.setViewportSize({ width, height: HEIGHT }));
                await compare(`${width}px, opened`);
            }
        }

        mkdirSync(COVERAGE, { recursive: true });
        writeFileSync(join(COVERAGE, `${testInfo.testId}.json`), JSON.stringify(await unmetSelectors(pages[0])));

        if (found.size > 0) {
            for (const [index, when] of ['before', 'after'].entries()) {
                await testInfo.attach(when, { body: await pages[index].screenshot({ fullPage: true }), contentType: 'image/png' });
            }
        }
        await both((page) => page.close());
        const lines = [...found].map(([difference, when]) => `${difference}   [${when.join(', ')}]`);
        const rest = lines.length - DIFFERENCES_SHOWN;
        expect(lines.slice(0, DIFFERENCES_SHOWN).concat(rest > 0 ? [`… and ${rest} more`] : [])).toEqual([]);
    });
}

/**
 * Press the site's own button. Changing the device's setting instead (emulateMedia)
 * made Chromium stop answering now and then when the page was recorded next.
 */
async function switchTheme(page, theme) {
    await page.locator('[data-theme-toggle]').evaluate((button) => button.click());
    await expect(page.locator('html')).toHaveAttribute('data-theme', theme);
}

/** The site's scripts answer a new width or theme just after it changes; this waits for them. */
function afterNextDrawing() {
    return new Promise((done) => { requestAnimationFrame(() => requestAnimationFrame(done)); });
}

/**
 * Draw everything that can be pointed at or reached with Tab as if it had these states.
 * Returns what lets go of them again.
 */
async function force(page, states) {
    const session = await page.context().newCDPSession(page);
    await session.send('DOM.enable');
    await session.send('CSS.enable');
    const { root } = await session.send('DOM.getDocument', { depth: 0 });
    const { nodeIds } = await session.send('DOM.querySelectorAll', {
        nodeId: root.nodeId,
        selector: 'main, thead, a, button, input, select, textarea, summary, [tabindex]',
    });
    await Promise.all(nodeIds.map((nodeId) => session.send('CSS.forcePseudoState', { nodeId, forcedPseudoClasses: states })));

    return () => session.detach();
}
