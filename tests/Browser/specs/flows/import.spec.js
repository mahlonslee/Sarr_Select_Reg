/** Importing a spreadsheet, from the file to the collection. */
import { expect, test } from '@playwright/test';
import { signedInPage } from '../../support/accounts.js';

const SHEET = [
    'My made-up plants,,,,',
    'Label,Bought from,Received,Bench,Comments',
    'Flow Import One,A made-up nursery,25/4/2024,A1,"Tall, late"',
    'Browser Test Beauty,A friend,2023,A2,',
    'Flow Import Two,,last spring,A3,',
    ',A made-up nursery,2024,A4,',
].join('\r\n');

test('an Admin imports a sheet: matches the columns, decides, and confirms', async ({ browser }) => {
    const page = await signedInPage(browser, 'admin');

    await test.step('choose the file', async () => {
        await page.goto('/my/collection');
        await page.getByRole('link', { name: 'Import a spreadsheet' }).click();
        await page.getByLabel('Spreadsheet').setInputFiles({ name: 'flow.csv', mimeType: 'text/csv', buffer: Buffer.from(SHEET) });
        await page.getByRole('button', { name: 'Next: match the columns' }).click();
        await expect(page.getByText('The headings were read from row 2')).toBeVisible();
    });

    await test.step('match the columns, after forgetting who reads the notes', async () => {
        await expect(page.getByLabel('Label')).toHaveValue('name');
        await expect(page.getByLabel('Bench')).toHaveValue('');
        await expect(page.getByLabel('A date written 3/4/2024 is')).toHaveValue('1');
        await page.getByLabel('Bench').selectOption({ label: 'Note' });
        await page.getByRole('button', { name: 'Next: check the rows' }).click();
        await expect(page).toHaveURL(/\/columns$/);
        await page.getByRole('radio', { name: /^Private/ }).check();
        await page.getByRole('button', { name: 'Next: check the rows' }).click();
        await expect(page.getByRole('heading', { name: 'Ready to import (2)' })).toBeVisible();
    });

    await test.step('add the plant the site has, and see what is left out', async () => {
        await expect(page.getByRole('heading', { name: 'For you to decide (1)' })).toBeVisible();
        await expect(page.getByRole('heading', { name: 'Cannot be imported (1)' })).toBeVisible();
        await expect(page.getByRole('main')).toContainText('it could not be read as a date');
        const choice = page.getByLabel(/^What to do with row 4, /);
        await expect(choice).toHaveValue('skip');
        await choice.selectOption({ index: 1 });
        await page.getByRole('button', { name: 'Next: confirm' }).click();
    });

    await test.step('confirm', async () => {
        await expect(page.getByRole('main')).toContainText('2 new plant records in your collection, and 1 plant of the registry added to your collection');
        await page.getByRole('button', { name: 'Import 3 plants' }).click();
        await expect(page).toHaveURL(/\/my\/collection$/);
        await expect(page.getByText(/^The import is done: 2 new plant records/)).toBeVisible();
        for (const name of ['Flow Import One', 'Flow Import Two', 'Browser Test Beauty']) {
            await expect(page.getByRole('main').getByText(name).first()).toBeVisible();
        }
    });
});
