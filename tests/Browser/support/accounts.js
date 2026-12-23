/** The roles the tests act as, their accounts and how they sign in. */
import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { ACCOUNTS_FILE, FLOWS_URL, PAGES_URL, SIGN_INS } from '../site/paths.js';

/** Grower A added most of the hand-picked records; Grower B holds some of the same plants. */
export const EMAILS = {
    growerA: 'test-grower-a@example.test',
    growerB: 'test-grower-b@example.test',
    moderator: 'test-moderator@example.test',
    admin: 'test-admin@example.test',
    blocked: 'test-blocked@example.test',
};

/** Everyone who may look at the site. */
export const ROLES = ['visitor', 'growerA', 'growerB', 'moderator', 'admin'];

/** An account's password, from the list tools/test-env.php wrote. */
export function passwordOf(role) {
    const line = readFileSync(ACCOUNTS_FILE, 'utf8').split(/\r?\n/).find((text) => text.includes(EMAILS[role]));

    return line.split(EMAILS[role])[1].trim().split(/\s+/)[0];
}

/** The kept sign-in of a role on one of the sites, for Playwright's storageState; a visitor has none. */
export function signInOf(role, site = PAGES_URL) {
    return role === 'visitor' ? undefined : join(SIGN_INS, `${role}-${new URL(site).port}.json`);
}

export async function signIn(page, role, password = passwordOf(role)) {
    await page.goto('/sign-in');
    await page.getByLabel('Email').fill(EMAILS[role]);
    await page.getByLabel('Password').fill(password);
    await page.getByRole('main').getByRole('button', { name: 'Sign in' }).click();
}

/** A page of its own on the flow tests' site, signed in as the role; for tests in which several people take part. */
export async function signedInPage(browser, role) {
    const page = await browser.newPage({ baseURL: FLOWS_URL });
    await signIn(page, role);
    await page.waitForURL('/');

    return page;
}
