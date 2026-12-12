# Plant page, step 7: the Plants list (2026-12-10)

Step 7 of `docs/PLANT_PAGE_PLAN.md` (D159, question i, answer B). The owner's yes:
2026-12-09. No migration. Built by a fresh session started by the supervisor session.

## 1. What was built

- **Three new filters beside the Stage filter on `/plants`:** Class (Pure species, Simple
  hybrid, Complex hybrid); Species ("With Flava": every plant with any share of it);
  Trait, with a second dropdown "shows or carries" / "shows" / "carries". They work
  together with each other, the search box and the Stage filter.
- **In the address:** `?q=…&stage=…&class=…&species=<id>&trait=<id>&trait_is=shows|carries`.
  A filtered list can be linked to, and the Previous / Next links keep every filter. A
  value the site does not know is ignored, as the Stage filter always did.
- **A line above the list says what is filtered and how many match:** "61 plants match:
  Complex hybrid; with Flava in their makeup; showing Lidless." With none: "No plants
  match: name or parent matching “zzzz”; with Flava in their makeup." (with "Show all").
- **A "Makeup" column** in short: "Flava 50, Leuco. 50"; the full line ("Simple hybrid:
  Flava 50%, Leucophylla 50%") as a tooltip. "—" when no share is recorded.
- **The class pill and trait pills under the name**, with the plant page's own styles
  (`.class-pill`, `.trait-pill`); no new colours, so `ThemeContrastTest` is unchanged.
- **Code:** `Plants\PlantListFilter` (the choices, read from and written back to the
  address, in words), `Plants\TraitMatch` (shows / carries / either), `PlantSearch`
  (`filterFrom()`, `plantsListed()`; `plantsNamed()` kept for the search box alone),
  `PlantRepository::page()` / `count()` take the filter, `ofPlants()` on
  `PlantMakeupService` and `PlantTraitService` (with batch readers in their repositories),
  `PlantMakeup::shortLine()` / `shortName()`. `PlantController::index()` grew by the calls
  it needs only. CSS: `.plant-filters`, `.plant-list__pills`, `.table__lesser`.
- **Queries:** the species and trait filters are `p.id IN (SELECT plant_id …)` and use the
  indexes `idx_plant_species_shares_species` and `idx_plant_traits_trait` (checked with
  `EXPLAIN QUERY PLAN`). A page's makeups and traits are read in five queries for the whole
  page (species list, classes, shares, trait list, states), by primary key; no query per row.

## 2. "As built": choices for the owner to look at

1. **No column was removed.** Today's eight columns stay, with Makeup added after Name.
   **At phone width (700 px and under) "Added by" and "Added" are hidden** (a plant's page
   has both). The list did not hide columns before; it scrolled sideways. Even so, at
   375 px the rest still scrolls sideways inside its card (table about 1,240 px in a
   317 px box), like the plant page's Collections table. **Which columns give way is still
   the owner's question**: the pod × pollen parents and From are the widest candidates.
2. **"Carries" means recorded as "Carrier" only.** The default, "shows or carries", lists
   both. A possible carrier (66%, 50%, 25%) or "Unsure" is never listed by the filter,
   just as it earns no pill.
3. **Short species names:** a name over 7 letters is cut to its first 5 and a full stop
   (Leuco., Psitt., Purpu., Alaba., Oreop.); Alata, Flava, Minor, Rubra stay whole. A rule,
   not a fixed table, because an Admin can add and rename species.
4. **The class is a pill under the name**, as in the plant page's header, not words in the
   Makeup column. What the shares leave of 100 reads "Unknown 25".
5. **Retired species and traits stay in the filters**, marked "(retired)", because plants
   may still have them.
6. **The species filter is "any share"**: no "at least 50%" choice.
7. **The filters wrap onto two lines** on a desktop (six controls); the trait's "shows or
   carries" may sit on the line below its trait.
8. The summary line's words ("with Flava in their makeup", "showing or carrying Lidless",
   "name or parent matching …") are the session's; the old two messages for search alone
   and stage alone became this one line ("No plants match: at the stage Select.").

## 3. Checks

- **Tests:** `tests/Plants/PlantListTest.php`, 15 tests: each filter alone, the trait's
  three readings, combinations with search and stage, combinations that match nothing,
  unknown values ignored, the address written back, count and pages, the summary line,
  the empty message, the form keeping its choices, a retired species, the Makeup column
  and pills, the short names, and the page's batch reads equal to the plant page's.
  One message in `PlantStageTest` changed to the new line. **1042 tests pass.**
- **Browser** (test site `beside` with the large data, makeup and traits added to the
  copy with the stored keys: 6,002 plants with a class, 13,005 shares, 4,723 trait rows):
  as Test Grower A at 1280 px (fits with no sideways scroll; paging keeps the filters) and
  at 375 px (filters wrap, page does not overflow, the two lesser columns hidden, the
  table scrolls in its card); as a visitor by curl (pills, short makeup and tooltip shown).
- Test site switched off; the 20 real photo files in `storage/photos` are still there;
  the real site's `/plants` answers 200, filtered or not.

## 4. Timings (test site, 10,002 plants, PHP's own server, curl, warm)

| Address | Matches | Time |
|---|---|---|
| `/plants` | all | 58–78 ms |
| `/plants?page=100` | all | 65–67 ms |
| `?class=simple_hybrid` | — | 53–63 ms |
| `?species=2` (Flava) | 1,445 | 50–57 ms |
| `?trait=11` (Lidless, either) | 1,609 | 48–71 ms |
| `?trait=11&trait_is=carries` | 700 | 47 ms |
| `?class=pure_species&species=3` | 111 | 46–51 ms |
| `?class=complex_hybrid&species=2&trait=11&trait_is=shows` | 61 | 49 ms |
| `?q=flava&species=3&class=simple_hybrid` | 283 | 48–49 ms |
| `?stage=select&trait=10` | 54 | 44–45 ms |
| `?species=2&page=20` | 1,445 | 52–57 ms |
| `?trait=12&trait_is=shows` | none | 13 ms |
| `?q=zzzz&species=2` | none | 30–33 ms |

For comparison, the big collector's page took 295 ms (step 6).

## 5. Backups and usage

Site-folder backups `C:\xampp\Sarr_Select_Reg_backups\2026-12-10_plant-page-step7-before`
and `-done` (20 photo files in each). No data backup: the real database was not changed.

5-hour window 20% → 29% at the last reading, about 30% at the end (about 10 points; estimate 13 to 17); weekly 43% → 44%.
