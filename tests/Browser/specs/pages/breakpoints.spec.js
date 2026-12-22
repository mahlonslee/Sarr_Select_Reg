/**
 * What each width is meant to look like. The style sheet changes the layout at 500,
 * 700, 767 and 980 px (site.css, section 6); each test here states one of those
 * changes, on both sides of the width where it happens.
 *
 * Everything is measured on the page as drawn, never read from the style sheet, so
 * the rules may be moved, merged or rewritten freely as long as the page stays the same.
 */
import { expect, test } from '@playwright/test';
import { signInOf } from '../../support/accounts.js';
import { sortFindings } from '../../support/known-problems.js';
import { open } from '../../support/open-page.js';
import { HEIGHT } from '../../support/widths.js';

const at = async (page, width) => page.setViewportSize({ width, height: HEIGHT });
/** How many boxes stand side by side in the first row of a list, grid or line. */
const inFirstRow = (locator) => locator.evaluateAll((boxes) => {
    const tops = boxes.map((box) => box.getBoundingClientRect()).filter((rect) => rect.width > 0).map((rect) => Math.round(rect.top));
    return tops.filter((top) => Math.abs(top - tops[0]) < 5).length;
});

test.describe('the header', () => {
    test.use({ storageState: signInOf('admin') });

    test('is one row with a Menu button up to 700px', async ({ page }) => {
        const found = [];
        for (const width of [320, 360, 375, 390, 412, 500, 700]) {
            await at(page, width);
            await open(page, '/');
            await expect(page.getByRole('button', { name: 'Menu' })).toBeVisible();
            await expect(page.getByRole('navigation', { name: 'Main menu' })).toBeHidden();
            await expect(page.getByRole('button', { name: 'Sign out' })).toBeHidden();
            const name = await page.locator('.site-header__brand').boundingBox();
            const button = await page.getByRole('button', { name: 'Menu' }).boundingBox();
            if (button.y >= name.y + name.height) {
                found.push(`${width}px: the Menu button is on a row of its own`);
            }
            if (width >= 360 && name.height > 40) { // at 320px the site's name takes two lines, beside the button
                found.push(`${width}px: the site's name beside the Menu button takes two lines`);
            }
        }
        expect(sortFindings('/', found, /Menu button/)).toEqual({ fresh: [], mended: [] });
    });

    test('the Menu button opens the tools and a menu of one item a line, and closes them', async ({ page }) => {
        await at(page, 375);
        await open(page, '/');
        const menu = page.getByRole('navigation', { name: 'Main menu' });
        const button = page.getByRole('button', { name: 'Menu' });
        await button.click();
        await expect(button).toHaveAttribute('aria-expanded', 'true');
        await expect(menu).toBeVisible();
        await expect(page.getByRole('button', { name: 'Sign out' })).toBeVisible();
        expect(await inFirstRow(menu.getByRole('link'))).toBe(1);
        await button.click();
        await expect(menu).toBeHidden();
    });

    test('shows everything from 701px, the menu on one line from 768px', async ({ page }) => {
        for (const width of [701, 768, 1024, 1280]) {
            await at(page, width);
            await open(page, '/');
            await expect(page.getByRole('button', { name: 'Menu' })).toBeHidden();
            await expect(page.getByRole('button', { name: 'Sign out' })).toBeVisible();
            const links = page.getByRole('navigation', { name: 'Main menu' }).getByRole('link');
            if (width >= 768) { // an Admin's eight items take two lines just above 700px
                expect(await inFirstRow(links), `at ${width}px`).toBe(await links.count());
            }
        }
    });

    test('the member\'s own menu opens inside the window, on a phone and on a desktop', async ({ page }) => {
        for (const width of [320, 375, 701, 1280]) {
            await at(page, width);
            await open(page, '/');
            if (width <= 700) {
                await page.getByRole('button', { name: 'Menu' }).click();
            }
            await page.locator('.account-menu__name').click();
            const box = await page.locator('.account-menu__list').boundingBox();
            expect(box.x, `at ${width}px`).toBeGreaterThanOrEqual(0);
            expect(box.x + box.width, `at ${width}px`).toBeLessThanOrEqual(width);
            await page.keyboard.press('Escape');
            await expect(page.locator('.account-menu__list')).toBeHidden();
        }
    });

    test('the Admin menu scrolls in one line on a phone and wraps from 701px', async ({ page }) => {
        const links = page.locator('.sub-nav__link');
        await at(page, 375);
        await open(page, '/admin');
        expect(await inFirstRow(links)).toBe(await links.count());
        expect(await page.locator('.sub-nav').evaluate((bar) => bar.scrollWidth > bar.clientWidth)).toBe(true);
        await at(page, 1024);
        expect(await inFirstRow(links)).toBe(await links.count());
        expect(await page.locator('.sub-nav').evaluate((bar) => bar.scrollWidth > bar.clientWidth)).toBe(false);
    });
});

test.describe('the Admin pages\' menu', () => {
    test.use({ storageState: signInOf('admin') });

    test('shows the page the Admin is on, on a phone too', async ({ page }) => {
        await at(page, 375);
        for (const path of ['/admin', '/admin/variety-matches', '/admin/settings']) {
            await open(page, path);
            const bar = await page.locator('.sub-nav').boundingBox();
            const link = await page.locator('.sub-nav__link.is-current').boundingBox();
            expect(link.x, path).toBeGreaterThanOrEqual(bar.x - 1);
            expect(link.x + link.width, path).toBeLessThanOrEqual(bar.x + bar.width + 1);
            expect(await page.evaluate(() => window.scrollY), path).toBe(0);
        }
    });
});

/** Lists that become one block a row up to 767px, and are tables from 768px. */
const LISTS = [
    { path: '/plants', role: 'visitor', table: '.plant-list', sortBox: true },
    { path: '/crosses', role: 'visitor', table: '.cross-list', sortBox: true },
    { path: '/growers', role: 'visitor', table: '.list-blocks', sortBox: true },
    { path: '/my/collection', role: 'growerA', table: '.list-blocks', sortBox: false },
    { path: '/my/suggestions', role: 'growerA', table: '.suggestion-list', sortBox: false },
    { path: '/my/requests', role: 'growerB', table: '.list-blocks', sortBox: false },
    { path: '/reviews', role: 'moderator', table: '.list-blocks', sortBox: false },
    { path: '/crosses/{cross}', role: 'visitor', table: '.list-blocks', sortBox: false },
    { path: '/seed-crosses/{seedCross}', role: 'visitor', table: '.list-blocks', sortBox: false },
    { path: '/growouts/{growout}', role: 'visitor', table: '.list-blocks', sortBox: false },
];

for (const { path, role, table, sortBox } of LISTS) {
    test.describe(`the list on ${path}`, () => {
        test.use({ storageState: signInOf(role) });

        test('is blocks up to 767px and a table from 768px', async ({ page }) => {
            const row = page.locator(`${table} tbody tr`).first();
            const cells = row.locator('td:visible');
            for (const width of [375, 700, 701, 767]) {
                await at(page, width);
                await open(page, path);
                expect(await row.evaluate((element) => getComputedStyle(element).display), `at ${width}px`).not.toBe('table-row');
                // The heading row is read out but not seen.
                expect(await page.locator(`${table} thead`).first().evaluate((head) => head.getBoundingClientRect().height), `at ${width}px`).toBeLessThan(60);
                await expect(page.getByLabel('Sort by')).toBeVisible({ visible: sortBox });
            }
            for (const width of [768, 1280]) {
                await at(page, width);
                await open(page, path);
                expect(await row.evaluate((element) => getComputedStyle(element).display), `at ${width}px`).toBe('table-row');
                expect(await inFirstRow(cells.locator('xpath=.')), `at ${width}px`).toBe(await cells.count());
                await expect(page.getByLabel('Sort by')).toBeHidden();
            }
        });
    });
}

/** Pages whose tables fit their box at every width, so nobody has to scroll sideways to read them. */
const TABLES_THAT_FIT = [
    ...LISTS,
    { path: '/my/collection', role: 'growerB' },
    { path: '/my/suggestions', role: 'growerB' },
    { path: '/', role: 'visitor' },
    { path: '/plants/{plant}', role: 'admin' },
    { path: '/plants?q=Donaudampf', role: 'visitor' },
    { path: '/copies/{copy}', role: 'growerA' },
];

for (const { path, role } of TABLES_THAT_FIT) {
    test.describe(`the tables on ${path} as ${role}`, () => {
        test.use({ storageState: signInOf(role) });

        test('never scroll sideways', async ({ page }) => {
            const found = [];
            await open(page, path);
            for (const width of [320, 375, 500, 700, 701, 767, 768, 820, 980, 981, 1024, 1280]) {
                await at(page, width);
                found.push(...await page.locator('.table-scroll').evaluateAll((boxes, screen) => boxes
                    .filter((box) => box.scrollWidth > box.clientWidth)
                    .map((box) => {
                        const names = [...box.querySelector('table').classList].filter((name) => name !== 'table').map((name) => '.' + name).join('');
                        return `${screen}px: the table ${names} is ${box.scrollWidth - box.clientWidth}px wider than its box`;
                    }), width));
            }
            expect(sortFindings(path, found, /wider than its box/)).toEqual({ fresh: [], mended: [] });
        });
    });
}

test('the Plants and Crosses lists leave out their lesser columns from 701 to 980px', async ({ page }) => {
    for (const [path, headings] of [['/plants', ['From', 'Added']], ['/crosses', ['Added by', 'Added']]]) {
        await open(page, path);
        for (const heading of headings) {
            const column = page.locator('main table').first().locator('th', { hasText: new RegExp(`^\\s*${heading}\\W*$`) });
            for (const [width, isShown] of [[768, false], [980, false], [981, true], [1280, true]]) {
                await at(page, width);
                await expect(column, `"${heading}" on ${path} at ${width}px`).toBeVisible({ visible: isShown });
            }
        }
    }
});

test('a list leaves out its photo column when no row has a photo', async ({ page }) => {
    for (const [path, table] of [['/plants', '.plant-list'], ['/crosses', '.cross-list']]) {
        await open(page, path);
        const list = page.locator(table);
        const photoCell = list.locator('td.table__thumb').first();
        const title = list.locator('tbody a').first();
        await at(page, 1280);
        await expect(photoCell).toBeVisible();
        await list.evaluate((element) => element.querySelectorAll('.table__thumb .list-thumb').forEach((photo) => photo.remove()));
        await expect(photoCell).toBeHidden();
        await expect(list.locator('th.table__thumb')).toBeHidden();
        await at(page, 375);
        const left = (await list.boundingBox()).x;
        expect(Math.round((await title.boundingBox()).x - left), `the title's distance from the edge on ${path}`).toBe(0);
    }
});

test('the makeup bar is as wide as its card', async ({ page }) => {
    await open(page, '/plants/{plant}');
    // Alone in its row, as on a plant with no traits recorded.
    await page.locator('.card-pair > .card:not(:has(.makeup-bar))').evaluateAll((cards) => cards.forEach((card) => card.remove()));
    for (const width of [375, 1280]) {
        await at(page, width);
        const bar = await page.locator('.makeup-bar').boundingBox();
        const line = await page.locator('.makeup-line').boundingBox();
        expect(Math.round(bar.width), `at ${width}px`).toBe(Math.round(line.width));
    }
});

test('the Plants filters stand in four columns, and one under another up to 700px', async ({ page }) => {
    const boxes = page.locator('.plant-filters__line').first().locator('input:visible, select:visible');
    const more = page.getByText('More filters');
    await at(page, 1280);
    await open(page, '/plants');
    expect(await inFirstRow(boxes)).toBe(3);
    await expect(more).toBeHidden();
    await expect(page.getByLabel('Has this species in its makeup')).toBeVisible();
    await expect(page.getByRole('main').getByRole('button', { name: 'Search' })).toHaveCount(1);

    await at(page, 375);
    await open(page, '/plants');
    expect(await inFirstRow(boxes)).toBe(1);
    await expect(page.getByLabel('Has this species in its makeup')).toBeHidden();
    await expect(page.getByRole('main').getByRole('button', { name: 'Search' })).toHaveCount(1);
    await more.click();
    await expect(page.getByLabel('Has this species in its makeup')).toBeVisible();
});

test('a plant\'s page puts its parts side by side when there is room', async ({ page }) => {
    const header = page.locator('.plant-header');
    const photoIsBeside = async () => {
        const photo = await header.locator('.plant-header__photo').boundingBox();
        const text = await header.locator('.plant-header__text').boundingBox();
        return text.x >= photo.x + photo.width && text.y < photo.y + photo.height;
    };
    const fact = page.locator('.facts').first();
    const wordsAreBeside = async () => {
        const label = await fact.locator('dt').first().boundingBox();
        const value = await fact.locator('dd').first().boundingBox();
        return value.x >= label.x + label.width;
    };
    await open(page, '/plants/{plant}');

    // [width, photo beside the name, facts beside their labels, Makeup and Traits side by side, photos in a row]
    for (const [width, photoBeside, factsBeside, cards, photos] of [
        [375, false, false, 1, 2], [500, false, false, 1, 2], [501, true, false, 1, 2], [700, true, false, 1, 3],
        [701, true, true, 1, 3], [820, true, true, 2, 4], [1280, true, true, 2, 6],
    ]) {
        await at(page, width);
        expect(await photoIsBeside(), `photo beside the name at ${width}px`).toBe(photoBeside);
        expect(await wordsAreBeside(), `facts beside their labels at ${width}px`).toBe(factsBeside);
        expect(await inFirstRow(page.locator('.card-pair > .card')), `cards side by side at ${width}px`).toBe(cards);
        expect(await inFirstRow(page.locator('.photo-strip:not(.photo-strip--row)').first().locator('> li')), `photos in a row at ${width}px`).toBe(photos);
    }
});

test('a report\'s photos stay in one row that scrolls', async ({ page }) => {
    await at(page, 375);
    await open(page, '/copies/{copy}');
    const strip = page.locator('.photo-strip--row').first();
    expect(await inFirstRow(strip.locator('> li'))).toBe(await strip.locator('> li').count());
    expect(await strip.evaluate((row) => row.scrollWidth > row.clientWidth)).toBe(true);
});

test('Home shows six plants and "Show more" on a phone, and all of them from 701px', async ({ page }) => {
    const plants = page.locator('.home-plants > li:visible');
    const showMore = page.locator('.home-plants__show-more');
    await open(page, '/');
    await at(page, 700);
    const onPhone = await plants.count();
    await expect(showMore).toBeVisible();
    await at(page, 701);
    expect(await plants.count()).toBeGreaterThan(onPhone);
    await expect(showMore).toBeHidden();
});

test.describe('the plant form', () => {
    test.use({ storageState: signInOf('growerA') });

    test('lines up its share rows: three columns, or the variety underneath up to 700px', async ({ page }) => {
        await open(page, '/plants/{plant}/edit');
        const row = page.locator('.makeup-row').first();
        const bottomOf = async (part) => {
            const box = await row.locator(`.makeup-row__${part} select, .makeup-row__${part} input`).boundingBox();
            return Math.round(box.y + box.height);
        };
        await at(page, 1280);
        expect(await bottomOf('variety')).toBe(await bottomOf('species'));
        const shares = await page.locator('.makeup-row__percent input').evaluateAll((boxes) => boxes.map((box) => Math.round(box.getBoundingClientRect().left)));
        expect(new Set(shares).size, 'left edges of the Share boxes').toBe(1);
        await at(page, 700);
        expect(await bottomOf('percent')).toBe(await bottomOf('species'));
        expect(await bottomOf('variety')).toBeGreaterThan(await bottomOf('species'));
    });
});

test('the page keeps its width, and narrows its margins up to 500px', async ({ page }) => {
    await open(page, '/about');
    const card = page.locator('main .card').first();
    // [width, left edge of a card, padding inside it]
    for (const [width, left, padding] of [[375, 12, 16], [500, 12, 16], [501, 20, 24], [1024, 20, 24], [1440, 190, 24]]) {
        await at(page, width);
        const box = await card.boundingBox();
        expect(Math.round(box.x), `left edge at ${width}px`).toBe(left);
        expect(await card.evaluate((element) => parseFloat(getComputedStyle(element).paddingLeft)), `padding at ${width}px`).toBe(padding);
    }
});
