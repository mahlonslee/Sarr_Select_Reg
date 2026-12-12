# Plant page, step 2: Makeup

2026-12-09. Step 2 of `docs/PLANT_PAGE_PLAN.md` (D159, answer c), approved by the owner
("Yes, start step 2"). Nothing of steps 3 to 8 was built.

## 1. What was built

- **Migration `0036_add_plant_makeup.sql`, applied to the real database** through
  `tools\migrate.php`, after it ran on a copy (the test copy) and the suite passed.
  It adds `plants.hybrid_class`, the table `plant_species_shares` (one row for each species
  of a plant), `option_lists.system_key`, and the list **"Sarracenia species"** with the nine
  species. No existing row changed. Afterwards: both real plants intact, both collection
  records there, SQLite's integrity check "ok", the real site 200 on `/`, `/plants`,
  `/crosses`, `/growers`, `/about` and both plants' pages. A data backup
  (`tools\backup.php make`, `2026-12-09_024358`) was made just before.
- **The form** (add and edit) has a "Makeup (optional)" group: a "Hybrid class" dropdown
  (Not recorded, Pure species, Simple hybrid, Complex hybrid) and a small box for each
  species, each with a line of help. The pick-out form does not have the group.
- **The rules** (`Plants\PlantMakeupService`): a share is above 0 and up to 100, with at
  most two decimals; an empty box or 0 means none; the shares never total more than 100
  and may total less (the rest reads "Unknown N%"); "Pure species" cannot have two
  species; the class is never worked out. A retired species stays on plants that have it
  and is not offered to others.
- **History:** each change is in the plant's history with old and new value (the class in
  words, a share as "50%"); a Moderator or Admin changing someone else's plant gives the
  reason, as for the name.
- **The Makeup card**, between Identity and Origin: one line ("Simple hybrid: Flava 50%,
  Leucophylla 50%") and a bar, one colour for each species by its place in the list, a
  thin gap between parts, the unknown part left empty. The bar is hidden from screen
  readers. Custom fields of a section named "Makeup" are drawn in the card. Nothing
  recorded: no card for a visitor; whoever may edit sees "Not recorded" and a link to the
  form.
- **The class pill** in the header beside the stage pill, only when a class is recorded.
- **Colours** in both themes, all in `ThemeContrastTest`: the pill (7.3 and 7.6 to 1) and
  a run of eight bar colours (each at least 4.1 to 1 on the card; 3 is needed).
- **Admin > Dropdown lists:** the species list says "The site itself uses this list"; it
  cannot be deleted or retired and its species cannot be deleted (the buttons are not
  drawn and the service refuses). Add, rename, reorder and retire work as for any list.
- **The merge warning** names the makeup as not copied.
- **Tests:** `tests/Plants/PlantMakeupTest.php` (36 new); five older tests brought in line
  (they assumed no list exists, or "Makeup" under More details). **936 passed, 0 failed.**
  `AccessibilityTest` passes with a plant whose makeup is filled.

## 2. "As built": choices the plan left open

1. **The list is called "Sarracenia species"**, not "Species": an Admin's own list could
   already be called "Species" (names are unique). It can be renamed; the code finds it
   by its key.
2. **A species is never deleted, even one no plant has.** Retire it instead.
3. **At most two decimals** in a share (12.5, 33.33). "12,5" and "50%" are also accepted.
4. **0 in a box is "no share"**, the same as empty.
5. **The form's help says what the classes mean:** "a simple hybrid (a cross of two
   species) or a complex hybrid (anything further)". These are the plan's words until the
   owner gives their own; nothing checks them (only "Pure species" has a check).
6. **Eight bar colours;** the ninth species (Oreophila) takes the first colour again
   (Alata's). The line of words always tells them apart.
7. **A species' colour follows its place in the list**, so moving a species, or "Sort A–Z"
   on the list, changes the colours on every plant.
8. **The bar is at most 560 px wide**, and the Makeup card is full width until the Traits
   card (step 3) stands beside it.
9. **One colour for the class pill**, whatever the class.
10. **The bar is drawn as an SVG**, because the site's security header forbids inline
    styles (a width cannot be written into the page any other way).
11. **A makeup change counts as the record's "last changed"** in the foot line.
12. **In the history a share is listed as `species_share:Flava`**, with the species' name
    at the time.

## 3. For the owner

**To enter a plant's makeup:** open the plant, press Edit, go to "Makeup (optional)".
Choose the hybrid class if you know it; type a number in the box of each species the
plant has (100 for a pure species; 50 and 50; 12.5). Leave the rest empty. Save.

**To edit the species list:** Admin > Dropdown lists > "Sarracenia species". "Add choices"
adds species (one per line, such as Jonesii and Rosea); "Edit…" renames one; the arrows
reorder; "Retire" takes one off the forms while plants that have it keep it.

**Still wanted:** your own words for the three classes; whether Jonesii and Rosea join.

## 4. Seen in the browser (test site only), and not seen

Seen at 1200 px and 375 px, in the light and the dark theme, as the Test Admin (an editor)
and as a visitor: a pure species (Alata 100%), a two-species hybrid, a plant of four
species (50, 25, 12.5, 12.5), a plant whose shares total 62.5% ("Unknown 37.5%"), a plant
with nothing recorded (no card for the visitor, "Not recorded" and the link for the
editor); the form at both widths; Admin > Dropdown lists and the species list's page. No
sideways scroll at 375 px.

**Not seen in the browser** (tests cover them): a form refused with its messages; a
retired species on a form; a custom field inside the Makeup card; the history page's
lines; a ninth species' colour beside the first.

The test site is **off** and its server stopped. Nobody signed in on the real site and no
value was entered there.

Screenshots, beside this report, all named `2026-12-09-plant-page-step2-…`:
`desktop-light-editor-three-species.jpg`, `desktop-dark-editor-three-species.jpg`,
`desktop-dark-visitor-two-species.jpg`, `light-editor-pure-species.png`,
`light-editor-under-100.png`, `light-editor-nothing-recorded.png`,
`dark-visitor-nothing-recorded.jpg`, `phone-dark-visitor.jpg`, `form-light-editor.jpg`,
`phone-dark-form.jpg`.

## 5. Files

New: `database/migrations/0036_add_plant_makeup.sql`; `src/Plants/HybridClass.php`,
`Species.php`, `SpeciesShare.php`, `PlantMakeup.php`, `PlantMakeupRepository.php`,
`PlantMakeupService.php`; `templates/plants/form-makeup.php`,
`templates/plants/show/makeup.php`; `tests/Plants/PlantMakeupTest.php`.

Changed: `src/Fields/OptionList.php` (`systemKey`, `isSystem()`), `OptionListService.php`
(three refusals); `templates/admin/lists/index.php`, `show.php`; `src/Plants/PlantService.php`
(355 to 381 lines: the calls), `PlantController.php` (532 to 550), `PlantCards.php`;
`src/Core/App.php` (one method); `templates/plants/form.php`, `show.php`, `show/header.php`;
`public/assets/css/site.css`; `tests/Pages/ThemeContrastTest.php`, `AccessibilityTest.php`
and four older tests.

## 6. Usage and backups

- Usage, read with `get_usage`: **44% of the 5-hour window before, 56% after:
  12 points** (estimate 9 to 12; the stop was at 16). 52% when the code and tests
  were done, 55% after the browser check and the migration. Weekly 32% to 33%.
- Backups: `C:\xampp\Sarr_Select_Reg_backups\2026-12-09_plant-page-step2-before` and
  `2026-12-09_plant-page-step2-done`; the data backup `2026-12-09_024358`.

## 7. Next

Step 3, **Traits** (a trait list, six fixed choices, the Traits card, the trait pills):
7 to 9 points, with a migration (`0037`). It waits for the owner's yes.
