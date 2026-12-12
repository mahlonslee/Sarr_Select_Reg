# Step 6 of the plant page: later receipts (2026-12-09)

Built by a session started by the supervisor session. D159, question f, answer (2). The
owner's yes: 2026-12-09.

## 1. What was built

- **Migration `0040_create_copy_receipts.sql`**: a new table `copy_receipts`, one row per
  later receipt of a collection record: `received_date` (+ `_approx`), `received_as`,
  `number_received`, `from_user_id` or `from_name` (never both), `show_source` (0 to
  start). Nothing that existed changes. D38 stands: still one collection record per plant
  per member. Tried on the test copy, then applied to the real database with
  `tools\migrate.php run` in the agreed order.
- **Code** (all in `src/Collections/`): `LaterReceipt` (one receipt, read-only),
  `LaterReceiptRepository` (SQL), `LaterReceiptService` (the rules: add, change, take off,
  history, the Moderator's reason), `LaterReceiptController` (three addresses under
  `/copies/{id}/receipts/...`). `CopyReceipt::whatArrived()` now reads "Received as" and
  "Number" for both the record and a receipt. `GrowerCopyService::sourceShownTo()` takes an
  optional receipt, so one rule decides every source; `sourceColumns()` is now public so a
  receipt reads "Received from" the same way. `GrowerCopyService` grew by 17 lines.
- **Templates**: `collections/receipt-fields.php` (the "Received from", "Received as" and
  "Number" boxes, now shared by the record's form and the receipt form; the record's form
  looks as before); `collections/receipt-form.php` (add or change); a "Later receipts" card
  on the record's page; further lines under their holder in the plant page's table. Two
  small CSS rules (`.table__subline`, `.table__actions`).
- **Tests**: `tests/Collections/LaterReceiptTest.php` (10 tests); the add and edit pages
  added to `tests/Pages/AccessibilityTest.php`. **1027 pass.**

## 2. "As built" choices for the owner

- **Every box is optional, but a receipt with all of them empty is refused** ("Fill in at
  least one box").
- **The date cannot be surely before the record's own date** (that one is the first
  receipt; the message says to change the record's own date if this one came first), nor
  surely after the date the plant was no longer held. "2024" is not before "May 2024".
- **Receipts are listed by date**, undated last; the same date in the order added. A year
  alone sorts before the months of that year.
- **Receipts can be added and changed while the record is "no longer held"** (unlike
  clones, which must be re-opened first): a receipt is history, not something growing.
- **"Take off" deletes the receipt**; what it said stays in the record's history.
- **History**: every change is in the collection record's own history (`/history/grower-copy/<id>`),
  the field named "receipt 4: received_as" and so on; adding and taking off write one line
  with everything the receipt said. The words are column names, as for step 4.
- **"Show who I received this from" is a box on each receipt**, unticked to start, the
  holder's only. A receipt a Moderator adds starts unticked; a Moderator's change leaves it.
- **On the record's page** the receipts are their own card, "Later receipts", under the
  record's facts (whose date and source are the first receipt). A visitor sees the card
  only when there is a receipt; the holder, Moderators and Admins always (to add one).
- **On the plant page** a receipt line reads "Later receipt" in the Grower column, indented,
  with the holder's name there for screen readers only. Month and year, as the holder's line.
- **One point to look at:** a holder who hides their name has no lines on the plant page
  for visitors (as asked). But the record's own page (`/copies/<id>`) is reachable by its
  address, and there a ticked receipt source is shown to a visitor, exactly as the record's
  own ticked source already was in step 5 (the holder is shown as "A member who does not
  show their name"). Nothing new is exposed by this step, but the owner may want the
  record's page of a hidden holding to hide its sources too (a small job, needs a yes).

## 3. Looked at in a browser

On the test site (`beside`, `serve`) with the large data, migration `0040` on the copy;
receipts typed into the copy through the service (keys, not labels).

- **Holder (Test Grower A), desktop**: the "Later receipts" card with Change and Take off;
  the edit form shows the stored values; ticking the box and changing the number saved and
  showed "(shown to everyone)". First look had "Take off…" wrapping word by word in a
  narrow cell: fixed with `.table__actions` (no wrap).
- **Holder, phone width (375 px)**: the card stacks each receipt as a block; the add form
  fits with no sideways scroll; an empty form gives the "Fill in at least one box" error
  (422); an added receipt sorts by date; Take off removes it.
- **Plant page** (SARR-000003, 200+ holders): the receipt lines sit indented under their
  holder; at phone width the table scrolls sideways in its card, as in step 5 (the owner's
  open point).
- **Visitor** (curl): receipts of named holders with unticked sources read "Not shown";
  the hidden holder's receipts, including a ticked "Hidden Source Co", are not on the plant
  page. See the point at the end of section 2 for the record's own page.
- **Moderator** (curl): every line, the hidden holder's two receipts with their sources, a
  reason box on each Take off, no "show source" box on the form.
- Test site switched off; the 20 real photo files in `storage/photos` are still there.

## 4. Checks after the real migration

Data backup `2026-12-10_001551` (verified) before the run. After: 2 plants, names
unchanged; 2 collection records, every value unchanged; `copy_receipts` empty; integrity
ok, no foreign key problem; 200 on `/`, `/plants`, `/crosses`, `/growers`, `/about`, both
plants and both records. Site-folder backups `2026-12-09_plant-page-step6-before` and
`-done` (20 photo files in each).

## 5. Usage

5-hour window 2% → 19% (17 points; estimate 6 to 8, so one point past twice the estimate, reached while writing these docs at the very end; mostly the
browser check and seeding the large test data); weekly 40% → 43%.
