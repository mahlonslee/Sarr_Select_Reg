# A3 Phase 4 review (2026-12-05, deep-reviewer)

Agent: deep-reviewer (Opus 5.5). No edits. Saved by the supervisor from the agent's reply; findings
not yet verified one by one by the supervisor. Fixes need the owner's go-ahead (Sunday review).

Nothing serious found: no high-severity issues, no missing permission checks, no unescaped output
and no POST form without a CSRF field. The most important finding is a date-order rule that can be
bypassed (finding 1). The test suite passes (136 passed, 0 failed when reviewed).

## Findings, most severe first

**1. Medium: editing a Seed Cross date ignores its existing Growouts**
- Where: `src/Crosses/SeedCrossService.php:166-177`
- What is wrong: `update()` checks the cross date against the harvest date only. The rule "seed cannot be sown before the cross was made" is enforced only when a growout is created or edited (`GrowoutService.php:301`).
- How it fails: SC-000001 has cross date 2024. GO-000001 under it was sown 2025. The SC creator edits the cross date to 2026, and the save is accepted. GO-000001 now shows seed sown a year before the cross existed. The same gap lets the harvest date move after the growouts' sown dates.
- Fix hint: in `SeedCrossService::update`, load `growoutRepository->forSeedCross()` and refuse a cross or harvest date that is surely after any growout's `sownDate`. This mirrors the "sown date cannot move after a loss" rule.

**2. Medium-low: a Growout's sown date is not checked against the harvest date**
- Where: `src/Crosses/GrowoutService.php:301`
- What is wrong: the sown date is compared with `$seedCross->crossDate` only, never with `harvestDate`.
- How it fails: the cross is Jan 2024 and the harvest Oct 2024. A growout sown Mar 2024 is accepted, before any seed existed.
- Fix hint: compare with `$seedCross->harvestDate ?? $seedCross->crossDate`.

**3. Low-medium: a Grower can undo a Moderator's hand-made reciprocal link**
- Where: `src/Crosses/DirectionalCrossService.php:118-122`
- What is wrong: any edit that changes the parent keys calls `removeReciprocalLink()`. That unlinks both crosses, including the other person's record. Unlinking is otherwise reserved for Moderators.
- How it fails:
  - A Moderator hand-links two crosses whose names were typed differently.
  - The creator of one of them edits a parent name.
  - The save unlinks both crosses. Reverting the edit does not relink them.
- Fix hint: either keep a hand-made link when keys change and leave unlinking to Moderators, or show the creator a warning before saving. Also add a test for this case.

**4. Low: crafted date input causes an error page (500)**
- Where: `src/Core/PartialDate.php:79-81`
- What is wrong: `(string) ($parts['year'] ?? '')` throws "Array to string conversion" if a part is an array. Warnings are turned into exceptions, so the visitor gets a 500 instead of a 422 form.
- How it fails: POST `sown_date[year][]=2024`. The same applies to cross_date, harvest_date and loss_date.
- Fix hint: treat any non-string part as `''` (or as invalid) before casting.

**5. Low: when Germinated is empty, losses are unlimited and can leave the growout stuck**
- Where: `src/Crosses/GrowoutService.php:369`
- What is wrong: the loss total is capped only when `germinated !== null`. Seeds sown is never used as a fallback cap.
- How it fails: seeds sown is 10, germinated is empty, and a loss of 50 is accepted. Germinated can then never be filled in: it must be at least 50 and at most 10.
- Fix hint: when germinated is null, cap total lost at seeds sown (if known).

**6. Low: rule checks run outside the transaction that writes**
- Where:
  - duplicate check: `DirectionalCrossService.php:55` and `:96`
  - hand-link checks: `DirectionalCrossService.php:142-152`
  - loss cap: `GrowoutService.php:138-144`
- How it fails:
  - Duplicates: two near-simultaneous submissions of the same cross both pass the check. The second then hits the UNIQUE constraint and shows a raw database error (500) instead of the friendly duplicate message.
  - Hand links and losses have no database constraint behind them. A double-submitted loss form can push total lost past germinated.
- Fix hint: move the checks inside `$this->db->transaction(...)` and re-read the record there. Optionally, catch the UNIQUE violation and turn it into `DuplicateCrossException`.

**7. Low: dates up to next year are accepted for events that have already happened**
- Where: `src/Core/PartialDate.php:44`
- How it fails: a loss, cross date or sown date in 2027 is accepted today.
- Fix hint: add an optional "not in the future" check for event dates, or document why next year is allowed.

**8. Low: the creation log entry holds none of the record's values**
- Where: `SeedCrossService.php:61`, `GrowoutService.php:71`
- What is wrong: the "create" entry stores no values. Once the record is edited, the history no longer shows what was first entered.
- Fix hint: put a short summary in the create entry's detail text, as `DirectionalCrossService` does with "pod × pollen".

**9. Nits (minor clean-ups)**
- **Odd order of checks:**
  - `DirectionalCrossController.php:173-174` shows "Removed the reciprocal link." even when nothing was linked.
  - `GrowoutService.php:168-176` checks that the growout exists before checking the Moderator role, so a Grower learns which growout IDs exist; the role check could come first.
- **Hard-coded lengths:** `templates/crosses/growout-show.php:92` and `:120` use `300` where `GrowoutService::LOSS_NOTE_MAX` should be used.
- **File size:** `GrowoutService.php` is 465 lines, past the ~400-line aim. Repeated code that a small shared helper would remove:
  - `readDate()` in both services
  - the tidy-name code (three copies)
  - the "work out changes, update, log each one" loop
  - the member-or-typed-name rule
- **Milestone code in a comment:** `0007_create_directional_crosses.sql:19` says "Phase 5 adds…". Leave it, because applied migrations must not be edited.
- **Layering:** the controllers' `show()` methods read repositories directly. ARCHITECTURE section 2 says controllers call services; this is a small departure.
- **Untyped null:** `GrowoutController.php:41-46` and `SeedCrossController.php:39-48` use `find()` results without a null check. Foreign keys make this safe today.
- **Search scale:** `/crosses` lists every cross with no paging. It will need paging as the data grows.

## Looks good
- **Permissions:**
  - Every create route needs a signed-in user.
  - Edit and update check `canEdit` in both the controller and the service; a non-owner gets 403, not 422.
  - Reciprocal link and unlink require a Moderator in the service.
  - Striking out a loss is Moderator-only, and the loss must belong to the growout in the address.
- **Escaping:** every dynamic value in `templates/crosses/*.php` and the partial-date input goes through `$this->e()`.
- **CSRF:** every POST form has `csrfField()`.
- **Duplicate crosses:** `ParentName::key` normalisation plus a UNIQUE rule on the key pair. Editing a cross into an existing one is refused.
- **Reciprocals:** linked both ways. A × A never gets a reciprocal. Hand links refuse self-links and crosses already linked. Fixing capitals keeps the link.
- **Losses:**
  - Total lost is capped at germinated.
  - Germinated cannot be lowered below the losses or cleared while losses count.
  - The sown date cannot move after a counted loss, and a loss cannot be dated before sowing.
  - Struck-out losses are left out of the total in both SQL and PHP.
- **Search:**
  - LIKE wildcards are escaped, the text is limited to 150 characters, and all SQL uses placeholders.
  - Record IDs are read with anchored patterns and must be above 0.
  - Non-standard addresses redirect to the standard one.
- **Change log:** every create, edit (per column, with old and new values), link and unlink (both sides), loss, strike-out and custom field change is logged.
- **`PartialDate` and `RecordCode`:** validation and comparisons are sound.
- **Migrations 0007–0010:** CHECK rules, AUTOINCREMENT IDs and indexes are sensible. 0010 only adds columns.
- **Code style:** clear docblocks that state the rules, no chat history in code comments, `declare(strict_types=1)` throughout. Test coverage of the business rules is good.
