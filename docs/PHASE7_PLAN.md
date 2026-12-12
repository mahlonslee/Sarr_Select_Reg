# Phase 7 plan: stage progression and community review

**Status: approved by the owner 2026-12-07** ("Yes to all, proceed"). The answers to section 5
are recorded in `DECISIONS.md` as D79–D94 (Q1–Q16 in order), with D95 for the go-ahead; they
win if this file ever disagrees. **Steps 1, 2, 3a and 3b are built**; see "as built" under section 4. All are confirmed by the owner (D96, D97, D116, D119). Step 4 and the review each start after a stop for `/usage` and the owner's yes.

Sources: `CLAUDE.md` (owner's text), `DECISIONS.md` D5, D25–D27, D30, D40, D49, D61, D63,
and `REBUILD_PLAN.md` sections 1.3 (community review on the old site), 2.6 (workflow rules)
and 2.8 (build phases).

## 1. What Phase 7 delivers

Today a plant can be an Individual Plant Record or a Candidate, set by hand with a note
(D26). The three higher stages exist in the code (`Plants\Stage`) but no plant can reach
them. Phase 7 opens them, each in the way `CLAUDE.md` describes it:

- **Select**: "the end goal of a unique plant at the grower level". The grower decides; the
  page shows whether the plant is backed up in another grower's collection and encourages it.
- **Cultivar**: for a plant that "becomes more widespread" and is "documented in more
  growers' conditions". Reached by a **request** that a Moderator or Admin reviews, with the
  evidence in front of them.
- **Registered Cultivar**: "exemplary, popular, with demand, and presence in many
  collections, well documented". Reached by a request with a stricter approval rule.
- **ICPS Registered Cultivar**: a label on the plant, which also puts it in the Registered
  Cultivar category.
- **Evidence summary** on the plant page: how many collections hold it, in how many growing
  zones, how many grow reports by how many growers, how many photos, how many members have
  voted their interest.
- **Votes of interest in a plant** (left for this phase by D49).
- **Review queue** in the menu for Moderators and Admins, with a count of open requests.

Not in Phase 7: the change-log browser, users and backups screens (Phase 8); the home page
and Growers page (Phase 9); email of any kind.

## 2. Proposed data

Two new tables and a few new columns, each by its own migration in the step that needs it.

`stage_requests` (step 3): one row per request to move a plant up a stage.

| Column | Meaning |
|---|---|
| `id` | Makes the address `/requests/12`. |
| `plant_id` | The plant. |
| `from_stage`, `to_stage` | The stage it had when asked, and the stage asked for. |
| `reason` | The requester's case, required. |
| `requested_by`, `created_at` | Who asked and when. |
| `status` | `open`, `approved`, `declined` or `withdrawn`. |
| `first_approved_by`, `first_approved_at`, `first_note` | Step 4 only: the first of two Moderators to approve a Registered Cultivar request (Q8). |
| `decided_by`, `decided_at`, `decision_note` | Who closed it, when, and their required note. |

The database allows one open request per plant (a unique index on open rows).

`plant_votes` (step 2): `plant_id`, `user_id`, `created_at`; one vote per member per plant.

New columns:

- `plant_stage_history.request_id` (step 3): the request a stage change came from; empty for
  a change made by hand.
- `plants.icps_registered`, `plants.icps_name`, `plants.icps_note` (step 4): the ICPS label,
  the name it is registered under, and where that is published.

Nothing here is deleted: a request is closed, never removed.

## 3. How it fits the code

One new area, `src/Stages/`, in the same shape as the others:

- `StageRules`: the one place that says who may move a plant from which stage to which, by
  hand or by request. `Plants\PlantStageService` asks it instead of holding the rule itself.
- `StageRequest`, `StageRequestRepository`, `StageRequestService` (ask, withdraw, decide;
  rules checked inside the transaction, the plant and request read again there).
- `EvidenceService`: builds the evidence summary from what everyone may see (public reports
  and photos, copies still growing). It counts growing zones, never names a place, and
  counts holders who hide their name without naming them (D40).
- `PlantVoteRepository`, `PlantVoteService`.
- `ReviewController` (queue and request pages).

New addresses:

| Address | Page |
|---|---|
| `/plants/SARR-000017/vote` | Vote your interest, or take it back (POST) |
| `/plants/SARR-000017/requests/new` | Ask for the next stage: the evidence, and a reason box |
| `/requests/12` | One request: who asked and why, the evidence, the decision. Open to everyone (Q12) |
| `/requests/12/decide`, `/requests/12/withdraw` | Approve or decline with a note; withdraw (POST) |
| `/reviews` | Open requests, oldest first; in the menu with a count, for Moderators and Admins |
| `/my/requests` | The signed-in member's own requests and how they were decided |
| `/plants/SARR-000017/icps` | Set or clear the ICPS label (POST, Moderators and Admins) |

The plant page gains the evidence summary, the vote button, the request in progress (if
any), and the ICPS label beside the stage pill. The plant list's stage filter gains the
three stages; "Registered Cultivar" there includes the ICPS ones.

Opening a request never decides it: the reviewer must choose, write a note and confirm
(carried over from the old site).

## 4. Steps

Each step ends with tests passing, docs updated, a backup, and a stop for `/usage` and the
owner's yes. Estimates are shares of one 5-hour window, set from what the Phase 6 steps
measured in a fresh session.

| Step | Work | Estimate |
|---|---|---|
| 1 | Select: set by hand with a note; moving back down; `StageRules`; "Backed up in N other collections" and the prompt on the plant page; stage filter | 6–9% |
| 2 | Votes of interest in a plant; the evidence summary on the plant page | 7–10% |
| 3 | Requests for Cultivar: ask, withdraw, the request page with evidence, decide with a note, the review queue in the menu, My requests, stage history linked to the request | 10–14% |
| 4 | Registered Cultivar: the approval rule (Q8); the ICPS label and category. *Split on 2026-12-07 into 4a (requests and the approval rule) and 4b (ICPS, search and filter); both built.* | 7–10% |
| Review | After step 4: code review by one helper agent, signed-in browser tests role by role on the test copy, fixes | 12–16% |

Whole phase: about 42–59% of one 5-hour window, about 6–8% of the weekly limit.

### Step 1 as built (2026-12-07)

Built as planned; no migration was needed. Choices made where the decisions do not spell it
out. **Confirmed by the owner, 2026-12-07 (D96).**

| # | Choice | Why, or what else it could be |
|---|---|---|
| 1 | A **Moderator** places someone else's plant directly at any stage **up to Cultivar**. Making a plant a Registered Cultivar directly, or moving one down from it, is for an **Admin** only. | D80 says a Moderator can place a plant at any stage, but D86 wants two Moderators or an Admin for Registered Cultivar. One Moderator alone would get round that. |
| 2 | A **Moderator who added the plant themselves** has only the grower's moves on it (up to Select). An Admin can place their own plant at any stage. | D83 and D86 keep the person who added a plant out of its review. The Admin is left free so that long-established cultivars can be entered while the site has one Admin and no Moderators. |
| 3 | The stage note (required from everyone, D26) is also the Moderator's or Admin's reason (D61). There is no second box. | As D61 already says for stage changes. |
| 4 | "Backed up in N other collections" counts growing copies held by anyone **other than the person who added the plant**. It is shown from Select upward, to everyone. | A side effect: when that person hides their name as a holder (D40), the two numbers on the page still show whether they hold a copy. Say if the line should be shown only to them. |
| 5 | A grower with two possible moves (a Candidate can go on to Select or back) picks from a drop-down; with one move there is just a button. | One form, one note box. |

### Step 2 as built, first half (2026-12-07)

Votes of interest are built (D88); the evidence summary is still to do. One difference from
section 3: the vote has its own small controller, `Stages\PlantVoteController`. Choices made:

| # | Choice | Why |
|---|---|---|
| 1 | Moderators and Admins vote like any member (not for a plant they added). | D88 says any signed-in member. |
| 2 | A removed plant record keeps its votes but takes no new ones, and none can be taken back until it is restored. | As for its reports and photos (D27). |
| 3 | Votes are not written to the change log; a vote taken back is deleted. | As for photo votes (D49). |

### Step 2 as built, second half (2026-12-07)

The evidence summary is built (D84, D85), on the plant page for everyone. Choices made,
**confirmed by the owner, 2026-12-07 (D97):**

| # | Choice | Why, or what else it could be |
|---|---|---|
| 1 | "First recorded" is the year the plant record was added to the site. | The "picked out" date is optional and may be approximate. It could be shown instead when recorded. |
| 2 | A growing zone is counted as members typed it on My account ("USDA 8a"); capitals and outer spaces do not matter, but "8a" and "USDA 8a" are two zones. Members with no zone add none. | The zone is free text for now. A fixed list of zones would make the count exact. |
| 3 | Photos counted are those a visitor may see, of the plant's copies and their reports, as in its photo strip. | The same rule as the page's own photos. |
| 4 | The guidelines are shown on every plant's page, at every stage. | They also tell a grower what to work towards. They could be shown only from Select upward. |

### After Copilot's review of steps 3 and 4 (2026-12-07)

The owner's decisions D99–D103 change steps 3 and 4 as follows. **Step 3 does not start
until the owner has answered questions 6.1–6.12 in `REVIEW_QUEUE_PLAN.md` section 6.**

- **Registered Cultivar approval is a setting (D99).** The rule of D86 (an Admin alone, or
  two different Moderators) is interim. Step 4 reads two settings, proposed as
  `review.registered_cultivar.moderator_approvals` (2) and
  `review.registered_cultivar.admin_alone` (true), so the community's own rule can replace it
  without new code.
- **ICPS is a designation, not a stage (D101).** The plant shows its stage, Registered
  Cultivar, with an "ICPS" label directly after it. Q9's wording "ICPS Registered label" is
  replaced by this.
- **Only an Admin sets, changes or clears it (D100).** A Moderator may suggest a change with
  a reason; it goes to the review queue as a request of its own kind, for an Admin to approve
  or decline. `/plants/{code}/icps` is therefore for Admins only.
- **The designation makes the plant a Registered Cultivar at once, whatever its stage (D102).**
- **ICPS plants are not moved down by the community (D103).** Proposed (question 6.12): while
  a plant has the designation, nobody moves it below Registered Cultivar.
- **Step 3 is proposed in two parts** (question 6.11): 3a ask, withdraw and the request page;
  3b decide, the review queue and My requests; a `/usage` stop between. Est. 6–8% each.
- `stage_requests` is likely to gain: a kind (stage or ICPS suggestion), a "closed" status,
  and the evidence numbers as they stood when asked and when decided (questions 6.3, 6.4).

### Step 3a as built (2026-12-07)

Asking, withdrawing and the request page are built (D82, D90, D92, D104, D105, D107, D108).
Choices made where the decisions do not spell it out, **confirmed by the owner, 2026-12-07 (D116)**:

| # | Choice | Why, or what else it could be |
|---|---|---|
| 1 | Only **Cultivar** can be asked for so far. A Cultivar's page offers no request for Registered Cultivar. | Its approval rule is step 4 (D99); a request nobody could decide would only wait. |
| 2 | The name rule (D105) is checked **when asking**: no name, or a name a Cultivar already has, and the request is refused with the reason. | It will be checked again when deciding. It could be left to the reviewer instead. |
| 3 | "After a decline" (D108) means the plant's latest declined request **for the same stage**, whoever made it. A withdrawn or closed request does not count. | D92 lets anyone ask again, so the box is about the plant, not the member. |
| 4 | The person who added the plant may ask for it too. | D82 says any member, for any plant. They are kept out of the decision, not the asking (D83). |
| 5 | The reason and "what has changed" may run to several lines, up to 2000 characters each. | A case for a Cultivar needs more room than a stage note (500). |
| 6 | The kept evidence is the whole summary, guidelines included, so the request page draws it exactly as the plant page does. | D107 says "two small text columns". |
| 7 | The request page shows the evidence **when asked** and, while the request is open, **today's** as well. | The reviewer sees whether things have moved since. |
| 8 | A withdrawn request keeps who withdrew it and when, in the same columns a decision will use. | One pair of columns for every way a request ends. |
| 9 | `stage_requests` has no "kind" column and no first-approval columns yet. | They belong to step 4 (the ICPS suggestion, two Moderators) and are added by its migration. |

**Left for step 3b** (all built since, except the last line; see "Step 3b as built"):

- Deciding, the review queue and My requests.
- Closing an open request automatically when the plant is placed by hand (D106), removed or
  merged (D94), or the requester is blocked (D109). Until 3b such a request stays open and
  only its requester can withdraw it.
- `plant_stage_history.request_id` and the "placed directly" line (D113).
- **D105 where no request is involved:** a Moderator or Admin can still place an unnamed or
  same-named plant at Cultivar by hand, and a Cultivar's name can still be changed to one
  another Cultivar has. **Approved for 3b (D117):** `PlantStageService` and `PlantService` apply the
  same rule.
- The dates of the latest grow report and photo in the evidence card (D111) are not built.

### Step 3b as built (2026-12-07)

Deciding, the review queue, My requests, the automatic closing and the name rule by hand are
built (D83, D93, D94, D105–D107, D109, D113, D117, D118). Choices made where the decisions do
not spell it out, **confirmed by the owner, 2026-12-07 (D119):**

| # | Choice | Why, or what else it could be |
|---|---|---|
| 1 | A decided request **cannot be decided again**, by anyone. To undo an approval a Moderator or Admin moves the plant down by hand, with a reason (D89). | A decision that could be changed quietly would not be a record. |
| 2 | The reviewer's note may run to several lines, up to 2000 characters, like the reason. | A decline should say what the plant still needs. |
| 3 | The stage history line of an approval reads "Request 12 approved", linked to the request. The reviewer's note is on the request, not copied into the history. | One place for the note. |
| 4 | The evidence is kept at the decision for an approval **and** a decline; not for a request that was withdrawn or closed. | D107 says "when it is decided". |
| 5 | **Any** move by hand closes the open request, also the grower setting their own Select back to Candidate, always with the note "Placed directly by <name>". | D106 names Moderators and Admins. After the grower's move the request could not be decided either, as it starts from Select (D104). The grower's case could have its own wording. |
| 6 | The "placed directly" line (D113) is shown only at **Cultivar and above**. | Below that every stage is set by hand, so the line would be on almost every plant. |
| 7 | When a record is merged, only the request of the record merged away is closed. Restoring a removed record, or unblocking a member, does not reopen a closed request; anyone may ask again. | The kept record is still there to be decided. |
| 8 | The queue lists **every** open request, and the menu counts every one. Beside a request the reviewer may not decide (their own, or for a plant they added) it says why. | So a reviewer sees what is waiting for someone else. The count could leave those out. |
| 9 | "My requests" is in the main menu for every signed-in member. | D93 wants the page; where the link sits was open. It could go on My account instead. |
| 10 | The name rule on a rename (D117) is asked only when the name really changes; other capitals or spacing are the same name. A removed record does not hold its name. | A Cultivar entered before the rule can still be edited without first being renamed. |
| 11 | The three new pages are in `Stages\StageRequestController`; there is no `ReviewController` (section 3). | Step 3a already put the request page there. |

**Not covered, for the owner to decide:**

- A removed Cultivar gives up its name (choice 10). If another plant becomes a Cultivar under
  that name and the first record is then **restored**, two Cultivars share the name. Restore
  could refuse, as it does for a full Growout. **Done 2026-12-07 (D126): restore refuses.**
- A Cultivar that was placed by hand **before** this step with no name, or with a name
  another Cultivar has, stays as it is. Nothing looks for such plants; the integrity tool
  could list them (question 2.1 in `REVIEW_QUEUE_PLAN.md`).
- The dates of the latest grow report and photo in the evidence card (D111) are still not built.

### Step 4a as built (2026-12-07)

Step 4 was split in two (its estimate as one piece, 20–28% of a window, was over the 25%
gate). **4a, built:** requests for Registered Cultivar with the approval rule as a setting
(D86, D99, D104, D110). **4b, built since (see "Step 4b as built"):** the ICPS designation, the Moderator's suggestion,
plant search by ICPS name and the list filter (D100–D103, D112, D115).

Choices made where the decisions do not spell it out, **confirmed by the owner, 2026-12-07 (D120):**

| # | Choice | Why, or what else it could be |
|---|---|---|
| 1 | The settings are `review.registered_cultivar.moderator_approvals` (2) and `admin_alone` (true), in `config/config.php`. `moderator_approvals` can be 1 or 2; a higher number is read as 2. | The table keeps one first approval, as section 2 planned. A rule of three or more would need a table of approvals. |
| 2 | With `admin_alone` set to false, an Admin's approval counts as a Moderator's: it can be the first or the second of two. | Otherwise an Admin could not take part at all. |
| 3 | **One** reviewer declines a request for Registered Cultivar, also after a first approval. | D86 speaks of approving only. A decline could need two as well. |
| 4 | Whoever gave the first approval takes no further part: they cannot give the second, and cannot decline. They take their approval back first; then the request is as it was when made, and they may decide again. | The second approval must come from someone else (D86). |
| 5 | The first approval needs a note, like every decision. It is shown to everyone on the request page with the approver's name, at once. | D90: requests and what becomes of them are open. |
| 6 | An Admin can give the second approval after a Moderator's first. | An Admin alone is enough, so an Admin after a Moderator must be too. |
| 7 | A first approval that lapsed (D110), or that came before a decline, **stays on the request** as a record, marked "It lapsed when the request ended without a second." A new request starts with none. | It could be erased when the request closes. |
| 8 | The evidence "when it was decided" is kept at the second approval (or the decline), not at the first. | D107: when it is decided. |
| 9 | Taking an approval back needs no note. It is written to the change log. | It only undoes the approver's own step. |
| 10 | The stage history of the plant names the request, as for Cultivar; who gave each approval is on the request page. | One place for it. |
| 11 | The migration also adds `stage_requests.kind` (`stage` or `icps`), which 4b uses. | One migration for the table instead of two. |

**Not covered, for the owner to decide:**

- A first approver who is **blocked, or is no longer a Moderator**, before the second
  approval: their approval still stands. It could lapse then. **Decided by D123
  (2026-12-07) and built: the approval lapses and the request stays open.**
- The evidence card on a request for Registered Cultivar still shows the **Cultivar**
  guidelines (D84). No guidelines for Registered Cultivar have been decided.
- If the settings ask for two Moderators without `admin_alone` and the site has fewer than
  two people who may decide a request, it waits until there are.

### Step 4b as built (2026-12-07)

The ICPS designation, the Moderator's suggestion, the search and the filter are built
(D100–D103, D112, D115). Step 4 is now complete. Choices made where the decisions do not
spell it out, **confirmed by the owner, 2026-12-07 (D121):**

| # | Choice | Why, or what else it could be |
|---|---|---|
| 1 | The designation is set on its own page, `/plants/{code}/icps`, linked from the Stage card for an Admin ("ICPS designation") and a Moderator ("Suggest an ICPS change"). | It has its own rules and its own people; the plant's edit form is for the grower. |
| 2 | The **registered name is required**; where it is published is optional, one line, up to 500 characters. | D87 asks for both; an older registration may be hard to cite. |
| 3 | A plant given the designation must **have a name of its own that no other Cultivar has** (D105), since it becomes a Registered Cultivar. An unnamed plant is refused until it is named. | The rule from Cultivar upward has no exception so far. The registered name could be copied into an empty plant name instead. |
| 4 | An **Admin who added the plant** may still set its designation. | The site has one Admin, and the fact is the ICPS's, not the Admin's judgement. D86 keeps the adder out of approvals, not out of this. |
| 5 | Clearing needs a **reason** and a **stage**, which may be Registered Cultivar (the plant then stays where it is). | D115 says the Admin chooses. |
| 6 | Setting or clearing the designation by hand **closes the plant's open requests** (a stage request and a suggestion), with the note "The ICPS designation was set by <name>". | They were made for the plant as it was. |
| 7 | **Only a Moderator suggests**; an Admin makes the change directly and is refused on the suggestion form. | D100. |
| 8 | A suggestion is to **set or change** (with the name and publication suggested) or to **clear**. Approving carries it out with those values. Approving a suggestion to **clear leaves the plant a Registered Cultivar**; the Admin moves it by hand afterwards if needed. | The decision form has one note box and no stage box. It could ask the Admin for the stage there. |
| 9 | A plant may have **one open stage request and one open suggestion** at the same time. Moving the plant by hand closes the stage request, not the suggestion. | A suggestion is about a fact outside the site and does not depend on the stage. |
| 10 | An Admin decides a suggestion unless they made it. A declined suggestion is not a decline the next stage request must answer (D108), and a new suggestion after a decline needs no "what has changed" box. | The reason box covers it. |
| 11 | The suggestion keeps the evidence summary when made and when decided, like every request, and the request page shows it. | One page for both kinds. It matters little for an ICPS fact. |
| 12 | The "ICPS" label is shown on the plant page (twice: the heading and the Stage card), the plant list and the ICPS page. It is **not** on the collection pages, the Growout page or the plants-of-a-cross list, which show a stage pill too. | Those lists read the stage without the plant record's other columns. Say if the label should be there as well. |
| 13 | Search matches the registered name only **while** the designation is set. | A cleared designation leaves no name behind. |
| 14 | The database itself keeps a plant with the designation at Registered Cultivar (a CHECK). | So no later code can break D115 quietly. |

**Not covered, for the owner to decide:**

- A plant with the designation can still be **removed or merged away** like any record; the
  designation stays on the removed record and returns with a restore. Merging does not carry
  it to the kept record.
- The **stage history** has no line when a designation is set on a plant that was already a
  Registered Cultivar, or changed, or cleared without a stage change. Those are in the change
  log only (Admin pages).
- The plant list has **no filter for "ICPS only"**; D112 asked for the search and the
  Registered Cultivar filter.
- The About page does not explain the ICPS designation yet.

## 5. Questions and the owner's answers

Each had a recommendation; the owner accepted all sixteen (D79–D94).
| # | Question | Decided (as recommended) |
|---|---|---|
| Q1 | Who makes a plant a **Select**? | The person who added the plant, directly, with a required note, as for Candidate (D26). It is the grower's own decision, so no review. A Moderator or Admin can also set it, giving a reason (D61). |
| Q2 | Must stages be taken **one at a time**? | Yes for growers: Individual Plant Record, then Candidate, then Select, then a request for Cultivar, then a request for Registered Cultivar. A Moderator or Admin can place a plant at any stage directly, with a reason, for long-established clones that are already cultivars when they are entered. |
| Q3 | Does a Select **need** a backup copy in another collection? | No hard rule. The plant page says "Backed up in N other collections" and, at zero, suggests it. `CLAUDE.md` says "usually ... or when possible". |
| Q4 | Who may **ask** for Cultivar or Registered Cultivar? | Any signed-in member who is not blocked, for any plant, with a written reason. One open request per plant at a time. |
| Q5 | Who **decides** a Cultivar request? | One Moderator or Admin, who is neither the requester nor the person who added the plant, with a required note. |
| Q6 | Is there a **minimum of evidence** for Cultivar? | Guidelines, shown beside the evidence and marked met or not met, but not enforced: held in at least 3 collections, public grow reports from at least 2 growers, at least 3 public photos. The reviewer decides. The numbers sit in the settings file so you can change them. |
| Q7 | What does the **evidence summary** show, and to whom? | To everyone: collections now growing it; how many growing zones those cover (zones only, never a place); public grow reports and how many growers wrote them; public photos; votes of interest; the year it was first recorded. |
| Q8 | Who approves **Registered Cultivar**? | An Admin alone, or two different Moderators (the first approves, a second confirms), as on the old site. None of them may be the requester or the person who added the plant. The plant must be a Cultivar first, except through Q9. |
| Q9 | How does the **ICPS** label work? | A Moderator or Admin ticks "ICPS Registered Cultivar" and types the registered name and where it was published. That makes the plant a Registered Cultivar at once, shown with an "ICPS Registered" label, and listed under Registered Cultivar. |
| Q10 | **Votes of interest** in a plant: who, and what do they do? | Any signed-in member, one vote per plant, which can be taken back; not for a plant you added yourself. The count is shown on the plant page and in the evidence. Votes decide nothing on their own. |
| Q11 | Who may move a plant **down**? | Select back to Candidate: the person who added it, with a note. Cultivar down: a Moderator or Admin, with a reason. Registered Cultivar down: an Admin only, with a reason. Every change stays in the stage history. |
| Q12 | Who can **see** requests and decisions? | Everyone: who asked, their reason, who decided and the note, on the plant page and at `/requests/12`. Community approval should be open to the community. |
| Q13 | Can other members **comment** on an open request? | Not in this phase. Votes of interest and grow reports are the community's voice for now; comments can be added later if reviews need them. |
| Q14 | After a request is **declined**, can it be made again? | Yes, at any time, by anyone; the earlier request and its note stay on the plant page. A requester can withdraw their own open request. |
| Q15 | How does a requester **learn** the decision? | On the plant page and on a "My requests" page. The site sends no email. |
| Q16 | What happens to an open request when the plant record is **removed or merged** (D27)? | It is closed automatically as declined, with the note "The plant record was removed" (or merged), and stays on record. *Since D118 the status is "closed", not "declined".* |

## 6. Things to watch

- **Where the rule lives.** `Plants\Stage::isSetDirectly()` and `PlantStageService` hold
  today's rule. Step 1 moves it into `Stages\StageRules`, so there is one place to read who
  may do what, and the tests are written against that class.
- **Privacy in the evidence.** Only public reports and photos are counted, and copies of
  removed plants are not. A member's place is never shown, only how many zones are covered.
- **A merged record keeps its own stage** (D30). The kept record's stage does not change.
- **A Moderator reviewing their own plant.** Q5 and Q8 keep the requester and the plant's
  adder out of the decision. While the site has few Moderators this can leave nobody to
  decide; an Admin then does.
- **Few members at first.** With one real user, Q6's guidelines cannot be met by any plant.
  That is why they are guidelines and not a lock.
- **Open from Phase 6** (`agent-backlog.md`): three missing photo tests, the double-clicked
  vote button, and the galleries not yet seen in a browser with real photos. None blocks
  Phase 7; the review after step 4 can take them in.
