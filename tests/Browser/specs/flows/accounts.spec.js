/** Registering, being let in, signing in and out. */
import { expect, test } from '@playwright/test';
import { signIn, signedInPage } from '../../support/accounts.js';

const signInAs = async (page, email, password) => {
    await page.goto('/sign-in');
    await page.getByLabel('Email').fill(email);
    await page.getByLabel('Password').fill(password);
    await page.getByRole('main').getByRole('button', { name: 'Sign in' }).click();
};

test('a newcomer registers, waits, is approved by an Admin and signs in', async ({ page, browser }) => {
    const [name, email, password] = ['Flow Newcomer', 'flow-newcomer@example.test', 'pitcher-plant-bog'];

    await page.goto('/register');
    await page.getByLabel('Your name').fill(name);
    await page.getByLabel('Email').fill(email);
    await page.getByLabel('Password', { exact: true }).fill(password);
    await page.getByLabel('Password again').fill(password);
    await page.getByRole('button', { name: 'Create account' }).click();
    await expect(page.getByRole('heading', { name: 'Your account is waiting for approval' })).toBeVisible();

    await signInAs(page, email, password);
    await expect(page.getByRole('alert')).toContainText('waiting for a site Admin to approve it');

    const admin = await signedInPage(browser, 'admin');
    await admin.goto('/admin/users');
    await admin.getByRole('button', { name: `Approve ${name}`, exact: true }).click();
    await expect(admin.getByRole('button', { name: `Approve ${name}`, exact: true })).toHaveCount(0);

    await signInAs(page, email, password);
    await expect(page.getByText(`Welcome back, ${name}.`)).toBeVisible();
});

test('registering with a mistake keeps what was typed and says what is wrong', async ({ page }) => {
    await page.goto('/register');
    await page.getByLabel('Your name').fill('Flow Mistake');
    await page.getByLabel('Email').fill('flow-mistake@example.test');
    await page.getByLabel('Password', { exact: true }).fill('pitcher-plant-bog');
    await page.getByLabel('Password again').fill('pitcher-plant-fog');
    await page.getByRole('button', { name: 'Create account' }).click();

    await expect(page).toHaveURL(/\/register$/);
    await expect(page.locator('.form-field__error').first()).toBeVisible();
    await expect(page.getByLabel('Your name')).toHaveValue('Flow Mistake');
    await expect(page.getByLabel('Password', { exact: true })).toHaveValue('');
});

test('a wrong password and a blocked account are refused', async ({ page }) => {
    await signIn(page, 'growerB', 'not-the-password');
    await expect(page.getByRole('alert')).toContainText('do not match an account');
    await signIn(page, 'blocked');
    await expect(page.getByRole('alert')).toContainText('has been blocked');
});

test('signing out ends the visit', async ({ page }) => {
    await signIn(page, 'growerB');
    await expect(page.getByText('Welcome back, Test Grower B.')).toBeVisible();
    await page.getByText('Test Grower B', { exact: true }).first().click();
    await page.getByRole('button', { name: 'Sign out' }).click();
    await expect(page.getByText('You are signed out.')).toBeVisible();
    await page.goto('/my/collection');
    await expect(page).toHaveURL(/\/sign-in/);
});
