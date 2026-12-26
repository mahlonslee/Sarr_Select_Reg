/**
 * Pages that some may not open (the third part of each line of support/pages.js): a
 * visitor is sent to the sign-in page and back afterwards, a member is told "Not allowed".
 */
import { expect, test } from '@playwright/test';
import { ROLES, signInOf } from '../../support/accounts.js';
import { open } from '../../support/open-page.js';
import { PAGES } from '../../support/pages.js';

for (const role of ROLES) {
    const refused = PAGES.filter((page) => page.refused.includes(role)).map((page) => page.path);
    if (refused.length === 0) {
        continue;
    }
    test.describe(`as ${role}`, () => {
        test.use({ storageState: signInOf(role) });

        test(`${refused.length} pages are refused`, async ({ page }) => {
            for (const path of refused) {
                const status = await open(page, path);
                if (role === 'visitor') {
                    await expect.soft(page.getByRole('heading', { level: 1 }), path).toHaveText('Sign in');
                } else {
                    expect.soft(status, path).toBe(403);
                    await expect.soft(page.getByRole('navigation', { name: 'Main menu' }), path).toBeVisible();
                }
            }
        });
    });
}

const MENUS = {
    visitor: ['Home', 'Crosses', 'Plants', 'Cultivars', 'Classification', 'Growers', 'About'],
    growerA: ['Home', 'Crosses', 'Plants', 'Cultivars', 'Classification', 'Growers', 'About'],
    moderator: ['Home', 'Crosses', 'Plants', 'Cultivars', 'Classification', 'Growers', 'Reviews', 'About'],
    admin: ['Home', 'Crosses', 'Plants', 'Cultivars', 'Classification', 'Growers', 'Reviews', 'About', 'Admin'],
};

for (const [role, items] of Object.entries(MENUS)) {
    test.describe(`the menu of ${role}`, () => {
        test.use({ storageState: signInOf(role) });

        test('holds only what they may open', async ({ page }) => {
            await open(page, '/');
            const labels = await page.getByRole('navigation', { name: 'Main menu' }).getByRole('link').allInnerTexts();
            // A count of what is waiting may follow the words, as in "Reviews (3)".
            expect(labels.map((label) => label.replace(/\s*\(.*\)$/, ''))).toEqual(items);
        });
    });
}
