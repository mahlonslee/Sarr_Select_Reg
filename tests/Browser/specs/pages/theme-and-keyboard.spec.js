/** The light and dark themes, the keyboard, and the site without JavaScript. */
import { expect, test } from '@playwright/test';
import { signInOf } from '../../support/accounts.js';
import { open } from '../../support/open-page.js';
import { HEIGHT } from '../../support/widths.js';

const theme = (page) => page.locator('html').getAttribute('data-theme');
/** How light the page's background is, 0 (black) to 255 (white). */
const lightness = (page) => page.locator('body').evaluate((body) => {
    const [red, green, blue] = getComputedStyle(body).backgroundColor.match(/\d+/g).map(Number);
    return (red + green + blue) / 3;
});

test('the theme follows the device until the visitor chooses, and then stays', async ({ page }) => {
    await page.emulateMedia({ colorScheme: 'dark' });
    await open(page, '/');
    expect(await lightness(page)).toBeLessThan(60);
    await page.emulateMedia({ colorScheme: 'light' });
    await expect.poll(() => theme(page)).toBe('light');
    expect(await lightness(page)).toBeGreaterThan(200);

    await page.getByRole('button', { name: 'Dark', exact: true }).click();
    expect(await theme(page)).toBe('dark');
    await open(page, '/plants');
    expect(await theme(page)).toBe('dark');
    await expect(page.getByRole('button', { name: 'Light', exact: true })).toBeVisible();
});

test('the first Tab shows "Skip to content", which moves to the page', async ({ page }) => {
    await open(page, '/plants');
    await page.keyboard.press('Tab');
    const skip = page.getByRole('link', { name: 'Skip to content' });
    await expect(skip).toBeFocused();
    expect((await skip.boundingBox()).y).toBeGreaterThanOrEqual(0);
    await page.keyboard.press('Enter');
    await expect(page.locator('main')).toBeFocused();
});

test('whatever the Tab key reaches is on the screen, with an outline', async ({ page }) => {
    for (const width of [375, 1280]) {
        await page.setViewportSize({ width, height: HEIGHT });
        await open(page, '/plants');
        for (let press = 1; press <= 25; press++) {
            await page.keyboard.press('Tab');
            const focused = await page.evaluate(() => {
                const element = document.activeElement;
                const rect = element.getBoundingClientRect();
                const style = getComputedStyle(element);
                return {
                    name: element.outerHTML.slice(0, 80),
                    isOnScreen: rect.width > 1 && rect.height > 1 && rect.right > 0 && rect.left < innerWidth && rect.bottom > 0 && rect.top < innerHeight,
                    outline: style.outlineStyle === 'none' ? 0 : parseFloat(style.outlineWidth),
                };
            });
            expect(focused.isOnScreen, `${width}px, Tab ${press}: ${focused.name} on the screen`).toBe(true);
            expect(focused.outline, `${width}px, Tab ${press}: outline of ${focused.name}`).toBeGreaterThanOrEqual(2);
        }
    }
});

test('a table that scrolls sideways can be scrolled with the keyboard', async ({ browser, baseURL }) => {
    const page = await browser.newPage({ baseURL, storageState: signInOf('admin'), viewport: { width: 375, height: HEIGHT } });
    await open(page, '/admin/change-log');
    const box = page.getByRole('group', { name: 'Table, scrolls sideways' }).first();
    await box.focus();
    await page.keyboard.press('ArrowRight');
    await expect.poll(() => box.evaluate((element) => element.scrollLeft)).toBeGreaterThan(0);
    await page.close();
});

test('search suggestions appear under the box, and open with the keyboard', async ({ page }) => {
    for (const width of [375, 1280]) {
        await page.setViewportSize({ width, height: HEIGHT });
        await open(page, '/plants');
        const box = page.getByRole('combobox', { name: 'Search plants' });
        await box.pressSequentially('Browser Test');
        const list = page.getByRole('listbox', { name: 'Suggestions' });
        await expect(list).toBeVisible();
        const [boxRect, listRect] = [await box.boundingBox(), await list.boundingBox()];
        expect(Math.abs(listRect.y - (boxRect.y + boxRect.height))).toBeLessThan(6);
        expect(listRect.x + listRect.width).toBeLessThanOrEqual(width);
        await page.keyboard.press('Escape');
        await expect(list).toBeHidden();
    }
    await page.getByRole('combobox', { name: 'Search plants' }).fill('Browser Test Beauty');
    await expect(page.getByRole('option').first()).toBeVisible();
    await page.keyboard.press('ArrowDown');
    await page.keyboard.press('Enter');
    await expect(page.getByRole('heading', { level: 1 })).toContainText('Browser Test Beauty');
});

test.describe('without JavaScript', () => {
    test.use({ javaScriptEnabled: false, viewport: { width: 375, height: HEIGHT } });

    test('a phone shows the menu and the filters, and searching works', async ({ page }) => {
        await open(page, '/plants');
        await expect(page.getByRole('navigation', { name: 'Main menu' })).toBeVisible();
        await expect(page.getByRole('button', { name: 'Menu' })).toBeHidden();
        await expect(page.getByLabel('Has this species in its makeup')).toBeVisible();
        await page.getByLabel('Search plants').fill('Browser Test Beauty');
        await page.keyboard.press('Enter');
        await expect(page.locator('.plant-list tbody tr')).toHaveCount(1);
    });
});
