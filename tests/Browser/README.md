# Browser tests

These open the site in a real browser (Chromium, driven by [Playwright](https://playwright.dev))
and check what `tests/run.php` cannot see: that every page fits a phone, a tablet and a
desktop, in both themes, for every role, and that the main tasks work from start to end.

They are a tool for developers. The site itself needs none of this: no Node, no packages, no
build step, and nothing here is uploaded to the web host.

**They never touch the real data.** Each run copies the code (without `config/*.local.php`
and `storage/`) into `storage/browser-tests/`, makes a new database there with made-up
records and test accounts, and serves the copy on this computer only. That folder can be
deleted at any time.

## Setting up, once

You need [Node.js](https://nodejs.org) 20 or newer, and PHP 8.4 or newer with `gd`, as for the site.

```
cd tests/Browser
npm install
npx playwright install chromium
```

XAMPP's PHP is found by itself. To use another, set `PHP`, e.g. `PHP=/usr/bin/php8.4 npm test`.
Ports 8091 to 8093 must be free.

## Running them

| Command (in `tests/Browser`) | What it does | Takes about |
|---|---|---|
| `npm test` | Every test | 3 minutes |
| `npm test -- -g "/plants as"` | Only tests with these words in their name | under a minute |
| `npm test -- --grep-invert WCAG` | All but the accessibility rules, the slow half | 90 seconds |
| `npm run report` | Opens the last run's report, with a picture of each failure | |
| `npm run serve` | Leaves the two test sites up to look at by hand; stop it with Ctrl+C | |
| `npm run baseline`, `npm run compare` | Before and after a change (below) | 5 minutes |

The times are from a computer with four processors. On Windows PHP's web server answers one
page at a time, so expect longer there.

## Changing the style sheet without changing the look

For tidying `site.css`, or any change that must not be seen:

1. Before the change: `npm run baseline`. It keeps a copy of the code as it is now.
2. Make the change.
3. `npm run compare`. It serves the kept code and the new code with the same data, opens every
   page in both at eleven widths, and compares where each element stands and every style the
   browser works out for it. It also does so in the dark theme, with everything pointed at,
   focused and pressed, with menus and folded parts open, and with a form's error messages.

A failure names the element, the style, the old and new value, and the widths:

```
table.table { display: block } is now table   [701px, 767px]
```

The rules may be moved, merged, renamed or split as you like; only what is drawn counts.
Repeat step 3 after each small step, and take a new baseline only when a difference is meant.
While working, `npm run compare -- -g "/plants as visitor"` checks one page.

At its end the comparison lists the **selectors no page used**. It cannot vouch for those:
look at them by hand, or add a page or state that uses them. Nor does it see
`::placeholder` texts, printing, or browsers other than Chromium.

A change to the database's tables or to the records of `site/make-records.php` between the
baseline and the comparison makes the two sites differ; take a new baseline then.

## What is where

| Path | What it is |
|---|---|
| `specs/pages/every-page.spec.js` | Every page as each role: it opens, no script fails, nothing sticks out, is cut off, overlaps or is squeezed at 21 widths, and the automatic WCAG 2.2 AA rules hold in both themes |
| `specs/pages/breakpoints.spec.js` | What each width is meant to look like |
| `specs/pages/refused.spec.js` | Who is refused which page, and each role's menu |
| `specs/pages/theme-and-keyboard.spec.js` | The themes, the Tab key, search suggestions, and the site without JavaScript |
| `specs/flows/` | What members do: register, record a cross and take it to a Cultivar, add a note and a photo, suggest a correction, import a spreadsheet |
| `specs/compare/` | The comparison before and after a change |
| `support/pages.js` | **The list of pages and roles. A new page needs a line here.** |
| `support/states.js` | Menus, messages and other states the comparison looks at |
| `support/widths.js` | The widths. When a breakpoint of `site.css` moves, change it here too |
| `support/known-problems.js` | Problems of the site that are known and not mended yet; none now |
| `support/layout-checks.js` | How a broken layout is recognised |
| `photo-selection.html`, `search-suggestions.html` | Two older pages that test one script each. `npm test` leaves them out: open them by hand from a web server that serves the whole project folder |
| `site/` | Builds and serves the test sites; `make-records.php` makes the records the tests open by name |

## Known problems

A layout problem that is known and waits to be mended can be listed in
`support/known-problems.js`, so that the tests still pass. There is none now. When you mend one, its tests fail with "no longer
there, delete it from support/known-problems.js". Delete the line, and the tests keep it
mended from then on. Never add a line to get past something your own change broke.

## Fonts

The site asks for Segoe UI and Georgia. Computers without them use wider or narrower
letters, and what fits on one would not on another, so the copies are given Selawik and
Gelasio, two free fonts with the same letter widths. The site itself does not get them.
