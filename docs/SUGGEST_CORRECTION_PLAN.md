# Plan: "Suggest a correction" (D161 point 14, job 8e)

**Status: approved 2026-12-10 (DECISIONS D162: the owner said "Yes to all"; every recommended
answer below is chosen). Built: all three steps done 2026-12-10 (section 4); section 6 says
what is built.**
D162 wins if this file ever disagrees. Each build step then adds its "as built" line to section 6.

Source: D161 point 14 (the owner, 2026-12-10): *a member proposes a fix to a record they
cannot edit; the record's owner or creator can also see and approve it, as well as
Moderators.* Earlier: item 5.6 of `REVIEW_QUEUE_PLAN.md` (question 5.4 there), job 8e of
`REMAINING_WORK_ESTIMATES.md` section 8.

## 1. What it is, and what it can build on

A member reading a record sees something wrong (a misspelt name, a wrong date, the wrong
pod parent typed) on a record they are not allowed to edit. Today they can only tell
someone outside the site. With this feature they press **"Suggest a correction"** on the
record, say what is wrong and what it should be, and why. The person who added the record
and the Moderators see the suggestion, and one of them either **makes the change** (with
the record's normal edit form) or **declines** it with a note. The suggester sees the
outcome on a "My suggestions" page. The site sends no email (D93).

**Who may edit what today** (so who could need to suggest):

| Record | Who may edit it now | Where the rule is |
|---|---|---|
| Plant | the member who added it, Moderators, Admins (not once removed) | `PlantService::canEdit()` |
| Directional Cross | who added it, Moderators, Admins | `DirectionalCrossService::canEdit()` |
| Seed Cross | who added it, Moderators, Admins | `SeedCrossService::canEdit()` |
| Growout | who added it, Moderators, Admins | `GrowoutService::canEdit()` |
| Collection record (grower copy) | its holder, Moderators, Admins | `GrowerCopyReader::canManage()` |
| Note / grow report | its author, Moderators, Admins | `ReportReader::canEdit()` |
| Photo | its uploader, Moderators, Admins | `PhotoReader` |

So "the record's owner or creator" is always one person, the `created_by` (or holder,
author, uploader) of the record, and that person **can already edit it**. Approving a
suggestion is therefore simply making the change they could already make.

**What exists to build on:**

- **The request pattern of Phase 7** (`src/Stages/`): a request row with `status` (`open`,
  `approved`, `declined`, `withdrawn`, `closed`), `decided_by`, `decided_at`,
  `decision_note`; a service with the actions that change something (`StageRequestService`:
  `ask()`, `withdraw()`, `decide()`), a reader with what a page may show and the lists
  (`StageRequestReader`: `queue()`, `openCount()`, `madeBy()`); the review queue
  (`/reviews`) with its count in the menu; "My requests" (`/my/requests`); `RequestCloser`
  that closes open requests when a plant is removed or merged (D94). The suggestion copies
  this shape closely; it does **not** share the `stage_requests` table, whose columns and
  CHECKs are about a plant's stage.
- **`Stages\RequestStatus`** can be reused as it is (`approved` read as "accepted").
- **The edit forms and their services** (`PlantService::update()` and the three cross
  services' `update()`): every check, the custom fields and the change log are already
  there. A suggestion is carried out **through these**, never by writing the record
  directly, so no rule can be skipped.
- **`Audit\ModeratorReason`** (D57, D61): a Moderator changing someone else's record gives a
  reason; the suggestion fills it in for them.
- **`Audit\LoggedKind`** and the history pages: a new logged kind is one case there.
- **`Core\RateLimiter`**: counts recent attempts of an action, for the misuse limits.
- **`Fields\RecordType`** and the field definitions: the list of a record's custom fields,
  for the "which field" choice.

## 2. The questions for the owner

Each has the options and a recommendation. "Yes to all" takes every recommendation.

### 1. Who may make a suggestion?

- **(a) Any signed-in member who is not blocked, on a record they cannot edit themself.**
- (b) Only members who hold the plant, or wrote a report on it.
- (c) Moderators only.

**Recommended: (a).** D161 says "a member"; someone who can edit the record just edits it,
so the button is not shown to them.

### 2. Which records can have a suggestion?

- **(a) Plants and the three cross levels (Directional Cross, Seed Cross, Growout).**
- (b) (a), and also collection records, reports and photos.
- (c) Plants only.

**Recommended: (a).** These are the shared records of the selection chain that other
members read and rely on. Collection records, reports and photos are a member's own
account of their own plants; a mistake there is better raised with the member, and a
Moderator can already fix it (D36, D57).

### 3. What can be suggested?

- **(a) One field per suggestion, picked from the record's fields (built-in and custom),
  or "Something else"; the suggester types what it should say and why. No photos
  attached.**
- (b) A whole copy of the edit form, filled in by the suggester, applied as it stands.
- (c) Free text only ("what is wrong and why"), no field.

**Recommended: (a).** Naming the field shows the reviewer exactly what is meant and lets
the page show the value now beside the value suggested. (b) would apply a stranger's whole
form to someone else's record and would need every form rule a second time. "Something
else" covers what has no field: a wrong parent link, a duplicate of another plant, a wrong
stage (for a stage, the suggestion points to the stage request instead, D82). Photos stay
out: a photo is added to the suggester's own collection record or report, and the
suggestion can say where to look.

### 4. Who sees a suggestion?

- **(a) The suggester, the record's creator, Moderators and Admins. Nobody else.**
- (b) Everyone, on the record's page, like stage requests (D90).
- (c) As (a), and the record's page tells every signed-in member "N corrections
  suggested", without the text.

**Recommended: (a).** A suggestion is often a small mistake of one member pointed out by
another; showing it to everyone puts the creator on the spot. What was changed in the end
is in the record's history anyway (Moderators and Admins, D141).

### 5. How do the creator and the Moderators decide?

- **(a) Both see it from the start; whoever acts first settles it. "Make this change"
  opens the record's normal edit form with the suggestion shown above it, and saving the
  form marks the suggestion accepted. "Already corrected" accepts without a change.
  "Decline" needs a short note.**
- (b) The creator first, alone, for 14 days; then it goes to the Moderators.
- (c) Moderators only decide; the creator sees it and may comment.

**Recommended: (a).** It is the simplest and matches D161 ("can also see and approve
it, as well as Moderators"). Making the change through the normal form keeps every rule and
the change log as they are. A Moderator making the change is asked for a reason (D61); the
form fills in "Correction suggested by <name>" for them to keep or change.

### 6. What when the creator and a Moderator disagree, or the creator does not answer?

- **(a) A creator's decline is not the end: the suggestion stays visible to Moderators,
  marked "declined by the record's creator", and a Moderator may still make the change
  (with a reason, D61) within 30 days; after that the decline stands. A Moderator's or
  Admin's decline is final. A suggestion nobody answers stays open; the review queue lists
  it oldest first, so the Moderators see it.**
- (b) Whoever decides first decides for good, creator or Moderator.
- (c) A creator's decline always goes to a Moderator, who must confirm it.

**Recommended: (a).** The record belongs to the community's chain, so a Moderator can
correct it over the creator's objection, as a Moderator can already edit any record; but
the creator's word ends it unless a Moderator chooses to act. (b) is simpler by about one
point if the owner prefers it. "No answer" needs no timer: the queue shows its age.

### 7. What is the suggester told?

- **(a) A "My suggestions" page (beside "My requests") with each suggestion's state, who
  decided and their note, and a link to the record; the menu shows a count of suggestions
  decided since they last opened that page. The record's creator gets a count beside "My
  suggestions": "N for my records". No email (D93).**
- (b) Only "My suggestions", no counts.

**Recommended: (a).** Without a count nobody would know to look. The counts are cheap
(one query each, as the review queue's count already is).

### 8. Limits against misuse

**Recommended, all of these:**

- **One open suggestion per member per record and field** ("Something else" counts as one
  field); a second is refused with a link to the first, which can be withdrawn.
- **At most 20 open suggestions per member** across the site; **at most 10 new suggestions a
  day** per member (`Core\RateLimiter`).
- **Lengths:** the suggested value up to the field's own limit (or 500 characters for
  "Something else"), the reason 10 to 1000 characters, a decline note up to 500.
- **The suggester may withdraw** an open suggestion; **a Moderator may close one as "not a
  correction"** (spam, abuse), and that is logged like every Moderator action (D63).
- **Blocked members** cannot suggest; their open suggestions are closed when they are
  blocked (as `RequestCloser` does for requests, D123).
- **A removed or merged plant** closes its open suggestions with a note (D94).
- Nothing is ever deleted; every suggestion stays on record (D12).

Options: change the numbers, or (b) no counts at all, only the one-open rule.

### 9. Should the suggestion be shown with the value now?

- **(a) Yes: the suggestion stores the field's value at the time it was made, and its page
  shows "Now: …", "Suggested: …", and, if the record has changed since, "Changed since by
  <name>".**
- (b) No, only what was suggested.

**Recommended: (a).** The reviewer sees at once what is meant, and whether someone has
already fixed it.

## 3. The design under the recommended answers

### Table (migration `0045_create_correction_suggestions.sql`)

`correction_suggestions`, one row per suggestion, never deleted:

| Column | Holds |
|---|---|
| `id` | |
| `record_kind` | `plant`, `directional_cross`, `seed_cross`, `growout` (CHECK) |
| `record_id` | the record's id |
| `field_key` | a built-in field's key, `field:<definition id>` for a custom field, or `other` |
| `field_label` | the field's label when suggested (a field can be renamed later) |
| `value_then` | the field's value when suggested (empty for `other`) |
| `suggested_value` | what it should say |
| `reason` | why |
| `suggested_by`, `created_at` | |
| `status` | `open`, `approved` (accepted), `declined`, `withdrawn`, `closed` (CHECK) |
| `creator_declined_by`, `creator_declined_at`, `creator_note` | a creator's decline, while Moderators may still act (question 6) |
| `decided_by`, `decided_at`, `decision_note` | who ended it, when, and the note |

Indexes: `(record_kind, record_id, status)`; `(suggested_by, status)`; `(status,
created_at)` for the queue; a unique partial index on `(suggested_by, record_kind,
record_id, field_key) WHERE status = 'open'` (question 8, first limit). Plus a small
`users.suggestions_seen_at` column (same migration) for the "decided since" count.

Logged in the change log as kind `correction_suggestion` (`create`, `withdraw`, `accept`,
`creator_decline`, `decline`, `close`), a new case in `Audit\LoggedKind` (Moderators and
Admins see its history).

### Classes: a new area `src/Corrections/`

| Class | Holds |
|---|---|
| `CorrectionTarget` (enum) | The four record kinds: their name in words, page address, edit address, and `RecordType` for the custom fields. |
| `CorrectionSuggestion` | One row as an object. |
| `CorrectionRepository` | The SQL: `find()`, `create()`, `update()`, the lists and counts. |
| `CorrectionFields` | Which fields a record offers (built-in labels and the record's custom fields) and each one's value now, as text. The one place that knows the field keys. |
| `CorrectionReader` | What a page may show (`canSuggest()`, `canSee()`, `canDecide()`, `canWithdraw()`) and the lists: `forRecord()`, `mine()`, `forMyRecords()`, `queue()`, the counts. |
| `CorrectionService` | The actions: `suggest()`, `withdraw()`, `declineAsCreator()`, `decline()`, `acceptAlreadyDone()`, `closeAsNotACorrection()`, and `markApplied()`, which an edit service calls inside its own transaction. Its class comment lists every rule with this plan's decision. |
| `CorrectionController` | `/corrections/new?kind=&id=` (the form), `/corrections/{id}` (one suggestion), its POST actions, `/my/suggestions`. |

Wiring: a `CorrectionWiring` trait in `src/Core/Wiring/`. The service is given the
reader and asks it the same questions inside its transactions (as `StageRequestService`
does).

**Making the change:** "Make this change" links to the record's normal edit address with
`?suggestion=<id>`. The edit controller (`PlantFormController`, `DirectionalCrossController`,
`SeedCrossController`, `GrowoutController`) shows the partial
`partials/correction-banner` above the form and, for a Moderator, fills the reason. The
four services' `update()` take an optional suggestion id and call
`CorrectionService::markApplied()` inside their transaction, so the record and the
suggestion change together or not at all.

**Closing:** `Stages\RequestCloser` (or a small sibling it calls) closes a plant's open
suggestions when it is removed or merged, and a member's when they are blocked.

### Pages and templates

- On each of the four record pages: a **"Suggest a correction"** link for those who may
  (`canSuggest()`), and for the creator, Moderators and Admins a line "N suggested
  corrections" linking to them (partial `partials/correction-link`).
- `templates/corrections/new.php` (field dropdown, value now shown, suggested value,
  reason), `show.php` (the suggestion, now / suggested / changed since, the buttons),
  `mine.php` ("My suggestions", with a second list "For my records").
- **The review queue** (`/reviews`) gets a second section, "Suggested corrections", oldest
  first, 20 a page; the menu count beside it adds the open suggestions.
- Each new page goes in `tests/Pages/AccessibilityTest.php`. All pages are "noindex".

## 4. The build, one fresh session each

Estimates in points as in `REMAINING_WORK_ESTIMATES.md` (Pro-era points; on the Max plan
the real cost has been about a quarter of that).

| Step | What | Tests it adds | Points |
|---|---|---|---|
| **1. Table and rules** | Migration `0045` (tried on a copy first), `CorrectionTarget`, `CorrectionSuggestion`, `CorrectionRepository`, `CorrectionFields`, `CorrectionReader`, `CorrectionService` (all actions but `markApplied()`), wiring, `LoggedKind` case, `RequestCloser` closing. `DATA_MODEL.md`, `ARCHITECTURE.md`. | `tests/Corrections/CorrectionServiceTest.php` (suggest, refused for an editor or blocked member, the one-open and count limits, withdraw, creator decline then Moderator accept within and after 30 days, Moderator decline final, close as not a correction); `CorrectionFieldsTest` (keys, values now, custom fields); closing on removal, merge and block; `LoggedKindTest` passes. | 2–3 |
| **2. The pages** | The controller and routes, the three templates, the links on the four record pages, the queue section and menu counts, "My suggestions" with its counts. | Page tests: who sees the link and the list (visitor, suggester, creator, other member, Moderator); POST actions refused without a form token or by the wrong person; the queue section and counts; the new pages in the accessibility list. | 3–4 |
| **3. Making the change** | `?suggestion=` on the four edit forms, the banner, the filled-in Moderator reason, `markApplied()` in the four `update()`s; "as built" notes here and in `DECISIONS.md`; `CHANGELOG.md`. | Accepting through each of the four forms marks it accepted in the same transaction; a failed form leaves it open; a suggestion for another record or already ended is refused; the change log entry names the suggestion. | 2–3 |

**Total: 7 to 10 points**, about a point more than the earlier 6–9, for the creator's
decline that a Moderator can still overturn (question 6 (a)) and the value-then display
(question 9). Choosing 6 (b) and 9 (b) brings it back to about 6 to 8.

Each step ends with a site-folder backup before and after, the full suite, the real site
checked with curl, and its report in `agent-reports/`.

## 5. Left out, and why

- **Suggestions on collection records, reports and photos** (question 2): a member's own
  account; a Moderator can fix them now.
- **Comments or a conversation on a suggestion**: as for requests (D91), not now.
- **Attaching photos to a suggestion** (question 3).
- **Email of any kind** (D93).
- **Applying a suggestion automatically** without the edit form (question 3 (b)).

## 6. As built

**Step 1, table and rules (2026-12-10; report `agent-reports/2026-12-10-8e-build-1.md`).**
Migration `0045` and `src/Corrections/` as section 3 says, with these differences, each the
smallest that keeps D162:

- **One more small class, `CorrectionRecord`:** the record a suggestion is about, whatever its
  kind (its creator, whether it was removed, the record itself), read by `CorrectionFields::find()`.
- **The 30 days after a creator's decline** (question 6): the row stays `open` with the
  `creator_declined_*` columns filled. Nothing runs on a timer: the lists and counts leave out
  a decline older than 30 days, and every action of `CorrectionService` first writes such rows
  down as `declined` by the creator, with their note, dated when the decline stood
  (`settleLapsedDeclines()`). A creator has one say: after their decline only a Moderator or
  Admin may act. A creator who is a Moderator decides as a Moderator.
- **The 10-a-day limit** (question 8) counts the member's rows in `correction_suggestions`
  made in the last 24 hours, whatever became of them, instead of `Core\RateLimiter`: the
  table already holds every suggestion and nothing is deleted, so no second record is needed.
- **Which fields** (question 3): Plant: name, pod parent, pollen parent, date picked out;
  Directional Cross: pod and pollen parent; Seed Cross: made by, cross date, harvest date,
  seed count; Growout: grower, sown, seeds sown, germinated; then the kind's **active, public**
  custom fields (a private one's value is never shown to a member who cannot edit the record,
  so it is not offered), then "Something else". A date or count is suggested as text (up to
  100 characters); the edit form checks it when the change is made.
- **A note is required** to decline (either kind) and to close as not a correction; it may be
  empty on "Already corrected" (up to 500 characters each).
- **Closing** goes through `Stages\RequestCloser`, in two new methods called beside the
  existing ones (`correctionsOfPlant()`, `correctionsBy()`), since setting an ICPS
  designation closes requests only.

**Step 2, the pages (2026-12-10; report `agent-reports/2026-12-10-8e-build-2.md`).** As section
3 says, with these differences, each the smallest that keeps D162:

- **No list page per record.** "N suggested corrections" on a record's page names each open
  one as a link to its own page; the suggester sees "Your open suggestion" there too. The line
  and the "Suggest a correction" link sit at the foot of the page (above the plant's foot line,
  above the crosses' history link): `partials/correction-link`, fed by
  `CorrectionReader::linkFor()`.
- **One menu count for "My suggestions"**: the member's own decided since they last looked,
  plus the open ones about records they added; the page itself says which ("1 suggestion was
  decided since you last looked", "2 suggestions wait for your decision"). The "Reviews" count
  adds the open suggestions to the open requests (menu count renamed `waiting_reviews`).
- **The value now is shown in each choice of the field list** ("Name (now: Big Red)", cut at
  60 characters), since the page has no JavaScript; a suggestion's page shows it whole.
- **A suggestion that this person may not see answers "not found"**, as one that does not
  exist, so an address tells nobody it is there. A member who may not suggest gets the form's
  page with the reason and no form (status 403).
- **"My suggestions" lists all rows**, not a page at a time (a member's suggestions are few:
  20 open at most); a page at a time can be added if the lists grow.
- Small additions to step 1's classes: `CorrectionReader::find()`, `record()`,
  `openForRecord()`, `linkFor()`; `CorrectionSuggestion::path()`; `CorrectionRecord::label()`
  and `changedAfter()`. `partials/pagination` takes an optional `param` and `label`.
- **Until step 3,** "Make this change" opens the edit form, but saving it does not end the
  suggestion: the creator or Moderator then presses "Already corrected".

**Step 3, making the change (2026-12-10; report `agent-reports/2026-12-10-8e-build-3.md`).** As
section 3 says, with these differences, each the smallest that keeps D162:

- **The services' `update()` take a small object, not a bare suggestion id:**
  `Corrections\CorrectionToApply` (from `CorrectionService::toApply($id)`), whose
  `markApplied($actor, $target, $recordId)` calls `CorrectionService::markApplied()`. The record
  services cannot be given `CorrectionService` when they are made (it needs `CorrectionReader`,
  which needs them), so the object carries it for one save.
- **The suggestion is accepted only when the save changed something.** Saving the form
  unchanged leaves it open and takes the person to the suggestion's page ("No changes to save,
  so suggested correction N is still open"), where "Already corrected" and "Decline" are.
- **The form keeps the suggestion in its own address** (`.../edit?suggestion=<id>`), so a
  refused form still shows the banner; no hidden field.
- **Refusals** (`CorrectionReader::guardApplicable()`, asked by the form and again inside the
  transaction): not found (404) when it does not exist or the person may not see it; 400 for
  another record; 403 when it has ended (also after a creator's decline has stood 30 days) or
  the person may not decide it (a creator after their own decline; a Moderator may still act).
- **Two log entries:** `accept` on the suggestion, with the note "Changed through the record's
  edit form.", and `correction_applied` on the record, its field the suggestion's field key
  and its note "Suggested correction N (field), by <name>"; the Moderator's own reason is the
  usual `moderator_edit` entry.
- The shared controller code is the trait `Corrections\AppliesCorrections`, used by the four
  edit controllers. The home page's "requests waiting for review" adds the open suggestions.
- `PlantService.php` is now 403 lines (3 over the aim, from this step's parameter, its comment
  and the call); not split: the four lines belong with `update()`, and a split for them would
  move far more than it saves (the same reasoning as `REMAINING_WORK_ESTIMATES.md` 4d).
  `CorrectionService.php` is exactly 400.

**For step 2 (from step 1):** the reader has every question a page needs (`canSuggest()`, `canSee()`,
`seesAllFor()`, `canWithdraw()`, `canDecideAsCreator()`, `canModerate()`, `canAccept()`,
`fieldsOf()`, `valueNow()`) and every list and count (`forRecord()`, `mine()`,
`forMyRecords()`, `queue()`, `openCount()`, `decidedSinceSeen()`, `openForMyRecords()`);
`CorrectionTarget::fromSlug()` reads `?kind=`; `LoggedKind::CorrectionSuggestion` already
links to `/corrections/<id>`, the page step 2 builds.
