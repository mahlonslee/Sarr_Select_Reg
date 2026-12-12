# Walk-through sheet

Written 2026-12-10 for the owner's walk of the site (item 2b of
`REMAINING_WORK_ESTIMATES.md`). Your notes become jobs, each with its own estimate (item 2c).

## How to use it

- **Where:** the real site, **http://localhost/Sarr_Select_Reg/** (XAMPP's Apache on).
  Each address below is added to that, for example `/plants` is
  http://localhost/Sarr_Select_Reg/plants.
- **Go in order.** Part A needs no sign-in. Part B needs you signed in as an ordinary member
  (your own account will do: you see what a grower sees, plus a few Admin extras). Part C is
  for Moderators and Admins: your Admin account sees all of it.
- **Where an address has `SARR-…`, `DC-…`, `GO-…` or a number,** open any record from the
  list page above it.
- **Try a phone width too** where it says so: on a phone, or narrow the browser window.
  The **Light / Dark** button at the top switches the theme.
- **Write anything:** "fine", a wrong word, something missing, something you would move.
  Each "Your notes:" line can grow to as many lines as you need. Leave it blank if fine.
- **"New"** marks what changed in the last rounds (D160, the small fixes, Jobs A to C),
  so worth a closer look.
- *Optional:* the test site with the big made-up data (300 members, 10,000 plants) can be
  started by a session for you; it is off now.

---

## Part A. Public pages (no sign-in)

### A1. Home — `/`
Purpose: the first page: what the site is, the registry's numbers, a featured plant, the
newest plants and Growouts.
Look at: do the numbers and "newest" lists say what you want a visitor to see first?
Your notes:

### A2. About — `/about`
Purpose: what the site is for, how records fit together, the stages, what is public.
Look at: **new:** "Who runs the registry" at the bottom is a **draft** to reword (it names
no one). The three sentences from D154 were left for this walk.
Your notes:

### A3. Crosses list — `/crosses`
Purpose: every Directional Cross, with a photo from its plants.
Look at: the columns and the search; at phone width.
Your notes:

### A4. A Directional Cross — `/crosses/DC-…`
Purpose: one pod × pollen pairing, its reciprocal, its Seed Crosses.
Look at: the order of the sections; the link to the reciprocal.
Your notes:

### A5. A Seed Cross — `/seed-crosses/SC-…`
Purpose: one cross made by one person in one year, and its Growouts.
Your notes:

### A6. A Growout — `/growouts/GO-…`
Purpose: one grower's sowing: counts, losses, reports, photos, and "Plants picked out".
Look at: "Plants picked out" (who added each plant); the losses list (D161 will change it to
earliest first, not built yet).
Your notes:

### A7. Plants list — `/plants`
Purpose: every plant record, searchable.
Look at: **new:** the "More filters" fold (species, trait, "shows or carries", and the new
"carries (possible carriers too)"); class words "Pure Species / Primary Hybrid / Complex
Hybrid"; short species names in Makeup ("Purp.", "R. Jonesii"…); each species' fixed colour.
**At phone width (new):** one block per plant, "From", "Added by" and "Added" hidden. A
plant with no name or makeup shows a "—" line for each: keep, or leave the line out?
**Fixed 2026-12-10 (small-fixes-2): the empty lines are left out at phone width; check on a phone.**
Your notes:

### A8. A plant's page — `/plants/SARR-…`
Purpose: the heart of the site: header with stage and pills, Makeup, Traits, who grows it,
photos, reports, Family, stage history.
Look at: **new:** the pill "Lidless Het." for a carrier; the Traits card's line listing the
six choices; your own line first in "who grows it" (when signed in, Part B). The Family
strip shows only relatives that have a public photo, for everyone, Admins too. A plant with
no public photo says "No photo yet", and the Photos card's intro still says "The main photo
above…": reword for that case?
**Fixed 2026-12-10 (small-fixes-2): the wording now fits each case; check on a phone.**
Your notes:

### A9. A grower's record of a plant — `/copies/…` (from "who grows it" on a plant)
Purpose: one grower's holding: where it came from, later receipts, its reports and photos.
Look at: **new:** when the holder hides their name, their sources are hidden too.
Your notes:

### A10. A photo — `/photos/…/view` (click any photo)
Purpose: the photo large, its votes, what it is of.
Look at: **new:** rounded corners on photos everywhere.
Your notes:

### A11. Growers list — `/growers`
Purpose: members with something public under their name, with four counts.
Look at: **at phone width** the table scrolls sideways, so the four counts are off to the
right: fine, or a block per grower like the Plants list?
Your notes:

### A12. A grower's page — `/growers/…`
Purpose: one member's records, plants held, reports and photos.
Look at: **new:** the line under the numbers ("Nothing private is shown" to visitors; to the
grower and to Moderators and Admins it says they see private items, marked "private"). A
member who leaves the Growers list has no page, even for themself.
Your notes:

### A13. Sign in and Register — `/sign-in`, `/register`
Your notes:

---

## Part B. A member's own pages (signed in)

### B1. My account — `/account`
Purpose: name, location and zone, password, photo watermark, the "Growers page" switch.
Look at: D161 will add a "My Growers page" link here (not built yet). What should it do for
a member who has switched the listing off (they have no page)?
Your notes:

### B2. My collection — `/my/collection`
Purpose: the plants you hold.
Your notes:

### B3. Add a plant — `/plants/new`, and edit one — `/plants/SARR-…/edit`
Look at: **new:** the class, shares and traits help lines in your words; species list with
the Purpurea and Rubra forms; name-part suggestions ignore capitals.
Your notes:

### B4. Pick a plant out of a Growout — `/growouts/GO-…/plants/new`
Your notes:

### B5. Add or edit your record of a plant — `/copies/…/edit`, and a later receipt — `/copies/…/receipts/new`
Look at: **new:** "Received as" choices now come from an Admin list.
Your notes:

### B6. Add a Directional Cross, Seed Cross or Growout — `/crosses/new`, then "add" on each page
Your notes:

### B7. Write a report — `/copies/…/reports/new`, and add photos — `/copies/…/photos/new`
Look at: framing a photo; private reports and photos.
Your notes:

### B8. Ask for a stage change — `/plants/SARR-…/requests/new`, and My requests — `/my/requests`
Your notes:

### B9. New: suggest a correction — "Suggest a correction" at the foot of a record, and My suggestions — `/my/suggestions`
Needs two accounts (a second member, and you as the record's creator or as Admin).
1. As a member who did **not** add a plant or cross: open it, choose "Suggest a correction"
   at the foot of the page, pick the field, type what it should say and why.
2. As the member who added it (or as Admin): "My suggestions" in the menu shows a count; open
   the suggestion and press **Make this change**. The record's own edit form opens with the
   suggestion in a box above it. Change the field and save: the suggestion shows "Accepted".
   As Admin on someone else's record, the reason box is already filled in ("Correction
   suggested by …"): keep it or change it.
3. Saving without changing anything leaves the suggestion open and takes you back to it.
4. Try **Decline** (a note is needed) on another one. The member sees the outcome on
   "My suggestions".
Look at: the box above the form on a phone; the home page's "waiting for review" count.
Your notes:

---

## Part C. Moderator and Admin pages

### C1. Review queue — `/reviews` (Moderators and Admins)
Purpose: stage requests waiting for a decision. Open one: `/requests/…`.
Your notes:

### C2. A record's history — "History" link on a record, `/history/plant/…`
Look at: **new:** plain words, not column names ("Flava share", "Trait: Lidless"); a
receipt's note reads "received c. Mar 2025; received as Seedling; …".
Your notes:

### C3. ICPS details — `/plants/SARR-…/icps` (on a Registered Cultivar)
Your notes:

### C4. Admin home — `/admin` (Admin only, as are C5 to C10)
Your notes:

### C5. Users — `/admin/users`
Look at: D161 will add paging (about 50 a page) and a search (not built yet).
Your notes:

### C6. Change log — `/admin/change-log`
Your notes:

### C7. Backups — `/admin/backups`
Your notes:

### C8. Settings — `/admin/settings`
Your notes:

### C9. Custom fields — `/admin/fields`, and the preview of one record type
Your notes:

### C10. Lists — `/admin/lists`
Look at: **new:** "Received as" and the species list (with its new forms) are here.
Your notes:

---

## Anything else

Pages you missed, things across the whole site (wording, colours, the menu, phone use):
Your notes:
