/**
 * Problems of the site that are known and not mended yet, so that the tests pass today
 * and still fail for anything new. There are none now. A line has this shape:
 *
 *   {
 *       pages: ['/my/collection'],                      as support/pages.js writes them
 *       says: /^768px: the table .* wider than its box/, what the test says there
 *       problem: 'My collection scrolls sideways.',      in words
 *   },
 *
 * When one is mended, the tests that meet it fail with "no longer there": delete its
 * line, and from then on the tests keep it mended. Do not add a line to get past a
 * problem that a change of yours made.
 */
const KNOWN_PROBLEMS = [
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
