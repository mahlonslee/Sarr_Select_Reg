/**
 * Problems of the site that were known when these tests were written, so that the
 * tests pass today and still fail for anything new. Each line names the pages, what
 * the test says there, and the problem in words.
 *
 * When one is mended, the tests that meet it fail with "no longer there": delete its
 * line, and from then on the tests keep it mended. Do not add a line to get past a
 * problem that a change of yours made.
 */
const KNOWN_PROBLEMS = [
    {
        pages: ['/plants/{unbrokenPlant}'],
        says: /^\d+px: (The page is \d+px wide|<dd> "Donau.* sticks out of <section\.card>)/,
        problem: 'F1: a name that is one very long word makes the plant\'s page wider than a phone (the Identity card\'s values do not break).',
    },
    {
        pages: ['/plants?q=Donaudampf'],
        says: /^\d+px: the table \.table--sort-select\.plant-list is \d+px wider than its box/,
        problem: 'F1: the same name makes the Plants list scroll sideways for everyone.',
    },
    {
        pages: ['/copies/{copy}', '/admin/lists/1'],
        says: /^\d+px, (light|dark): Elements must meet minimum color contrast .*(is-retired|reopen|reason)/,
        problem: 'F2: rows of ended clones and retired choices are faded to 60%, with their buttons, below 4.5 to 1 (docs/ACCESSIBILITY.md, Still open).',
    },
    {
        pages: ['/my/collection'],
        says: /^(768|820)px: the table \.list-blocks\.list-blocks--thumb is \d+px wider than its box/,
        problem: 'F3: My collection scrolls sideways on a tablet held upright.',
    },
    {
        pages: ['/'],
        says: /^(375|390)px: the Menu button is on a row of its own/,
        problem: 'F5: with the real letters of the header (Georgia), the site\'s name and "Menu" do not fit one row on a 375 or 390px phone.',
    },
    {
        pages: ['/my/suggestions'],
        says: /^\d+px: <td> ".*" is squeezed into \d+ lines/,
        problem: 'F4: the Note column is squeezed to a word a line from 701 to about 820px.',
    },
];

/**
 * Split what a test found on a page: `fresh` is what nobody knew of, and `mended`
 * names each known problem of that page and kind of finding that was not met.
 *
 * @param {string}   path  the page, as support/pages.js writes it
 * @param {string[]} found
 * @param {RegExp}   kind  which findings this test looks for, so a problem another test meets is not called mended
 */
export function sortFindings(path, found, kind) {
    const known = KNOWN_PROBLEMS.filter(({ pages, says }) => pages.includes(path) && kind.test(says.source));

    return {
        fresh: found.filter((finding) => !known.some(({ says }) => says.test(finding))),
        mended: known.filter(({ says }) => !found.some((finding) => says.test(finding)))
            .map(({ problem }) => `no longer there, delete it from support/known-problems.js: ${problem}`),
    };
}
