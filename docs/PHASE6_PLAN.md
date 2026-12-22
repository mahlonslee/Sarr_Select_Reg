# Phase 6 plan: collections, grow reports and photos

**Status: approved by the owner 2026-12-06**, "yes to all" except Q3, Q10, Q11 and Q12,
which the owner answered in their own terms. The answers are recorded in `DECISIONS.md` as
D36–D52 (Q1–Q16 are D36–D51, Q17 is D52), which win if this file ever disagrees. **Steps 1
and 2 are built (2026-12-06)**; see "Step 1 as built" and "Step 2 as built" under section 4.
The review planned after step 2, and steps 3 and 4, each still need their own go-ahead.

Still to settle before the step that needs it:
- Step 3: which conversion library is used for HEIC (D45), and how the watermark choice is
  offered (D46). See section 6.

Sources: `CLAUDE.md` (owner's text), `DECISIONS.md` D5–D8, D12, D13, and `REBUILD_PLAN.md`
sections 1.3 (ideas to carry forward), 2.5 (data model) and 2.8 (build phases).

## 1. What Phase 6 delivers

Phase 5 gave each unique plant a record. Phase 6 records who grows it and how it does, which
is what the later stages are judged on (`CLAUDE.md`: a Select is "backed up in another
grower's collection"; a Cultivar is "documented in more growers' conditions ... through
seasonal growth reports, notes, and picture documentation").

- **Grower copies ("My collection").** A member records that they hold a plant. A copy is
  not a new plant: SARR-000017 in three collections is one plant record with three copies.
  The plant page shows how many collections hold it.
- **Backup copies.** A copy in another grower's collection is simply that grower's copy. A
  copy can say who it came from, so the trail from the original grower can be followed.
- **Notes and grow reports.** Dated entries on a copy (how this plant does for this grower)
  or on a Growout (how the batch is doing). Public or private.
- **Photos.** Uploaded from a phone or computer to a copy, a report or a Growout. The site
  makes a display size and a thumbnail, shows a main photo on the plant page and thumbnails
  in the lists, and keeps private photos private.
- **Framing, votes and family galleries** (last step): choose the square crop of a
  thumbnail; vote for photos; see parents, siblings and the same cross side by side.

Not in Phase 6: Select, Cultivar and Registered Cultivar with community review, the
evidence summary and the ICPS label (Phase 7); the Growers page and home page (Phase 9).

## 2. Proposed data

Five new tables, each by its own migration in the step that needs it.

`grower_copies` (step 1): one row per plant per member.

| Column | Meaning |
|---|---|
| `id` | Internal only; a copy has no public ID of its own. |
| `plant_id`, `user_id` | Which plant, held by whom. One copy per plant per member (D38). The clones (divisions) held within it are rows of `grower_copy_clones`, below. |
| `acquired_date`, `acquired_date_approx` | When this grower got it (partial dates allowed). |
| `from_user_id` / `from_name` | Who it came from: a member, or a typed name; both empty when not recorded or when this grower raised it. |
| `show_holder` | 1 = the holder's name is shown on the plant page; 0 = counted, but not named. |
| `ended_date`, `ended_date_approx`, `ended_note` | Set when the grower no longer has it (died, given away, sold). Empty while growing. |
| `created_at`, `updated_at` | When, as elsewhere. |

`grower_copy_clones` (step 1): the clones (divisions) a member lists inside one copy (D38).
Listing them is optional; a copy with none is simply one plant.

| Column | Meaning |
|---|---|
| `id` | Internal. |
| `grower_copy_id` | The copy it belongs to. |
| `label` | The grower's own label, e.g. "bog bed" or "greenhouse pot 2". |
| `ended_date`, `ended_date_approx`, `ended_note` | Set when this clone is gone (died, given away); the copy itself goes on. |
| `created_at`, `updated_at` | When. |

`reports` (step 2): dated notes and grow reports.

| Column | Meaning |
|---|---|
| `id` | Internal. |
| `grower_copy_id` or `growout_id` | What it is about; exactly one of the two. |
| `kind` | `note` or `grow_report`. |
| `report_date`, `report_date_approx` | The date it describes. |
| `body` | The text. |
| `is_public` | 1 = everyone; 0 = the author, Moderators and Admins. |
| `struck_at`, `struck_by`, `struck_reason` | A Moderator can strike out an entry, as for Growout losses; nothing is deleted. |
| `created_by`, `created_at`, `updated_at` | Who and when. |

`photos` (step 3):

| Column | Meaning |
|---|---|
| `id` | Makes the file names and the address `/photos/123/thumb`. |
| `entity_type`, `entity_id` | What it is attached to: `grower_copy`, `report` or `growout`, and nothing else (D47). |
| `watermarked` | 1 = the uploader's username was applied to the display copy (D46). |
| `file_name` | A random name; the files are `storage/photos/<name>.jpg` and `<name>_thumb.jpg`. |
| `width`, `height` | Of the display size. |
| `caption`, `taken_date`, `taken_date_approx` | Optional. |
| `is_public` | As for reports. |
| `frame_x`, `frame_y`, `frame_zoom` | Step 4: the square crop of the thumbnail. |
| `removed_at`, `removed_by` | Set when the photo is taken down (see Q15). |
| `uploaded_by`, `created_at` | Who and when. |

`photo_votes` (step 4): `photo_id`, `user_id`, `created_at`; one vote per member per photo.

Custom fields: `grower_copy` and `report` are already record types in the Field Builder, so
the owner's own fields (growing setup, climate, traits scored in a grow report) need no new
tables.

## 3. How it fits the code

Three new areas, each in the same shape as `src/Plants/`:

- `src/Collections/`: `GrowerCopy`, `GrowerCopyRepository`, `GrowerCopyService`,
  `CollectionController`.
- `src/Reports/`: `Report`, `ReportRepository`, `ReportService`, `ReportController`.
- `src/Photos/`: `Photo`, `PhotoRepository`, `PhotoService` (rules), `PhotoStorage` (files on
  disk), `ImageResizer` (the only class that touches the image library), `PhotoController`.

Photo files live in `storage/photos/`, which the web server does not serve. Every photo is
sent by `PhotoController`, which checks privacy first. This is what keeps a private photo
private even to someone who has its address.

This PC's PHP has most of what is needed (checked 2026-12-06): the GD image library with
JPEG, PNG and WebP, `exif` for the rotation a phone records, and `fileinfo` to check that an
upload really is an image. It cannot read HEIC. HEIC photos are therefore converted to JPEG
in the browser, before upload, by a script that every upload form shares (D45); the server
still accepts only JPEG, PNG and WebP. That script needs one outside library, the first in
this project; see section 6.

Directional Cross and Seed Cross pages get no upload of their own (D47). They list the
Individual Plant Records that come from them (through their Growouts) and show the photos
of those plants' copies and reports and of their Growouts.

New addresses:

| Address | Page |
|---|---|
| `/my/collection` | The signed-in member's copies |
| `/plants/SARR-000017/copies/new` | "I grow this plant" (POST from the plant page) |
| `/copies/45` | One copy: details, reports, photos (public parts visible to all) |
| `/copies/45/edit`, `/copies/45/end` | Change it; record that it is no longer held |
| `/copies/45/reports/new`, `/growouts/GO-000004/reports/new` | Add a note or grow report |
| `/reports/88/edit` | Change one |
| `/copies/45/photos`, `/growouts/GO-000004/photos`, `/reports/88/photos` | Upload (POST). There is no upload on cross or seed cross pages (D47). |
| `/photos/123`, `/photos/123/thumb` | The image files |
| `/photos/123/edit`, `/photos/123/remove`, `/photos/123/vote` | Caption, privacy, frame; take down; vote |

The plant page gains "Held in N collections", the main photo, a photo strip and the public
reports of its copies. The plant and cross lists gain a thumbnail column. "My collection"
joins the menu for signed-in members.

## 4. Steps

Each step ends with tests passing, docs updated, a backup, and a stop for `/usage` and your
"yes". Estimates are shares of one 5-hour window. The three Phase 5 steps each came in near
5–9%, about a third of their first estimates; these estimates take that into account.

| Step | Work | Estimate |
|---|---|---|
| 1 | Grower copies: table; "I grow this plant"; clones within a copy (D38); copy page; edit; end a copy; "My collection"; "Held in N collections" on the plant page; the plants of a Directional Cross and of a Seed Cross listed on their pages (D47); custom fields | 7–10% |
| 2 | Notes and grow reports on copies and Growouts: add, edit, public/private, strike out; shown on the copy, Growout and plant pages; custom fields | 6–9% |
| 3 | Photos: upload (several at once), HEIC conversion in the browser (D45), checks, rotate, resize, thumbnail, optional username watermark (D46), storage, serving with the privacy check, captions, take down; main photo and strip on the plant page; thumbnails in lists; a separate photo folder for the test copy | 13–18% |
| 4 | Framing the thumbnail; photo votes and ranking; family gallery on Growout, plant, Seed Cross and Directional Cross pages (D47) | 9–13% |
| Review | After step 2 and after step 4: a code review and signed-in browser tests by helper agents, then fixes (today's batch: 14% plus 2% for fixes) | 15–18% each |

Step 3 ends with a test only the owner can do: uploading real iPhone HEIC files, from the
phone and from a desktop folder (D45).

### Step 1 as built (2026-12-06)

Built as planned, with these differences from sections 2 and 3:

- A fifth class, `GrowerCopyCloneService`, holds the clone rules, so `GrowerCopyService` stays
  a readable size. `GrowerCopyClone` is the clone's read-only object.
- Extra addresses: `/copies/{id}/reopen`, `/copies/{id}/clones`, and
  `/copies/{id}/clones/{clone_id}/edit`, `/end` and `/reopen` (all POST only).
- `grower_copies` also refuses, in the database, a copy "received from" its own holder.

Choices made where the decisions do not spell it out. **Confirmed by the owner, 2026-12-06 (D64).**

| # | Choice | Why |
|---|---|---|
| 1 | An ended copy can be set back to growing by its holder, a Moderator or an Admin. The old date and note stay in the change log. | Mistakes happen, and a plant can come back; one copy per plant per member (D38) means a second copy is not possible. |
| 2 | While a plant record is removed (D27), its copies stay as they are, are hidden with it (not in My collection, not counted) and cannot be changed. Restoring the plant brings them back. | Simplest and loses nothing. |
| 3 | **changed by D211: a merge moves them.** ~~A merge (D30) does **not** move copies to the kept record: they stay with the merged record, hidden.~~ | D30 moves only parent links; moving copies needs your say. If you want them moved, a member holding both records would need a rule (keep which one?). |
| 4 | "No longer held" needs a date (the year is enough); the note is optional. | D39 says "with a date and a short note"; a year is always known roughly, a reason is not. |
| 5 | "I grow this plant" adds the copy with one click and opens its edit page. A copy made this way, or made automatically (D37), starts with no details, so a *required* custom field on grower copies is only asked for when that form is saved. | The automatic copy cannot ask questions. |
| 6 | **Settled by the owner, D53:** Moderators and Admins no longer pick plants out of someone else's Growout at all, so the question of who gets the copy is gone. | Owner's answer, 2026-12-06. |
| 7 | The automatic copy has no acquired date (the plant's "picked out" date is not copied). | The same date is not stored twice. |
| 8 | "Received from" is a member chosen from a list of all members, **or a typed name** for anyone who is not a member (the box "Or someone else"; owner confirmed 2026-12-06). It, and the acquired date, are shown to everyone on the copy page. | The backup trail (Q6) is the point. The list will need a search box once there are many members. |
| 9 | The copy page is open to everyone (as D24). A holder who turns their name off is "a member who does not show their name" there too. Only the holder can change that choice; a Moderator's edit leaves it alone. | D40. |
| 10 | Ending one clone ends only that clone; the others and the copy go on, and the clones still growing are the ones counted (**owner, D54**). **Added by the owner (D59):** ending the last clone still growing ends the copy too. Ending the *whole copy* leaves its clone lines as they are; they cannot be changed until the copy is set back to growing. A clone ended by mistake can also be set back to growing. Two clones may have the same label. | Keeps the history; the labels are the grower's own. |
| 11 | Plants picked out before this step have no copy: nothing was added for them. Their growers add one with "I grow this plant". | No guessing at who still holds what. |
| 12 | The plant lists on the cross pages show every plant, not a page at a time. | Fine until a cross has hundreds of plant records. |

### Step 2 as built (2026-12-06)

Built as planned, with these differences from sections 2 and 3:

- One more class, `ReportKind`, holds the two labels.
- A report has no page of its own (the plan lists none): it is shown on the page of its copy
  or Growout. Extra address: `/reports/{id}/strike` (POST only).
- `body` may be empty in the database, for a grow report made only of custom fields.

Choices made where the decisions do not spell it out. **Confirmed by the owner, 2026-12-06 (D64).**

| # | Choice | Why |
|---|---|---|
| 1 | **Changed by the owner (D56):** the label can be changed afterwards by the author, Moderators and Admins, with a required note in the change log. ~~The label (Note or Grow report) is chosen when adding, with two buttons, and cannot be changed afterwards.~~ | Keeps the form simple and needs no script. A wrong label is fixed by writing it again. |
| 2 | Custom fields of record type "Grow report / note" appear on **grow reports only**. A note is a date and text. | D43: "what a grow report contains is built from custom fields". Otherwise a required field would be demanded on every short note. |
| 3 | **Added by the owner (D55):** a grow report covers a period, "from" and an optional "to"; one date alone is the period. A note needs text. A grow report needs text **or** at least one custom field filled in. Text is at most 5000 characters. | A grow report can be all scores and no prose. |
| 4 | Every report needs the date it is about (the year is enough). The form starts with today's date. | D42 calls them dated entries. |
| 5 | A report on a copy is written **only by its holder**, not by a Moderator. Moderators and Admins can edit it and strike it out. **Added by the owner (D57):** they must give a reason when they edit, kept in the change log. | D42 as written. |
| 6 | The holder can still add notes to a copy they no longer hold. | "Died of rot in March" is worth recording. |
| 7 | A struck-out report is hidden from visitors and other members. Its author, Moderators and Admins still see it, crossed out, with who struck it and why. It cannot be edited, and a strike cannot be undone. | A report is struck because it should not be read; a Growout loss, by contrast, stays visible. Say if you want an "un-strike". |
| 8 | On the plant page, the reports of **all** its copies are listed, including copies no longer held. A report by a holder who does not show their name says "a member who does not show their name". | D40 would be empty if the report named them. |
| 9 | **Added by the owner (D58):** a report is a Draft (author only), Private (author, Moderators, Admins) or Public. Private reports are not shown to the Growout's or plant's owner unless they are the author, a Moderator or an Admin. | D44. |
| 10 | Reports are listed in full, newest date first, not a page at a time. | Fine until a copy has dozens. |

### Step 3 as built (2026-12-06)

Built as planned, with these differences from sections 2 and 3:

- The upload form has its own page, so the addresses end in `/photos/new` (GET and POST), as
  for reports: `/copies/45/photos/new`, `/growouts/GO-000004/photos/new`,
  `/reports/88/photos/new`.
- One more class, `PhotoSubject`, names the three kinds of record a photo can be attached to.
- `photos` has `clone_id` (D60) and `updated_at`, and not yet `frame_x`, `frame_y`,
  `frame_zoom`: step 4 adds them with the framing. `users` has `watermark_photos` (D67).
- A thumbnail was at most 400 pixels on its longest side; step 4 made it a square.
- The cross lists have no thumbnail yet: a cross has no photos of its own (D47), so that
  comes with the family gallery in step 4. The plant list and My collection have one.

Choices made where the decisions do not spell it out. **Gone through by the owner, 2026-12-06
(D68):** 2, 4, 7, 11 and 13 were changed, as marked; the others stand.

| # | Choice | Why |
|---|---|---|
| 1 | Photos are added to a grower copy **by its holder only**, to a Growout by whoever may edit it (its member, Moderators, Admins), to a note or grow report **by its author only**. | The same people who may write a note there (D42). |
| 2 | **Changed by the owner (D69):** the usable photos are saved and each unusable one is named. ~~An upload is all or nothing: when one file cannot be used, none is saved, and the message names each unusable file.~~ | Easier to understand than "7 of 10 saved". |
| 3 | The caption, date taken, clone and "private" typed on the upload form go on **every** photo sent with it. Each photo can be changed afterwards. Caption: at most 300 characters. | One form for ten photos stays short. |
| 4 | **Changed by the owner (D70):** the date is read from each photo (from a HEIC photo before it is converted), listed on the upload page, and used unless a date is typed. ~~The date taken is optional and typed by hand; it is not read from the photo.~~ | The camera's hidden data is not kept (D46), and a converted HEIC photo has lost it already. |
| 5 | A photo of a report is seen only by those who may read the report: a draft's photos by its author alone; a private or struck-out report's by its author, Moderators and Admins. | D58. |
| 6 | A photo nobody may see answers "not found", the same as a photo that never existed. | Does not give away that a private photo exists. |
| 7 | **Changed by the owner (D71):** Moderators and Admins still see them. ~~While a plant record is removed, its photos are hidden from everyone~~ They cannot be added, changed or taken down. | As for its reports (D27). |
| 8 | The main photo is the newest photo **everyone** may see, for every viewer, also a viewer who may see newer private ones. | D48; one plant, one face. |
| 9 | Taken-down photos are not listed anywhere on the site; the row and the change log keep who uploaded and who removed them. A Moderator or Admin gives a reason; the uploader does not. | D50, D61. |
| 10 | A Moderator or Admin adding a photo to someone else's Growout gives no reason; changing or taking down someone else's photo needs one. | As for notes: adding is not changing someone's record. |
| 11 | **Changed by the owner (D72):** the thumbnail carries the watermark too. The watermark is "© " and the display name, bottom right. It uses a bold system font when the server has one (Arial on this PC), else small built-in letters. A font file can be named in `config.local.php` as `photos.watermark_font`. | No font file had to be added to the project. To be looked at again on the real host (Phase 11). |
| 12 | Browsers may keep a picture for an hour (`Cache-Control: private`), never a shared cache. A photo made private or taken down can so stay visible for up to an hour in a browser that already showed it. | Otherwise every page view fetches every picture again. |
| 13 | **Changed by the owner (D73), to build in step 4:** most votes first, then most views; new photos shown when appropriate. Until then: newest upload first, all of them, not a page at a time. | Fine until a plant has dozens; the gallery is step 4. |

### Step 4 as built (2026-12-06)

Built as planned. The choices made while building, confirmed by the owner (D76, D77):

| # | Choice | Why, or what else it could be |
|---|---|---|
| 1 | Each photo has a page of its own (`/photos/12/view`): the picture large, details, votes, views, the vote button. Thumbnails link to it. | Votes and views need somewhere to live. Voting straight from the strip would be quicker but would crowd it. |
| 2 | A view is one opening of that page by anyone except the uploader. The same person opening it twice counts twice; visitors who are not signed in count. | Simple and cheap. Counting each person once would need a table of who saw what. |
| 3 | A photo is "new" for 14 days. A new photo with no vote is listed ahead of older photos with no vote, behind every photo that has a vote. | D73: "new photos may be shown when appropriate". Could be 7 or 30 days, or new photos could go first of all. |
| 4 | The vote button also takes the vote back. Nobody votes for their own photo. Votes are not written to the change log. | One vote per member per photo (D49). |
| 5 | The thumbnail form has three sliders (across, down, zoom 1× to 4×) and, with the script, the picture with the square on it to click or drag. Moderators and Admins give a reason. | Works without the script too. |
| 6 | The main photo is pinned from the photo's own page ("Pin as the main photo" / "Remove the pin"). Only a photo everyone may see can be pinned; a pinned photo that is later made private or taken down stops being the main photo, and the most voted takes over. | D48 names who may pin. |
| 7 | Cross pages show at most 24 photos, in the D73 order, each linked to its plant or Growout. | Enough for now; a "see all" page can come when a cross has more. |
| 8 | The plant page's "Family" strip shows the main photo of: linked parents, plants from the same Growout, offspring. Relatives with no photo are left out. | Plants of the same cross from another Growout are on the cross's page. |
| 9 | The list of crosses shows, for each cross, the most voted photo that descends from it. | A cross has no photos of its own (D47). |

## 5. Questions and the owner's answers

The right-hand column is what was decided. Q3, Q10, Q11 and Q12 are the owner's own answers;
the rest are the recommendations, accepted.

| # | Question | Decided |
|---|---|---|
| Q1 | Who may add a grower copy? | Any signed-in member, for themselves only, on any plant that has not been removed. Moderators and Admins can correct or end a copy, not create one for someone else. |
| Q2 | Does the person who adds a plant get a copy automatically? | Yes when a plant is picked out of a Growout (the person who grew it out holds it). On direct entry, a box "I grow this plant", ticked by default. |
| Q3 | Can one member have two copies of the same plant? | **Owner:** a person has one record of each plant they have, but can list multiple clones of the same plant within it if they choose to. |
| Q4 | What states does a copy have? | Two, fixed in the code: growing, or no longer held (with a date and a short note such as "died" or "given away"). Finer detail is a custom field you define (D8). An ended copy stays on record but is not counted in "Held in N collections". |
| Q5 | Who sees who holds a plant? | Everyone sees the number of collections. Each holder chooses whether their name is shown (on by default). |
| Q6 | Is "who I got it from" recorded? | Yes, optional: a member or a typed name, plus the date acquired. It gives the backup trail without extra work. |
| Q7 | Who may write a note or report, and who may change it? | On a copy: its holder. On a Growout: whoever may edit the Growout (D12). The author, Moderators and Admins can edit; Moderators and Admins can strike one out with a reason. Nothing is deleted. |
| Q8 | Are notes and grow reports different things? | One kind of record with two labels: "Note" (anything, any time) and "Grow report" (a seasonal summary). What a grow report must contain is built from your custom fields, not fixed in code. |
| Q9 | Are reports and photos public by default? | Yes, with a "private" box. Private ones are seen by their author, Moderators and Admins. |
| Q10 | Which photo files are accepted, and what about iPhone HEIC photos? | **Owner:** HEIC is supported for conversion throughout the site wherever photos are uploaded. People keep HEIC files in cloud folders and upload them from a desktop, so the site cannot rely on JPEG being supplied. JPEG, PNG and WebP are accepted as they are. |
| Q11 | What is kept of each photo? | A display copy (longest side 2000 px) and a 400 px thumbnail. The original file is not kept. Re-saving removes the hidden data a phone adds, including the GPS position, which protects growers' locations. Limits: 20 MB a file, 10 files at once, nothing above 50 megapixels. **Owner adds:** an option to apply the uploader's username as a watermark. |
| Q12 | What can a photo be attached to? | **Owner:** a grower copy, a report or a Growout. Directional Crosses and Seed Crosses need no photos of their own: Individual Plant Records are linked to them, and their pages point to those plants and to the grower copies, reports and Growouts that carry the photos. |
| Q13 | Which photo is the plant's main photo? | The public photo with the most votes; before any votes, the newest. The person who added the plant, Moderators and Admins can pin one instead. |
| Q14 | What can members vote on? | Photos, one vote per member per photo (step 4). Votes of interest in a plant wait for Phase 7, where they count as evidence for a stage. |
| Q15 | What happens when a photo is taken down? | The uploader, Moderators and Admins can take a photo down. The image files are then really deleted, so a photo posted by mistake does not linger; the database row stays, saying who uploaded and who removed it and when. This is the one exception to "nothing is deleted" (D12). |
| Q16 | How is a thumbnail framed? | The uploader drags and zooms a square over the photo (a small script, step 4). Until framed, the thumbnail is the centre square. |
| Q17 | Does a copy of a plant from someone else's Growout need the Growout owner's approval? | No. Anyone can record that they hold a plant. A wrong claim is corrected by a Moderator (Q1). Phase 7's review is where copies are weighed as evidence. |

## 6. Things to watch

- **The HEIC library (D45).** Converting HEIC needs a decoder that neither browsers (other
  than Safari) nor this PHP have. The plan is one open-source script kept in the project
  (`public/assets/vendor/`, a fixed version, no outside server contacted when the site runs),
  loaded only when someone picks a HEIC file. It is the first outside code in the project, so
  step 3 starts by naming the library, its licence and size for the owner's approval before
  anything is downloaded. Converting on the server instead would need extra software on this
  PC and on any future host, which is why the browser is preferred.
- **The watermark (D46)** is drawn into the display copy. Because the original is not kept,
  a watermark cannot be taken off later, and one cannot be added later without uploading
  again. Step 3 proposes how the choice is offered (a box on the upload form, with a default
  on My account).

- **Disk and backups.** Photos will become most of the site's size. The project-folder
  backups copy `storage/photos` each time; once there are many photos the backup routine
  should copy only new files, or keep photos in a separate backup.
- **The test copy.** `tools/test-env.php` copies the database only. Step 3 gives the test
  copy its own photo folder, so test uploads never mix with real photos.
- **Memory.** Opening a large phone photo to resize it needs a lot of memory for a moment.
  This PC allows it; a shared host may not, which is why Q11 has a megapixel limit. To be
  checked again in Phase 11 (hosting).
- **Open from Phase 5.** The L5 tidy-up from the Phase 5 review, and your own walk-through
  of the plant pages with the custom fields a plant record should have. Neither blocks Phase 6.
