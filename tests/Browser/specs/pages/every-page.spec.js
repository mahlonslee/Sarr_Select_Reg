/**
 * Every main page, as each role that sees something different on it (support/pages.js):
 * it opens, nothing on it fails, and nothing in its layout is broken at any width or,
 * for the accessibility rules, in either theme.
 */
import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { signInOf } from '../../support/accounts.js';
import { layoutProblems } from '../../support/layout-checks.js';
import { sortFindings } from '../../support/known-problems.js';
import { open, watch } from '../../support/open-page.js';
import { ERROR_PAGES, PAGES } from '../../support/pages.js';
import { HEIGHT, MAIN_WIDTHS, SWEEP_WIDTHS } from '../../support/widths.js';

const views = [
    ...PAGES.flatMap(({ path, roles }) => roles.map((role) => ({ path, role, status: 200 }))),
    ...ERROR_PAGES,
];

for (const { path, role, status } of views) {
    test.describe(`${path} as ${role}`, () => {
        test.use({ storageState: signInOf(role) });

        test('opens, and fits every width', async ({ page }) => {
            const complaints = watch(page);
            const problems = [];
            const check = async (width) => {
                for (const problem of await layoutProblems(page)) {
                    problems.push(`${width}px: ${problem}`);
                }
            };

            // Opened afresh at the main widths, since some scripts look at the width once.
            for (const width of MAIN_WIDTHS) {
                await page.setViewportSize({ width, height: HEIGHT });
                expect(await open(page, path)).toBe(status);
                await check(width);
            }
            for (const width of SWEEP_WIDTHS) {
                await page.setViewportSize({ width, height: HEIGHT });
                await check(width);
            }

            expect.soft(complaints).toEqual([]);
            expect(sortFindings(path, problems, /sticks out|squeezed/)).toEqual({ fresh: [], mended: [] });
        });

        test('meets the automatic WCAG 2.2 AA rules in both themes', async ({ page }) => {
            const problems = [];
            const findings = async (width, theme, rules) => {
                await page.emulateMedia({ colorScheme: theme });
                await expect(page.locator('html')).toHaveAttribute('data-theme', theme);
                const { violations } = await rules(new AxeBuilder({ page })).analyze();
                for (const { id, help, nodes } of violations) {
                    problems.push(`${width}px, ${theme}: ${help} (${id}): ${nodes.slice(0, 3).map((node) => node.target.join(' ')).join('; ')}`);
                }
            };
            // The theme changes nothing but colours, so the second theme is asked only about those.
            const everyRule = (axe) => axe.withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']);
            const contrast = (axe) => axe.withRules(['color-contrast']);

            for (const [width, first, second] of [[375, 'light', 'dark'], [1280, 'dark', 'light']]) {
                await page.setViewportSize({ width, height: HEIGHT });
                await open(page, path);
                await findings(width, first, everyRule);
                await findings(width, second, contrast);
            }

            expect(sortFindings(path, problems, /color contrast/)).toEqual({ fresh: [], mended: [] });
        });
    });
}
