/** Signs each role in once; the page tests and the comparison start from these sign-ins. */
import { expect, test as setup } from '@playwright/test';
import { BEFORE_URL, PAGES_URL } from '../site/paths.js';
import { EMAILS, signIn, signInOf } from '../support/accounts.js';

const sites = process.env.COMPARE === '1' ? [PAGES_URL, BEFORE_URL] : [PAGES_URL];

for (const site of sites) {
    setup.describe(site, () => {
        setup.use({ baseURL: site });

        for (const role of Object.keys(EMAILS).filter((name) => name !== 'blocked')) {
            setup(`sign in ${role}`, async ({ page }) => {
                await signIn(page, role);
                await expect(page.getByRole('button', { name: 'Sign out' })).toBeVisible();
                // Answers to a member's suggestions count as news in the menu until this page is opened.
                // Opened now, the menu is the same in every test, whichever runs first.
                await page.goto('/my/suggestions');
                await page.context().storageState({ path: signInOf(role, site) });
            });
        }
    });
}
