# Plan for the seven Copilot review messages

**Status: planned 2026-12-07 (evening of Dec 6, Pacific); nothing built, no code changed.**
Source: the owner's file "Messages for Claude Code (from Copilot reviews, Dec 6 2026)". The
owner's decisions in message 6 are recorded as D99–D103 in `DECISIONS.md`, exactly as written.
Everything else here is planned work or a question for the owner. Section 9 lists every
question in one place; section 8 is the proposed order.

Estimates are shares of one 5-hour window for a **fresh** supervisor session (Opus), with
helper agents where named. They are rough: each step gets its own estimate before it starts.
About 7–8 points of a 5-hour window cost 1 point of the weekly limit.

Self-pollinated crosses (D98) are planned separately in `agent-backlog.md`; several items
below depend on them.

---

## 1. Usage findings and session rules

Copilot's findings from the session logs of Dec 5–6, as relayed (not re-measured here):

- Main Opus sessions were about 94% of cost-weighted usage; helpers about 6% together.
- The average Opus turn re-read about 200–240K tokens of context (largest 366K); 80–90% of
  turns were over 150K.
- Four sessions stayed open in parallel until about 4:08 PM on Dec 6.
- Opus wrote about 1.8M output tokens; all helpers about 330K.
- The "A4c moderator browser test" ran on `deep-reviewer` (Opus).

This fits what the usage log shows: a fresh session did the Phase 7 plan, two build steps and
a fix for 14 points of a window; once that same session grew long, a review and a few small
requests cost 10 points.

### Proposed wording for `REFERENCE.md` (approved 2026-12-06 and added as section 7h; rule 5 there lets the supervisor keep its own short checks)

A new section "7h. Session hygiene", with one line pointing to it from the global `CLAUDE.md`:

> **7h. Session hygiene (approved by the user <date>).** Most usage is the supervisor
> re-reading its own long conversation, not the helpers.
> 1. **One session per step.** At the end of a step the supervisor writes the project's
>    `docs/handoff.md` (what was done, what is next, open questions, last `/usage`), then
>    stops. The user starts a fresh session, or runs `/clear`, and the new session begins by
>    reading the handoff.
> 2. **Long context.** The supervisor cannot read its own context size. The user's `/usage`
>    report shows the session's tokens; when a turn's context passes about 150K, or after
>    about 25 tool calls in one session if no figure is at hand, the supervisor stops at the
>    next safe point (tests passing, nothing half-edited), writes the handoff and asks the
>    user to `/clear` or start a new session.
> 3. **One working session at a time**, unless the user says otherwise. A finished session is
>    left idle or archived, not kept as a second place to work.
> 4. **Long writing goes to the skilled worker.** Plans, checklists, summaries and other
>    documents over about 100 lines are drafted by `fixer` from an outline the supervisor
>    writes; the supervisor reviews and edits. Short entries (a changelog entry, a backlog
>    line, a decision row) the supervisor writes itself: briefing an agent costs more.
> 5. **Browser tests go to `test-runner` or `fixer` only.** A supervisor-tier browser run
>    (`deep-reviewer`, or the supervisor itself) happens only when the user marks it as a
>    comparison run in the usage log.
> 6. **Estimate first, always.** Reviews, planning and "small" requests get an estimate
>    before they start, like build steps.

Notes on the wording:
- Rule 2 differs from Copilot's text because the supervisor has no way to see its context
  size; the tool-call count is the fallback. **Question 1.1.**
- Rule 4 is narrower than Copilot's ("long documents, summaries and changelog entries"):
  a changelog entry is a few lines and an agent job has a fixed cost of 2–5 points.
  **Question 1.2.**
- Rule 5 would also stop the supervisor's own signed-in browser checks, which were cheaper
  than agents in two reviews (curl for set-up, the browser only for looking). **Question 1.3.**
- Rule 6 is an addition, from this session's own overrun.

Item 6 of the message (add the Dec 5–6 figures as the first entry of `usage-log.md`): planned,
under 1 point, with the rule change.

**Recommendation:** approve, with the three questions answered. **Estimate:** 1–2 points to
add the section, the pointer and the usage-log entry.

---

## 2. Database design review

Terms: plan first, no change until approved, one new migration per group, old migrations
never edited, full test suite after each step, `/usage` before and after.

| # | Item | Recommendation | Est. |
|---|---|---|---|
| 2.1 | CHECKs for `plants.stage` and `plant_stage_history.from_stage` / `to_stage` | **Triggers**, not a table rebuild. `plants` is referenced by many tables; rebuilding it safely needs foreign keys switched off, which a migration here cannot do (each runs inside one transaction and may not contain `PRAGMA`). Two `BEFORE INSERT` and two `BEFORE UPDATE` triggers that `RAISE(ABORT)` on a value outside the list give the same protection in one small migration. A test compares the trigger's list with `Stage::cases()`, so the two cannot drift. | 2–3 |
| 2.2 | `tools/check-integrity.php`, report only | Build it. It must open the real database, which today only `tools\migrate.php` may touch: it would open it **read-only**. **Question 2.1.** Checks: orphan photos (by `entity_type`), orphan `field_values`, `plant_votes`, `photo_votes`; `plants.main_photo_id` pointing at a removed photo or another plant's photo. | 3–4 |
| 2.3 | Duplicate `plants.name_key` | Intended: D20 says a name "need not be unique". Record a one-line clarification that this covers the compared form too, and that no unique index is wanted. See also question 6.2 (names of Cultivars). | <1 |
| 2.4 | Indexes: `plants(name_key)`, `plants(stage)`, `plant_votes(user_id)`, `photo_votes(user_id)`, `reports(created_by)` | Check each with `EXPLAIN QUERY PLAN` against the real queries first; add only those a query uses. `grower_copies(plant_id)` is left out, as the message says. At today's size none changes anything a person can notice; they matter for message 7. | 2–3 |
| 2.5 | Date-format guards; Growout sanity checks (propose only) | Dates: the forms already validate through `Core\PartialDate`; a trigger per main date column (`YYYY`, `YYYY-MM` or `YYYY-MM-DD` by `GLOB`) would guard against a bug or a hand edit. Growouts: "germinated <= seeds sown" is **not** checked anywhere today; a cap on losses was built on Dec 5 and needs confirming against "total losses <= germinated". **Question 2.2** (warn or block). Recommended: block in the form with a clear message, since a count that cannot be true is a typing slip; no database rule, because either number may be unknown. | 3–5 |
| 2.6 | D9 cross identity work stays separate | Noted. It is planned with message 5 item 4 and D98. | — |

**Estimate for the group:** 10–15 points over three or four steps.

---

## 3. Test quality review

Terms: the supervisor plans; `fixer` (Sonnet) may write the tests; no production code change
unless a test exposes a real bug, and then stop and report first.

| # | Tests | Notes |
|---|---|---|
| 3.1 | Photo upload abuse: script renamed `.jpg`; image with script appended; huge dimensions; empty file; wrong MIME type. Each refused, nothing in storage, no row | Some exist in `tests/Photos/`; the brief lists which are missing. An image with script appended is a valid image: the expected result is that it is **re-saved** (the appended bytes are gone), not refused. **Question 3.1.** |
| 3.2 | Sign-in: session id changes; CSRF token renewed after sign-in and sign-out | The session id is already renewed at sign-in (`Auth`, `Session::regenerate()`). The CSRF token is kept in the session and is not renewed. The "CSRF-renewal fix from the code review" is **not in these seven messages**. **Question 3.2.** The test is written as the target for that fix and marked as expected to fail until it lands. |
| 3.3 | `ErrorHandler`: production hides paths, SQL and settings; dev shows details | Straightforward. |
| 3.4 | `ModeratorReason`, `EvidenceService` edge cases | Empty and whitespace reasons, length limit, missing settings (defaults), counts exactly at the thresholds. |
| 3.5 | `Flash`, `TemporaryPassword`, `PlantSearch` with `%` and `_` | If `%` or `_` act as wildcards in a search, that is a real bug: stop and report. |
| 3.6 | Invalid dates (2026-02-30), very long names and notes, germinated > seeds sown | The last waits for question 2.2. |
| 3.7 | Selfing tests exist | **Done 2026-12-07** (`tests/Crosses/SelfCrossTest.php`, 19 tests, with D98). Was: after D98 is built; the "same-name prompt" waits for the D98 question. |

How: one `fixer` job for 3.1–3.5 with a firm brief (no reflection, no workarounds; stop and
report), a second for 3.6–3.7 once their decisions exist. The message asks for a Haiku
`test-runner` to run the suite; the project's `CLAUDE.md` says to run it directly because it
takes seconds. **Question 3.3.** Recommended: keep running it directly.

**Estimate:** 8–12 points for both jobs with the supervisor's checks.

---

## 4. Hosting readiness review

Terms: produce `docs/HOSTING_CHECKLIST.md` and a plan; no code change until each item is approved.

| # | Item | Recommendation | Est. |
|---|---|---|---|
| 4.1 | Password recovery | Options for the checklist: (a) an Admin issues a temporary password (exists: `tools\create-user.php`, `TemporaryPassword`; needs an Admin page) — little work, no outside service, does not scale; (b) emailed reset link — needs a mail service, a token table, rate limits, and makes email delivery part of the site. Recommended: (a) now, (b) decided together with new-member safeguards (5.5). **Question 4.1.** | (a) 3–4; (b) 8–12 |
| 4.2 | (**Built 2026-12-07, D140.**) Trusted proxy setting (off by default) for `X-Forwarded-For` and `X-Forwarded-Proto`, with tests | Build before hosting. | 3–4 |
| 4.3 | (**Built 2026-12-07, D139.**) Proof that `TestAccounts` and dev-only tools cannot run with `app.debug` false | A test first; a guard only if the test shows a gap. Cheap and worth doing early. | 1–2 |
| 4.4 | (**Built 2026-12-07, D139.**) Start-up check: refuse to run in production with an empty or short `security.secret` or with debug on | "Production" needs a definition: an explicit `app.environment` setting. Cheap, early. | 1–2 |
| 4.5 | (**Drafted 2026-12-07, `HOSTING_CHECKLIST.md` section 1.**) Host requirements written down | In the checklist. | with 4.8 |
| 4.6 | Off-site scheduled backup with `VACUUM INTO`, and a written restore test | This is Phase 8's backup work; plan it there. | 5–8 |
| 4.7 | (**Built 2026-12-07, D139.**) Log rotation or size cap for `php-errors.log` | Build before hosting. | 1–2 |
| 4.8 | (**Drafted 2026-12-07, for the owner to review.**) `docs/HOSTING_CHECKLIST.md`: requirements and the pre-launch list | A long document: drafted by `fixer` from an outline (rule 1.4). | 3–5 |

**Recommendation:** write the checklist (4.8, 4.5) when convenient; do 4.3 and 4.4 early;
leave the rest for Phases 8 and 11. **Estimate for the group:** 18–27 points in all.

---

## 5. Deep-dive review

Fixes:

| # | Item | Recommendation | Est. |
|---|---|---|---|
| 5.1 | Photo views counted once per visitor per photo per day; known bots skipped; the uploader still not counted (D73) | This replaces choice 2 of "Step 4 as built" (D76/D77): a new decision. Needs a table (photo, visitor key, day). Visitor key: the member's id when signed in, otherwise a keyed hash of the address and the day (the same secret as the rate limiter), so no address is stored. Bots: a short list matched against the browser's name. **Question 5.1.** | 4–6 |
| 5.2 | Pull the open Phase 6 items forward | The vote button is fixed (Dec 7). Left: the three photo tests (2–3 points) and the galleries seen in a browser with real photos, which needs the test copy while the owner uses the site (see "Side-by-side test site" in section 8). | 2–3 |
| 5.3 | Photos made private: cached copies | Recommended: non-public photos are sent with "ask the server every time" (`Cache-Control: private, no-cache` and an ETag), so each view is checked again; public photos keep the hour. No address change needed. A photo that was public an hour ago can still sit in a browser for up to that hour; changing its address on going private would close that too, at the cost of more code. **Question 5.2.** | 2–3 |

Planning only (decisions for the owner, nothing built):

| # | Item | Recommendation | Est. |
|---|---|---|---|
| 5.4 | Remove and merge mistaken Directional Crosses, Seed Crosses and Growouts, and merge existing duplicates once crosses link to plants (D9) | One plan with the D9 identity work and D98, since all three change what makes two crosses "the same". Follow the plant pattern (D27, D29–D31). Needs its own plan document and questions. | plan 3–5; build 12–18 |
| 5.5 | New-member safeguards before going public | Options: Admin approves each new account; email check; first records reviewed. Recommended: Admin approval of new accounts (no email needed), with the email question decided in 4.1. **Question 5.3.** | 4–6 |
| 5.6 | "Suggest a correction" on records a grower cannot edit | After Phase 7: it can reuse the request and review-queue code of step 3. **Question 5.4** (wanted, and when). | 6–9 |
| 5.7 | Paging on My collection | Reuse `Core\Pagination`. | 1–2 |

---

## 6. Phase 7 steps 3–4 plan review

Recorded as decided (D99–D103): the two-Moderator rule is interim and built as a setting; only
an Admin sets, changes or clears the ICPS designation, Moderators may suggest; ICPS is a
designation, not a stage, shown after the stage; the designation makes the plant a Registered
Cultivar at once; ICPS plants are not moved down by the community. `PHASE7_PLAN.md` carries
the changes to steps 3 and 4.

What these change in the plan:
- Step 4's approval rule reads two settings: how many Moderator approvals are needed, and
  whether an Admin alone is enough.
- D87 as first written (a Moderator or Admin ticks ICPS) is replaced: Admin only. A
  Moderator's suggestion is a request of its own kind in the review queue, decided by an Admin.
- `Stages\StageRules`: a plant with the ICPS designation cannot be moved below Registered
  Cultivar while it has it; an Admin clears the designation first. **Question 6.12.**

The open questions, each with a recommendation:

| # | Question | Recommendation |
|---|---|---|
| 6.1 | Allowed starting stage for requests | As proposed: Cultivar only from Select, Registered Cultivar only from Cultivar; ICPS is the exception (D102). |
| 6.2 | Must a plant have a name, and a unique one, to become Cultivar or higher? | A name is required from Cultivar upward. It must be unique among plants at Cultivar or above (compared like parent names); below that, names stay free (D20). The ICPS registered name is kept separately and may equal the plant's name. |
| 6.3 | Open request when a Moderator or Admin moves the plant by hand | Close it automatically with the note "Placed directly by <name>" and a new status "closed", which reads better than "declined". Ask also whether D94 (removed or merged) should use "closed" instead of "declined". |
| 6.4 | Snapshot of the evidence numbers at decision time | Yes, and at the time of asking too: two small text columns on the request. It shows later what the reviewer saw. |
| 6.5 | Repeat requests after a decline (D92) | No waiting period. A repeat request must say what has changed since the decline, in a required box; the earlier decision is shown beside it to the reviewer. A reviewer-set "not before" date can be added later if repeats become a nuisance. |
| 6.6 | A blocked member's open request | It is closed automatically ("The requester's account was blocked"). Anyone else may ask again. |
| 6.7 | Between the first and second Moderator approval | Keep it simple: if the plant's stage changes or the record is removed or merged, the request closes (6.3, D94) and the first approval lapses with it. The first approver can take their approval back until the second is given. |
| 6.8 | Evidence over time (optional, later) | Now, cheaply: "latest grow report" and "latest photo" dates in the evidence card (1–2 points). Later: "collections now and at their highest", which needs history to be kept from the day it is built. |
| 6.9 | Plant search matches the ICPS registered name | Yes, built with the ICPS designation in step 4. |
| 6.10 | "Placed directly by an Admin" on the plant page | Yes: a line in the Stage card when the plant's present stage was reached without a request, with who and when. The stage history already holds the note. |
| 6.11 | Split step 3 | Yes: 3a ask, withdraw, the request page (6–8 points); 3b decide, review queue, My requests (6–8 points); `/usage` stop between. |
| 6.12 | (new) An ICPS plant and "moving down" | While a plant has the ICPS designation nobody moves it below Registered Cultivar; an Admin who clears the designation then chooses its stage. Follows D103. |

Step 3 does not start until these are answered.

---

## 7. Speed review

Terms: the supervisor plans; `test-runner` (Haiku) does the timing runs; plan first.

| # | Item | Recommendation | Est. |
|---|---|---|---|
| 7.1 | Extend the B1 generator (about 10,000 plants, 5,000 crosses, 20,000 reports, 50,000 photo rows reusing a few image files, 20,000 votes, 5,000 copies, some "popular" plants) and re-run the B2 timing: `/plants` list, search and stage filter; a popular plant page; `/my/collection` of a big collector; photo pages; `/crosses`; a big Growout page. Median and slowest ms, page size in KB | `fixer` extends `tools/seed-test-data.php`; `test-runner` times. Needs the test copy on for a while: best with the side-by-side test site. | 6–8 |
| 7.1 done | **Done 2026-12-07:** `tools\seed-test-data.php --size=large`; timings in `docs/agent-reports/2026-12-07-timing.md`. Heavy: popular plant page, My collection, big Growout page. | | |
| 7.2 done | **Done 2026-12-07 (D128):** "latest N, then show more" on a plant's page, a Growout's page, and My collection paged; the per-plant photo queries no longer read every photo. Figures in the timing report, "After item 7.2". | | |
| 7.3 | `PhotoService::mainOfPlants` picks in PHP from every public photo | Move the choice into SQL, one row per plant (pinned, then most votes, newest, views). Rule-heavy: the supervisor, with the existing order tests as the safety net. | 3–5 |
| 7.3 done | **Done 2026-12-07 (D131):** chosen in SQL, one row per plant or cross, same order (pinned, most votes, newest; views were never part of it). 39.5 ms to 19.1 ms on the popular plant. Before it, the same day: the cross pages and `/crosses` (D129) and the Family strip (D130). | | |
| 7.4 | Photos all pass through PHP: measure a 100-thumbnail gallery | Measure first. Serving public thumbnails as plain files makes "made private later" harder (5.3), so decide on the numbers. | 1–2, then a decision |
| 7.4 measured | **Measured 2026-12-07, nothing changed:** about 9.5 ms a thumbnail through PHP against 1.4 ms as a plain file; 100 thumbnails about 1 s of server work on a first view, nothing within the hour after. Real thumbnails average 45 KB each, which matters more. Numbers and five options (A–E) in `docs/agent-reports/2026-12-07-timing.md`, "A gallery of 100 thumbnails". **Decided 2026-12-07 (D132): leave it as it is.** | | |
| 7.5 | Notes for later | Full-text search (FTS5) past about 10,000 plants; storing the evidence summary if it proves slow; the three optional sort indexes from B2. Recorded, not planned. | — |

**Estimate for the group:** 15–23 points.

---

## 8. Proposed order

1. **Message 1, session rules:** answer questions 1.1–1.3, approve the wording, add it (1–2 points).
2. **Message 6:** answer 6.1–6.12 (no cost), then Phase 7 **step 3a**, **3b**, **step 4**, each in its own session (6–8, 6–8, 8–11 points).
3. **Side-by-side test site** (4–6 points): a second address for the test copy, so browser
   checks and timing runs do not take the real site from the owner. It unblocks 5.2, 7.1 and
   every signed-in browser test. Proposed on Dec 7; not one of the seven messages. **Question 8.1.**
   **Built 2026-12-07 (D125):** `tools\test-env.php beside`, then `serve`; `http://localhost:8081/`.
4. **Small fixes from message 5:** the three photo tests, 5.3, 5.1 (8–12 points in all).
5. **Message 2, database:** 2.1–2.4, then 2.5 after its decision (10–15 points).
6. **Crosses:** D98 selfing (8–11 points), then the plan for 5.4 with the D9 identity work.
7. **Message 3, tests:** the first `fixer` job any time after step 2; the second after D98 and 2.5 (8–12 points).
8. **Message 7, speed:** after the test site and the indexes (15–23 points).
9. **Message 4, hosting:** 4.3 and 4.4 early as fillers; the checklist when convenient; the rest with Phases 8 and 11.
10. **After Phase 7:** 5.5, 5.6, 5.7.

All of it together is roughly 110–160 points: 8 to 12 full 5-hour windows, or about 15–21%
of a week for each 100 points. It will not fit before the weekly reset on Monday 10 PM
Pacific; items 1–4 are the ones to aim for.

---

## 9. Every question for the owner, in one place

Session rules (answered 2026-12-06: yes to 1.1 and 1.2; 1.3, the supervisor keeps its own
short checks. Added as `REFERENCE.md` 7h.)
- **1.1** Rule 2: since the supervisor cannot see its context size, is "your `/usage` figure, or about 25 tool calls" acceptable as the trigger for a handoff?
- **1.2** Rule 4: should short entries (changelog, backlog lines) stay with the supervisor, with only long documents drafted by Sonnet?
- **1.3** Rule 5: may the supervisor still do its own short signed-in browser checks (curl for set-up, the browser for looking), or do all of them go to Haiku and Sonnet?

Database
- **2.1** May `tools/check-integrity.php` open the real database read-only? (Today only `tools\migrate.php` may touch it.)
- **2.2** Growout counts (germinated <= seeds sown; losses <= germinated): warn in the form, block in the form, or block in the database? Recommended: block in the form.
- Approve triggers (not a table rebuild) for the stage CHECKs (2.1 in the table)?

Tests
- **3.1** An image with script content appended is a valid picture and is re-saved clean. Is "accepted, and the appended content is gone" the expected result, not "refused"?
- **3.2** Which code review holds the "CSRF-renewal fix"? It is not in the seven messages. Please relay it, or approve the fix as: a new CSRF token at sign-in and at sign-out.
- **3.3** Keep running the suite directly (seconds), not through a `test-runner` agent?

Hosting
- **4.1** Password recovery: Admin-issued temporary password only (recommended for now), or an emailed reset link?

Deep dive
- **5.1** Photo views once per visitor per photo per day, with the visitor identified by member id or a keyed hash of address and day (nothing readable stored): approve as a new decision?
- **5.2** Private photos: "ask the server every time" for non-public photos (recommended), or also change a photo's address when it goes private?
- **5.3** New-member safeguards: Admin approval of new accounts (recommended), email check, or first records reviewed?
- **5.4** "Suggest a correction": wanted, and may it wait until after Phase 7?

Phase 7 (before step 3)
- **6.1–6.12** as in the table in section 6; "yes to all" accepts the recommendations.
  **Answered 2026-12-06: "yes to all"; recorded as D104–D115.**
- In 6.3: should D94 (request closed when the record is removed or merged) say "closed" instead of "declined"?

Order
- **8.1** Build the side-by-side test site as item 3 of the order?

Still open from earlier
- **D98, selfing:** when two different plant records share a name and each is linked as a pod parent, does each get its own self? (Recommended: yes.)
- **D98, selfing:** does ticking "Self" on a cross remove its reciprocal link, with a log entry? (Recommended: yes.)
- **Agent turn limits:** raise `fixer`'s limit of 30 turns, or add a Sonnet `builder` agent with about 80, for long construction jobs? (Changes agent files.)
- **Mobile notifications:** mobile push is off in Claude Code's settings; switch it on if reminders should reach the phone.
- **`model-registry.md`** still says the plan is Pro; correct it at the next rule change?
