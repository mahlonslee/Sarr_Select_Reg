/** Opening a page and noticing everything the browser complains about while it is open. */
import { address } from './records.js';

/**
 * Start listening. Returns the list the complaints are added to: errors in scripts,
 * messages in the browser's console (a broken Content-Security-Policy rule is one),
 * and files that did not arrive.
 */
export function watch(page) {
    const complaints = [];
    page.on('pageerror', (error) => complaints.push(`Script error: ${error.message}`));
    page.on('console', (message) => {
        // A page that is meant to answer 403, 404 or 410 is reported here too; the tests check the status themselves.
        if (['error', 'warning'].includes(message.type()) && !/status of 4(03|04|10)/.test(message.text())) {
            complaints.push(`Console: ${message.text()}`);
        }
    });
    page.on('requestfailed', (request) => complaints.push(`Not loaded: ${request.url()} (${request.failure()?.errorText})`));
    page.on('response', (response) => {
        if (response.status() >= 400 && response.request().resourceType() !== 'document') {
            complaints.push(`${response.status()} for ${response.url()}`);
        }
    });

    return complaints;
}

/** Open an address of support/pages.js and wait until its pictures and letters are in. Returns the status. */
export async function open(page, path) {
    const response = await page.goto(address(path), { waitUntil: 'load' });
    await page.evaluate(() => document.fonts.ready.then(() => true));

    return response.status();
}
