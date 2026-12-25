/** The path of a plant through the site: cross, Seed Cross, Growout, plant, notes and photos, stages, corrections. */
import { expect, test } from '@playwright/test';
import { signedInPage } from '../../support/accounts.js';
import { address } from '../../support/records.js';

test('a grower takes a cross to a plant, and a Moderator approves it as a Cultivar', async ({ browser }) => {
    const page = await signedInPage(browser, 'growerA');
    const heading = page.getByRole('heading', { level: 1 });

    await test.step('record the Directional Cross', async () => {
        await page.goto('/crosses/new');
        await page.getByLabel('Pod parent (seed parent)').fill('Flow Pod Parent');
        await page.getByLabel('Pollen parent', { exact: true }).fill('Flow Pollen Parent');

        // "Crossed back to" shows for a backcross with two parents only.
        const crossedBackTo = page.getByLabel('Crossed back to');
        await expect(crossedBackTo).toBeHidden();
        await page.getByLabel('Generation (optional)').selectOption('Backcross 1 (BC1)');
        await crossedBackTo.selectOption('Pollen parent');
        await page.getByRole('checkbox', { name: /^Self-pollinated/ }).check();
        await expect(crossedBackTo).toBeHidden();
        await page.getByRole('checkbox', { name: /^Self-pollinated/ }).uncheck();
        await expect(crossedBackTo).toHaveValue('pollen');
        await page.getByLabel('Pollen parent', { exact: true }).fill('Flow Pollen Parent');

        await page.getByRole('button', { name: 'Record cross' }).click();
        await expect(page.getByText(/^Recorded .*Flow Pod Parent/)).toBeVisible();
        await expect(heading).toHaveText(/^DC-\d+$/);
        await expect(page.getByText('Backcross (BC1) to Flow Pollen Parent')).toBeVisible();
    });

    await test.step('add the Seed Cross', async () => {
        await page.getByRole('link', { name: 'Add a Seed Cross' }).click();
        await page.getByLabel('Year').first().fill('2024');
        await page.getByLabel('Seeds harvested').fill('120');
        await page.getByRole('button', { name: 'Add seed cross' }).click();
        await expect(page.getByText(/^Added .* under /)).toBeVisible();
        await expect(page.getByRole('main')).toContainText('120');
    });

    await test.step('add the Growout, after a mistake in it', async () => {
        await page.getByRole('link', { name: 'Add a Growout' }).click();
        await page.getByLabel('Year').first().fill('2025');
        await page.getByLabel('Seeds sown').fill('40');
        await page.getByLabel('Germinated').fill('50');
        await page.getByRole('button', { name: 'Add growout' }).click();
        await expect(page.locator('.form-field__error')).toHaveCount(1);
        await expect(page.getByLabel('Seeds sown')).toHaveValue('40');
        await page.getByLabel('Germinated').fill('30');
        await page.getByRole('button', { name: 'Add growout' }).click();
        await expect(page.getByText(/^Added .* under /)).toBeVisible();
    });

    await test.step('pick out a plant', async () => {
        await page.getByRole('link', { name: 'Pick out a plant' }).click();
        await page.getByLabel('Clone name', { exact: true }).fill('Flow Seedling');
        await page.getByRole('button', { name: 'Add plant' }).click();
        await expect(page.getByText(/^Added .*, picked out of /)).toBeVisible();
        await expect(heading).toContainText('Flow Seedling');
        // The plant is of its cross's generation.
        await expect(page.getByText('Backcross (BC1) to Flow Pollen Parent')).toBeVisible();
    });
    const plantUrl = page.url();

    await test.step('mark it as a Candidate, then a Select, and ask for Cultivar', async () => {
        await page.getByLabel('Note (required)').fill('The darkest veining of the batch.');
        await page.getByRole('button', { name: 'Mark as Candidate' }).click();
        await expect(page.getByText(/ is now: Candidate\.$/)).toBeVisible();
        await page.getByLabel('Move to').selectOption('Select');
        await page.getByLabel('Note (required)').fill('It kept its colour for two seasons.');
        await page.getByRole('button', { name: 'Change the stage' }).click();
        await expect(page.getByText(/ is now: Select\.$/)).toBeVisible();
        await page.getByRole('link', { name: 'Ask for Cultivar' }).click();
        await page.getByLabel(/^Why should this plant be a Cultivar/).fill('Three growers report the same colour.');
        await page.getByRole('button', { name: 'Ask for Cultivar' }).click();
        await expect(page.getByText(/to become a Cultivar is open for review\./)).toBeVisible();
    });

    await test.step('a Moderator reads the request and approves it', async () => {
        const moderator = await signedInPage(browser, 'moderator');
        await moderator.goto(plantUrl);
        await moderator.getByRole('link', { name: /^Read request/ }).click();
        await moderator.getByRole('radio', { name: /^Approve/ }).check();
        await moderator.getByLabel('Note (required)').fill('Well documented.');
        await moderator.getByRole('button', { name: 'Record the decision' }).click();
        await expect(moderator.getByText(/is approved\. .* is now: Cultivar\./)).toBeVisible();
    });

    await page.goto(plantUrl);
    await expect(page.getByRole('main').locator('.stage-pill').first()).toContainText('Cultivar');
});

test('a grower adds a note and a photo to their plant', async ({ browser }) => {
    const page = await signedInPage(browser, 'growerA');

    await page.goto(address('/copies/{copy}/reports/new'));
    await page.getByLabel('Note', { exact: true }).fill('Flow note: three new pitchers.');
    await page.getByRole('button', { name: 'Add', exact: true }).click();
    await expect(page.getByText('Flow note: three new pitchers.')).toBeVisible();

    // Any picture will do: this one is of the page itself.
    await page.goto(address('/copies/{copy}/photos/new'));
    await page.getByLabel('Photos', { exact: true }).setInputFiles({ name: 'flow.png', mimeType: 'image/png', buffer: await page.screenshot() });
    await page.getByLabel('Caption (optional)').fill('Flow photo');
    await page.getByRole('button', { name: 'Add photos' }).click();
    await expect(page.getByText('Added the photo.')).toBeVisible();
});

test('a member suggests a correction, and the member who added the record declines it', async ({ browser }) => {
    const member = await signedInPage(browser, 'growerB');
    await member.goto(address('/corrections/new?kind=plant&id={plantId}'));
    await member.getByLabel('Which field is wrong (required)').selectOption({ index: 1 });
    await member.getByLabel('What it should say (required)').fill('Flow correction');
    await member.getByLabel('Why (required)').fill('The label says so.');
    await member.getByRole('button', { name: 'Send the suggestion' }).click();
    await expect(member.getByText(/^Your suggestion about .* is sent\./)).toBeVisible();

    const adder = await signedInPage(browser, 'growerA');
    await adder.goto(member.url());
    await adder.getByLabel('Note (required)').fill('The label was misread.');
    await adder.getByRole('button', { name: 'Decline' }).click();

    await member.reload();
    await expect(member.getByRole('main')).toContainText('The label was misread.');
});
