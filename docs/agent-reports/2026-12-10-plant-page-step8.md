# The plant page, step 8: the closing check

2026-12-10. Step 8 of `docs/PLANT_PAGE_PLAN.md`, with the owner's yes of 2026-12-10. A check,
not a build: **no code changed, no bug found, no migration.** 1042 tests pass.

## 1. How it was checked

On the test site (`tools\test-env.php beside`, then `serve`) with the large test data
(10,002 plants, 5,000 collection records, 50,010 photo rows). The large seed has no makeup,
traits, sources or later receipts, so a scratch script added them to the copy only, with the
stored keys (`simple_hybrid`, `division`, `carrier`…): about 6,000 plants with a class,
11,012 shares, 4,020 trait rows, "Received as", Number and a source on every record, half
of them ticked. On the popular plant SARR-000003 it set up the cases to look for:

- Test Grower A holds it under their name; source "Secret Nursery" **unticked**; a later
  receipt from "Open Nursery" **ticked** and one from "Closed Nursery" **unticked**.
- Test Grower B holds it **hidden** ("do not show my name"); source "Hidden Source Co"
  **ticked**; a later receipt from "Hidden Receipt Src" **ticked**.

Roles were checked with `curl`, one cookie jar per role, by looking for those names in each
page. The browser (signed in as Test Grower A) was used only for looking and measuring.

## 2. Result by role

Pages: the plant page (every "more holders" page), add-plant and edit-plant forms, the two
collection records' pages and forms, the later-receipt form, the Plants list, the record's
history.

| What | Visitor | Grower A (holder) | Grower B (other / hidden holder) | Moderator | Admin |
|---|---|---|---|---|---|
| Plant page, A's line | Open only | Secret, Open, Closed | Open only | all | all |
| Plant page, B's hidden line | not shown | not shown | own line, "(name not shown to others)", both sources | shown, marked, both sources | same |
| Record page of A (`/copies/1522`) | Open only | all three | Open only | all three | all three |
| Record page of B (hidden) | **both ticked sources shown** (known point, list item 5) | same | own | all | all |
| Edit plant (not its adder) | sign-in | 403 | 403 | form, with reason box | form, with reason box |
| Add plant | sign-in | form | form | form | form |
| Edit record / add receipt | sign-in | own: form with the "show source" box; other's: 403 | same | form with reason box, no "show source" box | same |
| Record history | sign-in | 403 | 403 | shown | shown |
| Private photos of the big record (`/copies/3`) | not listed; page, view and thumb 404 | listed, marked private | not listed; 404 | listed | listed |
| A Moderator's reason (receipt taken off with a reason) | not shown anywhere | not shown | not shown | in the history only | in the history only |

Everything a role should not see stayed hidden. The only thing shown that the owner may want
hidden is the known point about a hidden holding's record page (list item 5).

## 3. Widths and themes

Measured with JavaScript (each page loaded in a frame of the given width; an element past the
edge outside a scrolling box counts as overflow), plus one screenshot each to look.

| Page | 1280 px, light | 375 px, light | 375 px, dark |
|---|---|---|---|
| Plant page (SARR-000373, with makeup) | fits | fits | fits |
| Plant page (SARR-000003, 200 holders) | fits | fits; Collections table scrolls in its card (558 px in 302), Stage table too (749 px) | same |
| Edit plant, add plant | fit | fit | fit |
| Record page, record form, receipt form | fit | fit | fit |
| Big record (`/copies/3`) | fits | fits | — |
| Plants list, filtered | fits | fits; the table scrolls in its card (1,227 px in 302) | same |

No page is wider than the screen. The three tables that scroll sideways inside their card
are the owner's question (list items 1 and 2). New in this check: the plant page's **Stage**
table also scrolls at phone width.

## 4. Speed (test site, PHP's own server, curl, warm, four tries each, visitor and Moderator alike)

| Page | Now | Before |
|---|---|---|
| `/plants/SARR-000003` (popular plant, 200 holders) | 103–126 ms | 97 ms (P9 speed check, before steps 1–7) |
| `/plants/SARR-000006` (201 holders) | 107–112 ms | — |
| `/growers/4` (the big collector) | 330–360 ms | 295 ms (step 6), target 200 |
| `/copies/3` (the big record) | 19–25 ms | 18 ms (P9) |
| `/plants` | 55–61 ms | 58–78 ms (step 7) |
| `/plants?page=100` | 63–69 ms | 65–67 ms |
| `/plants?class=simple_hybrid` | 47–54 ms | 53–63 ms |
| `/plants?species=2` | 47–51 ms | 50–57 ms |
| `/plants?trait=11` | 45–62 ms | 48–71 ms |
| `?class=complex_hybrid&species=2&trait=11&trait_is=shows` | 26–31 ms | 49 ms |
| `?q=flava&species=3&class=simple_hybrid` | 47–51 ms | 48–49 ms |

All under the 200 ms target except the big collector's page, which was already over (P9).
The popular plant's page is about 10 ms slower than before the plan (makeup, traits,
receipts); the big collector's page is 35–65 ms slower than in step 6. Different seed
runs give different data, so part of that may be the data.

## 5. The owner's list

**Answered by the owner on 2026-12-10: see `DECISIONS.md` D160.**

Every open "as built" point of steps 1 to 7 and the points already known, in one place.
Points are of a 5-hour window. "No cost" means the answer is "keep it" or the owner does it
by hand.

### Phone width

1. **The Plants list at phone width** (step 7): still scrolls sideways in its card after
   "Added by" and "Added" were hidden. Which columns give way? The pod × pollen parents and
   From are the widest. Hiding columns: about 1–2. Showing each plant as a block: 3–4.
2. **The Collections table on the plant page at phone width** (steps 5, 6): scrolls
   sideways (558 px in a 302 px card). Which columns give way (Number? From?), or a block per
   holder? About 1–2, or 3–4 for blocks. *New:* the page's **Stage** table scrolls too
   (749 px); the same choice, about 1 more.
3. **The Plants list filters wrap onto two lines** on a desktop (step 7). Keep, or a
   "more filters" fold: about 1–2.
4. **Makeup and Traits stand side by side from about 740 px** (step 3). No cost to keep.

### Who sees what

5. **A hidden holding's record page shows its ticked sources** to anyone with the address
   (steps 5, 6; seen again here: `/copies/1549` shows "Hidden Source Co" and "Hidden Receipt
   Src" to a visitor and another grower). Hide the sources there when the holder hides
   their name: about 1–2 points, a small change to one rule and its tests.
6. *New:* **the holder's own line keeps its place in the Collections table.** A holder with
   many others before them finds their line only after "more holders" (Test Grower B's was
   on the second part). Put one's own line first: about 1.
7. **Only the holder ticks "Show who I received this from"**; a Moderator's save leaves it,
   on the record and on each receipt (steps 5, 6). No cost to keep.
8. **A holder always sees their own line**, marked "(name not shown to others)" when hidden
   (step 5). No cost to keep.

### Words still wanted (D159)

9. **The owner's own words** for: the three hybrid classes, the six trait choices, "Kind of
   plant", the "Received as" choices, and the help lines of the Makeup, Traits, name-parts,
   collection-record and receipt boxes (steps 2–6 use the plan's or the session's words).
   Text only, once given: about 1–2 together.
10. **Smaller wording points:** a hidden source reads "Not shown"; approximate dates "c. Feb
    2025"; a receipt line reads "Later receipt"; the Plants list's line "N plants match: …
    with Flava in their makeup, showing or carrying Lidless" (step 7). Keep, or new words
    in the same job as item 9.
11. **The history lists column names** (`species_share:Flava`, `trait:Lidless`,
    `species_or_hybrid`, "receipt 4: received_as"; steps 2, 3, 4, 6), only Moderators and
    Admins see it. Plain words instead: about 2–3.
12. **Jonesii and Rosea in the species list?** (step 0). The owner can add them under
    Admin > Lists; no cost. The lists are named "Sarracenia species" and "Plant traits" and
    can be renamed there.

### Look

13. **Colours:** eight bar colours by a species' place in the list, so "Sort A–Z" changes
    them and the ninth repeats the first (step 2); one colour for every class pill and for
    every trait pill (steps 2, 3). A colour per species or per class: about 1–2 with the
    contrast test.
14. **Short species names in the list** (step 7): over 7 letters cut to 5 and a full stop
    ("Leuco.", "Purpu."), the full line as a tooltip. Keep or a fixed table: about 1.
15. **The Traits card has no line listing the six choices** (the mock-up's last line); the
    form's help says it (step 3). Adding it: under 1.
16. **Step 1's layout points:** the header photo is the 140 px thumbnail with no caption;
    ID and name are one heading; custom fields of "Identity" stand between Name and Same
    name; the "Name" row is left out when the name is made from its parts (step 4).
    No cost to keep.

### Rules for data

17. **Shares:** at most two decimals; 0 means no share; a species or trait is never deleted,
    only retired; a retired one still shows on plants that have it and in the filters,
    marked "(retired)" (steps 2, 3, 7). No cost to keep.
18. **The Plants list's trait filter:** "carries" means recorded as "Carrier" only; a possible
    carrier or "Unsure" is never listed; the species filter is "any share", no "at least
    50%" (step 7). A "possible carriers too" choice: about 1–2.
19. **Name parts** (step 4): the pick-out form has them too; quotation marks typed round a
    clone name are dropped; a breeder code alone makes no name; 60 characters a part;
    suggestions are case-sensitive ("Flava" and "flava" both offered). Case-blind
    suggestions: under 1.
20. **Later receipts** (step 6): at least one box filled; the date not before the record's
    own nor after "no longer held"; allowed on an ended record; "Take off" deletes (the
    history keeps it). No cost to keep.
21. **"Received as" choices are fixed in the code** (`CopyReceipt::RECEIVED_AS`), not an
    Admin list (step 5). Making it a list: about 2–3.
22. **A makeup or trait change counts as "last changed"** in the foot line (steps 2, 3).
    No cost to keep.
23. **How migration `0037` went in** (out of order; step 3's report, section 0): a look only.

### Speed

24. **The big collector's page: 330–360 ms** (target 200; it was 295 in step 6). The P9
    speed report's choice C (a stored vote count on each photo) is the known mend: 5–8
    points and a migration. Every other page checked is under 130 ms.

### For the owner to do by hand, when they wish (no cost)

25. Make the three custom fields (Kind of plant, Wild locale, Lineage note) and the list
    "Kind of plant" (step 1's report, section 6); fill the receipt boxes of the two
    collection records, the name parts of the two plants, and their Makeup and Traits.

## 6. Housekeeping

- No code changed, so no site-folder backup was needed.
- Test site switched off (`config\test-site.local.php`, the copy and `test-accounts.txt`
  gone); the 20 real photo files in `storage/photos` are still there; the real site's
  `/plants` answers 200. The cookie jars were deleted.
- Usage: 5-hour window 32% → 39% (7 points; estimate 10 to 14); weekly 44% → 45%.
