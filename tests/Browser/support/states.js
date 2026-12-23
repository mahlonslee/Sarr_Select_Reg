/**
 * What the comparison looks at besides the pages as they open: menus, suggestions,
 * messages, and what other settings of the browser change. Each `act` is done on both
 * sites, so it must leave the records alone. Folded parts (<details>) and :hover need
 * no line here; the comparison opens and points at everything on every page.
 */
import { expect } from '@playwright/test';
import { signIn } from './accounts.js';

const PHONE = [375, 500, 501, 700];

/** Send the page's main form as it stands, past the browser's own checks, so the server's messages show. */
const sendEmpty = (button) => async (page) => {
    await page.locator('main form').evaluateAll((forms) => forms.forEach((form) => { form.noValidate = true; }));
    await page.getByRole('main').getByRole('button', { name: button, exact: true }).click();
    await expect(page.locator('.flash--error, .form-field__error').first()).toBeVisible();
};

const asItOpens = async () => {};

const suggest = async (page) => {
    await page.getByRole('combobox', { name: 'Search plants' }).pressSequentially('Browser Test');
    await expect(page.getByRole('option').first()).toBeVisible();
    await page.keyboard.press('ArrowDown');
};

/** The species a makeup bar can show, each with a colour of its own; the plants of the tests have only some. */
const MAKEUP_PARTS = [
    'alata', 'flava', 'leucophylla', 'minor', 'psittacina', 'purpurea', 'purpurea_purpurea', 'purpurea_venosa', 'purpurea_montana',
    'purpurea_rosea', 'rubra', 'rubra_jonesii', 'alabamensis', 'rubra_alabamensis', 'oreophila', 'other',
];
const showEverySpecies = (page) => page.locator('.makeup-bar__part').first().evaluate((part, keys) => {
    part.parentElement.append(...keys.map((key) => {
        const another = part.cloneNode(true);
        another.setAttribute('class', `makeup-bar__part makeup-bar__part--${key}`);
        return another;
    }));
}, MAKEUP_PARTS);

const choosePhoto = async (page) => {
    const photo = { name: 'photo.png', mimeType: 'image/png', buffer: await page.screenshot() };
    await page.getByLabel('Photos', { exact: true }).setInputFiles([photo, { ...photo, name: 'second.png' }]);
    await expect(page.locator('[data-photo-dates] li')).toHaveCount(2);
};

export const STATES = [
    { name: 'the phone menu, open, as admin', path: '/', role: 'admin', widths: PHONE, act: (page) => page.getByRole('button', { name: 'Menu' }).click() },
    { name: 'the phone menu, open, as visitor', path: '/plants', role: 'visitor', widths: PHONE, act: (page) => page.getByRole('button', { name: 'Menu' }).click() },
    { name: 'search suggestions', path: '/plants', role: 'visitor', act: suggest },
    { name: 'the first Tab: Skip to content', path: '/plants', role: 'visitor', act: (page) => page.keyboard.press('Tab') },
    { name: 'refused sign-in', path: '/sign-in', role: 'visitor', act: sendEmpty('Sign in') },
    { name: 'refused registration', path: '/register', role: 'visitor', act: sendEmpty('Create account') },
    { name: 'refused cross', path: '/crosses/new', role: 'growerA', act: sendEmpty('Record cross') },
    { name: 'refused Growout', path: '/seed-crosses/{seedCross}/growouts/new', role: 'growerB', act: sendEmpty('Add growout') },
    { name: 'refused note', path: '/copies/{copy}/reports/new', role: 'growerA', act: sendEmpty('Add') },
    { name: 'just signed in', path: '/about', role: 'visitor', act: (page) => signIn(page, 'growerB') },
    { name: 'editing a plant after a suggestion', path: '/plants/{plant}/edit?suggestion={suggestion}', role: 'growerA', act: asItOpens },
    { name: 'a makeup that is not 100%', path: '/plants/new', role: 'growerA', act: (page) => page.locator('[data-makeup-share]').first().fill('30') },
    { name: 'every species in a makeup bar', path: '/plants/{plant}', role: 'visitor', act: showEverySpecies, widths: [375, 1280] },
    { name: 'photos chosen, not sent yet', path: '/copies/{copy}/photos/new', role: 'growerA', act: choosePhoto },
    { name: 'Seed Crosses found by their number', path: '/crosses?q=SC-4', role: 'visitor', act: asItOpens },
    ...['/', '/plants', '/plants/{plant}', '/plants/new'].map((path) => ({
        name: `${path} without JavaScript`, path, role: path === '/plants/new' ? 'growerA' : 'visitor',
        settings: { javaScriptEnabled: false }, act: asItOpens,
    })),
    { name: '/plants/{plant} with less motion', path: '/plants/{plant}', role: 'growerA', settings: { reducedMotion: 'reduce' }, act: asItOpens, widths: [375, 1280] },
    { name: '/plants/{plant} in high contrast', path: '/plants/{plant}', role: 'growerA', settings: { forcedColors: 'active' }, act: asItOpens, widths: [375, 1280] },
];
