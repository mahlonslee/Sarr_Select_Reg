# Phase 5 (Individual Plant Records) code review, 2026-12-06

**Supervisor, 2026-12-06:** M1 (owner decision D35: keep the links, show as removed), M2, M3, L1, L2, L3 and L4 are fixed, with tests for the L6 cases; see `docs/CHANGELOG.md`, "Phase 5 review fixes". L5 is open.

Summary: 0 high / 3 medium / 6 low. No permission hole, no way found to exceed a Growout's "germinated" limit, no unescaped output, no form without a CSRF field. The three medium findings are all about records left inconsistent by remove / merge / restore and by a Growout edit. Test suite run once: 292 passed, 0 failed. Read-only review; nothing was changed. Findings were verified by reading the code, not by running failing scenarios.

---

## M1. Removing a plant leaves every parent link that points at it

File: `src/Plants/PlantRemovalService.php:66-76` (`remove()`); shown by `templates/plants/show.php:57-66` and `templates/crosses/directional-show.php:31-40`.

What is wrong: `ParentLinkService` states "The record linked to must exist and must not have been removed" (`ParentLinkService.php:22`), but that is checked only when a link is made (`parentFrom()`, lines 154-175). A plain `remove()` neither refuses nor clears the links on crosses and plants that name the removed record. (A merge moves them; a plain removal does nothing.)

Failing scenario: DC-000001's pod parent is linked to SARR-000005. A Moderator removes SARR-000005 as "made by mistake". DC-000001, and every plant picked out of its Growouts, still show "(SARR-000005)" as a link, which leads to the 410 "removed" page. The link form on the cross is pre-filled with SARR-000005. Nobody is told, and the removed plant's "Used as a parent" list can no longer be seen to find the places.

Suggested fix: decide the rule (owner decision): either refuse removal while the record is linked as a parent ("unlink or merge first"), or clear the links inside `remove()` with an `unlink` change-log entry each. If links are meant to stay so that Restore brings them back, say so in D27/D29 and show the link as "removed" rather than as a normal link.

## M2. A merge skips the links held by removed plants, so Restore can bring back a link to a merged record (and allow a hidden ancestor loop)

File: `src/Plants/PlantRemovalService.php:182-189` (`moveParentLinks()`), `src/Plants/PlantRepository.php:122-131` (`withParentPlant()` has `AND p.deleted_at IS NULL`), `PlantRemovalService.php:84-105` (`restore()`).

What is wrong: `moveParentLinks()` finds the child plants through `PlantRepository::withParentPlant()`, which leaves out removed plants. A removed (not merged) child therefore keeps its link to the record being merged away. `restore()` checks only room in the Growout, not the restored record's own links.

Failing scenario:
1. SARR-3 (direct entry) has pod parent linked to SARR-1.
2. A Moderator removes SARR-3.
3. A Moderator merges SARR-1 into SARR-2. SARR-3 is skipped, so its link still says SARR-1.
4. A Moderator restores SARR-3. It is live and linked to a merged record (the link forwards, but D30's "links that pointed at the merged record move" was not applied to it).
5. Now SARR-2's parent can be linked to SARR-3: `lineage(SARR-3)` is {3, 1}, which does not contain 2, so the check at `ParentLinkService.php:76` passes. Result: SARR-2 -> SARR-3 -> SARR-1, and SARR-1 is SARR-2. A plant is its own ancestor in everything but the id.

Suggested fix: in `moveParentLinks()` move the links of removed children too (a repository method without the `deleted_at` filter, used only for merging). Optionally make `lineage()` follow `mergedIntoId` so an old stale link cannot hide a loop.

## M3. A Growout's sown date can be moved to after the dates its plants were picked out

File: `src/Crosses/GrowoutService.php:308-333` (`sownColumns()`); the rule it should mirror is `src/Plants/PlantService.php:271-273`.

What is wrong: `PlantService` refuses a picked-out date before the Growout's sown date, but editing the Growout checks the new sown date only against the Seed Cross dates and the losses. No code in `src/Crosses` reads `picked_date` (grep finds nothing).

Failing scenario: GO-000001 sown 2024, SARR-000001 picked out 2025-03. The grower edits the Growout's sown date to 2026. It saves. The plant is now recorded as picked out a year before the seed was sown, and the next edit of that plant fails with "A plant cannot be picked out before the seed was sown" although its date was not touched.

Suggested fix: in `sownColumns()` (already inside the transaction) also compare the new sown date with the picked dates of the Growout's live plants, as is done for losses, with a message naming the plant.

---

## L1. "Not removed" is checked only outside the transaction in three services

File: `src/Plants/PlantService.php:116` then `:121`; `src/Plants/PlantStageService.php:39` then `:58`; `src/Plants/ParentLinkService.php:59` then `:64`.

What is wrong: `canEdit()` mixes the permission (who) with a record state (`!$plant->isRemoved()`). ARCHITECTURE section 4 allows permission checks outside the transaction, but a state that another request can change belongs inside. Each service reads the plant again inside the closure and does not look at `isRemoved()` there.

Failing scenario: the owner submits an edit (or a stage change, or a parent link) at the moment a Moderator removes or merges the record. The owner's request passes `canEdit()` first, waits for the lock, then changes a removed record, with change-log and stage-history rows written after the removal.

Suggested fix: after the re-read inside each closure, stop when `$plant->isRemoved()` (one shared private helper, like `PlantRemovalService::live()`).

## L2. The /plants search does not match "pod x pollen" the way /crosses does

File: `src/Plants/PlantSearch.php:38-41`, `src/Plants/PlantRepository.php:186-190`; compare `src/Crosses/CrossSearch.php:85, 102-110`.

What is wrong: /crosses splits the text at "×" and looks for each half in its own parent. /plants only looks for the whole text inside `pod_key || ' × ' || pollen_key`. Also, for a plant not from a recorded cross that string is the bare `' × '`.

Failing scenario: a plant with parents "S. flava" and "S. purpurea". Searching "flava x purpurea" finds its cross on /crosses but finds nothing on /plants ("s. flava × s. purpurea" does not contain "flava × purpurea"). Searching "×" on its own lists every plant, including those shown as "Not from a recorded cross".

Suggested fix: share the split (`CrossSearch::podAndPollen`) with `PlantSearch`, and build the searched string only when the plant has parents.

## L3. A Moderator acting on a removed record gets a wrong reason

File: `src/Plants/PlantService.php:116-118`, `src/Plants/PlantStageService.php:39-41`, `src/Plants/ParentLinkService.php:59-61`, `src/Plants/PlantController.php:187-189`.

What is wrong: because `canEdit()` is false for a removed record, the 403 says "Only the person who added this plant, Moderators and Admins can change it" to the very people it names.

Failing scenario: a Moderator opens an old tab of a plant that was removed since, and saves the edit form: 403 with that sentence, instead of "SARR-... has been removed".

Suggested fix: check removal separately from permission and give its own message (this falls out of the L1 fix).

## L4. Stale and wrong references in docs and comments

- `docs/ARCHITECTURE.md:156-158`: says `deleted_at` and `merged_into_id` are "planned, not built yet ... no migration has them so far". Migration 0016 has them, and the bullet two lines below describes them as built.
- `src/Plants/PlantService.php:37-38`: the link dropped on a name change is credited to D28; the decision is D32. The class header (line 22) says "D17-D24" though the class also applies D27, D32 and D33.
- `src/Plants/PlantSearch.php:32-33`: the docblock's example `"flava x" finds "S. flava × ..."` is true, but a reader will expect the /crosses behaviour (see L2).

Suggested fix: correct the three texts.

## L5. Logic written twice that will drift

- "Drop the link when the parent's key changed" exists in `src/Plants/PlantService.php:342-363` and `src/Crosses/DirectionalCrossService.php:240-255`, with different ways of detecting the change.
- "One line of text, required, with a maximum" is written in `src/Plants/PlantStageService.php:48-55` and `src/Plants/PlantRemovalService.php:202-211`.
- `src/Crosses/DirectionalCross.php:72, 77` hard-code `'SARR'` instead of `Plant::CODE_PREFIX`.
- The "pod parent name (link)" block is in `templates/plants/show.php:54-67` and `templates/crosses/directional-show.php:28-41`; the "both parents / pod parent / pollen parent" expression is twice in `templates/plants/show.php:128-129, 136-137`.
- `src/Plants/PlantController.php` is 432 lines, over the "about 400" guide in ARCHITECTURE section 6; the remove / restore / merge actions could be their own controller.

Suggested fix: a small shared helper for each of the first two, the constant for the third, a partial for the fourth. None is urgent.

## L6. Rules with no test

Checked against the test names and bodies in `tests/Plants/`:

- Removing a plant that is linked as a parent (M1): no test fixes what should happen.
- Merge then restore of a removed child (M2).
- Growout sown date against picked dates (M3).
- A POST to `/plants/{code}/parents` and `/plants/{code}/edit` on a removed record (only the edit form GET and the stage POST are tested, `PlantRemovalTest.php:65-74`).
- `setCrossParent` to a removed or merged record (only `setPlantParent` is tested for unusable records, `ParentLinkTest.php:70`).
- A merge where a cross has the merged record on both sides (pod and pollen), and that the two change-log rows are written.
- D34 directly: remove one plant from a full Growout, then pick another (the count is asserted, the pick is not).

---

## Checked and fine

- Permissions on every POST address: edit, stage, parents (owner / Moderator / Admin, never on a removed record); remove, restore, merge (Moderator / Admin, checked in the service before anything else); pick-out (whoever may edit the Growout); cross parent link (whoever may edit the cross). Signed-out visitors are sent to sign-in on all of them.
- D22 / D29 / D34: the room check runs inside the transaction for pick-out, restore and the Growout's "germinated" edit; removed plants are not counted. No sequence found that leaves more live plants than germinated.
- "No plant is its own ancestor": `setPlantParent`, `setCrossParent` (including through a cross and through removed records) and both merge directions; all checks run inside `BEGIN IMMEDIATE`. The only gap found is M2.
- Merge: cannot merge into itself, into a removed record, or a removed record away; chains forward correctly (`forwardedTo` guards against loops); a merged record cannot be restored or linked to.
- Removed plants are left out of the list, count, search, same-name warning, Growout list and "Used as a parent" list; the removed page shows only who, when and why.
- D32 on plants and crosses: a change of capitals or spacing keeps the link, a different name drops it and logs `unlink`.
- SQL: placeholders everywhere; the LIKE escape (`addcslashes` with `ESCAPE '\'`) is right; `page()` and `count()` share one filter.
- Change log: create, edit (per field), stage, link / unlink, remove, restore, merge (both records) and every moved link are recorded.
- Templates: every value goes through `$this->e()` (only integers from `Stage::rank()` and fixed strings are printed raw); every form has `csrfField()`; no inline script or style.
- Redirects and status codes: post/redirect/get everywhere, 422 on form errors, 410 on a removed record, loose codes redirect to the standard address.
- Migrations 0014-0016: CHECKs match the documented rules; DATA_MODEL.md matches.
