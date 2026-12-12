# Plant page, step 4: the name in parts

2026-12-09. Step 4 of `docs/PLANT_PAGE_PLAN.md` (D159, answer a, option B), approved by the
owner ("lets proceed to the next step"). Nothing of steps 5 to 8 was built.

## 1. What was built

- **Migration `0038_add_plant_name_parts.sql`, applied to the real database** in the
  agreed order: site-folder backup; code and tests with the test site off; the test copy
  made (`beside`) and migrated (`status`, `run`); the pages looked at there; the test site
  off; `tools\backup.php make` (`2026-12-09_032815`, verified, at `0037`);
  `tools\migrate.php run` on the real database. It adds to `plants`: `species_or_hybrid`,
  `variety`, `clone_name`, `breeder_code`, `breeder_code_key` (for the search) and
  `name_from_parts` (1 when the name was made from the parts). No existing value changed.
- **The full name is worked out in one place,** `Plants\PlantName` (no database; 8 tests):
  the typed name if there is one, otherwise `Sarracenia`, the species or hybrid, the
  variety, the clone name in double quotation marks, each only when filled, printed as
  typed. `PlantInput` stores it in `plants.name` with `name_key` on every save, so the
  Plants list, search, "Same name", cross pages, the grower's page, request and photo
  pages read the same one text and were not changed.
- **The form** (add, edit and pick-out): an "Identity (optional)" group with Species or
  hybrid, Variety, Clone name, Breeder code and, under them, "Full name (leave empty to
  have it made from the parts)", each with a line of help. Species or hybrid and Variety
  suggest what other plants already have (a `<datalist>`, most used first, no script).
- **Checks:** a made name longer than 100 characters is refused with a message, never cut;
  each part at most 60 characters. The name rule from Cultivar upward reads the full name,
  however it came about (tested through the parts too).
- **Search** on `/plants` also finds a plant by its breeder code.
- **History:** a changed part is logged with old and new value (`variety`, `clone_name`,
  ...); when that changes the full name, `name` is logged too. A Moderator or Admin
  changing someone else's parts gives the reason, as for the name.
- **The Identity card:** rows for the parts that are filled, then the custom fields of the
  section "Identity", then Same name. The page's heading shows the full name.
- **The merge warning** names the parts as not copied.
- **Tests:** `tests/Plants/PlantNameTest.php` (8) and `PlantNamePartsTest.php` (28).
  **1006 passed, 0 failed.**

## 2. "As built": choices the plan left open

1. **The pick-out form has the Identity group too** (one form, no special case): a
   seedling picked out of a Growout can be given a clone name or a breeder code at once.
2. **The "Name" row of the Identity card** is shown for a typed name and for no name
   ("Not named"); it is left out when the name was made from the parts, as in the mock-up.
   A plant with a typed name *and* parts shows Name first, then the parts.
3. **A clone name is stored without the quotation marks typed around it** (straight or
   curly, double or single), since the full name adds its own: `"Hot Lips"` and `Hot Lips`
   are the same. Quotation marks inside a clone name, and in the other parts, are kept.
4. **A breeder code alone makes no name**: the plant stays "Not named" and the code shows
   in the card.
5. **Each part can be at most 60 characters**; the full name at most 100, as before.
6. **The suggestions** are every spelling in use on plants that are not removed, the most
   used first, at most 200; capitals count ("Flava" and "flava" are two suggestions).
7. **In the history the parts are listed by their column names** (`species_or_hybrid`,
   `variety`, `clone_name`, `breeder_code`), as `name` and `picked_date` already are.
8. **The help's words** are this session's, until the owner gives their own.

## 3. For the owner

**To enter a name in parts:** Add a plant (or Edit) > "Identity (optional)". Type the parts
as they should read: `flava`, `var. atropurpurea`, `Kimber Red Ruffles`, and the breeder
code `MK F195`. Leave "Full name" empty. Saved, the plant reads
`Sarracenia flava var. atropurpurea "Kimber Red Ruffles"` everywhere, and the code is in
the Identity card and found by the search.

**To move the two existing plants to parts** (both are unchanged now, with their names as
typed): open the plant, Edit, fill the parts, **clear the "Full name" box**, Save. For
example SARR-000001: Species or hybrid `× moorei`, Clone name `Hot Lips` gives
`Sarracenia × moorei "Hot Lips"`. To keep a name exactly as it is and still record parts,
leave "Full name" filled. If either plant is at Cultivar or above, the new name is checked
against the other names at that level, as any rename is.

## 4. Seen in the browser (test site only), and not seen

Seen, as a visitor, in screenshots made with a headless browser: a plant with all four
parts at desktop width (heading with the made name, Identity with the four rows; looked
at). Screenshots were also saved of a plant with a typed name and of the phone width (390
px), **but were not opened and looked at**, to stay under the usage stop.

Checked on the test site from the command line as Test Grower A (the pages' HTML, not a
picture): three plants added through the form (in parts, typed, mixed); the edit form with
its suggestion lists; the search `mk f195` finding only the plant with that code; every
page answering 200.

**Not seen in a browser** (tests cover them): the forms as pictures, anything as a
signed-in editor, the light theme, a refused form, the history lines. One thing noticed:
a "×" sent from the command line in the wrong encoding was dropped by the site's input
reading, which is right; typed in a browser it is kept (tested).

The test site is **off** and its server stopped. Nobody signed in on the real site and no
value was entered there.

Screenshots beside this report: `2026-12-09-plant-page-step4-desktop-visitor-parts.png`,
`…-desktop-visitor-typed-name.png`, `…-phone-visitor-parts.png`.

## 5. After the real migration

Both plants intact: "xMoorei Hot Lips" and "Alata (R/B x Dark Streak)", names and keys as
before, `name_from_parts` 0, parts empty; SARR-000002 still "Pure species: Alata 100%";
2 plants, 2 collection records; integrity check "ok", no broken foreign key; 200 on `/`,
`/plants`, `/crosses`, `/growers`, `/about` and both plants' pages.

## 6. Files

New: `database/migrations/0038_add_plant_name_parts.sql`; `src/Plants/PlantName.php`;
`templates/plants/form-identity.php`; `tests/Plants/PlantNameTest.php`,
`PlantNamePartsTest.php`.

Changed: `src/Plants/PlantInput.php` (the name's columns), `Plant.php` (five properties,
`nameParts()`), `PlantRepository.php` (search, `namePartsInUse()`), `PlantService.php`
(395 to 399 lines: comments and one condition), `PlantController.php` (571 to 579),
`PlantRemovalService.php` (a comment); `templates/plants/form.php`, `show.php`,
`show/identity.php`; `templates/partials/form-field.php` (optional `suggestions`).

## 7. Usage and backups

- Usage, read with `get_usage`: **72% of the 5-hour window before; 78% when the code and
  tests were done; 80% just before the real migration; about 82% at the end: 10 points** (estimate 8
  to 11 points; hard stop 90%). Weekly 35% to 37%.
- Backups: `C:\xampp\Sarr_Select_Reg_backups\2026-12-09_plant-page-step4-before` and
  `-done`; the data backup `2026-12-09_032815` (before the migration).

## 8. Next

Step 5, **the Collections table**: 8 to 10 points, with a migration (`0039`). It waits for
the owner's yes and for the next usage window.
