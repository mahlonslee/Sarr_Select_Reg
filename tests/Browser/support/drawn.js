/**
 * How a page is drawn: for everything on it that is drawn, where it stands and every
 * style the browser works out for it. Two pages drawn the same give the same record,
 * however their style sheets are written.
 *
 * The record comes from Chromium's own DOMSnapshot
 * (https://chromedevtools.github.io/devtools-protocol/tot/DOMSnapshot/): one call for
 * the whole page, with its texts, its ::before and ::after, and the inside of its boxes.
 */

/**
 * Styles that only follow from others: a wider column makes all its contents "differ"
 * in these. They are named only when nothing else explains the change.
 */
const FOLLOWS = /^(place|width|height|top|right|bottom|left|grid-template-(columns|rows)|margin-(left|right|top|bottom))$/;
/** The same again under another name (inline-size is width), worked out from the size, or copies of the text's colour the site never sets. */
const REPEATS = new RegExp([
    '(inline|block)-(size|start|end|color|style|width)', '^inset-', '(start|end)-(start|end)-radius', '^overflow-(inline|block)$',
    '(perspective|transform)-origin', '^(caret|column-rule|row-rule|text-emphasis|-webkit-text-fill|-webkit-text-stroke)-color$',
].join('|'));

const ELEMENT = 1;

const sessions = new WeakMap();

/** The page's own line to Chromium, opened once. */
async function sessionOf(page) {
    if (!sessions.has(page)) {
        sessions.set(page, await page.context().newCDPSession(page));
    }

    return sessions.get(page);
}

/** The styles to ask for: all this browser knows, without the repeats and the variables (what they colour is compared, not their names). */
async function styleNames(page) {
    const names = await page.evaluate(() => [...getComputedStyle(document.documentElement)]);

    return names.filter((name) => !name.startsWith('--') && !REPEATS.test(name));
}

/**
 * Record the page as it is drawn now.
 *
 * @returns {Promise<Map<string, {name: string, styles: object}>>} by a key that is the same on both pages
 */
export async function record(page) {
    const names = await styleNames(page);
    const session = await sessionOf(page);
    const { documents: [{ nodes, layout }], strings } = await session.send('DOMSnapshot.captureSnapshot', {
        computedStyles: names,
    });

    const origin = new URL(page.url()).origin;
    const texts = strings.map((string) => string.replaceAll(origin, ''));
    const text = (index) => texts[index] ?? '';
    const pseudo = new Map(nodes.pseudoType.index.map((node, index) => [node, `::${text(nodes.pseudoType.value[index])}`]));
    // A ::before that one page lacks must not shift the numbers of what comes after it.
    let number = 0;
    const keys = nodes.parentIndex.map((parent, node) => (pseudo.has(node) ? null : ++number));
    const keyOf = (node) => (pseudo.has(node) ? `${keyOf(nodes.parentIndex[node])}${pseudo.get(node)}` : `${keys[node] ?? ''}`);
    const tagOf = (node) => text(nodes.nodeName[node]).toLowerCase();
    const attributeOf = (node, wanted) => {
        const attributes = nodes.attributes[node] ?? [];
        const index = attributes.findIndex((name, position) => position % 2 === 0 && text(name) === wanted);
        return index < 0 ? null : text(attributes[index + 1]);
    };
    const nameOf = (node) => {
        if (pseudo.has(node)) {
            return nameOf(nodes.parentIndex[node]) + pseudo.get(node);
        }
        if (nodes.nodeType[node] !== ELEMENT) {
            return node < 0 || nodes.parentIndex[node] < 0 ? 'page' : `text in ${nameOf(nodes.parentIndex[node])}`;
        }
        return [tagOf(node), ...(attributeOf(node, 'class') ?? '').split(/\s+/).filter(Boolean)].join('.');
    };
    // The inside of a closed <details> is not drawn, but Chromium may still tell how it was drawn last.
    const isFolded = (node) => {
        const parent = nodes.parentIndex[node];
        return parent > 0 && ((tagOf(parent) === 'details' && attributeOf(parent, 'open') === null && tagOf(node) !== 'summary') || isFolded(parent));
    };

    const drawn = new Map();
    layout.nodeIndex.forEach((node, index) => {
        if (isFolded(node)) {
            return;
        }
        drawn.set(keyOf(node), {
            name: nameOf(node),
            styles: {
                place: layout.bounds[index].map((size) => Math.round(size * 10) / 10).join(' '),
                ...Object.fromEntries(layout.styles[index].map((value, style) => [names[style], text(value)])),
            },
        });
    });

    return drawn;
}

/**
 * What differs between two records, as sentences; none when the pages are drawn the same.
 *
 * @returns {string[]}
 */
export function differences(before, after) {
    const causes = new Map();
    const consequences = new Map();
    const note = (list, text) => list.set(text, (list.get(text) ?? 0) + 1);

    for (const [key, { name, styles }] of before) {
        const now = after.get(key);
        if (!now) {
            note(causes, `${name} is no longer drawn`);
            continue;
        }
        for (const [style, value] of Object.entries(styles)) {
            if (value !== now.styles[style]) {
                note(FOLLOWS.test(style) ? consequences : causes, `${name} { ${style}: ${value} } is now ${now.styles[style]}`);
            }
        }
    }
    for (const [key, { name }] of after) {
        if (!before.has(key)) {
            note(causes, `${name} is drawn and was not before`);
        }
    }

    return [...(causes.size > 0 ? causes : consequences)].map(([text, times]) => text + (times > 1 ? ` (${times} times)` : ''));
}

/** The selectors of the page's own style sheet that match nothing on it; states such as :hover are left out of the question. */
export async function unmetSelectors(page) {
    return page.evaluate(() => {
        const unmet = new Set();
        const visit = (rules) => {
            for (const rule of rules) {
                if (rule.selectorText) {
                    for (const selector of rule.selectorText.split(/,(?![^(]*\))/).map((text) => text.trim())) {
                        const always = selector.replace(/::?(hover|focus-visible|focus-within|focus|active|before|after|marker|-webkit-[\w-]+)\b/g, ':is(*)');
                        try {
                            if (!document.querySelector(always)) {
                                unmet.add(selector);
                            }
                        } catch {
                            unmet.add(selector);
                        }
                    }
                } else if (rule.cssRules) {
                    visit(rule.cssRules);
                }
            }
        };
        [...document.styleSheets].forEach((sheet) => visit(sheet.cssRules));
        return [...unmet];
    });
}
