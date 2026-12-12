# Phase 5 plan: Individual Plant Records

**Status: approved by the owner 2026-12-06 ("yes to all").** The answers in section 5 are
recorded in `DECISIONS.md` as D17–D28, which win if this file ever disagrees. **All three steps
were built on 2026-12-06** (see `CHANGELOG.md`).

Two things were built differently from this plan, both noted where they apply:
- A plant from a Growout does not hold a copy of the cross's parent names. They are read
  from the cross each time, so there is nothing to keep in step (section 2 and section 6).
- "Germinated" on a Growout cannot be edited below the number of plants already picked out,
  which the plan did not mention but D22 needs.
- Step 3 added things the decisions do not spell out; they are listed in `CHANGELOG.md`
  as the choices now recorded as D29–D34 (Restore, what a merge moves, links dropped when
  a parent's name changes, the same-name warning shown after saving).

Sources: `CLAUDE.md` (owner's text), `DECISIONS.md` D4–D6, D9, D12, and `REBUILD_PLAN.md`
sections 2.4–2.6 and 2.8.

## 1. What Phase 5 delivers

A unique plant gets a permanent ID (`SARR-000001`, D4) and its own page.

- **Pick out a plant from a Growout.** The plant inherits its parents from the Growout's
  Directional Cross and links back to the Growout, so the chain
  Directional Cross > Seed Cross > Growout > Plant can be followed both ways.
- **Enter a plant directly**, with parents and no Growout (divisions, old clones, plants of
  unknown origin).
- **Plant page:** ID, name, parents, where it came from, stage, the owner's custom fields
  (Field Builder, record type "Individual Plant Record"), who added it and when.
- **Plant list** at `/plants`: search by ID or name or parent, page by page (the paging
  built for `/crosses` is reused), newest first.
- **Candidate stage** (step 2): mark a plant as one to watch, with a note, and keep the
  history of stage changes.
- **Parent links, removal and merging** (step 3): a parent can point at a plant record
  instead of typed text (D9); a wrong record is hidden, never deleted; two records for the
  same plant are merged, with the old ID forwarding to the kept one.

Not in Phase 5 (later phases, as in `REBUILD_PLAN.md`): grower copies and backup copies,
grow reports and photos (Phase 6); Select, Cultivar and Registered Cultivar with community
review, and the ICPS label (Phase 7).

## 2. Proposed data

One new table in step 1, `plants` (migration `0014_create_plants.sql`):

| Column | Meaning |
|---|---|
| `id` | Makes the ID: 17 is `SARR-000017`. Never reused. |
| `growout_id` | The Growout it was picked from; empty for a direct entry. |
| `name` | Optional working name or clone label ("Clone 3", "Big Red"). |
| `pod_parent`, `pollen_parent` | Parent names as typed, for a direct entry. Empty for a plant from a Growout (read from the cross) and for a plant not from a recorded cross. |
| `pod_parent_key`, `pollen_parent_key` | The names in compared form, for search (same as crosses). |
| `stage` | `individual` or `candidate` for now; the later stages arrive in Phase 7. |
| `picked_date`, `picked_date_approx` | When it was picked out or acquired (partial dates allowed). |
| `created_by`, `created_at`, `updated_by`, `updated_at` | Who and when, as on crosses. |

Added in later steps, each by its own migration:

- Step 2: `plant_stage_history` (plant, from stage, to stage, note, who, when).
- Step 3: `pod_parent_plant_id`, `pollen_parent_plant_id` on `plants` and on
  `directional_crosses`; `deleted_at`, `deleted_by`, `delete_reason`, `merged_into_id` on `plants`.

## 3. How it fits the code

A new area `src/Plants/` in the same shape as `src/Crosses/`: `Plant` (the record),
`PlantRepository` (SQL), `PlantService` (rules, inside transactions), `PlantController`,
`Stage` (the list of stages, D5 names), and `PlantSearch`. Templates in `templates/plants/`.
`Core\RecordCode` already builds and reads `SARR-` IDs. Custom fields use the existing
`FieldValueService` with `RecordType::Plant`.

New addresses:

| Address | Page |
|---|---|
| `/plants` | List with search and paging |
| `/plants/new` | Direct entry (signed in) |
| `/plants/SARR-000017` | Plant page |
| `/plants/SARR-000017/edit` | Edit |
| `/growouts/GO-000004/plants/new` | Pick out a plant from this Growout |
| `/plants/SARR-000017/stage` | Step 2: mark or unmark as Candidate (POST) |

The Growout page gains a "Plants picked out" list and a "Pick out a plant" button. The
`/crosses` search box also accepts `SARR-` IDs. "Plants" joins the menu.

## 4. Steps

Each step ends with tests passing, docs updated, a backup, and a stop for `/usage` and your
"yes". Estimates are shares of one 5-hour window.

| Step | When (schedule) | Work | Estimate |
|---|---|---|---|
| 1 | Sun 2–7 PM | `plants` table; pick out from a Growout; direct entry; plant page; edit; `/plants` list with search and paging; custom fields; menu; browser check on the test copy | 25–35% |
| 2 | Mon morning | Stage list in code; Candidate with a required note; stage history table and its display; stage pills on the plant page; filter the list by stage | 12–18% |
| 3 | Mon afternoon | Parent lookup (link a parent to a plant record, on plants and crosses, D9); warning when a similar plant already exists; remove (hide) and merge for Moderators | 20–30% |

Step 1 is one new pattern and stays with the supervisor. The Sunday night agent batch then
reviews it and tests the plant pages in the browser, as planned in the backlog.

## 5. Questions and the owner's answers

The owner accepted every recommendation, so the right-hand column is what was decided.
Q1–Q4 are D17–D20, Q5 and Q6 together are D21, and Q7–Q13 are D22–D28.

| # | Question | Decided |
|---|---|---|
| Q1 | Who may pick out a plant from a Growout? | The person who added the Growout, Moderators and Admins (as D12 for editing). |
| Q2 | Who may enter a plant directly, with no Growout? | Any signed-in member. |
| Q3 | Who may edit a plant record? | The person who added it, Moderators and Admins (as D12). |
| Q4 | Is a name required? Must it be unique? | Optional. Not unique; step 3 shows a warning when another plant has the same name, and lets you continue. |
| Q5 | For a direct entry, are both parents required? | Yes, as free text, so "unknown" or "open pollinated" can be typed. A species plant, not a cross, needs a way to say so: see Q6. |
| Q6 | How is a plant that is not from a cross recorded (a species clone, a division of a wild-type plant)? | Allow "Not from a recorded cross" on direct entry, which leaves both parents empty. Origin (seed, division, tissue culture, NOID) stays a custom field you define (D6). |
| Q7 | Can more plants be picked from a Growout than it germinated? | No, when "germinated" is recorded: the number of plants cannot pass it. Losses are not subtracted, because a seedling can get a record and be lost later. When "germinated" is empty there is no limit. |
| Q8 | When a plant is picked from a Growout, can its parents be edited? | No. They follow the Directional Cross. To change them, correct the cross. |
| Q9 | Are plant records visible to visitors who are not signed in? | Yes, like crosses. Private custom fields stay hidden from them. |
| Q10 | Are the stages a fixed list in the code, or a list an Admin can rename? | Fixed in the code, with the D5 names. The rules of each stage live in code anyway, and a rename would be a small code change. |
| Q11 | Who marks a plant as Candidate, and can it be undone? | The person who added the plant, Moderators and Admins, directly and with a required note. It can be set back to Individual Plant Record the same way. Every change is kept in the stage history. |
| Q12 | Who removes or merges plant records? | Moderators and Admins only, with a required reason. Nothing is deleted: a removed record is hidden from lists and its address says it was removed; a merged record's address forwards to the kept one. |
| Q13 | When step 3 links cross parents to plant records, should typed names be converted automatically? | No. Links are made by hand, one parent at a time; typed names stay valid. |

Still open: the backlog mentions "Copilot's questions" for this plan, but they are not in
any project file. If the owner supplies them, answer them here before the step they affect.

## 6. Risks and how they are handled

- **A Growout's plants and its counts disagree.** The Q7 rule is checked inside the same
  transaction that creates the plant, so two people picking at once cannot pass the limit.
- **Changing a cross's parents after plants exist.** Plants picked from a Growout show the
  cross's current parents (Q8), read from the cross itself, so there is one source and
  nothing to get out of step.
- **IDs.** `SARR-` numbers come from the table's own counter and are never reused, even
  after a record is removed or merged.
- **The real database.** Each step's migration is applied only after a backup; all browser
  checks use the test copy.
