# Accessibility

The standard is **WCAG 2.2 level AA, for the light and the dark theme** (D149 choice 15). This
page says how the site meets it, what keeps it so, and what is still open. The checklist as it
was last tried, with what was found, is `docs/agent-reports/2026-12-08-P9-accessibility.md`.

## How the site is built for it

- **One frame for every page** (`templates/layout/base.php`): the page's language; a "Skip to
  content" link as the first stop of the Tab key; the header with the menu in a named `<nav>`;
  one `<main id="main">`; the footer. A page template supplies one `<h1>` and its cards.
- **Headings** go down one level at a time: `<h1>` the page, `<h2>` a card, `<h3>` a part of a
  card. A card whose first heading would be an `<h3>` gets a `<h2 class="visually-hidden">`.
- **The keyboard focus** has one outline for every link, button and field (`:focus-visible` in
  `site.css` section 2), in a colour of its own, `--color-focus`; on the header it is the
  header's text colour. Do not remove an outline without giving another sign of the focus.
- **Colours** are set only in section 1 of `site.css`. Text is at least 4.5 to 1 against what
  it is written on; the edge of a form field and the focus outline are at least 3 to 1.
- **Form fields** have a visible `<label>`, or a hidden one (`.visually-hidden`) where the
  layout has no room. The hint and the error of every field are tied to it (`aria-describedby`,
  `aria-invalid`): by `partials/form-field.php`, or by `View::fieldState()` with
  `partials/field-error.php` for any other field (D206). A group of radio buttons or checkboxes
  is a `<fieldset>` with a `<legend>`, and its error is tied to the group.
- **Table headings** say which way they read (`scope="col"`), and a column of buttons has a
  hidden name ("Actions").
- **The browser's own parts** (checkboxes, radio buttons, the list of a dropdown, scroll bars)
  follow the site's theme (`color-scheme` in section 1 of `site.css`).
- **Pictures:** a photo's `alt` is its caption, or "Photo by <name>" when it has none
  (`Photo::altText()`). A picture that only repeats the text beside it has `alt=""`
  (`partials/list-thumb.php`).
- **Messages** at the top of a page are announced: `role="status"`, and `role="alert"` for an
  error. `Core\Flash` has four kinds: `info`, `success`, `warning`, `error`.
- **Links that read the same** are told apart by name: each "Show more" link is named for its
  section ("Show 10 more photos", `partials/show-more.php`); a button in a table row is named
  with `aria-label` ("Verify backup …").
- **Wide tables** scroll sideways inside their box. A box that is scrolling is a stop for the
  Tab key, so the arrow keys scroll it (`public/assets/js/table-scroll.js`).
- **Motion:** the site has no animation. For people who ask their device for less motion,
  `site.css` also switches off the browser's smooth scrolling and anything added later.
- **Without JavaScript** every page still works: the menu stays open on a phone, the theme
  stays dark, a wide table is scrolled by touch or mouse (or by the keyboard where the browser
  lets a scrolling box take the focus, as Chrome and Firefox do).

## What keeps it so

Three test files fail when a change breaks a rule above:

- `tests/Pages/ThemeContrastTest.php` reads the colours of both themes from `site.css` and
  works out the contrast of every pair listed in it. **A new pair of colours used together
  goes in its list.** It also fails when a colour is written out below section 1.
- `tests/Pages/AccessibilityTest.php` draws about fifty pages (as a visitor, a grower, a
  Moderator and an Admin) and checks the skip link, the one `<main>` and one `<h1>`, the order
  of the headings, an `alt` on every picture, a label on every field, a name on every link and
  button, and that no `id` is used twice. **A new page goes in one of its lists.**
- `tests/Pages/FormErrorTest.php` sends a dozen forms with wrong answers and checks that a field
  names every error shown; it also fails when a template writes an error without an `id`, or a
  `<th>` without a `scope`.

What only a person can judge is on the checklist in the report: the focus outline to the eye,
the order of the Tab key, the page at 200% zoom and at 375 px, and how a screen reader reads it.

## Still open

- **No screen reader has been used on the site.** The pages were read as the browser hands
  them to one (the names, roles and labels), which is not the same thing. Worth an hour with
  NVDA (free, Windows) or VoiceOver before the site is public.
- **200% zoom** was not tried by hand; the 375 px check covers the same layout rules.
- **A photo with no caption** is described only as "Photo by <name>". The caption is the
  description: the upload form could say so. The owner's call.
- **Retired fields and list choices** (Admin pages) are faded to 60%, which takes their text
  under 4.5 to 1. They are out of use, and still readable; a "Retired" word beside them would
  be the full mend.
- Safari, a real phone and real photos were not tried (the built-in browser is Chromium).

**Added 2026-12-13 (D190):** `tests/Pages/AccessibilityTest.php` also checks that every `<th>` on
the pages it reads has a name; a column of buttons gets a hidden one ("Actions").
