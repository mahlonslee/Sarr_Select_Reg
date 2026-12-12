# Phase 9 step 5: the accessibility check, 2026-12-08

The checklist of D149 choice 16, tried on the test site (`tools\test-env.php beside`, `serve`,
http://localhost:8081/) in the built-in browser (Chromium), and what was found. The standard is
WCAG 2.2 level AA for both themes (choice 15). The summary for a developer is
`docs/ACCESSIBILITY.md`.

**The test copy was a copy of the real database** (2 plants, 1 cross, 1 Growout, 5 growers) with
the five test accounts, not the large test data. So no page had a "Show more" link, and no
photo's file was there (each showed its text alternative instead).

## How it was checked

| Way | What |
|---|---|
| **By keyboard and eye** | The Tab key from the top of Home and Plants at 375 px: the skip link appears first, at the top left, with an outline; the Menu button opens the menu with Enter and says so (`aria-expanded`); Tab goes on through the menu into the page; the Search button shows its outline. Signed out with the keyboard (Tab to "Sign out", Enter). Signed in as the test Admin with the keyboard only (Tab to Email, type, Tab, type, Enter). A plant's page at desktop width in the light and the dark theme, with the focus on the first link of the page. |
| **Measured in the browser** | A script loaded each page below in a frame 1280 px and 375 px wide, in each theme, put the focus on every link, button, field and scrolling table in turn, and read from the browser: that the control took the focus, that it then had an outline of 3 px, the contrast of that outline against what is behind it, the contrast of every piece of text on the page against its background, and whether the page scrolled sideways. |
| **By tests** (`tests/Pages/`) | The contrast of the theme's colour pairs; and, on about fifty pages drawn for four kinds of member: the skip link, one `<main>`, one `<h1>`, the order of headings, `alt` on pictures, labels on fields, names on links and buttons, no `id` twice. |

Pages measured: **as a grower** (22): Home, About, Growers, a grower, Crosses, a Directional
Cross, a Seed Cross, a Growout, Plants, a plant, My collection, My requests, My account, the
forms to add a cross, a plant, a Seed Cross and a Growout, a copy's page, "Not allowed" and
"Page not found". **Signed out** (14): the public ones of those, Sign in, Create an account.
**As Admin** (25): Admin home, Users, Change log, Backups, Settings, Fields, a record type's
fields, "Add a field", the form preview, Dropdown lists, Reviews, a plant with its Moderator
tools, the forms to edit a plant, a cross, a Seed Cross, a Growout and a copy, the ICPS form,
"Ask for a stage", "Add a note", "Add photos", a record's history.

## The checklist

| # | Item (WCAG) | Result | Checked by |
|---|---|---|---|
| 1 | The page's language is set (3.1.1) | Pass | tests |
| 2 | A way past the header and menu (2.4.1) | **Built:** "Skip to content", the first stop; it moves the focus to `<main>` | keyboard, tests |
| 3 | One `<main>`, a named `<nav>` (1.3.1) | Pass (`<main>` now has an id) | tests |
| 4 | One `<h1>`; headings in order (1.3.1, 2.4.6) | **One fault mended:** a plant's page went from `<h1>` to `<h3>` ("Parent plant records"); the card now has a hidden `<h2>` "Details" | tests |
| 5 | Every control reached by Tab, in the order of the page (2.1.1, 2.4.3) | Pass: 61 pages, every control took the focus; no `tabindex` above 0 | measured, tests; the order by keyboard on Home, Plants, Sign in |
| 6 | The focus can be seen (2.4.7, 2.4.11, 1.4.11) | **Built:** a 3 px outline, 2 px off the control; never under 3 to 1 on any page, width or theme (lowest: 6.0 light, 8.7 dark; on the header 8.0 and 14.7) | measured; by eye on four screens |
| 7 | Every link and button has a name (4.1.2, 2.4.4) | Pass | tests |
| 8 | Links that read the same are told apart (2.4.4, 2.5.3) | **Built:** "Show 10 more" is named "Show 10 more photos" (and so on) for a screen reader; the name starts with the words on the screen | tests. **Not seen in the browser** (no long list in this copy) |
| 9 | Every form field has a label (1.3.1, 3.3.2) | Pass on every form listed above | tests |
| 10 | A field's hint and error are read with it (3.3.1) | **Mended in `partials/form-field.php`** (the error was not tied to the field). Other kinds of field: open, see below | tests |
| 11 | Every picture has a text, or is marked as decoration (1.1.1) | Pass. A photo without a caption says only "Photo by <name>": open, see below | tests |
| 12 | Text contrast, 4.5 to 1 (1.4.3) | **Light theme: passed as it was** (lowest 4.93, the grey notes on the page). **Dark theme: four faults mended** (below). After: lowest 5.20 | measured on 61 pages, tests |
| 13 | The edge of a field, 3 to 1 (1.4.11) | **Mended in both themes:** it was 1.3 to 1.6; now 3.6 to 4.5 | tests |
| 14 | Messages are announced (4.1.3) | Pass; an error is now `role="alert"`, and a plain message is no longer in the warning colour | tests; "You are signed out" and "Welcome back" seen |
| 15 | 375 px: nothing scrolls sideways, nothing is lost (1.4.10) | Pass on 61 pages | measured |
| 16 | A wide table can be scrolled with the keyboard (2.1.1) | **Built:** a table that is scrolling is a stop for the Tab key, named "Table, scrolls sideways" | measured (it became a stop at 375 px and not at 1280 px) |
| 17 | Less motion when asked for (2.3.3, beyond AA) | **Built**, though the site has no animation | read in the CSS only |
| 18 | Targets at least 24 px (2.5.8) | Pass: the smallest button is 24 px high; links inside a sentence are exempt | measured on the grower's pages |
| 19 | 200% zoom (1.4.4) | **Not tried** | – |
| 20 | Read with a screen reader | **Not done: none is available here** | – |

## The dark theme's colours (item 12)

| What | Before | After |
|---|---|---|
| A link on a card (`#c95a6a` on `#1e261f`) | 3.81 | `--color-link` `#e58a98`: 6.23 |
| White on a filled button, the current menu item, the "Registered Cultivar" pill (`#c95a6a`) | 4.07 | `--color-accent` and `--stage-5` `#b5485a`: 5.20 |
| White on a filled button under the mouse (`#e0798a`) | 2.89 | `--color-accent-hover` `#96384a`: 7.09 |
| White on the "delete" button (`#f08a8a`) | 2.41 | `--color-danger-text` `#141a15`: 7.33 |

The cause was one variable doing two jobs: `--color-accent` was both the colour of link text
(which must be light on a dark page) and the fill behind white text (which must be dark). It
is now the fill only, and `--color-link` is the text. In the light theme both have the value
they had, so the light theme looks as it did, except that the edges of fields are darker.

## Not fixed, not checked

- No screen reader; no 200% zoom; no Safari, no real phone; no real photos.
- "Show more" was not seen in the browser, and where the keyboard focus starts after the page
  comes back at the section was not tried. (Chrome and Firefox start the Tab key from the
  part of the page the address points at; that is their rule, not the site's.)
- An error under a date, a dropdown, a text area or a custom field is not tied to its field.
- A photo without a caption has no description of what it shows.
- Table headings have no `scope`; retired rows in two Admin tables are faded; checkboxes are
  the browser's own. (`ACCESSIBILITY.md` says why each was left.)
- A Moderator's own sign-in was not used (the Admin sees every Moderator page).
- Seen in passing, not part of this step: `site.css` uses `var(--radius)` in a few rules and
  never sets it, so those corners (photos) are square.
