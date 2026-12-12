# Import step 1: trait words, "Not present (0%)" and inheritance (2026-12-10)

A side session (Opus 5.5) started by the supervisor session, with the owner's "proceed"
of 2026-12-10. `IMPORT_PLAN.md` section 6, step 1; the owner's answers are section 9,
questions 2 to 4 (D163). What the plan left open is recorded as **D164**.

## 1. What was built

1. **The words carry the percentage** (`Plants\TraitState::label()`): Homozygous (200%),
   Heterozygous (Het., 100%), 66% pHet., 50% pHet., 25% pHet., Not present (0%),
   ? (Unsure). Stored values unchanged.
2. **A seventh state, "Not present (0%)"**, value `not_present`. Saved through the plant
   form, shown on the Traits card, earns no header pill, never counts as a carrier. The
   Plants list's trait filter has a fifth choice, "not present (0%)" ("recorded as not
   having Lidless"). **The import seam is connected:** `SheetMakeup::NOT_PRESENT` is now
   `TraitState::NotPresent->value`, so a trait cell of 0 maps to it instead of refusing
   the row; the step-2 refusal text and the self-switching test are gone.
3. **Inheritance type on each trait** (`Plants\TraitInheritance`: Recessive, Dominant,
   Incompletely dominant). Stored in `option_items.inheritance` (NULL for every other
   list). Required by `OptionListService::addItems()` and `updateItem()` for the trait
   list only (`TraitInheritance::forList()`); an Admin chooses it on Admin > Dropdown
   lists > Plant traits, in the "Add choices" form (one type for all the traits added in
   one go) and in each trait's "Edit…" form; the type shows beside each name in the list.
   A change is logged (`option_item`, field `inheritance`). Only Admins may set it (the
   existing rule of the service and the controller).
   **On the Traits card:** "Lidless (Recessive)", and one line per type among the traits
   listed: "Recessive: the plant shows the trait only when it has it from both parents
   (Homozygous); a Heterozygous plant carries it without showing it." The four traits are
   **Recessive** (set by the migration, found by the list's key).
4. **Migration `0046_trait_inheritance_and_not_present.sql`**: adds the column (with a
   CHECK), sets the four traits Recessive, and makes `plant_traits` again with the CHECK
   widened to `not_present` (SQLite cannot change a CHECK in place; every row copied as
   it is; nothing refers to the table). Tried on the test copy first, then applied to the
   real database with `tools\migrate.php run`. The real database had no trait rows, so
   nothing was copied there.
5. The form's help line now says what each state means without assuming a recessive
   trait ("Homozygous (200%): it has the trait from both parents …").

## 2. Files changed

- New: `src/Plants/TraitInheritance.php`, `templates/admin/lists/inheritance-select.php`,
  `database/migrations/0046_trait_inheritance_and_not_present.sql`,
  `tests/Plants/TraitStepOneTest.php`.
- Changed: `src/Plants/TraitState.php`, `TraitMatch.php`, `PlantTrait.php`,
  `PlantTraits.php`, `PlantTraitRepository.php`; `src/Fields/OptionItem.php`,
  `OptionListService.php`, `OptionListAdminController.php`; `src/Import/SheetMakeup.php`;
  `templates/plants/show/traits.php`, `templates/plants/form-traits.php`,
  `templates/plants/index.php` (the filter's hidden label), `templates/admin/lists/show.php`;
  `tests/Plants/PlantTraitTest.php`, `tests/Import/SheetCellsTest.php`,
  `tests/Import/SheetRowMapperTest.php` (the new words).
- Not touched: `PlantFormController`, `PlantService`, `templates/plants/form.php`.
- Docs: `CHANGELOG.md`, `ARCHITECTURE.md`, `DATA_MODEL.md`, `DECISIONS.md` (D164),
  `IMPORT_PLAN.md` section 6, `handoff.md` ("Start here" replaced), the usage log.

All files UTF-8 without a byte-order mark, LF as they were.
**`src/Fields/OptionListService.php` is now 428 lines** (it was 411, already past the
400-line aim): the inheritance needed about 17 lines there. Worth adding to
`REMAINING_WORK_ESTIMATES.md` section 4d if that list is taken up.

## 3. Tests

1189 before, **1201 pass** after (12 new in `TraitStepOneTest`; the step-2 seam test in
`SheetCellsTest` was replaced by a plain one, `testANoughtIsNotPresent`; the old tests'
expected words were updated). New tests cover: the four traits Recessive and no other
list carrying a type; the stored values of the old six states; the database taking only
the three types; "Not present" saved, shown, no pill; the Plants filter finding it and
never as a carrier; the card's type and meaning lines; a new trait needs a type (none,
empty or unknown refused); a type change saved and logged once; another list keeps no
type; a Grower and a Moderator refused (service and HTTP 403); the Admin page shows and
sets the type (422 with the error when missing). No new page and no new colour pair, so
the accessibility and contrast lists are unchanged.

`tools\check-integrity.php` exits 0 on the real database after `0046`.

## 4. What I saw on the test site

Test copy made with `beside`, `0046` applied to it, sample states recorded on
SARR-000001 (one of each kind, and Dwarf switched to Dominant through the service):

- **The plant's Traits card**, desktop and phone (375 px): each trait with "(Recessive)"
  or "(Dominant)" after its name in small grey type; "Not present (0%)" and "? (Unsure)"
  read clearly; the line of seven choices and the two meaning lines below. Header pill
  "Dwarf Het." only. On the phone the name and its type sit on one line above the state.
- **Admin > Dropdown lists > Plant traits** (Test Admin), desktop and phone: "Inheritance"
  dropdown under the add box; each choice reads "Lidless · Recessive"; the Edit form has
  Name and Inheritance. Saving Dwarf back to Recessive from the page worked, flashed
  "Saved the choice "Dwarf"", and logged dominant → recessive. On the phone the choices
  table scrolls sideways as it did before.
- **The Plants list**, `?trait=Lidless&trait_is=not_present`: "1 plant matches: recorded
  as not having Lidless."

The test site was switched off afterwards (`config\test-site.local.php` gone, no server
left listening on 8081).

## 5. For the owner

- **Look at the words and the meaning lines** on any plant's Traits card once a trait is
  recorded; they are in `TraitState::label()` and `TraitInheritance::meaning()` if any
  wording should change. "Heterozygous (Het., 100%)" keeps the "Het." of the pill (D164 1).
- A trait added later must be given a type; one type applies to all traits added in one go.
- The rehearsal (import step 4) will now show the new words, and a 0 in a trait cell is
  accepted (the owner's sheet has none).

## 6. Usage

Read with `get_usage`: before, 5-hour 18%, weekly 6% (Fable weekly 3%); after, 5-hour
**20%**, weekly **7%** (Fable weekly 3%). Within the 6–8 point estimate. Backups:
`C:\xampp\Sarr_Select_Reg_backups\2026-12-10_import-step-1-before` and `-done`.
