/** The records site/make-records.php made, by name: records().plant is 'SARR-000401'. */
import { readFileSync } from 'node:fs';
import { RECORDS_FILE } from '../site/paths.js';

/**
 * Fill in the names in an address: '/plants/{plant}' becomes '/plants/SARR-000401'.
 * Asked for inside a test, never while the tests are being listed: the records do
 * not exist until the test site has been built.
 */
export function address(pattern) {
    const records = JSON.parse(readFileSync(RECORDS_FILE, 'utf8'));

    return pattern.replace(/\{(\w+)\}/g, (_, name) => {
        if (!(name in records)) {
            throw new Error(`make-records.php made no record called "${name}".`);
        }
        return records[name];
    });
}
