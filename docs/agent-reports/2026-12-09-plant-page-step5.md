# Step 5 of the plant page: the Collections table (2026-12-09)

Built by a session started by the supervisor session. D159, answers e, f and g.

## 1. What was built

- **Migration `0039_add_copy_receipt_columns.sql`**: `grower_copies.received_as` (text),
  `number_received` (whole number above 0), `show_source` (0 or 1, 0 to start). Tried on
  the test copy, then applied to the real database with `tools\migrate.php run`, in the
  agreed order (site backup `-before`, copy, suite, test site off, data backup
  `2026-12-09_034922`, real run, checks, site backup `-done`).
- **The collection record's form**: "Received as" (Not recorded, Division, Seedling, Seed,
  Tissue culture, Unsure), "Number received", and, for the holder only, the tick-box "Show
  who I received this from" with a line of help. Saved by `GrowerCopyService::update()`;
  the three boxes are read by a new small class `Collections\CopyReceipt`. Each change is in
  the record's history.
- **The record's page**: Received as, Number received; the source as the viewer may read it,
  and for the holder, Moderators and Admins "(shown to everyone)" or "(not shown to others)".
- **One rule for a source**, `GrowerCopyService::sourceShownTo()`, used by both pages.
- **The plant page's table** under "Held in N collections": Grower, Received (month and year,
  `PartialDate::formatMonthYear()`), Received as, Number, From. "Show more" batches kept.
- **Tests**: `tests/Collections/CopyReceiptTest.php` (11 tests); one older test updated
  (a member source is now named to a visitor only with the box ticked). **1017 pass.**

## 2. "As built" choices for the owner

- A source not shown reads **"Not shown"** (not "Not recorded", which would be untrue).
- Approximate dates keep the site's usual **"c. "** ("c. Feb 2025"), not the word "about".
- **Only the holder** ticks "Show who I received this from"; a Moderator's save leaves it.
- The member named as the source also reads their own name, as before.
- The holder now always gets **their own line**, marked "(name not shown to others)" when
  they hide their name. The "N members who do not show their name" text moved under the
  table as its own line ("And 1 member who does not show their name.").
- The "Received as" choices are fixed in `CopyReceipt::RECEIVED_AS` (no database CHECK, so
  a choice can be added without rebuilding the table). Number: 1 to 9999.
- The help lines are the session's words; the owner's own words are still wanted (D159).
- `GrowerCopyService` grew by 27 lines (mostly comments and the per-line source).

## 3. For the owner, on the two existing records

The brief said both records had a typed source. **They do not**: on the real database
both have no date and no "received from" (checked before and after the migration). If the
source was typed into a custom field, that field is shown as before; this step does not
touch it. To fill the new boxes: open the plant, Collections, your name, **Edit**; choose
"Received as", type "Number received", fill "Received from" if wanted, and tick "Show who I
received this from" only if that person or nursery may be named. Save.

## 4. Looked at in a browser (added 2026-12-09, ~05:45 UTC, by the session after the reset)

On the test site with the large data; plant SARR-000836 given four collection records with
receipt values typed into the test copy. No code was changed.

- **Holder (Test Grower A), desktop**: the table reads well; the holder sees their own
  source; a member source with the box ticked is named.
- **Holder, phone width (375 px)**: the page does not overflow; the table scrolls sideways
  inside its card, so Number and From are off to the right until scrolled. A long source
  name makes the table about 640 px wide. **For the owner:** keep the sideways scroll, or
  stack each line as a small card on phones (a small job, needs a yes).
- **The form at phone width**: "Received as" shows the stored choice; "Show who I received
  this from" with its help line; ticking the box and changing "Received as" both save and
  show on the record's page ("(shown to everyone)").
- **Visitor** (curl): only ticked sources are named; an unticked one reads "Not shown";
  holders who hide their name stay a count under the table.
- **Moderator** (curl): every line, hidden holders marked "(name not shown to others)",
  unticked sources named; "c. Mar 2022" for an approximate date; on the record's page
  "(not shown to others)".
- **Step 4's open point**: a 100-character made name at phone width wraps over eight lines
  in the heading, nothing overflows.
- Nothing wrong found. (A first try stored the labels, "Division", in the test copy instead
  of the keys, "division", and the form then saved "Not recorded"; that was the test data,
  not the site: the site only ever stores the keys.)

## 5. Checks after the real migration

2 plants, names unchanged; 2 collection records, every old value unchanged, new columns
empty, box off; integrity ok, no foreign key problem; 200 on `/`, `/plants`, `/crosses`,
`/growers`, `/about` and both plants; a visitor's plant page shows the table with the
owner's line and no source.

## 6. Usage

5-hour window 83% → about 92% (estimate 8 to 10); weekly 37% → 38%.
