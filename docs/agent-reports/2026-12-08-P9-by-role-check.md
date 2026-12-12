# The by-role check of the Phase 9 pages, 2026-12-08

The Phase 9 closing review (`2026-12-08-P9-review.md`) read the SQL rules and did not try the
pages as each role. This is that check, on the test site only. **No code, CSS, template, test
or migration was changed, and the real database was not touched.** Only documents changed
(this report, `handoff.md`, `CHANGELOG.md`), so no backup of the site folder was made.

## Result in short

**This report has two parts.** Part 2 (sections 7 to 11, at the end) tried, later the same
day, most of what part 1 left: it found **no leak** either. Section 5 lists what is still
untried after both parts. The points below are part 1's, as written then.

- **No leak found.** In everything that was fetched, no page gave a signed-out visitor or
  another Grower a private photo, a private report, a hidden holder's name, a link to a hidden
  holding's holder, or a page for an account that may not have one.
- **Finding 1 of the review is confirmed on the pages**, and is wider by one role than the
  review said: the grower, a Moderator **and an Admin** see private photos inside public
  reports on a grower's page. Section 4 writes it down exactly.
- **Stopped early at the usage limit** (the window passed 80%). Section 5 lists what was not
  tried; the main ones are a private *main* photo, the preview picture tag (it cannot show
  on this PC, `app.public_url` is empty), drafts and struck-out reports, and the name links
  in the three lists.
- One thing that is not a leak, for the owner to know: `?losses=999999999` on a Growout
  shows the first 10 losses, not all 60 (section 3, row S3).

## 1. How it was done, so a person can repeat it

1. `C:\xampp\php\php.exe tools\test-env.php beside`, then with `SARRREG_TEST_SITE=1` set,
   `tools\seed-test-data.php --size=large` (122 seconds), then `tools\test-env.php serve`
   (the test site at `http://localhost:8081/`).
2. One sign-in per role with `curl` and one cookie jar per role: `GET /sign-in`, take the
   `_csrf` value, `POST /sign-in` with `_csrf`, `next=/`, `email`, `password` (passwords from
   `storage\test-accounts.txt`). Roles: **visitor** (no jar), **Grower A** (Test Grower A,
   account 4), **Grower B** (Test Grower B, account 5), **Moderator** (Test Moderator, 3),
   **Admin** (Test Admin, 2). The blocked test account's sign-in was refused (422).
3. Each page was fetched as each role and saved. A small script then took every photo, report,
   copy and grower address out of each saved page (`/photos/N`, `id="report-N"`, `/reports/N`,
   `/copies/N`, `/growers/N`) and looked each one up in the **test copy** (opened read-only):
   is the photo private or taken down, is its report private, a draft or struck out, does the
   holding hide its name, may the account be listed. A page passes for a visitor when every
   one of those counts is 0.
4. Forms were posted the same way: fetch the form's page, take `_csrf`, post.
5. The built-in browser was not used.

**Cases the large test data already had:** 948 holdings that hide their name (292 of them
Test Grower A's), 2,039 private reports, 2,481 private photos, 989 private photos inside
public reports, the big Growout `GO-000002` (60 losses, 250 reports of which 20 private), the
big copy `/copies/3` (34 reports of which 4 private, 65 photos of which 6 private).

**Cases made on the test copy, through the site's own forms:**

| Case | How |
|---|---|
| A member who switched the listing off | As Grower B: `POST /account/growers-listing` with the box left out. B has 119 records, 10 named holdings, 25 public reports, 99 public photos. |
| A blocked account with public things | As Admin: `POST /admin/users/8/block` (Load User 2: 106 records, 14 holdings, 29 reports, 92 photos). |
| A waiting account | As Admin: Admin > Settings, "new accounts wait" (`accounts.approve_new`) set to Yes; then `POST /register` as "Case Waiting Two" (account 310). |
| A declined account | The same, "Case Declined Two" (311), then as Admin `POST /admin/users/311/decline`. |
| A member whose only public things are on a holding that hides its name | Registered "Case Hidden" (309) before the setting was switched on; as that member "I grow this plant" on `SARR-009001` (copy 5001), then its edit form with "show my name" off, then a public note (text "HIDDENCASE…") and a public photo (caption "HIDDENCASE…") on it. |
| Approved accounts with nothing public | "Case Waiting" (307) and "Case Declined" (308), registered before the setting was on, so approved; and the Test Blocked Grower (6), blocked with nothing public. |

**Not in the data and not made:** a draft report, a struck-out report, a taken-down photo, a
removed plant, an ended holding, a private main photo, a member who shows a location.

## 2. The Growers pages

"All five" means visitor, Grower A, Grower B, Moderator, Admin. For the no-page rows a sixth
viewer was added: the "Case Hidden" member.

| # | Case | Role | Expected | What came back | Result |
|---|---|---|---|---|---|
| G1 | `/growers`, the four numbers of accounts 1, 4, 5, 7, 8 | visitor | The numbers of D151 point 1 | Equal to counts made separately in SQL from D151's words: 118/8/22/82, 112/1,217/4,772/11,277, 119/10/25/99, 124/11/44/97, 106/14/29/92 | pass |
| G2 | `/growers/1`, `/4`, `/5`, `/7`, `/8` (before B and 8 were changed): the numbers on the page | visitor | The same numbers as the list | The same five sets of numbers | pass |
| G3 | The same five pages, first batch | visitor, Grower A, Grower B (not on own page) | No private photo, no private report, nothing of a hidden holding | 0 of each on every page (27 to 33 photos, 10 reports, 8 to 30 copies a page) | pass |
| G4 | `/growers/4`, another Grower against a visitor | Grower B | The same page | The body is the same but for "(yours too)" beside one photo B had voted for | pass |
| G5 | `/growers/4?reports=40&photos=40&plants=80&records=20` (all 1,217 holdings, 400 reports, 1,325 photos) | visitor, Grower B | None of A's 292 hidden holdings, no report or photo of them, nothing private | 1,217 copies, 0 hidden; 400 reports, 0 private, 0 of a hidden holding; 1,325 photos, 0 private, 0 of a hidden holding | pass |
| G6 | The same address | Grower A (own page), Moderator | See finding 1 | 1,342 photos: the same 1,325 and 17 private ones inside public reports. Still no hidden holding, no private report | see section 4 |
| G7 | `/growers/5` after B switched the listing off | all five and Case Hidden | 404, the same words | 404 for all six, B and the Admin included: "Page not found. There is no grower page at this address." Head: `noindex`, no description | pass |
| G8 | `/growers/8` (blocked, has public things) and `/growers/6` (blocked, nothing public) | all six | 404, the same words | 404 for all six | pass |
| G9 | `/growers/310` (waiting), `/growers/311` (declined) | all six | 404, the same words | 404 for all six | pass |
| G10 | `/growers/309` (only a hidden holding with a public note and photo), `/growers/307` (nothing public) | all six, 309 as the member themself too | 404, the same words | 404 for all six | pass |
| G11 | `/growers/999999`, `/0`, `/4x`, `/4%20`, `/-4` | all six | 404 | 404 for all six | pass |
| G12 | The text of the eight 404 pages above | visitor | One text for every reason | One text (the eight pages are the same, byte for byte, after the tags are taken out) | pass |
| G13 | `/growers?q=Test+Grower+B`, `?q=Case`, `?q=Blocked` | all five | No row | No row for any role | pass |
| G14 | `/growers?q=Load+User+2` | all five | "Load User 2" itself not listed | The row is missing for every role; the 50 rows are "Load User 20", "200"… | pass |
| G15 | `/growers?page=1` to `7`, every row | visitor | No account that may not be listed | 303 rows, 0 that are blocked, waiting, declined or switched off | pass |
| G16 | Zone and location columns | all five | Shown only when the member shows where they grow | "—" in every row: no test account shows a location, so only the hidden state was seen | half tried |

## 3. Descriptions and previews, hidden holdings, name links, "Show more"

| # | Case | Role | Expected | What came back | Result |
|---|---|---|---|---|---|
| P1 | The head of nine kinds of page: `/`, `/about`, `/crosses`, `/crosses/DC-004520`, `/seed-crosses/SC-002934`, `/growouts/GO-000002`, `/plants`, `/growers`, `/growers/4` | visitor, Grower B, Moderator, Admin | A description and preview tags, the same for every role, public facts only, no `noindex` | 7 tags each, the same for all four roles, no `noindex`. Each description is the fixed sentence with the ID and parents (the grower's page names Test Grower A). No holder, count, caption or report text. `GO-000002` has 20 private reports and 62 photos a visitor may not see: none of it in the head | pass |
| P2 | The tenth kind, a plant: `/plants/SARR-009859` (its copy `/copies/3` has 6 private photos and 4 private reports) | all five | The same | The same head for all five: "SARR-009859, a Sarracenia on record as Individual Plant Record: S. leucophylla clone 22 × S. psittacina clone 119." | pass |
| P3 | The preview picture (`og:image`) | – | Only a photo every visitor may see | No page has the tag: `app.public_url` is empty on this PC, so the address and picture are left out (D154 point 5) | **not tried** |
| P4 | `/copies/5001` (not one of the ten kinds) | all five | `noindex`, no preview | `noindex` and no `og:` tag for every role | pass |
| H1 | `/plants/SARR-009001`, held only by Case Hidden with the name hidden | visitor, Grower A, Grower B | "a member", no name, no link to a grower's page | The name appears 0 times; `/growers/309` 0 times; "a member" twice; "Held in 1 collection."; the public note and photo are shown | pass |
| H2 | The same page | Moderator, Admin, the holder | The name as plain text, not a link | The name 3 times; `/growers/309` 0 times | pass |
| H3 | `/copies/5001` | visitor, Grower A, Grower B / Moderator, Admin, the holder | No name / the name, never a link | Name 0 times / 4 or 5 times; `/growers/309` 0 times for all | pass |
| H4 | Photos of A's hidden holdings in the plants strip of `/growouts/GO-000002` (photos 48331, 14435) | visitor / Moderator | "a member" / the name | Visitor: "a member who does not show their name", picture text "Photo by a member". Moderator: "Test Grower A" | pass |
| N1 | A member who is not listed (Grower B, switched off) on a plant they added (`/plants/SARR-000288`), their Growout (`/growouts/GO-000569`) and their named copy (`/copies/1549`) | visitor, Grower A, Moderator | The name as text, never a link | The name is there (1, 2 and 28 to 30 times); a link to `/growers/5` 0 times on all three for all three roles | pass |
| N2 | Name links on `/`, `/plants`, `/crosses` | visitor, Grower A, Moderator | Listed growers linked, others not | No link to `/growers/5` or `/growers/8` on any. But B's and Load User 2's rows were not on the pages fetched, so this shows little | **not tried properly** |
| S1 | `/growouts/GO-000002`, first batch, and `?losses=2`, `?losses=-1` | visitor, Grower B, Grower A | Nothing private in any section | 200; 50 photos and 10 reports, 0 private, 0 in a report the viewer may not read | pass |
| S2 | `/growouts/GO-000002?losses=2`, the losses rows | visitor | 20 of 60 | 20 rows (first batch: 10, "Showing 10 of 60") | pass |
| S3 | `/growouts/GO-000002?losses=999999999` | visitor | All 60 (the review says the number is cut to what the section holds) | 200 and **10 rows**, the first batch. Not a leak (a loss has no private setting). Whether a too-large number should give everything or the first batch is a small point for the owner | note |
| S4 | `/growouts/GO-000002?reports=999999&photos=999999` | visitor, Grower B, Grower A | Every public report and photo, nothing private | 230 reports (250 less the 20 private), 965 photos, 0 private, 0 in an unreadable report, for all three | pass |
| S5 | The same address | Moderator | Everything | 250 reports (20 private), 1,027 photos (47 private) | as expected |
| S6 | `/copies/3?reports=2&photos=2` | visitor, Grower B | No private report or photo in the second batch | 20 reports, 77 photos, 0 private | pass |
| S7 | `/copies/3?reports=999999&photos=999999` | visitor, Grower B | 30 reports (34 less 4 private), no private photo | 30 reports, 94 photos, 0 private, 0 in an unreadable report | pass |
| S8 | The same two addresses | Grower A (the holder), Moderator | Everything | 34 reports (4 private), 109 photos (7 private) | as expected |

The numbers beside the "Show more" links on a visitor's page of `GO-000002` ("Showing 10 of
230" for reports) agree with S4: the count leaves the 20 private reports out.

## 4. Finding 1 of the review, exactly as the pages show it

**What is the same for everyone on a grower's page:** the four numbers, which records,
holdings, reports and photos are listed, and their order. A hidden holding and a private
report are on it for nobody, the grower included (G5, G6).

**What differs.** `/growers/5` (Test Grower B), first batch, before B left the list:

| Viewer | Photos on the page | The two private photos inside public reports (24520, 33768) | Extra controls |
|---|---|---|---|
| Visitor | 33 | not there | none |
| Grower A (another member) | 33 | not there | none (the vote buttons only) |
| Grower B (the grower) | 35 | **shown**, each marked "· private" | "Edit" on each report and photo, "Add photos to this grow report" |
| Moderator | 35 | **shown**, marked "· private" | the same, and the Moderator's own controls |
| Admin | 35 | **shown**, marked "· private" | the same |

The same on `/growers/4` with every batch asked for: a visitor and Grower B get 1,325
photos, Grower A and a Moderator 1,342 (17 private ones, all inside public reports).

So: nobody is shown anything they may not see elsewhere (the grower and staff see these
photos on the record's own page too). But the page is **not** "the same for everyone", and the
sentence on the page itself, "Nothing private is shown", is not true for the grower, a
Moderator or an Admin. The review named the grower and Moderators; an Admin sees it too.
The private custom-field rows the review also names were not looked for (no time).

**The owner's choice:**

- **Change the wording:** D153 point 1, the comment at the top of
  `templates/growers/show.php`, `GrowerReader`'s class comment, and the line on the page
  ("Nothing private is shown" could become "Only what every visitor may see is counted and
  listed; you see your own private photos inside your reports").
- **Or change the behaviour:** give the readers no viewer for what is inside a report on this
  page, so the grower and staff see exactly a visitor's page (the edit links would go too).

## 5. What is still not tried (brought up to date after part 2)

Part 2 (at the end of this report) tried most of the first list. Still untried:

- **The private custom-field rows** inside a public report (finding 1): the test data has no
  custom field at all (`field_definitions` is empty), and none was made (usage).
- **A private main photo in the Family strip as a parent or an offspring.** The strip was
  seen on a sibling's page only (M5).
- **Every photo of a plant private at once** (no picture left to stand for it): only "the
  pinned one and one more private, two public left" was made.
- **A struck-out or draft report on a Growout**, and a removed plant that has reports (the
  one removed had photos only).
- **A member who is not listed, on Home and in "Plants picked out":** Grower B had no row on
  either (N5). Seen on `/crosses`, `/plants`, a Directional Cross and a Seed Cross.
- **The losses rows for Grower B; a second Moderator.**
- **Looking at the pages in a browser, and the phone layout** of `/growers` and a grower's
  page: not done in either part.

## 6. Closing state

The test site was stopped and `tools\test-env.php off` run: the test copy, its photos and the
test accounts file are deleted; `storage\database` holds `registry.sqlite` only. The real site
answers 200 on `/`, `/plants`, `/crosses`, `/growers` and `/about`, with no "Test copy" banner.

**Usage:** 76% of the 5-hour window before, 81% when the fetching stopped (resets 00:40 UTC);
weekly 24% → 24%. Estimate 4–6 points; about 5 used before the write-up.

---

# Part 2, the same day: the cases the first part did not reach

Done by a second session, 2026-12-08 23:10 to 23:40 UTC, with the method of section 1 (the
test copy `beside`, large test data, one `curl` sign-in and cookie jar per role, each page
saved and searched). **No code, CSS, template, test or migration was changed, and the real
database was not touched.** Only documents changed (this report, `handoff.md`), so no backup
of the site folder was made.

## 7. Result in short

- **No leak found** in any case of part 2. A visitor and another Grower were given no private
  photo (not in a page, not as the preview picture, not at its own address), no draft, no
  struck-out report, no taken-down photo, nothing of a removed plant, and no hidden location
  or zone; a member who is not listed is named without a link.
- **Three things that are not leaks, for the owner to know** (section 10).
- **Stopped at 88% of the 5-hour window** (the limit set for this check was 90%). Section 5
  above lists what is still untried; the main ones are the private custom-field rows and the
  look of the pages in a browser.

## 8. How the cases were made

`app.public_url` was set to `https://registry.example.test` in the test copy's own
`config\test-site.local.php` for the length of the check and taken out again before `off`
(which deletes that file). The real site's `config.local.php` was not opened.

All of these are Test Grower B's (account 5), made on the test copy through the site's forms:

| Case | How |
|---|---|
| A private main photo | Plant `SARR-009461`, held only by B (`/copies/2660`, four public photos). As Moderator: "make this the main photo" on `/photos/39752/view` (`POST /photos/39752/main`, `pin=1` and a reason). As B: the photo's edit form with "private" ticked, for `39752` (the pinned one) and `18373`. The plant row still names `39752` as its pinned photo afterwards. |
| A draft | As B: a note on `/copies/2537` (plant `SARR-001692`) saved with "draft", text "DRAFTCASE…" (report 20001). |
| A struck-out report | As B: a public note there, text "STRUCKCASE…" (report 20002); as Moderator `POST /reports/20002/strike` with a reason. (The author's own strike was refused, 403.) |
| A taken-down photo | As B: `POST /photos/13604/remove` (a photo of `/copies/2537`). |
| An ended holding | As B: `POST /copies/4359/end` (plant `SARR-007142`), year 2026, note "ENDEDCASE". The holding has 4 public reports and 3 public photos. |
| A removed plant | As Admin: `POST /plants/SARR-009424/remove` with the reason "REMOVEDCASE…". B held it (`/copies/3943`, 3 public photos, no report). |
| A member who shows a location and zone | As B: My account, location "LOCCASE Wilmington NC", zone "ZONECASE 8a", "show where I grow" ticked; then saved again with the box clear (the two texts stay stored). |
| A member who is not listed | As B, last of all: `POST /account/growers-listing` with the box left out. |

Not made: a custom field (see section 5).

## 9. The cases

"All five" is visitor, Grower A, Grower B, Moderator, Admin. Grower A is "another Grower"
here; Grower B is the owner of every case.

| # | Case | Role | Expected | What came back | Result |
|---|---|---|---|---|---|
| M1 | The preview picture of `/plants/SARR-009461` before anything was changed, with `app.public_url` set | visitor | A photo every visitor may see | `og:image` = `…/photos/39752` (public then), `og:url` and the large-card tag present. This closes P3 | pass |
| M2 | The same page after the pinned photo `39752` and `18373` were made private | all five | The preview picture is a public photo, the same for every role; the private ones nowhere for a visitor or another Grower | `og:image` = `…/photos/21112` (public) for all five, B, Moderator and Admin included. `/photos/39752` and `/photos/18373`: 0 times for visitor and Grower A; 3 times each for B, Moderator and Admin (marked private) | pass |
| M3 | The description and title tags of that page | all five | The same for every role | The same for all five: "SARR-009461, a Sarracenia on record as Individual Plant Record: S. oreophila clone 106 × S. flava var. rubricorpora clone 1." | pass |
| M4 | The plant's thumbnail in the list, `/plants?q=oreophila+clone+106` | visitor, Grower A, Grower B | A public photo | The row shows `/photos/21112`; the private two 0 times, for B as well | pass |
| M5 | The Family strip on its sibling's page, `/plants/SARR-002370` | all five | A public photo | `/photos/21112` once; the private two 0 times for all five | pass |
| M6 | `/copies/2660` and the Growout `/growouts/GO-004194` | all five | Private photos for B and staff only | 0 times for visitor and Grower A; shown to B, Moderator, Admin | pass |
| M7 | `/growers/5` with every batch (`?photos=40&plants=40&reports=40&records=40`) and its Photos number | all five | Neither private photo for anyone; the number two lower | 0 times for all five; Photos 99 → 97 | pass |
| F1 | `/photos/39752`, `/photos/39752/thumb`, `/photos/39752/view` (private) | visitor, Grower A | 404, nothing of the picture | 404 for both on all three. The visitor's 404 is byte for byte the page of `/photos/99999999`; Grower A's likewise. `Cache-Control: no-store` | pass |
| F2 | The same three | Grower B (owner), Moderator, Admin | 200 | 200, a JPEG, `Cache-Control: private, no-cache` | as expected |
| F3 | `/photos/39752/edit` | visitor / Grower A | To sign-in / 404 | 303 / 404 | pass |
| F4 | A public photo, `/photos/21112` and `/thumb` | all five | 200 | 200, the same bytes for all | pass |
| F5 | A taken-down photo, `/photos/13604` and `/thumb` | all five | 404 | 404 for all five, the owner and staff included | pass |
| F6 | A removed plant's photo, `/photos/12996` and `/thumb` | all five | 404 for the public | 404 for visitor, Grower A and B; 200 for Moderator and Admin | pass |
| R1 | The draft on `/copies/2537?reports=9&photos=9` and `/plants/SARR-001692?reports=9&photos=9` | all five | The author only | "DRAFTCASE" and `report-20001`: 1 for B, 0 for the other four, Moderator and Admin included | pass |
| R2 | The struck-out note on the same two pages | all five | Not for a visitor or another Grower | "STRUCKCASE" and `report-20002`: 0 for visitor and Grower A; 1 for B, Moderator, Admin | pass |
| R3 | The taken-down photo on the same two pages | all five | Nobody | `/photos/13604`: 0 for all five; the plant's preview picture is another, public photo (`21201`) | pass |
| R4 | Draft, struck-out note and taken-down photo on `/growers/5`, every batch | all five | Nobody (the page lists only what a visitor may see) | 0 of each for all five | pass |
| R5 | B's numbers on `/growers/5` and in B's row of `/growers?q=Test+Grower+B` after all the cases | visitor | Records 119, Plants held 10 − 2, Reports 25 (the struck-out one not added), Photos 99 − 2 private − 1 taken down − 3 of the removed plant | 119 / 8 / 25 / 93 on both | pass |
| E1 | The ended holding: `/plants/SARR-007142` | all five | Not counted as held | "Held in at least 3 collections: not yet (0 of 3)"; B is still named as the author of the reports; the ended note is not on this page | pass |
| E2 | The ended holding on `/growers/5` | all five | Not in "Plants held" (D151 point 1) | The number fell by one. Its 4 reports and 3 photos are still listed and counted, each "about SARR-007142" (D151 excludes an ended holding from "Plants held" only) | pass, see note 2 |
| E3 | `/copies/4359` | visitor, Grower A | – | 200: "No longer held, 2026: ENDEDCASE", with B's name | note 1 |
| X1 | The removed plant `/plants/SARR-009424` | visitor, Grower A | "Removed", no holder, no photo | 410; no photo, no link to `/copies/3943`, B's name 0 times. The reason typed by the Admin ("REMOVEDCASE…") is shown | pass, see note 3 |
| X2 | The same page | Grower B / Moderator, Admin | – | 410; B's name once / three times; no photo | as expected |
| X3 | `/copies/3943` (B's record of the removed plant) | all five | No page | 303 (to the plant's "removed" page) for all five; nothing of it in the answer | pass |
| X4 | The removed plant on `/growers/5`, every batch | all five | Not listed, not counted | `SARR-009424`, `/copies/3943`, `/photos/12996`: 0 for all five; Plants held and Photos fell (R5) | pass |
| N3 | B, not listed, on a Directional Cross B added (`/crosses/DC-000486`) and a Seed Cross (`/seed-crosses/SC-000022`) | visitor, Grower A, Moderator, Admin | The name as text, no link | The name 1 and 2 times; a link to `/growers/5` 0 times for all four. Other names on the same pages are links (21 and 4). In the source the name is plain text in its cell (`<dd>Test Grower B, 2026-12-08</dd>`): no class, attribute or comment marks "not listed" | pass |
| N4 | B's rows in the lists: `/crosses?page=6`, `/plants?page=18` | visitor, Grower A, Moderator | The same | The name 1 and 2 times, a link to `/growers/5` 0 times; 49 and 48 other grower links on the pages. This closes N2 for the two lists | pass |
| N5 | Home `/` | visitor, Grower A, Moderator, Admin | – | B has no row on Home (name 0 times), so only "no link to `/growers/5`" was seen. Home's preview picture is a public photo, the same for all four | half tried |
| N6 | `/growers/5` after the switch | visitor | 404 | 404 | pass |
| S9 | "Show more" on a plant: `/plants/SARR-009859`, first batch; `?reports=2&photos=2`; `?reports=999999&photos=999999`; `?reports=-1&photos=abc` | visitor, Grower B (another Grower here) | Nothing private in any batch | 10, 20, 30, 10 reports and 30, 63, 94, 30 photos; 0 private, 0 taken down, 0 in a report the viewer may not read, in every one. A wrong number gives the first batch | pass |
| S10 | The same four addresses | Grower A (the holder), Moderator, Admin | Everything | With every batch: 34 reports (4 private), 109 photos (7 private); the same for the three | as expected |
| S11 | The counts beside "Show more" on the visitor's page | visitor | Public things only | "Showing 24 of 94" photos and "Showing 10 of 30" reports, which are S9's totals; the private ones are not counted. The links are `?photos=2#photos` and `?reports=2#reports`; the holders' list has no later batch on this plant | pass |
| L1 | B shows a location and zone: `/growers?q=Test+Grower+B` and `/growers/5` | visitor, Grower A, Grower B, Moderator, Admin | Both shown | "LOCCASE…" and "ZONECASE…" once each on both. This closes G16 | pass |
| L2 | The box cleared, the texts still stored | all five | Neither, for anyone | 0 times on the list and on the page for all five, B, Moderator and Admin included; 0 on `/copies/2537` | pass |

## 10. Three notes, none a leak

1. **The note typed when a holding is ended is public** on the member's record of the plant
   (`/copies/<number>`, E3), with the member's name when the holding shows it. The form
   should say so if it does not; not checked.
2. **Reports and photos of an ended holding stay on the grower's page and in its numbers**
   (E2). D151 point 1 leaves an ended holding out of "Plants held" only, so this is as
   written; say if they should go too.
3. **The reason an Admin types when removing a plant is shown to every visitor** on the
   plant's "removed" page (X1). Worth knowing before the import, when records may be removed
   and merged in numbers.

Also seen: the author of a note cannot strike it out (403); a Moderator can. And the form
for the main photo is on the photo's own page (`/photos/<number>/view`) and asks for a reason.

## 11. Closing state of part 2

`app.public_url` was taken out of the test copy's config; the test site was stopped;
`tools\test-env.php off` run. `config\test-site.local.php` and `storage\test-accounts.txt`
are gone and `storage\database` holds `registry.sqlite` only. The real site
(`http://localhost/Sarr_Select_Reg`) answers 200 on `/`, `/plants`, `/crosses`, `/growers`
and `/about`, with no "Test copy" banner.

**Usage:** 84% of the 5-hour window before, 88% when the write-up was nearly done (resets
00:40 UTC); weekly 25% → 25%. Estimate 5–7 points. The built-in browser was not used.