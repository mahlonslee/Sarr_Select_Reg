# Plant page, step 1: the cards, with what is on record now

2026-12-09. Step 1 of `docs/PLANT_PAGE_PLAN.md` (D159), approved by the owner
("Yes, start step 1"). **No migration, no change to the real database, no custom field made
there.** Nothing of steps 2 to 8 was built.

## 1. What changed on the page

The plant page (`/plants/SARR-…`) is now a run of cards in the mock-up's order:

1. **Header card.** The main photo at the left as a square thumbnail that opens the photo's
   own page; the ID, small, above the name; the stage pill (and the ICPS label, as before);
   the Edit button at the right for whoever may edit. No photo: a plain grey square. No
   name: "Not named".
2. **Identity.** Name, the custom fields of the section "Identity", then "Same name".
   Always shown.
3. **Origin.** Pod parent and Pollen parent with their links (or "Parents: Not from a
   recorded cross"), From, Picked out or acquired, then the custom fields of the section
   "Origin". The "Parent plant records" forms stay here for the editor. Always shown.
4. **More details.** Every other custom field, grouped under its section heading as before.
   Not drawn when there is nothing in it.
5. **Collections**, unchanged (moved to its own template file, word for word).
6. Photos, Family, Notes and grow reports, Used as a parent, Evidence, Stage, Moderator
   tools: unchanged.
7. **Foot line.** "Added by …, date · last changed by …, date", with "History of changes"
   beside it for Moderators and Admins. "Last changed" is left out for a record that was
   never changed.

Phone width (375 px): the header card stacks (photo, ID and name, pills, Edit) and the pills
wrap; no sideways scroll.

## 2. Who sees what: unchanged

- "Added by" was read by every visitor and still is; the adder's name is a link only while
  they are on the Growers list (the same partial, `partials/grower-name`). "Last changed"
  names the person without a link, as before.
- The history link is drawn by the same partial, for Moderators and Admins only.
- A custom field marked not public is shown only to whoever may edit the plant (its adder,
  Moderators, Admins), marked "(private)", whichever card draws it. The rows are still
  built by `FieldValueService::displayRows()`; the new code only sorts them.
- The Collections card's HTML is unchanged, so the holders named are the same.
- Tests show each of these for a visitor, another signed-in grower, the editor and a
  Moderator (`tests/Plants/PlantPageCardsTest.php`).

## 3. Files

| File | What |
|---|---|
| `src/Plants/PlantCards.php` (new, 70 lines) | Sorts a plant's custom field rows by the card that draws them. Static, no database. |
| `templates/plants/show.php` | 444 lines down to 321: calls the card partials. |
| `templates/plants/show/header.php`, `identity.php`, `origin.php`, `more-details.php`, `collections.php`, `foot.php` (new) | One file a card. |
| `templates/partials/custom-field-rows.php` (new) | The `<dt>`/`<dd>` rows of custom fields; `custom-fields-display.php` now uses it too, so the "(private)" mark is written once. |
| `src/Plants/PlantController.php` | One call changed (`customRows` became `cardRows`), one comment line added: 531 to 532 lines. |
| `public/assets/css/site.css` | `.plant-header…`, `.record-foot`, the phone rule; `.photo-main` removed (nothing else used it). No new colour: only existing theme colours are used, so `ThemeContrastTest` needed no new pair. |
| `tests/Plants/PlantCardsTest.php` (new, 4 tests), `tests/Plants/PlantPageCardsTest.php` (new, 17 tests) | Each card, the empty-card rules, the foot, and who sees what. |
| `tests/Photos/PhotoControllerTest.php` | Its assertions on the main photo now look at the header card's thumbnail. |

**The suite: 900 passed, 0 failed** (879 before, 21 new). `AccessibilityTest` passes with
the plant page as visitor, grower and Moderator (one `<h1>`, headings one level at a time).

## 4. "As built": choices the plan left open

1. **A custom field in a section named "Makeup" or "Traits"** is drawn under "More details"
   with its heading, until steps 2 and 3 build those cards (one line in
   `PlantCards::TITLED_CARDS` then moves them).
2. **The section heading is matched without regard to capitals or spaces around it**
   ("origin", " Origin " and "Origin" are the same). A misspelt heading shows under "More
   details".
3. **Parents stay two rows, "Pod parent" and "Pollen parent",** each with its own link, as
   today; the plan's table says "Parents". One row would lose which is which. "Parents" is
   the row only for a plant with no recorded cross, as before.
4. **The header's photo is the square thumbnail (140 px), and its caption is no longer
   printed on the plant page.** The caption is on the photo's own page, one click away, and
   is still the picture's text for screen readers.
5. **The ID and the name are one heading** (the ID small, above the name), so the page's
   main heading still says which record it is when the plant has no name.
6. **Order inside Identity:** Name, the custom fields, then Same name (the mock-up has "Kind
   of plant" above "Same name"). Inside Origin the custom fields come last.
7. **The grey square** uses the page's background colour with the card border. It is faint
   in the light theme; say so if it should be darker.
8. **The foot line stands under the last card,** not in a card, where the history link
   already stood. On a narrow screen the history link drops to a line of its own.
9. **A custom field with no section** goes to "More details" with no heading above it, as it
   was drawn before.

## 5. Checked on the test site

`tools\test-env.php beside` and `serve`; six custom fields made on the test copy only (Kind
of plant in Identity; Wild locale, Lineage note and a private Source note in Origin; Bench
in "Greenhouse"; Nickname with no section) and filled on SARR-000001. Looked at as a
visitor and as the Test Admin, at 1200 px and 375 px, in the dark and the light theme:
each field landed in its card; the private one was absent for the visitor and marked
"(private)" for the Admin.

**Not seen in the browser: a header with a real photo.** The test copy has no photo files.
The markup (thumbnail, link to the photo's page) is covered by tests. The owner's real
plants will show it if they have a public photo.

The test site is **off** and its server stopped; the real site answers 200 on `/`,
`/plants`, `/crosses`, `/growers`, `/about`.

Screenshots, beside this report:

- `2026-12-09-plant-page-step1-desktop-dark-visitor.jpg`
- `2026-12-09-plant-page-step1-desktop-light-admin.jpg`
- `2026-12-09-plant-page-step1-phone-dark-visitor.jpg`
- `2026-12-09-plant-page-step1-phone-light-admin.jpg`
- `2026-12-09-plant-page-step1-foot-dark-visitor.jpg`

## 6. For the owner: how to look, and the custom fields to make

**To look:** open `http://localhost/Sarr_Select_Reg/plants` and open a plant. With no custom
field made yet, the page shows the header card, Identity (the name), Origin, Collections and
the rest, with the "Added by" line at the foot.

**The three custom fields** (D159, answer b), made by hand as an Admin under **Admin >
Fields > Plant > Add a field**. The section must be typed exactly as the card's title.

| Box on the form | Kind of plant | Wild locale | Lineage note |
|---|---|---|---|
| Label | `Kind of plant` | `Wild locale` | `Lineage note` |
| Help text (suggested) | Is this record an established clone that exists as divisions, or one seedling? | Where the plant or its ancestors grew wild, if known. | What is known of its line: the breeder's clone, the source's label. |
| Input kind | Dropdown | Short text | Long text |
| List | the list "Kind of plant" (make it first, below) | none | none |
| Depends on | none | none | none |
| Section | `Identity` | `Origin` | `Origin` |
| Required | **not** ticked | **not** ticked | **not** ticked |
| Public | **ticked** | **ticked** | **ticked** |

**Before "Kind of plant":** under **Admin > Lists**, add a list named `Kind of plant` with
these choices (the plan's words, until the owner gives their own; more can be added later):

1. `Division of an established clone`
2. `Seed-grown individual`

Once a plant has a value, a field's input kind and list are locked, so settle the wording of
the list's name and kind first; the choices and labels can be reworded at any time.

## 7. Usage and backups

- Usage, read with `get_usage`: **32% of the 5-hour window before, 42% after: 10 points**
  (estimate 6 to 8; the stop was at 12). 40% when the building and the browser check were
  done; the documents took the rest. Weekly 30% to 32%.
- Backups: `C:\xampp\Sarr_Select_Reg_backups\2026-12-09_plant-page-step1-before` and
  `2026-12-09_plant-page-step1-done`.

## 8. Next

Step 2, **Makeup** (hybrid class and species shares, the species list under Admin > Lists,
the Makeup card and the class pill): 9 to 12 points, **with a migration (`0036`)**. It waits
for the owner's yes.
