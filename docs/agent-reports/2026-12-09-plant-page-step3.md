# Plant page, step 3: Traits

2026-12-09. Step 3 of `docs/PLANT_PAGE_PLAN.md` (D159, answer d), approved by the owner
("Yes, start step 3"). Nothing of steps 4 to 8 was built.

## 0. One thing went wrong: the order of the migration

**Migration `0037` reached the real database before it had run on the test copy, and
before `tools\backup.php make`.** The session ran `tools\migrate.php --help` to see the
tool's options; the tool has none and applied the waiting migration to the real database
(the test site was off). This broke the rule "on a copy first, a data backup just before".

What makes it sound all the same, checked straight afterwards:

- It went in through `tools\migrate.php`, whole, in its transaction, and is recorded in
  `schema_migrations`. The migration only adds one list, its four choices and one empty
  table; no existing row changed.
- The whole suite (964 tests, each on a fresh database built from every migration, `0037`
  included) had passed just before.
- The real database as it was **before** the migration is kept whole in the site-folder
  backup `2026-12-09_plant-page-step3-before` (`storage\database\registry.sqlite`, at
  `0036`, the same two plants). The data backup `2026-12-09_030058` was made right after.
- Afterwards: both real plants and both collection records intact; SARR-000002 still reads
  "Pure species: Alata 100%"; SQLite's integrity check "ok", no broken foreign key; the
  real site 200 on `/`, `/plants`, `/crosses`, `/growers`, `/about` and both plants' pages.
- The test copy made afterwards (a copy of the real database at `0037`) was then used for
  the browser check below.

**For later sessions:** `tools\migrate.php` takes no options; any call applies what is
waiting to the database in use. This is now in the handoff.

## 1. What was built

- **Migration `0037_add_plant_traits.sql`, applied to the real database** (see section 0):
  the list **"Plant traits"** (a list the site itself uses, key `traits`) with
  Anthocyanin-free, Lidless, Veinless, Dwarf; the table `plant_traits`, one row for each
  trait recorded on a plant, holding one of six choices.
- **The form** (add and edit) has a "Traits (optional)" group after Makeup: one dropdown
  for each trait ("Not recorded", then Shows the trait; Carrier; 66%, 50%, 25% possible
  carrier; Unsure), with a line of help saying what the choices mean. Not on the pick-out
  form.
- **The rules** (`Plants\PlantTraitService`): everything optional; the six choices are
  fixed in the code (`Plants\TraitState`); nothing is worked out; a retired trait stays on
  plants that have it and is not offered to others.
- **History:** each change is in the plant's history as `trait:Lidless` with the old and
  new choice in words; a Moderator or Admin changing someone else's plant gives the reason.
- **The Traits card**, beside Makeup on a wide screen and under it on a phone: a row for
  each trait ("Lidless: Carrier"). Once one trait is recorded, every trait is listed and
  the others read "Not recorded". Nothing recorded: no card for a visitor; whoever may
  edit sees "Not recorded" and a link to the form. Custom fields of a section named
  "Traits" are drawn in the card. When only one of Makeup and Traits is drawn, it takes
  the full width.
- **The trait pills** in the header after the class pill, in list order: the trait's name
  for "Shows the trait" ("Anthocyanin-free"), name and "carrier" for "Carrier" ("Lidless
  carrier"). A possible carrier and "Unsure" are in the card only.
- **Colours:** a lavender pill in both themes, apart from the green class pill; the pair
  is in `ThemeContrastTest` (4.5 to 1).
- **Admin > Dropdown lists:** the trait list says "The site itself uses this list" and
  what for; it cannot be deleted or retired and its traits cannot be deleted. Add, rename,
  reorder and retire work as for any list.
- **The merge warning** names the traits as not copied.
- **Tests:** `tests/Plants/PlantTraitTest.php` (28 new); four older tests brought in line
  (a "Traits" field now goes to the Traits card; three lists exist; the merge warning).
  **964 passed, 0 failed.** `AccessibilityTest` passes with a plant that has traits.

## 2. "As built": choices the plan left open

1. **The list is called "Plant traits"** (it can be renamed; the code finds it by its key).
2. **A trait is never deleted, even one no plant has.** Retire it instead.
3. **The help's words for the choices** are this session's, until the owner gives their
   own: "Shows the trait: you can see it on the plant. Carrier: it does not show the trait
   but is known to pass it on. Possible carrier: it may carry the trait, with the chance
   (66%, 50% or 25%) that follows from its parents. Unsure: looked into, and still not
   known." Nothing checks them.
4. **The card has no line listing the choices** (the mock-up's last line); the form's help
   says it.
5. **One colour for every trait pill**, whatever the trait or the choice.
6. **A retired trait that a plant has still shows on that plant**, in its card, its pill
   and its form (marked "retired"); taken off the plant, it is gone from there too.
7. **In the history a trait is listed as `trait:Lidless`**, with the trait's name at the time.
8. **A trait change counts as the record's "last changed"** in the foot line.
9. **Makeup and Traits stand side by side from about 740 px of page width**; below that,
   one above the other.

## 3. For the owner

**To enter a plant's traits:** open the plant, press Edit, go to "Traits (optional)".
For each trait you know something about, choose from its dropdown; leave the rest at
"Not recorded". Save.

**To edit the trait list:** Admin > Dropdown lists > "Plant traits". "Add choices" adds
traits (one per line); "Edit…" renames one; the arrows reorder (the card, the form and
the pills follow); "Retire" takes one off the forms while plants that have it keep it.

**Still wanted:** your own words for the six choices and for the help line.

## 4. Seen in the browser (test site only), and not seen

Seen: a plant with a shown trait, a carrier and a 50% possible carrier (two pills, the
card with "Not recorded" for the fourth), at desktop width as a visitor (dark) and as the
test grower (light), and at 375 px as a visitor (one column, no sideways scroll); a plant
with nothing recorded as the test grower ("Not recorded" and the link in both cards); a
plant with traits only as a visitor (the Traits card at full width); the edit form's
Traits group in the light theme.

**Not seen in the browser** (tests cover them): the phone width in the light theme and as
an editor; a refused form; a retired trait; a custom field inside the Traits card; the
history page's lines; the trait list's page under Admin.

The test site is **off** and its server stopped. Nobody signed in on the real site and no
value was entered there.

Screenshots, beside this report: `2026-12-09-plant-page-step3-desktop-dark-visitor-traits.png`
and `…-desktop-dark-visitor-traits-only.png`. The other views were looked at in the
browser pane, which keeps no files.

## 5. Files

New: `database/migrations/0037_add_plant_traits.sql`; `src/Plants/TraitState.php`,
`PlantTrait.php`, `PlantTraits.php`, `PlantTraitRepository.php`, `PlantTraitService.php`;
`templates/plants/form-traits.php`, `templates/plants/show/traits.php`;
`tests/Plants/PlantTraitTest.php`.

Changed: `src/Fields/OptionList.php` (`TRAITS`, `systemUse()`); `templates/admin/lists/show.php`;
`src/Plants/PlantService.php` (381 to 395 lines: the calls), `PlantController.php` (550 to
571), `PlantCards.php`; `src/Core/App.php` (one method); `templates/plants/form.php`,
`show.php`, `show/header.php`; `public/assets/css/site.css`;
`tests/Pages/ThemeContrastTest.php`, `AccessibilityTest.php` and four older tests.

## 6. Usage and backups

- Usage, read with `get_usage`: **59% of the 5-hour window before; 65% when the code and
  tests were done; 68% after the browser check; 69% with the closing documents nearly done, about 70% at
  the end: 11 points** (estimate 7 to 9; the stop was at 75%). Weekly 34% to 35%.
- Backups: `C:\xampp\Sarr_Select_Reg_backups\2026-12-09_plant-page-step3-before` and
  `2026-12-09_plant-page-step3-done`; the data backup `2026-12-09_030058` (made after the
  migration, see section 0).

## 7. Next

Step 4, **the name in parts**: 8 to 11 points, with a migration (`0038`). It waits for the
owner's yes.
