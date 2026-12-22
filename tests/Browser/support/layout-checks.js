/**
 * What is wrong with the layout of the open page, as a list of sentences; an empty
 * list means nothing was found.
 *
 * These checks know nothing about any one page. They measure what the browser drew
 * and look for what is wrong on every page: things too wide for the screen, text
 * outside its box or cut off, text drawn over other text, columns squeezed to a few
 * letters. What a page should look like at a width is in specs/pages/breakpoints.spec.js.
 *
 * findLayoutProblems() runs inside the page, so it can use nothing from outside itself.
 */
export async function layoutProblems(page) {
    return page.evaluate(findLayoutProblems);
}

function findLayoutProblems() {
    const SLACK = 1.5; // px: rounding, and letters that lean out of their box
    const problems = [];
    const screenWidth = document.documentElement.clientWidth;

    /** A short name for an element, close to its CSS selector, with a few of its words. */
    const nameOf = (element) => {
        const classes = [...element.classList].slice(0, 3).map((name) => '.' + name).join('');
        const words = element.textContent.trim().replace(/\s+/g, ' ').slice(0, 40);
        return `<${element.tagName.toLowerCase()}${element.id ? '#' + element.id : ''}${classes}>${words ? ` "${words}"` : ''}`;
    };
    /** Words kept for screen readers only: .visually-hidden, or a table heading cut to nothing on a phone. */
    const isHiddenText = (element) => {
        for (let box = element; box; box = box.parentElement) {
            if (box.matches('.skip-link') || getComputedStyle(box).clip === 'rect(0px, 0px, 0px, 0px)') {
                return true;
            }
        }
        return false;
    };
    const isVisible = (element) => element.checkVisibility({ visibilityProperty: true, opacityProperty: true });
    const scrollsSideways = (element) => ['auto', 'scroll'].includes(getComputedStyle(element).overflowX);
    /** The nearest box around the element that scrolls or cuts off what does not fit. */
    const clipperOf = (element) => {
        for (let box = element; box && box !== document.body; box = box.parentElement) {
            if (getComputedStyle(box).overflowX !== 'visible') {
                return box;
            }
        }
        return null;
    };

    /** Every line of text on the page: its element, its rectangle and its words. */
    const lines = [];
    const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
    while (walker.nextNode()) {
        const node = walker.currentNode;
        const element = node.parentElement;
        if (node.data.trim() === '' || element.closest('script, style, option, template') || isHiddenText(element) || !isVisible(element)) {
            continue;
        }
        const range = document.createRange();
        range.selectNodeContents(node);
        for (const rect of range.getClientRects()) {
            if (rect.width > 1 && rect.height > 1) {
                lines.push({ element, rect });
            }
        }
    }

    // 1. The page is wider than the screen, so a phone would scroll or zoom out.
    if (document.documentElement.scrollWidth > screenWidth) {
        const widest = [...document.body.querySelectorAll('*')]
            .filter((element) => {
                const clipper = clipperOf(element.parentElement);
                return !clipper && element.getBoundingClientRect().right > screenWidth + SLACK;
            })
            .sort((a, b) => b.getBoundingClientRect().right - a.getBoundingClientRect().right)[0];
        problems.push(`The page is ${document.documentElement.scrollWidth}px wide in a ${screenWidth}px window`
            + (widest ? `; the widest part is ${nameOf(widest)}` : ''));
    }

    // 2. Text or a control sticks out of its card, or off the screen.
    const controls = [...document.body.querySelectorAll('a, button, input:not([type=hidden]), select, textarea, summary, img, svg')]
        .filter((element) => !isHiddenText(element) && isVisible(element));
    const outside = new Set();
    for (const { element, rect } of [...lines, ...controls.map((control) => ({ element: control, rect: control.getBoundingClientRect() }))]) {
        const box = element.closest('.card, .page, .site-header__inner, .main-nav, .site-footer');
        const clipper = clipperOf(element);
        if (!box || (clipper && box.contains(clipper)) || element.closest('.account-menu__list')) {
            continue;
        }
        const edge = box.getBoundingClientRect();
        if (rect.right > edge.right + SLACK || rect.left < edge.left - SLACK) {
            outside.add(`${nameOf(element)} sticks out of ${nameOf(box).split('>')[0]}>`);
        }
    }
    problems.push(...outside);

    // 3. Text is cut off by a box that neither scrolls nor says so with "…".
    const cut = new Set();
    for (const { element, rect } of lines) {
        const clipper = clipperOf(element);
        if (!clipper || scrollsSideways(clipper) || getComputedStyle(clipper).textOverflow === 'ellipsis') {
            continue;
        }
        const edge = clipper.getBoundingClientRect();
        if (rect.right > edge.right + SLACK || rect.left < edge.left - SLACK || rect.bottom > edge.bottom + 4 || rect.top < edge.top - 4) {
            cut.add(`${nameOf(element)} is cut off by ${nameOf(clipper).split('>')[0]}>`);
        }
    }
    problems.push(...cut);

    // 4. Text or a control is drawn over other text or another control. An open menu or
    //    a list of suggestions is meant to lie over the page, so what it holds is left out.
    const floating = '.account-menu__list, .search-suggest__list, .photo-frame';
    const boxes = [
        ...lines.map((line) => ({ ...line, isText: true })),
        ...controls.filter((control) => control.matches('.btn, input, select, textarea, img'))
            .map((control) => ({ element: control, rect: control.getBoundingClientRect(), isText: false })),
    ].filter(({ element }) => !element.closest(floating)).sort((a, b) => a.rect.top - b.rect.top);
    const over = new Set();
    for (let i = 0; i < boxes.length; i++) {
        const a = boxes[i];
        for (let j = i + 1; j < boxes.length && boxes[j].rect.top < a.rect.bottom; j++) {
            const b = boxes[j];
            if (a.element === b.element || a.element.contains(b.element) || b.element.contains(a.element)) {
                continue;
            }
            const width = Math.min(a.rect.right, b.rect.right) - Math.max(a.rect.left, b.rect.left);
            const height = Math.min(a.rect.bottom, b.rect.bottom) - Math.max(a.rect.top, b.rect.top);
            // Lines of a paragraph overlap a little; words over words do so by most of their height.
            if (width > 3 && height > 0.4 * Math.min(a.rect.height, b.rect.height)
                && getComputedStyle(a.element).position !== 'fixed' && clipperOf(a.element) === clipperOf(b.element)) {
                over.add(`${nameOf(a.element)} and ${nameOf(b.element)} are drawn over each other`);
            }
        }
    }
    problems.push(...over);

    // 5. A box squeezed so narrow that its text runs down the page a few letters at a time.
    const ownWords = (element) => [...element.childNodes].filter((node) => node.nodeType === Node.TEXT_NODE).map((node) => node.data.trim()).join(' ');
    const lineCount = new Map();
    for (const { element, rect } of lines) {
        const seen = lineCount.get(element) ?? { count: 0, widest: 0 };
        lineCount.set(element, { count: seen.count + 1, widest: Math.max(seen.widest, rect.width) });
    }
    for (const [element, { count, widest }] of lineCount) {
        const letter = parseFloat(getComputedStyle(element).fontSize) * 0.5;
        if (count >= 4 && widest < 6 * letter && ownWords(element).length > 3 * count) {
            problems.push(`${nameOf(element)} is squeezed into ${count} lines of about ${Math.round(widest / letter)} letters`);
        }
    }

    // 6. A picture that did not load, or drawn out of shape.
    for (const image of document.images) {
        const rect = image.getBoundingClientRect();
        if (!isVisible(image) || rect.width === 0) {
            continue;
        }
        if (image.complete && image.naturalWidth === 0) {
            problems.push(`The picture ${image.getAttribute('src')} did not load`);
        } else if (image.complete && getComputedStyle(image).objectFit === 'fill'
            && Math.abs(rect.width / rect.height - image.naturalWidth / image.naturalHeight) > 0.05) {
            problems.push(`The picture ${image.getAttribute('src')} is stretched to ${Math.round(rect.width)} × ${Math.round(rect.height)}`);
        }
    }

    return problems;
}
