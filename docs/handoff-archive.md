# Handoff archive

The older blocks of `handoff.md`, moved here on 2026-12-08 to keep the handoff short. Nothing
here is read by default: `CHANGELOG.md` and `agent-reports/` hold the same history. Below is
`handoff.md` exactly as it stood before the trim. The handoff as it stood up to 2026-12-22 was
added at the end when `handoff.md` was cut down again.

---

# Handoff

Written at the end of a session for the next one. Replace it at the end of each step; history
belongs in `CHANGELOG.md` and `agent-backlog.md`.

## Start here (a new conversation)

Last updated 2026-12-08 23:45 UTC by the session for the second part of the by-role check.

- **The by-role check is now DONE in two parts; no leak found in either.** Part 2 is sections
  7 to 11 of **`docs/agent-reports/2026-12-08-P9-by-role-check.md`**; its section 5 lists what
  is still untried. **No code, test or migration changed; the real database not touched; the
  test copy is off (`config\test-site.local.php` gone); the real site answers 200 on the five
  public pages.** No backup made (documents only).
- **Tried in part 2, all passed, as visitor, two Growers, Moderator and Admin:** a pinned main
  photo made private (the plant's page, its description, the preview picture with
  `app.public_url` set in the test copy only, its thumbnail in `/plants` and in a sibling's
  Family strip, the grower's page and its number); a private, a taken-down and a removed
  plant's photo asked for by address (404, the same page as an unknown photo); a draft, a
  struck-out note, a taken-down photo, an ended holding and a removed plant on the record's
  page, on the grower's page with every batch, and in the numbers on `/growers`; name links
  for an unlisted member on `/crosses`, `/plants`, a Directional Cross and a Seed Cross (plain
  text, nothing in the source tells why); "Show more" on a plant's page; a member who shows,
  then hides, a location and zone.
- **Three notes for the owner, none a leak** (the report's section 10): the note typed when a
  holding is ended is public on that record's page; reports and photos of an ended holding
  stay on the grower's page and in its numbers (D151 leaves it out of "Plants held" only);
  the reason an Admin types when removing a plant is shown to every visitor.
- **STILL NOT TRIED, for the owner's walk-through:** private custom-field rows inside a public
  report (the test data has no custom field); a plant with every photo private; the Family
  strip for a parent or offspring; an unlisted member on Home and in "Plants picked out";
  **the pages in a browser and at phone width** (`/growers`, a grower's page).
- **Usage for part 2:** 84% → 88% of the 5-hour window (resets 00:40 UTC); weekly 25% → 25%.
  Estimate 5–7 points, used about 4.

### The first part of the by-role check (the block before this one)

Written 2026-12-08 23:05 UTC by the session for the by-role check.

- **The by-role check that step 8 left undone is DONE in part; no leak found.** The report:
  **`docs/agent-reports/2026-12-08-P9-by-role-check.md`**. On the test site, as visitor, two
  Growers, Moderator and Admin: the Growers list and pages (numbers against separate SQL
  counts; hidden holdings; an unlisted, blocked, waiting and declined account all "not found"
  with one text for every viewer), the descriptions of the ten public kinds of page (the
  same for every role), a hidden holder's name ("a member", never a link), and later "Show
  more" batches asked for by address on a Growout, a copy and a grower's page. **No code,
  test or migration changed; the real database not touched; the test copy is off; the real
  site answers 200 on the five public pages.** No backup made (documents only).
- **Finding 1 is confirmed and one role wider:** on a grower's page the grower, a Moderator
  **and an Admin** see the private photos inside public reports, marked "private", with the
  edit links; a visitor and another Grower do not. The page's own line "Nothing private is
  shown" is not true for those three. Wording or behaviour: the owner's choice (report,
  section 4).
- **A note, not a leak:** `/growouts/GO-…?losses=999999999` shows the first 10 losses, not
  all (the review said a too-large number is cut to what the section holds).
- **NOT TRIED (stopped at 80% usage), for the walk-through or a later check:** a private
  *main* photo and the preview picture (`og:image` never shows while `app.public_url` is
  empty); a draft or struck-out report, a taken-down photo, a removed plant, an ended
  holding; private custom-field rows; name links for an unlisted member in the lists `/`,
  `/plants`, `/crosses` and on a Directional Cross and Seed Cross; "Show more" on a plant's
  page; a private photo's file address asked for directly; a member who shows a location;
  the pages in a browser. The full list: the report's section 5.
- **Usage for the check:** 76% → 81% of the 5-hour window (resets 00:40 UTC); weekly 24% → 24%.

### Step 8, the closing review (the block before this one)

Written 2026-12-08 22:50 UTC by the session for Phase 9 step 8.

- **Phase 9 step 8, the closing review, is DONE.** The report:
  **`docs/agent-reports/2026-12-08-P9-review.md`**. **853 tests pass** (none new). **No code,
  CSS, test or migration was changed** (the plan's line for step 8 says "No code changed";
  the brief allowed small mends, and the plan wins); the database was not touched. The real
  site answers 200 on `/`, `/plants`, `/crosses`, `/growers` and `/about`. Site-folder
  backups `2026-12-08_phase9-step8-before` and `-done`.
- **No way round a rule was found in what was read:** the Growers pages' "listed", numbers
  and lists come from the same SQL; a holding that hides its name is in no number, list or
  link; a waiting, blocked, declined or switched-off account has no page; descriptions hold
  public facts only; "Show more" cuts after the viewer's rule.
- **Findings, none a way round a rule, none mended:** (1) a grower's page shows the grower
  and Moderators the private photos and private field rows inside a public report, though
  D153 point 1 and two comments say "the same for everyone": wording or behaviour, the
  owner's choice; (2) `var(--radius)` is never set in `site.css` (lines 688, 720, 772): one
  line, `--radius: 6px;`, needs the owner's yes since photo corners would round;
  (3) `ReportRepository::forCopy()`, `forGrowout()` and `PhotoRepository::forSubject()` are
  used by tests only and do not say so; (4) eight files are past the 400-line aim
  (`App.php`, `PhotoRepository`, `PhotoService`, `GrowerCopyService`, `GrowoutService`,
  `PlantController`, `PhotoReader`, `DirectionalCrossService`); (5) a long "Show more"
  address builds a long page (a cost, not a rule).
- **NOT DONE, say so to the owner: the pages were not tried on the test site as visitor,
  Grower, Moderator and Admin** (usage). Not read: the new templates but a grower's page,
  the phone CSS, the scripts, `Flash::info()`, `form-field.php`, migrations `0034` and
  `0035`, every test file. The documents were checked by search, not read through.
- **Documents:** `HOSTING_CHECKLIST.md` 2.13 now has the new public pages and a point on
  caching and compressing the stylesheet and scripts. `app.public_url` was there already
  (2.5). `ARCHITECTURE.md`, `DATA_MODEL.md`, `README.md`, `ACCESSIBILITY.md`: nothing found
  to change.
- **Everything that waits for the owner is one list: the report's section 5** (the words for
  "Who runs the registry"; D150, D151, D153 to D158 with the points worth a look; step 6's
  three points; findings 1 and 2 of this review).
- **Usage for step 8:** 69% → 72% of the 5-hour window at the last reading, before the
  closing backup (resets 00:40 UTC); weekly 23% → 23%. Estimate 6–8 points, used about 3 to 4.
- **Next: the owner's walk-through (step 7), then the import (D152).** For the walk-through:
  try the Growers pages as each role, which the review did not (the report's section 7 names
  the cases). For the import plan: "Records added" and the Growers list go by who *entered*
  a record (`created_by`), so if one account enters the whole spreadsheet it is listed with
  everything and the growers named in the sheet with nothing; the plan must say whose name
  records go under, and whether imported holdings show their holder. Where the spreadsheet
  is kept is still not written down: ask the owner. A new migration is still `0036`.

### Step 6 (the block before this one)

Last updated 2026-12-08 22:15 UTC by the session for Phase 9 step 6.

- **Phase 9 step 6, the speed check, is DONE** (D149 choice 18; D158 "as built", for the
  owner to confirm). **853 tests pass** (1 new). No migration; the database was not touched.
  The real site answers 200 on `/`, `/plants`, `/crosses`, `/growers` and `/growers/1`.
  Site-folder backups `2026-12-08_phase9-step6-before` and `-done`. **The report, with every
  figure: `docs/agent-reports/2026-12-08-P9-speed.md`.**
- **Found:** on the large test data every page builds in under 200 ms (most in 10 to 100 ms;
  Home 35 ms, `/growers` 100 ms, a copy's page with long lists 18 to 28 ms, a Growout's
  losses 60 ms) **except one: a grower's own page for a member with 15,000 photos**
  (`/growers/4`, the test data's big collector, a third of all its photos): 450 ms. Every
  other grower's page is about 32 ms.
- **Mended (small, tested):** that page counted the member's reports and photos twice. Each
  section now takes the member's own number (`GrowerController::show()` hands
  `$grower->reports` and `$grower->photos` to `ReportReader::latestUnderNameOf()` and
  `PhotoReader::topUnderNameOf()`, which gained a `$total` argument); the two
  `countUnderNameOf()` methods, which nothing called any more, are gone. 450 ms to 295 ms:
  **still over the target for that one extreme member.**
- **For the owner to decide (nothing built):** (1) the rest of that page: leave it
  (recommended; no real member is near that size), or a stored vote count on each photo, which
  needs a migration (options A to C in the report, section 3); (2) a long cache time and
  compression for the stylesheet and scripts: a server matter, recommended for the hosting
  checklist (section 6); (3) Admin > Users is 1.1 MB with 306 accounts, since it has no
  paging (section 7).
- **By the letter of choice 18:** `/plants`, `/crosses` and the big Growout are 14 to 17 ms
  slower than on 2026-12-07 (50, 38 and 59 ms now). About 8 ms is the name links of step 2b
  ("is this member listed", once a name); the rest was not traced. Not mended.
- **Scripts:** the 3.2 MB photo converter is in no page; `photo-upload.js` fetches it only
  when an iPhone photo is chosen. Every page loads `site.css` and four small scripts (34 KB).
- **The test data has a "big copy" now:** `tools/seed-test-data.php --size=large` gives the
  big collector's first copy 30 reports and 60 photos and prints its address (`/copies/3` on
  a fresh copy). Checked by running it; the tool has no test of its own.
- **Not timed:** a gallery of 100 thumbnails as a browser fetches it; anything on Apache or
  the real site; a real browser's own time; posting forms; a request's page (the test data
  has no requests); pages with real photos.
- **Usage for step 6:** 60% → 67% of the 5-hour window (resets 00:40 UTC); weekly
  22% → 23%. Estimate 6–8 points, used about 7, read just before the closing backup.
- **Next: step 8 (the closing review), in a fresh session;** then the owner's walk-through
  (step 7), then the import (D152). For the review: this step changed two reader signatures
  (above), so `ReportReader::latestUnderNameOf()` and `PhotoReader::topUnderNameOf()` now
  trust the caller's total, and `GrowerPageTest` checks that the lists and the numbers
  agree; `HOSTING_CHECKLIST.md` has no line yet on caching and compressing the stylesheet
  and scripts (report, section 6); step 4b's note on `ReportRepository::forCopy()`,
  `forGrowout()` and `PhotoRepository::forSubject()` (used by tests only) still stands.
  "As built" decisions waiting for the owner: D150, D151, D153 to D158. The address of a
  new migration is still `0036`.

### Step 5 (the block before this one)

Last updated 2026-12-08 21:36 UTC by the session for Phase 9 step 5.

- **Phase 9 step 5, accessibility, is BUILT** (D149 choices 15 and 16; D157 "as built", for
  the owner to confirm). **852 tests pass** (13 new). No migration; the database was not
  touched. The real site answers 200 on `/`, `/plants`, `/crosses` and `/growers`. Site-folder
  backups `2026-12-08_phase9-step5-before` and `-done`. Details in `CHANGELOG.md`; the rules
  for a developer in the new `docs/ACCESSIBILITY.md`; the checklist with what was found in
  `docs/agent-reports/2026-12-08-P9-accessibility.md`.
- **Built:** a "Skip to content" link; a focus outline of the site's own; less motion when
  asked for; each "Show more" link named for its section; a wide table that scrolls can take
  the keyboard focus (`public/assets/js/table-scroll.js`, new); a plain message
  (`Flash::info()`) for the two settings messages that were in the warning colour; an error
  message is `role="alert"`; a field's error is tied to its field in `partials/form-field.php`;
  a hidden `<h2>` on a plant's first card (its headings jumped a level).
- **The one thing the owner will see: the dark theme's reds changed** (D157 point 1). Links
  are lighter (`#e58a98`), filled buttons and the current menu item darker (`#b5485a`), and
  the "delete" button has dark text; they failed the contrast rule before. Field edges are
  darker in both themes. Otherwise the light theme is as it was. `site.css` has five new
  variables: `--color-link`, `--color-link-hover`, `--color-focus`, `--color-field-border`,
  `--color-danger-text`; `--color-accent` is now only a fill behind white text.
- **Checked by keyboard and eye** (test site, a copy of the real data, Chromium): the skip
  link, the phone menu, the Search button's outline, signing out and signing in as the test
  Admin with the keyboard alone, a plant's page in both themes. **Measured in the browser** on
  61 pages (grower, visitor, Admin) at 1280 px and 375 px in both themes: every control takes
  the focus and shows an outline of at least 3 to 1, no text under 4.5 to 1, no page scrolls
  sideways. **By tests only:** labels, alt texts, heading order, names of links and buttons,
  the "Show more" names, the colour pairs.
- **Not done or not checked:** no screen reader (none is available here); 200% zoom; "Show
  more" in the browser (the test copy had no long list; the large test data was not seeded);
  Safari, a real phone, real photos. Left open and listed in `ACCESSIBILITY.md`: errors on
  dates, dropdowns, text areas and custom fields are not tied to their field; a photo with no
  caption is described only as "Photo by <name>"; table headings have no `scope`; retired
  rows are faded.
- **Seen in passing, not mended:** `site.css` uses `var(--radius)` in a few rules (photos) and
  never sets it, so those corners are square. One line in section 1 would set it.
- **Usage for step 5:** 48% → 57% of the 5-hour window (resets 00:40 UTC); weekly 20% → 21%.
  Estimate 8–10 points, used about 9, read just before the closing backup.
- **Next: step 6 (speed check), in a fresh session.** For it: every page now loads one more
  small script, `table-scroll.js` (36 lines, deferred), from the layout; the layout loads
  `theme.js`, `menu.js`, `dependent-select.js` and `table-scroll.js` on every page. Step 4b's
  note still holds (the large test data has no copy with a long list). A new page must be
  added to a list in `tests/Pages/AccessibilityTest.php`, and a new pair of colours to
  `tests/Pages/ThemeContrastTest.php`. The address of a new migration is still `0036`.

### Step 4b (the block before this one)

Last updated 2026-12-08 21:15 UTC by the session for Phase 9 step 4b.

- **Phase 9 step 4b, "Show more" on a Growout's losses and on a grower copy's page, is
  BUILT** (D149 choices 12 and 14; D156 "as built", for the owner to confirm). **839 tests
  pass** (13 new). No migration; the database was not touched. The real site answers 200 on
  `/`, `/plants`, `/crosses` and `/growers`. Site-folder backups
  `2026-12-08_phase9-step4b-before` and `-done`. Details in `CHANGELOG.md`.
- **Losses:** the latest 10, then "Show 10 more" with "Showing 10 of 60." (`?losses=2`).
  **The order is now latest date first; it was earliest first** (D156 point 1, the one
  point the owner should look at: "the latest 10" could not be the first rows of the old
  order). Struck-out entries are listed and counted as before.
- **A copy's page (`/copies/<number>`):** the latest 10 notes and grow reports and 24 photos,
  each with "Show more", in the order they had. A private report, a draft and a private
  photo are left out in SQL before the cut, for every batch and for the count.
- **What changed:** `GrowoutRepository` (`latestLosses()`, `countLosses()`),
  `GrowoutController`, `templates/crosses/growout-show.php`; `ReportRepository` and
  `ReportReader` (`latestForCopy()`), `PhotoReader` (`topOfCopy()`), `CollectionController`,
  `templates/collections/show.php`; two new test files. `Core\ShowMore`, the partial and the
  CSS were not changed.
- **Seen in a browser** on the test site with the large test data, signed out, at desktop
  width and 375 px, "Show more" followed to the end of all three lists; no sideways
  scrolling. Then the test site was stopped and the test copy switched off.
- **Not done or not checked:** the two pages were not looked at signed in (the tests cover
  the holder, another grower and a Moderator); the light theme; the page's build time (step
  6 times it; the queries are the ones the plant and Growout pages already use). The large
  test data has no copy with a long list (at most 14 photos, 12 reports): for the look, 55
  photos and 23 reports were moved onto copy 4347 in the test copy. Step 6 will need the
  same, or a "big copy" added to `tools/seed-test-data.php`.
- **Small things left:** a new loss with an old date can land below the first ten (D156
  point 5); `ReportRepository::forCopy()` and `forGrowout()` and
  `PhotoRepository::forSubject()` are now used by tests only (they are what the listing
  tests compare the SQL rules against), so the closing review may want to say so in their comments.
- **Usage for step 4b:** 40% → 46% of the 5-hour window (resets 00:40 UTC); weekly
  19% → 20%. Estimate 6–8 points, used about 6, read just before the closing backup.
- **Next: step 5 (accessibility), in a fresh session.** For it: the "Show more" link is a
  plain `<a class="btn">` whose text is "Show 10 more" on every section, so on a page with
  several a screen reader hears the same words more than once (an `aria-label` naming the
  section, in `partials/show-more.php`, would mend it in one place); the page reloads at the
  section's `id`, and focus starts from the top of the document; the strike-out form in the
  Losses table has a hidden label, "Reason". Step 5 changes `site.css`; nothing else is
  waiting on that file. The address of a new migration is still `0036`.

### Step 4a (the block before this one)

Last updated 2026-12-08 20:58 UTC by the session for Phase 9 step 4a.

- **Phase 9 step 4a, the phone layout of tables and photos, is BUILT** (D149 choices 9, 10, 11
  and 13; D155 "as built", for the owner to confirm). **826 tests pass** (none new; three
  assertions added). No migration; the database was not touched. The real site answers 200 on
  `/`, `/plants`, `/crosses` and `/growers`. Site-folder backups
  `2026-12-08_phase9-step4a-before` and `-done`. Details in `CHANGELOG.md`.
- **What changed:** `public/assets/css/site.css` (the `.table-scroll` rule in section 4; three
  new rules in section 5), `templates/crosses/directional-index.php` (one `class="nowrap"`),
  `templates/plants/show.php` (the collections sentence) and its test.
- **Before and after at 375 px, large test data.** Tables: before, each column was squeezed to
  a word a line (the big Growout's two tables were 7,066 and 8,476 px tall); after, a cell
  keeps its own width up to 16 em and the table scrolls in its box (2,145 and 3,630 px; a row
  is one or two lines). Photos: before one to a row, after two. The big Growout's page, Admin >
  Users and the change log scrolled sideways as whole pages (577, 434 and 585 px wide); after,
  no page does.
- **Pages seen at 375 px and at 1280 px** (measured in the browser: the page's width against
  the screen's, each table's width and tallest row, the photos per row; some also by eye).
  *As Admin:* Home, About, `/crosses`, two Directional Crosses, a Seed Cross, the big Growout,
  `/plants`, a popular plant, its ICPS page, `/growers`, two growers' pages, My collection, My
  requests (with one request), two copies' pages (one with the clones table), a photo's page
  and its edit page, Reviews (with one request), a request's page, My account, Admin home,
  Users, Fields, a record type's fields, "Add a field", the form preview, Dropdown lists,
  Settings, Backups, the change log, a record's history, and the forms to add or edit a cross,
  Seed Cross, Growout, plant, copy, report, photos and a stage request, "Not allowed" and
  "Page not found". *Signed out:* the public pages of that list, Sign in, Create an account,
  "Your account is waiting". *As a Grower:* Home, My collection (50 rows), My requests, My
  account, two copies with their forms, a plant, the big Growout, the two "new" forms. Also at
  600 px: eight of the busiest pages.
- **Not done or not checked:** the light theme (no colour was changed); a Moderator's own
  sign-in (an Admin sees every table a Moderator sees); a real phone or another browser (the
  built-in browser is Chromium; a cell's `max-width` inside a table is honoured by the current
  browsers but is not promised by the CSS standard); the test copy has no dropdown lists or
  custom fields, so those two tables were seen empty; real photos.
- **Usage for step 4a:** 32% → 38% of the 5-hour window (resets 00:40 UTC); weekly
  18% → 19%. Estimate 7–9 points, used about 6, read just before the closing backup.
- **Next: step 4b ("Show more" on losses and on a copy's page), in a fresh session.** For it:
  the Losses table is in `templates/crosses/growout-show.php` inside a `.table-scroll`, and
  needs nothing more for a phone; a copy's page shows its photos two to a row now. To seed
  the test copy when it is "beside", set `SARRREG_TEST_SITE=1` first, or the tool refuses.
  In the built-in browser, many pages can be measured from one: load each in an `<iframe>`
  375 px wide on the test site and read `scrollWidth` and the tables' sizes. Step 5 also
  changes `site.css`; this step is finished, so it may follow. The address of a new migration
  is still `0036`.

### Step 3 (the block before this one)

Last updated 2026-12-08 about 21:00 UTC by the session for Phase 9 step 3.

- **Phase 9 step 3, About, page descriptions and link previews, is BUILT** (D149 choices 8 and
  17; D154 "as built", for the owner to confirm). **826 tests pass** (19 new). No migration; the
  database was not touched. The real site answers 200 on `/`, `/about`, `/growers` and
  `/plants`, and 404 with "noindex" on an unknown address. Site-folder backups
  `2026-12-08_phase9-step3-before` and `-done`. Details in `CHANGELOG.md`.
- **About** has seven parts now (what it is for, the records, the stages, how a plant moves up,
  how to join, public and private, who runs it). Its numbers come from the settings.
- **STILL WANTED FROM THE OWNER: the words for "Who runs the registry".** They go in
  **`templates/pages/about-who-runs.php`, lines 17 to 19** (the one `<p>` in the file), and
  nowhere else. Until then it reads: "The names of the people who run the registry, and a way
  to reach them, will be added here."
- **Descriptions and previews.** Ten kinds of public page give a sentence and the preview tags
  (Home, About, the two lists, the four kinds of record, Growers, a grower's page); every other
  page asks not to be indexed, and that is the default for a new page. A controller opens a page
  with `PageMeta::open('One sentence.', $imagePath)` as the fifth argument of `render()`; the
  tags are written only in `templates/layout/meta.php`.
- **A new config setting, `app.public_url`**, empty on this PC: until a host sets it, a preview
  has a title and a sentence but no address and no picture (D154 point 5; hosting checklist 2.5).
- **Points in D154 the owner should look at:** a copy's page, a photo's own page and a
  request's page are left out of search engines and have no preview (point 2); three sentences
  on About that no decision words (point 8).
- **Seen in a browser** on the test site (About at desktop width and at 375 px, no sideways
  scrolling; the tags of About and of a "not found" page read from the page); then the test
  site was stopped and the test copy switched off.
- **Not done or not checked:** no preview was tried with a real service (the site is not on the
  internet); the other nine public pages' tags were checked by the tests, not in a browser;
  About was looked at in the dark theme only.
- **Usage for step 3:** 22% → 30% of the 5-hour window (resets 00:40 UTC); weekly 17% → 18%.
  Estimate 5–7 points, used about 8, read just before the closing backup.
- **Next: step 4a (phone layout: tables and photos), in a fresh session.** For it: About's new
  cards use `dl.facts` and a plain `<ul>` inside a `<dd>`, and read well at 375 px; the footer
  is now a line with a link, which wraps to two lines at 375 px; step 4a and step 5 both change
  `site.css`, so they do not run at the same time. This step changed no CSS. The address of a
  new migration is still `0036`.

### Step 2b (the block before this one)

Last updated 2026-12-08 about 20:25 UTC by the session for Phase 9 step 2b.

- **Phase 9 step 2b, a grower's own page, is BUILT** (D149 choice 6; D153 "as built", for the
  owner to confirm). `/growers/<number>` shows a listed grower's name, zone and location (when
  shown), month joined, numbers, and then records added, plants held, reports and photos, each
  with "Show more". It is "not found" for anyone who is not listed, for every viewer. Names
  link to it on `/growers` and on record pages, for a listed grower only. **807 tests pass**
  (18 new). The real site answers 200 on `/`, `/growers`, `/plants`,
  `/crosses` and `/growers/1`, and 404 on `/growers/999999`. Site-folder backups
  `2026-12-08_phase9-step2b-before` and `-done`. Details in `CHANGELOG.md`.
- **Seen in a browser** on the test site with the large test data (desktop and 375 px, no
  sideways scrolling); then the test site was stopped and the test copy switched off.
- **A speed fault, found and MENDED the same day (the owner said "Yes, mend now").** On the
  large test data "who is listed" was one query that read every photo (about 300 ms with
  50,000), run on every page that shows a member's name. Now **migration `0035`** (six
  indexes: `created_by` of the four record tables, `reports.created_by`,
  `photos.uploaded_by`; tried on a copy of the real data, then **applied to the real
  database**, integrity check "ok") and `GrowerRepository` asks one member at a time: `LISTED`
  is four `EXISTS`, the numbers are counted only for the rows a page shows, and `GrowerLinks`
  asks `isListed()` per name. Same rules, same results, same 807 tests. **On the large test
  data:** `/growers` 0.10 s (was 0.7), a grower's page 0.03 s (was 0.7), `/`, `/crosses`,
  `/plants` 0.03 to 0.05 s, a plant's page 0.10 s, a Growout's 0.06 s (were 0.38 to 0.45).
  Step 6 still times everything; nothing here waits for it. Backups
  `2026-12-08_phase9-step2b-speed-before` and `-speed-done`.
- **One slip to know about:** while the query was being rewritten, the real site answered
  with an error on pages that show a member's name for about a minute (one file was saved
  before the other). It answers 200 again on `/`, `/growers`, `/growers/1` and `/plants`.
- **Points in D153 the owner should look at:** the page is the same for everyone, so a grower
  does not see their own private things on it (point 1); plant records are in "Records added",
  which the plan did not name (point 4); which names link and which do not (point 8).
- **Small things left:** on a grower's page each report and photo names the grower with a link
  to the same page; My account has no link to "my Growers page"; "Records added" breaks a tie
  of the same second by kind, then newest ID.
- **Usage for step 2b:** 2% → 15% of the 5-hour window (resets 00:40 UTC); weekly 14% → 16%.
  Estimate 8–10 points, used about 13 (the timing and its diagnosis were not in the estimate).
  **The speed mend:** 15% → 19% (4 points); weekly 16%.
- **Next: step 3 (About, descriptions, previews), in a fresh session.** For it: a grower's
  page is a public page and needs its description and preview tags like the others
  (`GrowerController::show()` gives the name as the title); "not found" pages should ask not
  to be indexed; the address of a new migration is `0036`.

### The supervisor's block (the block before this one)

Last updated 2026-12-08 about 19:25 UTC by the supervisor session.

- **Order changed by the owner (D152):** the walk-through (Phase 9 step 7) moves to after the
  site is built and tested, and before the import. So the order is now: steps 2b, 3, 4a, 4b,
  5, 6, then the closing review (8), then the walk-through (7), then the import.
- **The import is from a spreadsheet the owner supplied on the evening of 2026-12-07.** No
  document says where that file is: ask the owner before planning Phase 10.
- **Next: step 2b (a grower's own page), in a fresh session.** This supervisor session is
  very long (about 280K of context); start the next steps from a fresh supervisor session.
- **Usage:** 97% of the 5-hour window at 19:20 UTC (resets 19:40 UTC); weekly 14%.

### Step 2a (the block before this one)

Last updated 2026-12-08 about 19:15 UTC by the session for Phase 9 step 2a.

- **Phase 9 step 2a, the Growers list, is BUILT** (D149 choices 4, 5 and 7; D151 "as built",
  for the owner to confirm). `/growers` is open to everyone, "Growers" is in the menu after
  Plants, and My account has "List me on the Growers page". **789 tests pass** (16 new).
  **Migration `0034` is applied to the real database** (tried on a copy first; one column,
  `users.list_on_growers`, 1 for everyone). The real site answers 200 on `/`, `/plants`,
  `/sign-in` and `/growers`. Site-folder backups `2026-12-08_phase9-step2a-before` and
  `-done`. Details in `CHANGELOG.md`.
- **Two points in D151 the owner should look at:** the growing zone is shown only when the
  member shows where they grow (My account says "Shown together with your location"); and a
  public report or photo about a holding that hides its name does not count towards listing.
- **Seen in a browser** on the test site (desktop and 375 px), then the test site was stopped
  and the test copy switched off. Not timed on the large test data (step 6).
- **Usage for step 2a:** 90% → 96% of the 5-hour window (resets 19:40 UTC); weekly
  13% → 14%. The owner said in the session to use the rest of the window, so the migration
  was applied at 93% instead of waiting for the reset.
- **Next: step 2b (a grower's own page, `/growers/<number>`), in a fresh session.** For it:
  the member's number is `GrowerListing::$id` (`users.id`); a member is "listed" when
  `GrowerRepository` returns them (add a `find(int $id)` beside `listed()`, on the same
  `FROM`, and answer 404 for anyone else); list reports and photos with `NAME_SHOWN` as well
  as the two `SEEN_BY_ALL` rules, or a hidden holding is given away; show the zone and the
  location through `GrowerListing`; then make the name in a row of `/growers`, and on record
  pages, a link.

### Phase 9 step 1 (the block before this one)

Last updated 2026-12-08 about 18:55 UTC by the Phase 9 planning session, which also built step 1.

- **Phase 9 step 1, the Home page, is BUILT** (D149 choices 1 to 3; D150 "as built", for the
  owner to confirm). The owner said "i'm ok with proceeding past the 80% mark, proceed with
  phase 9"; a fresh session could not be started from this one, so the step was built here.
  **773 tests pass** (10 new); no migration; the real Home page, signed out, answers 200.
  Site-folder backups `2026-12-08_phase9-step1-before` and `-done`. Details in `CHANGELOG.md`.
- **Not done for step 1:** not looked at in a browser (desktop or 375 px) and not timed on
  the large test data. Step 4a looks at every page at 375 px; step 6 times the new pages.
- **Usage for step 1:** 80% → 87% of the 5-hour window (resets 19:40 UTC); weekly 12%.
- **Next: step 2a (the Growers list), in a fresh session,** after the reset. Only step 1 was
  started; the owner's "proceed" covers Phase 9, each step still one session at a time.

### The Phase 9 plan (the block before this one)

Last updated 2026-12-08 about 18:35 UTC by the planning session for Phase 9.

- **The Phase 9 plan is APPROVED** (owner, 2026-12-08: "Yes to all"; D149):
  `docs/PHASE9_PLAN.md` (public pages and polish), all 18 choices as recommended. Nothing is
  built; no code, template, CSS, setting or database was changed. **No step has started.**
- **Next: step 1 (Home), in a fresh session,** once the 5-hour window has reset (19:40 UTC;
  it stood at 80%, above the 75% stop of the plan's rules). About still needs the owner's own
  words for "who runs the site" (choice 8); that can wait for step 3.
- **The steps** (one fresh session each; points of a 5-hour window): 1 Home 8–10; 2a Growers
  list 8–10; 2b a grower's page 8–10; 3 About, descriptions and link previews 5–7; 4a phone
  layout of tables and photos 7–9; 4b "Show more" on losses and a copy's page 6–8;
  5 accessibility 8–10; 6 speed check 6–8; 7 the owner's walk-through, sorted 5–7; 8 closing
  review 6–8. **About 67–87 points**, some 8–11 of the week, over at least two windows.
- **Found while planning:** Home is a stub that still says "Under construction"; there is no
  Growers page at all; About is built but short; `site.css` has no focus outline of its own
  and no "skip to content" link.
- **Not done:** the real site was not opened in a browser (usage); the plan is 181 lines,
  not the 150 asked for.
- **Usage for this job:** 79% → 80% of the 5-hour window at the last reading before these
  docs (resets 19:40 UTC); weekly 11% → 12%. Site-folder backup `2026-12-08_phase9-plan-done`.

### The pattern endings (the block before this one)

Last updated 2026-12-08 about 18:25 UTC by the session for the pattern endings.

- **The older patterns are DONE** (the owner's follow-up to the two fixes below). All 22
  patterns under `src/` that check a whole value use `\A ... \z` (the seventeen listed
  before, and five the first search missed). None was a way round a rule; three could be
  given a line break and are stricter now (`Core\Router`, `Pagination::pageFrom()`,
  `PhotoService::isRealDay()`). Searching by ID still accepts a pasted line break.
  **763 tests pass**; no migration; the real site answers 200 on `/`, `/plants`, `/crosses`
  and `/sign-in`, and both searches work. Site-folder backup
  `2026-12-08_pattern-endings-done`. Details in `CHANGELOG.md`.
- **Usage for this job:** 74% → 76% of the 5-hour window (resets 19:40 UTC); weekly 11%.
- **Nothing is left of this job.** Not looked at: patterns outside `src/` (`tools/`,
  `templates/`, `public/`), which the job did not name.

### The two review fixes (the block before this one)

Last updated 2026-12-08 about 17:50 UTC by the supervisor session.

- **After Phase 8: findings 1 and 2 of the review are FIXED** (owner: "lets do them now").
  A backup name or history number followed by a line break is refused by the pattern
  (`BackupService::isName()`, `\z`); a waiting or declined account cannot be given a role or
  blocked (`UserAdminService::requireApproved()`). **762 tests pass**; no migration; the real
  site answers 200. Site-folder backup `2026-12-08_p8-review-fixes-done`. Details in
  `CHANGELOG.md`.
- **Usage:** 70% → 73% of the 5-hour window (resets 19:40 UTC); weekly 10%.
- **Still open from the review:** finding 3 (waiting accounts can pile up; a declined
  address is kept for ever), finding 4 (a `backup.php restore` action; needs the owner's
  yes), and `src/Core/App.php` at 685 lines.
- **Phase 8 estimates were about half the real cost** (about 68 points of the window
  against 28–43): plan a step of this kind at 8–10 points, not 4–6.

### Before the two fixes (the step 6 block)

Last updated 2026-12-08 about 17:10 UTC by the session for Phase 8 step 6.

- **PHASE 8 IS BUILT: all seven steps.** Step 6 added `docs/RESTORE_RUNBOOK.md`, rehearsed a
  restore and reviewed the phase. No site code changed in step 6; no migration.
- **State:** 760 tests pass; migrations up to `0033` applied; the real site answers 200 on
  `/`, `/plants` and `/sign-in`; the test copy is off; the rehearsal's server (port 8097) is
  stopped. Site-folder backup `2026-12-08_phase8-step6-done`. Two data backups are in
  `storage/backups/` (`2026-12-08_151341`, `2026-12-08_165449`), both verified.
- **The rehearsal passed:** backup `2026-12-08_165449` restored into
  `C:\xampp\Sarr_Select_Reg_backups\2026-12-08_restore-rehearsal\site` (kept, about 10 MB,
  with `router.php` and `check-counts.php` beside it; it can be deleted). Pages and a photo
  answered 200; all 24 tables matched the manifest. **Not rehearsed:** the steps on the real
  site (stopping Apache, removing a live database) and everything on a host.
- **The review** (`docs/agent-reports/2026-12-08-P8-review.md`) found no way round a rule
  and changed no code. It was a targeted read, not every line; the report says what was not
  read.
- **Usage:** 65% → 70% of the 5-hour window (5 points; estimate 3–5; 69% read just before
  these last docs), weekly 10% → 10%. The window resets at 19:40 UTC.
- **Waiting for the owner:**
  1. Confirm the "as built" decisions **D142 to D148** (the review's section 5 names the
     eight points worth a second look).
  2. The review's four small things: `\z` in the backup-name pattern; refusing a role change
     or block for an account that is not approved; a cap on waiting accounts or a way to
     remove a declined one; **a `tools\backup.php restore <name> --to=<folder>` action**, which
     would make the two risky hand steps of a restore impossible to get wrong (not built).
  3. `src/Core/App.php` is 685 lines (aim 400): a job of its own to split its factories.
  4. Read `RESTORE_RUNBOOK.md` once, and say whether the scratch folder may be deleted.
- **Next, not approved:** nothing of Phase 8 is left. What follows is in "What is next"
  below and `REBUILD_PLAN.md`.

### Step 5b (Admin approval of new accounts), for reference

Written 2026-12-08 about 16:40 UTC by the session for Phase 8 step 5b.

- **Phase 8 step 5b (Admin approval of new accounts) is BUILT; step 6 (the restore runbook,
  a rehearsal and a review of the phase) is next and is the last.** The setting "New accounts
  wait for an Admin's approval" is on Admin > Settings and is **off** (D147), so the site
  works as before until an Admin switches it on. Details in `CHANGELOG.md`; how it fits
  together in `ARCHITECTURE.md` ("Permissions", the point "Approval of new accounts"). The
  choices made are **D148, waiting for the owner's confirmation** (D142–D146 still wait too).
- **State:** 760 tests pass; migration `0033` added and applied to the real database (tried
  on a copy first: the one account there is approved); the real site answers 200 on `/`,
  `/plants`, `/sign-in` and `/register`; the test copy is off and its server stopped. **The
  setting was not changed on the real site** (its `settings` table is still empty).
  Site-folder backup `2026-12-08_phase8-step5b-done`.
- **Usage:** 54% → 63% of the 5-hour window (9 points; estimate 4–6; read just before the last backup), weekly 8% → 9%. The
  window resets at 19:40 UTC.
- **For step 6, from step 5b:**
  - **The docs step 6 is to bring up to date are already current for step 5b:**
    `ARCHITECTURE.md`, `DATA_MODEL.md` and `HOSTING_CHECKLIST.md` (section 3's new-member row
    and a line in 2.13). `docs/README.md` mentions neither the settings page nor approval yet.
  - **A restore brings back the `settings` table and `users.approval` with the database**, so
    a restored site has the setting and the waiting accounts as they were at the backup. The
    runbook might say so, and that an account approved after the backup waits again.
  - **For the review of the phase's code:** the Users page had no admin menu
    (`partials/admin-nav`) before this step; it has one now, because the count of waiting
    accounts is shown there. `Controller::requireAdmin()` shares that count with the view
    (one small query on every admin page). `User::canSignIn()` is the one question "blocked
    or not approved?"; `Auth` and `GrowerCopyService::possibleSources()` ask it.
  - **Seen, not done:** an Admin can still change the role of, or block, a waiting account
    by a hand-made request (the page does not offer it); harmless, the account still cannot
    sign in. Waiting and declined accounts appear in the member filter of the change-log
    browser (wanted: their entries are there). On a 375 px screen the waiting list scrolls
    sideways inside its card, like the site's other tables.

### Step 5a (a temporary password from the Users page), for reference

- **Phase 8 step 5a (an Admin issues a temporary password from the Users page) is BUILT; step
  5b (Admin approval of new accounts) was next.** Details in `CHANGELOG.md`; how it fits
  together in `ARCHITECTURE.md` ("Permissions", the point "A temporary password"). The choices
  made are **D146, waiting for the owner's confirmation** (D142–D145 still wait too).
- **State:** 749 tests pass; migration `0032` added and applied to the real database (tried
  on a copy first); the real site answers 200 on `/`, `/plants` and `/sign-in`; the test copy
  is off and its server stopped. No temporary password was issued on the real site.
  Site-folder backup `2026-12-08_phase8-step5a-done`.
- **Usage:** 46% → 52% of the 5-hour window (6 points; estimate 3–4), weekly
  7% → 8%. The window resets at 19:40 UTC.
- **For step 5b, from step 5a:**
  - **`App::handle()` now has a gate before the controller** (a member with
    `mustChangePassword` is sent to `/account/new-password`). A second "this account may not
    use the site yet" rule belongs beside it or, better for an account that may not sign in
    at all, in `AccountService::signIn()` next to the blocked check, with `Users\Auth::user()`
    treating a waiting account as signed out, as it does a blocked one.
  - **`/register` signs the new member in at once** (`AccountController::register()`); with
    approval on it must not.
  - **`users.session_epoch`**: adding one to it signs an account out everywhere
    (`Users\Auth`). Not needed for an account that has never signed in.
  - **Should a waiting or declined account be offered "Temporary password…"?** Today only a
    blocked account is refused (`UserAdminService::issueTemporaryPassword()`); decide it there.
  - `tests/Users/TemporaryPasswordTest.php` has `sendWith()`: requests that share one session,
    as a browser's do (for sign-in followed by other pages). `send()` starts a new one each time.
  - The Users table's Status cell is getting full (Block…, Temporary password…); the waiting
    accounts are better as their own list above it, as the plan says.

### Step 4 (the settings page), for reference

- **Phase 8 step 4 (the settings page, `/admin/settings`) is BUILT.** Six settings: the site name, the three
  Cultivar guidelines, the Registered Cultivar approval rule; each checked, logged, with "Back
  to the default". Details in `CHANGELOG.md`; how it fits together in `ARCHITECTURE.md`
  ("Settings an Admin can change"). The choices made are **D145, waiting for the owner's
  confirmation** (D142, D143 and D144 still wait too).
- **State:** 738 tests pass; no migration added (still up to `0031`); the real site answers
  200 on `/`, `/plants` and `/sign-in`; the test copy is off and its server stopped. **No
  setting was changed on the real site**: its `settings` table is empty, so every value is
  still the one in the files. Site-folder backup `2026-12-08_phase8-step4-done`.
- **Usage:** 34% → 44% of the 5-hour window (10 points; estimate 4–6), weekly 5% → 7%. The
  window resets at 19:40 UTC.
- **For step 5a (temporary password):** nothing in step 4 touches accounts. The patterns to
  copy are in `Settings\SettingsAdminService` and `Backups\BackupAdminService` (the Admin
  check in the service as well as the controller; one log entry for each change). A test that
  needs the messages a redirect leaves can copy `post()` from `tests/Settings/SettingsPageTest.php`.
- **For step 5b (Admin approval of new accounts, a setting on this page, on by default):**
  - **Adding the setting** is five small things, listed at the end of "Settings an Admin can
    change" in `ARCHITECTURE.md`: a case in `Settings\Setting` with **number 7** (never reuse
    a number), kind `SettingKind::YesNo` (see `AdminAlone`: `choices()` gives the Yes/No
    dropdown), `builtIn()` `true`, a default in `config/config.php` marked "Admin > Settings",
    a place in one of the `$groups` of `templates/admin/settings.php` (or a new group), and
    the list in `tests/Settings/SettingTest.php`, which names every setting by hand. Two of
    that file's tests then need the new setting's values.
  - **Read it with `$this->app->settings()->bool(Setting::…)`**, never from the config: a
    test fails on a direct read under `src/` or `templates/`.
  - **`Setting::lowest()`/`highest()` are only for whole numbers** and `readText()` uses the
    site name's limit; a second text setting would need its own limit there.
  - A value saved on the page wins over the files (D145 point 5). So if a host's
    `config.local.php` turns approval off and an Admin later saves it on, the page wins.
  - Think through, as step 4 did for the approval rule (D145 point 6), what switching the
    setting does to accounts already waiting.
- **Seen, not done:** the settings page's two dropdowns are as wide as the card (the number
  boxes are short); harmless, a one-line CSS change if the owner minds. `docs/README.md` and
  `HOSTING_CHECKLIST.md` do not mention the settings page yet (step 6 brings the docs up to
  date). `Core\Flash` has no plain "for your information" message, so "Nothing was changed" and
  "That setting was at its default already" are shown in the warning colour.

### Step 3 (the Backups page), for reference
Written 2026-12-08 about 15:50 UTC by the session for Phase 8 step 3.

- **Phase 8 step 3 (the Backups page, `/admin/backups`) is BUILT; step 4 (the settings page,
  `/admin/settings`) is next.** List, "Back up now", "Verify"; no download, delete or restore.
  Details in `CHANGELOG.md`, how it fits together in `ARCHITECTURE.md` ("Backups of the
  data"), the owner's instructions in `README.md`. The choices made are **D144, waiting for
  the owner's confirmation** (D142 and D143 still wait too).
- **State:** 709 tests pass; no migration added (still up to `0031`); the real site answers
  200 on `/`, `/plants` and `/sign-in`; the test copy is off and its server stopped. Still
  one real backup (`2026-12-08_151341`); it was verified once more from the test site's page.
  No backup has been made from the real site's page yet: the owner's first press of "Back up
  now" will be the first log entry of kind "Backup". Site-folder backup
  `2026-12-08_phase8-step3-done`.
- **Usage:** 24% → 33% of the 5-hour window (9 points; estimate 4–6), weekly 4% → 5%. The
  window resets at 19:40 UTC.
- **For step 4 (settings):**
  - **Logging a setting:** a new kind of record needs a case in `Audit\LoggedKind` (label,
    `isAdminOnly()`, `nameOf()`, `pathOf()`), and `LoggedKindTest` lists the Admin-only kinds
    by hand. `change_log.entity_id` must be a number: the `settings` table's row id is the
    obvious one, if every setting has a row; a backup uses the time in its name
    (`Backup::numberOf()`). History addresses (`/history/<kind>/<number>`) take up to ten digits.
  - **`backups.keep` is not on the owner's list for the settings page** (D141 choice 2), and
    `App::backupService()` reads it, the paths and `app.test_copy` straight from the config.
    Leave that as it is unless the settings class is meant to serve every setting.
  - **Tests:** `ControllerTestCase::app()` now sets `paths.backups` (a folder that is never
    made), because the Admin home counts backups. A test class that needs its own settings
    for every request can override `app()` as `tests/Backups/BackupPageTest.php` does; set
    what the override needs **before** `parent::setUp()`, which already builds an `App`. The
    same file shows how to read the message a redirect leaves (`post()` returns the flashes).
  - `tests/Admin/AdminRoutesAccessTest.php` covers every new `/admin` address by itself, but
    it fills only `{id}` and `{type}`; a new placeholder name needs a line there.
  - **Front end:** inside a `.table-scroll`, name a button with `aria-label`, not a
    `.visually-hidden` span (it widened the page at 375 px). New small classes:
    `status-word--good` / `--bad`, `table__when` (no line break), `path` (a long path may break).
  - The browser pane was still signed in to the test site as "Test Admin" from an earlier
    session; `/admin/...` opened without signing in.
- **Seen, not done:** `HOSTING_CHECKLIST.md` (items 1.12 and section 3) still says there is
  no backup tool (step 6). The page's ten-minute limit cannot lift a limit the host's web
  server sets itself; worth a line in the checklist. Nothing removes a `.partial` folder.

### Step 2 (the command-line backup tool), for reference
Written 2026-12-08 about 15:20 UTC by the session for Phase 8 step 2.

- **Phase 8 step 2 (the command-line backup tool) is BUILT; step 3 (the Backups page,
  `/admin/backups`) is next.** `tools\backup.php make | list | verify [name]`; the rules are in
  `src/Backups/`. Details in `CHANGELOG.md`, how it fits together in `ARCHITECTURE.md`
  ("Backups of the data"), the owner's instructions in `README.md`. The choices made are
  **D143, waiting for the owner's confirmation** (D142 of step 1 still waits too).
- **State:** 694 tests pass; no migration added (still up to `0031`); the real site answers
  200; the test copy is off. One real backup exists and verified:
  `storage/backups/2026-12-08_151341` (4.8 MB, 20 photo files, 0.1 seconds). Site-folder
  backup `2026-12-08_phase8-step2-done`.
- **Usage:** 17% → 22% of the 5-hour window (5 points; estimate 5–8), weekly 3% → 4%. The
  window resets at 19:40 UTC.
- **For step 3:**
  - Everything the page needs is on `App::backupService()`: `all()` (newest first; each
    `Backup` has `name`, `manifest` with `madeAt`, `totalBytes()`, `photoFileCount()`,
    `statusWord()`, `checkedAt`, `problems`), `make()` (returns a `BackupRun`: the backup,
    the names removed, the seconds) and `verify($name)`. A refusal is a
    `Backups\BackupException` whose message can be shown as it is. `find()`/`verify()`
    accept only a name shaped like a backup's, so a name from a form is safe to pass in.
  - A `Backup` whose manifest cannot be read has `manifest === null`; the page must draw it.
  - **On the test site `make()` refuses** (D143 point 2), so "Back up now" can be seen
    refusing there but not working. To see it work, a controller test can build `App` with
    a config whose `database.path`, `paths.photos` and `paths.backups` point at a scratch
    folder (see `tests/Backups/BackupServiceTest.php`, the last test). Note that the service
    reads the database **file** in the settings, not the in-memory database a
    `ControllerTestCase` hands to `App`.
  - Logging "backup made": a new kind needs a case in `Audit\LoggedKind`, and
    `ChangeLog::record()` needs an integer `entity_id`; a backup has a name, not a number.
  - `manifest->madeAt` and `checkedAt` are UTC text like every stored time
    (`$this->localDateTime()`).
- **Seen, not done:** `HOSTING_CHECKLIST.md` (items 1.12 and section 3) still says there is
  no backup tool; step 6 brings it up to date. Verify does not check that every photo row
  has its file (D143 point 11).

### Step 1 (the change-log browser), for reference
Written 2026-12-08 about 15:10 UTC by the session for Phase 8 step 1.

- **Phase 8 step 1 (the change-log browser) is BUILT; step 2 (the command-line backup
  tool) is next.** `/admin/change-log` (Admins: filters, paging, links) and
  `/history/<kind>/<number>` (Moderators and Admins; accounts and settings Admins only).
  Details in `CHANGELOG.md`; the choices made are **D142, waiting for the owner's
  confirmation**.
- **State:** 677 tests pass; no migration added (still up to `0031`); the real site answers
  200; the test copy is off. Backup `2026-12-08_phase8-step1-done`.
- **Usage:** 5% → 15% of the 5-hour window (10 points; estimate 5–8), weekly 2% → 3%. The
  window resets at 19:40 UTC.
- **For step 2:** the change log is read through `App::changeLogReader()`; a new kind of
  record in the log (step 3 will log "backup made") needs a case in `Audit\LoggedKind`, or
  `tests/Audit/LoggedKindTest.php` fails. `Audit\ChangeLog::record()` needs an `entity_id`
  (an integer, NOT NULL in the table), so decide what number a backup is logged under.
  `App::localTime()` is now public.

### Before step 1 (the supervisor's block)

Last updated 2026-12-08 about 15:00 UTC by the supervisor session that planned Phase 8.

- **Phase 8 is APPROVED (D141): `docs/PHASE8_PLAN.md`.** Steps 1, 2, 3, 4, 5a, 5b, 6, in that
  order, one fresh session each, started by the supervisor session. Read the plan's
  "Rules for every step" before anything else. **Steps 1 to 4 are built (see above); step 5a is next.**
- Each step's session puts a **short** block here, above this one, when it finishes (what
  was built, the tests count, usage before and after, what the next step should know), and
  a line in section 4 of the plan. Details go in `CHANGELOG.md`, not here.
- **State at the start of Phase 8:** 662 tests pass (run 2026-12-08); migrations up to
  `0031` are applied to the real database; the real site answers 200; the test copy is off.
  The weekly limit reset at 06:00 UTC; usage was 2% of the 5-hour window and 1% weekly.
- **Corrections to the older text below:** photo views once a day (5.1) and private-photo
  caching (5.2) are built (D135, D127), so they are no longer open; D138 and D139 also wait
  for the owner's confirmation; the suite takes about 45 seconds, not "seconds".
- The owner's walk-through of the site with notes (see the end of this file) is still
  planned; it can come at any time and does not block Phase 8.

## Earlier: the evening of 2026-12-07 (all eight jobs done)

Last updated 2026-12-08 02:12 UTC (2026-12-07, Pacific evening) by the session that did
**job 8 of the evening plan. The evening plan is finished: all eight jobs are done.**
**Nothing further is approved.** What comes next is the owner's to choose and approve, with
an estimate first (see "What is next"). **Weekly was 97% at 02:11 UTC** (resets 06:00 UTC
Tuesday = 10 PM Pacific Monday); the 5-hour window was 60% (resets 05:00 UTC).

- **Job 8, done: `docs/HOSTING_CHECKLIST.md` drafted (items 4.5 and 4.8).** A document
  only; no code, settings, test or migration changed. It is a **draft for the owner to
  review**, linked from `README.md` ("Hosting" and the "Start here" table). Four parts:
  what a host must offer and how to check it; the steps before launch in order; what is
  not built yet; what could not be checked on this PC (eight points, its section 4).
  Backup `2026-12-07_evening-job8-done`.
  - **Found while checking, not changed:** `README.md` "Requirements" lists the `fileinfo`
    extension, but nothing in `src/` calls it (a picture's type is read with
    `getimagesize`). The site has no redirect from `http://` to `https://`; the checklist
    leaves that to the host. `README.md` says PHP 8.3 or newer, but only 8.5 has been run.
    `exif` is used when present and is not in the README's list.
  - **Checked on the real site (read only):** eleven private addresses (`config/`, `src/`,
    `tools/`, `storage/`, `bootstrap.php`, `.user.ini` ...) answered 403 or 404.
  - **For the owner:** read the checklist; its section 3 lists the decisions a public
    launch waits for (password recovery 4.1, off-site backups 4.6, new-member safeguards
    5.5 / question 5.3, the `http` to `https` redirect, and others).
- **Usage for job 8, read with the tool:** before, 02:07 UTC: **57%** of the 5-hour window
  and **97%** weekly. After, 02:11 UTC: **60%** and **97%**: 3 points of the window
  against an estimate of 6–9 (read just before this note and the closing backup).

- **Job 7, done: the trusted proxy setting (item 4.2, D140).** Off by default, so this PC
  and the owner's `config\config.local.php` (not touched) run as before. No migration.
  Details in `CHANGELOG.md`; how it fits together in `ARCHITECTURE.md` section 7, "Who is
  asking, and over what".
  - **New setting `proxy.trusted_addresses`** (`config/config.php`, empty; explained in
    `config/config.local.example.php`): the addresses or ranges of a host's proxy or load
    balancer. Only a request that comes straight from one of them has `X-Forwarded-For`
    and `X-Forwarded-Proto` believed.
  - **New `Core\ClientConnection`, reached as `App::connection()`**: the one place that
    decides the visitor's address and whether the visitor is on HTTPS. `Request`
    (`clientIp()`, so the rate limiter and the photo-view counter), the session cookie's
    Secure flag and `Strict-Transport-Security` all take their answer from it; no other
    file under `src/` reads `REMOTE_ADDR`, `HTTPS` or the forwarded headers (a test checks).
  - **662 tests pass** (24 new, `tests/Core/ClientConnectionTest.php`). The real site
    answers 200 on `/`, `/plants` and `/sign-in`, signed out, also when sent faked
    forwarded headers, which it ignores (no `Strict-Transport-Security`, cookie not
    Secure). Backups `2026-12-07_evening-job7-before` and `-done`.
  - **For job 8's `HOSTING_CHECKLIST.md`:** a host behind a proxy sets
    `'proxy' => ['trusted_addresses' => [...]]` with the proxy's address or range, taken
    from the host's documentation; signs that it is needed are in the example file.
- **For the owner to confirm: D140**, nine "as built" points. The ones most worth a look:
  an address with a **port** in `X-Forwarded-For` (some proxies add one) makes the header
  ignored; `X-Forwarded-Proto` must be exactly `http` or `https`, not a list; a **mistyped
  entry in the setting matches nothing and gives no warning**, so the site would quietly
  run as if the setting were off; the older `Forwarded` header is not read.
- **Usage for job 7, read with the tool:** before, 02:01 UTC: **53%** of the 5-hour window
  (resets 05:00 UTC) and **96%** weekly (resets 06:00 UTC). After, 02:06 UTC: **56%** and
  **97%**: 3 points of the window against an estimate of 6–9 (read just before the
  closing backup and this note, which add a little).
- **Seen, not done (job 7):** not tried behind a real proxy (there is none on this PC); the
  first host that needs the setting is the real test. The session cookie's Secure flag has
  no test of its own (a real PHP session cannot be started inside the suite); it is one
  line in `App::session()`. `Environment::startupProblems()` could also refuse a mistyped
  `proxy.trusted_addresses` entry in production; not built, because the plan did not ask.

- **Job 6, done: a plant is the offspring of a parent through its cross too (D136).** A
  plant picked out of a Growout of a Directional Cross that has a plant linked as pod or
  pollen parent is now listed on that parent's page, in "Used as a parent" (20, then "Show
  more") and in the Family strip, each plant once. No migration. Details in `CHANGELOG.md`.
  - The rule is one piece of SQL, `PlantRepository::OFFSPRING_IDS`, read by `offspringOf()`,
    `countOffspringOf()` and `offspringIdsOf()`; the words beside each plant are
    `Plant::parentRoleOf()`. The plant repository's `withParentPlant()` is now
    `withOwnParentLink()` (a merge only).
  - **638 tests pass** (7 new, `tests/Plants/OffspringThroughCrossTest.php`; they failed
    before the change). Seen on the test site at desktop width and 375 px, with 23
    seedlings added to the test copy. Test site stopped, test copy off; the real site
    answers 200. Backups `2026-12-07_evening-job6-before` and `-done`.
- **For the owner to confirm: D136**, six "as built" points. The ones most worth a look:
  the plants of a cross and the plants entered directly are **one list**, oldest first;
  each plant from a cross reads "(pod parent, through DC-000001)" with a link; a plant from
  a self reads "self-pollinated"; the cross itself is still listed above its plants.
- **Usage for job 6, read with the tool:** before, 01:53 UTC: **47%** of the 5-hour window
  (resets 05:00 UTC) and **95%** weekly (resets 06:00 UTC). After, 01:58 UTC: **51%** and
  **96%**: 4 points of the window against an estimate of 5–8, and 1 weekly point (read
  just before the docs, the closing backup and this note, which add a little). 4 points of
  weekly are left.
- **Seen, not done (job 6):** the Family strip was not looked at with photos in the
  browser (the test copy has no photo files); its order and count are covered by tests. A
  parent of a very large cross now has that many more relatives for the strip to sort
  through (ids only). `DirectionalCrossRepository::withParentPlant()` still has its name;
  the plant repository's twin was renamed, so the two no longer match.

- **Job 5, done: the photo and report services split into service and reader.** A move of
  code only; nothing the site does has changed. No migration. Details in `CHANGELOG.md`;
  how it fits together in `ARCHITECTURE.md` (the point "Photos and reports each have a
  service and a reader").
  - `Photos\PhotoService` **961 → 602 lines**; new `Photos\PhotoReader`, 417 lines,
    `App::photoReader()`. `Reports\ReportService` **553 → 438 lines**; new
    `Reports\ReportReader`, 164 lines, `App::reportReader()`.
  - **The rule of thumb for new code:** a page asks the reader (who may see or do what, and
    every list); an action, and a guard that refuses with a message, is the service. Each
    service is given its reader and calls its `can…()` methods; `PhotoReader` asks
    `ReportReader`. No rule is written twice.
  - **631 tests pass**, the same count; five test files changed only in which object they
    call (and one assertion's message text, which names `PhotoReader::order()` now).
  - Checked on the real site, signed out: `/`, `/plants`, `/crosses`, a plant page, a
    photo's page and its thumbnail all answer 200. Not looked at in a browser (no template
    changed). Backups `2026-12-07_evening-job5-before` and `-done`.
- **Usage for job 5, read with the tool:** before, 00:50 UTC: **39%** of the 5-hour window
  (resets 05:00 UTC) and **94%** weekly (resets 06:00 UTC). After, 00:57 UTC: **45%** and
  **95%**: 6 points of the window against an estimate of 9–13, and 1 weekly point (read
  just before the docs, the closing backup and this note, which add a little). 5 points of
  weekly are left.
- **Seen, not done (job 5):** `PhotoService` is still 602 lines, past the 400-line aim:
  `upload()` with its file checks is about 190 of them and could be a class of its own
  (say `PhotoUpload`), and `frame()` with `rebuildThumbnails()` another. `PhotoReader` is
  417 lines, just past the aim; the five `topOf…()` methods are the same six lines each
  and could share one private method. The guards stayed in the services because the
  actions need them; the form pages call them there too.

- **Job 4, done: hosting safety (items 4.3, 4.4, 4.7; D139).** No migration; the real
  database and the owner's `config\config.local.php` were not touched. Details in
  `CHANGELOG.md`; how it fits together in `ARCHITECTURE.md` section 7.
  - **New setting `app.environment`**: `'development'` (the default, so this PC runs as
    before) or `'production'`. `src/Core/Environment.php` is the one class that reads it.
  - **What a real host must set in its `config.local.php`:** `'app' => ['environment' =>
    'production', 'debug' => false]` and a `security.secret` of its own, random, at least 32
    characters. With `'production'` the site refuses to start (plain error page, the reason
    in `php-errors.log`) if debug is on or the secret is missing or weak, never shows error
    details, and ignores the test copy and its tools. This belongs in job 8's
    `HOSTING_CHECKLIST.md`.
  - **The test copy and its tools now need `app.debug` on** as well as a development PC
    (this PC has it on, so `beside`, `serve` and `off` work as before; tried).
  - **`php-errors.log` has a cap** of 5 MB (`logs.max_bytes`), one older file kept as
    `php-errors.log.1`.
  - **631 tests pass** (25 new: `tests/Core/EnvironmentTest.php`, `LogFileTest.php`,
    `DevelopmentToolsTest.php`). **The suite now takes about 45 seconds** (38 before): the
    new tool tests each copy `src/` to a scratch folder and run the real tools there.
  - Checked: `http://localhost/Sarr_Select_Reg/` and `/plants` answer 200; the test site
    was served once, answered 200 with its banner, then stopped and switched `off`.
    Backups `2026-12-07_evening-job4-before` and `-done`.
- **For the owner to confirm: D139**, seven "as built" points. The ones most worth a look:
  the default is `'development'`, so **a host that forgets the setting is not checked at
  start** (it is still kept off the test copy, because debug is off by default); a PC with
  debug off can no longer use the test copy; a wrong word in `app.environment` stops the
  site; the log cap is 5 MB with one older file.
- **Usage for job 4, read with the tool:** before, 00:39 UTC: **32%** of the 5-hour window
  (resets 05:00 UTC) and **93%** weekly (resets 06:00 UTC). After, 00:46 UTC: **37%** and
  **94%**: 5 points of the window against an estimate of 8–12, and 1 weekly point (read
  just before the docs, the closing backup and this note, which add a little). 6 points of
  weekly are left.
- **Seen, not done (job 4):** the suite is called "seconds" in both `CLAUDE.md` files and
  in `ARCHITECTURE.md` section 8, but took 38 seconds before this job and 45 after; the
  slow part was not looked for. `public/index.php` and `tools/test-site-router.php` now
  both end with "load bootstrap, run the app" (two lines each). The 06-Dec entry in
  `php-errors.log` is still there, not looked into.

- **Job 3, done: photo views once per visitor per photo per day (D135).** The rules are in
  the new `src/Photos/PhotoViewCounter.php`: not the uploader (D73), not a known bot (words
  matched against the browser's name; no name at all counts as a script), anyone else once
  a UTC day; a member by id, a visitor by a hash of address and day made with the site
  secret, so no address is stored. `PhotoRepository::addViewOnce()` writes the row, adds to
  `view_count` only when the row is new, and deletes rows of earlier days. Details in
  `CHANGELOG.md`; the table in `DATA_MODEL.md`.
  **Migration `0031_create_photo_views.sql` is applied to the real database** (tried on a
  copy first; the ten real photos are unchanged). **606 tests pass** (9 new,
  `tests/Photos/PhotoViewTest.php`). Not looked at in a browser (no page changed), so the
  test site was not started. Backups `2026-12-07_evening-job3-before` and `-done`.
- **For the owner to confirm: D138**, seven "as built" points. The ones most worth a look:
  the day is the **UTC day** (it turns over at 4 PM Pacific in winter); a signed-out visitor
  is told by the **address alone**, so a household is one visitor a day for a photo; a
  request with **no browser name** is not counted; old rows are cleared as views are counted,
  nothing is scheduled.
- **Order of work in job 3, for the record:** the code and the migration file were written,
  the suite passed, the migration was tried on a copy and then applied at once. For those
  few minutes the real site had the new code without the table, so a photo's page opened by
  someone other than its uploader would have failed. Job 2's order (migration first, when
  the old code can live with the new table) is the better one, and was possible here.
- **Usage for job 3, read with the tool:** before, 00:31 UTC: **26%** of the 5-hour window
  (resets 05:00 UTC) and **93%** weekly (resets 06:00 UTC). After, 00:37 UTC: **30%**
  and **93%**: 4 points of the window against an estimate of 9–13, and under 1 weekly point (read just before the closing backup and this note, which add a little). 7 points of weekly are left.
- **Seen, not done (job 3):** `PhotoService` takes an eleventh constructor argument now;
  job 5 splits that class. `PhotoViewCounter` repeats the rate limiter's "secret too short"
  check and message (six lines); a small shared class for the site secret would hold both,
  and fits job 4 (4.4), which checks the secret at start (**done in job 4**:
  `Core\SiteSecret`). `PHASE6_PLAN.md` section 4,
  "Step 4 as built", choice 2 still reads as the old rule; D135 says it is replaced.

- **Job 2, done: self-pollinated crosses (D98, D134).** A Directional Cross has a
  "Self-pollinated" box; a self is shown as "<pod parent> × Self" on every page and list, has
  no reciprocal, and there is one per pod parent (per plant record once linked). Ticking
  "Self" on a cross removes its reciprocal link and its pollen parent's plant link, each
  logged "now a self". Details in `CHANGELOG.md`; tables in `DATA_MODEL.md`.
  **Migration `0030_add_self_crosses.sql` is applied to the real database** (tried on a copy
  first; the one real cross and its Seed Cross are unchanged). **597 tests pass** (19 new,
  `tests/Crosses/SelfCrossTest.php`). Seen on the test site at desktop and 375 px. Backups
  `2026-12-07_evening-job2-before` and `-done`. Test site stopped, test copy off.
- **For the owner to confirm: D137**, nine "as built" points. The ones most worth a look:
  a self with no plant linked is the self "of that name", one per name (a second same-name
  self is recorded after the first is linked to its plant); two plant records that each have
  a self cannot be merged until one cross's plant link is removed; ticking "Self" also
  removes a by-hand reciprocal link and the pollen parent's plant link; a plant entered
  directly has no "Self" box.
- **Order of work in job 2, for the record:** the migration was applied before the code
  changed, once the suite had passed on the new table with the old code, so the real site
  never ran new code on the old table.
- **Usage for job 2, read with the tool:** before, 00:16 UTC: **16%** of the 5-hour window
  (resets 05:00 UTC) and **91%** weekly (resets 06:00 UTC). After, 00:28 UTC: **24%**
  and **92%**: 8 points of the window against an estimate of 16–22, and 1 weekly point.
  8 points of weekly are left.
- **Seen, not done (job 2):** `DirectionalCrossService` is now about 450 lines, past the
  400-line aim of `ARCHITECTURE.md`; the reciprocal-link methods could move to a class of
  their own. On `/crosses` the Reciprocal column shows "—" for a self, the same as for a
  cross whose reverse is not recorded.
- **Job 1, done:** today's pages (D128–D130) and the ICPS page seen on the test site with the
  large data, at 1280 px and 375 px, as visitor, Grower, Moderator and Admin. Paging and
  every "Show more" work; no page scrolls sideways. The three layout points of the Phase 6
  review are fixed and seen fixed, with three more small faults (list in `CHANGELOG.md`).
  Only `public/assets/css/site.css` and `templates/collections/show.php` changed. 578 tests
  pass. Backups `2026-12-07_evening-job1-before` and `-done`. Test site stopped, test copy off.
- **Usage for job 1, read with the tool:** before, 00:05 UTC: **5%** of the 5-hour window (resets
  05:00 UTC) and **90%** weekly (resets 06:00 UTC). After, 00:15 UTC: **13%** and **91%**:
  8 points of the window against an estimate of 9–13, and 1 weekly point. 9 points of weekly
  are left; no job with a migration starts above 93%.
- **Questions from the browser look** (seen, not changed, because each is a choice).
  **Points 1, 2, 3 and 5 were answered by D149 and built in Phase 9 step 4a (D155); 4 and 6 are step 4b:**
  1. **Tables on a phone.** A wide table scrolls sideways in its box, but first squeezes
     every column to one word a line ("Load / User / 42, / 2026- / 12-07" in the Losses
     table; the cross names in `/crosses`; the stage history on a plant page has tall,
     mostly empty rows). Recommended: on a phone let cells keep their natural width up to
     about 16 em, so rows stay short and the table scrolls further; or give the busiest
     tables the new `.table--stack` (one block a row), as the clones table now has. Site-wide,
     so not done without a yes.
  2. **Photos on a phone** show one to a row at full width (about 285 px each), so a section
     of 24 photos, or the Family strip of 12, is a long scroll. Recommended: two to a row
     under 500 px.
  3. **`/crosses` at desktop width:** "Added by" breaks a name over two lines ("Load User /
     203"); keeping names on one line would fix it at the cost of a little width.
  4. **Losses on a Growout** are all listed (60 on the big one, about 2,700 px); no "Show
     more" there. Say if it should have one.
  5. **"Held in 200 collections" beside "Showing 20 of 169"** on a plant page: both right
     (31 holders do not show their name), but the two numbers side by side may puzzle.
  6. **A grower copy's page** (`/copies/{id}`) lists all its photos and reports with no
     "Show more" (D128 covered the plant, Growout and My collection pages). The seeded copy
     had about 3,000 px of photos and 4,300 px of reports.
- **For whoever uses the browser next:** signing in through the site's own form in the
  built-in browser worked for three roles in turn (sign out, then sign in, wait for the page).
  Photos are `loading="lazy"`, so a thumbnail that is dark in a screenshot has only not
  loaded yet. In Git Bash, `grep -c $'\r$'` counts every line: count carriage returns with
  `tr -cd '\r' < file | wc -c`. **Every file checked today is LF**, not CRLF.
- **APPROVED for 3 PM Pacific today (23:00 UTC): the plan to use the rest of the week**
  (D133): `docs/agent-backlog.md`, "Evening of Mon 2026-12-07". Eight jobs in order, one
  fresh session each, started by the supervisor session; weekly was 88% at 18:46 UTC. Each
  session reads usage itself (`mcp__ccd_session_mgmt__get_usage`) before and after its job
  and asks the owner for `/usage` only if the tool gives nothing usable. Stopping rules are
  in the plan. D134 (the D98 answers) and D135 (photo views, 5.1) are decided. **Job 6**
  (offspring through the cross) is answered: **yes** (D136), list them, with "Show more".
- **The batch, in order** (owner, 2026-12-07: "lets do those four as one batch"; and at
  17:48 UTC: "Proceed, and you may use more than 86% of weekly credit limit previously set"):
  1. **Done: the cross pages and `/crosses` (D129).** See below.
  2. **Done: the "Family" strip (D130).** It shows the first 12 relatives with a main
     photo, then "Show more"; `Plants\PlantFamily` holds the rule. A plant of the big
     Growout: 74 KB and 104 thumbnails to 16 KB and 12.
  3. **Done: item 7.3, the main photo chosen in SQL (D131).** One row per plant or cross,
     the same order as before. 39.5 ms to 19.1 ms on the popular plant.
  4. **Done: item 7.4, measured only.** About 9.5 ms a thumbnail through PHP against 1.4 ms
     as a plain file; 100 thumbnails about 1 s of server work on a first view, nothing
     within the hour after; real thumbnails average 45 KB. No code changed.
- **Step 4 is decided (D132):** the owner chose to leave the serving of pictures as it is.
  The other options (smaller thumbnail files and so on) stay in the timing report for later.
- **The "as built" points of D129, D130 and D131 are confirmed** (owner, 2026-12-07): 20
  Seed Crosses or Growouts, 50 plants and 24 photos on the cross pages; 12 relatives a
  batch in the Family strip; the main photo by pin, most votes, newest upload, with views
  playing no part.
- **Result on the large test data**, as a visitor (`docs/agent-reports/2026-12-07-timing.md`,
  "After the cross pages"): `/crosses` 510–608 ms to 26 ms; the big cross 640–752 ms /
  151 KB to 45 ms / 51 KB; the plant list 56 to 36 ms; the popular plant 180 to 107 ms;
  the big Growout 76 to 42 ms.
- **Item 7.2 (D128)** is built, and its "as built" points are confirmed too (owner,
  2026-12-07): the next batch rather than all the rest; lists oldest first; two photo
  sections of 24 on a Growout; the count beside each link; the evidence counts in SQL.
- **State:** Phases 0–7 built and reviewed; **662 tests pass**; migrations up to `0031`; backups `C:\xampp\Sarr_Select_Reg_backups\2026-12-07_perf-batch-before`
  `…_perf-step1-done`, `…_perf-step2-done`, `…_perf-step3-done` and `…_perf-batch-done`. The owner uses the real site with real data; the test copy is
  off and the test site is stopped. The real database was not touched.
- **Usage** (owner's reports, 2026-12-07): item 7.2 took 18% to 34% of the 5-hour window
  (resets 20:50 UTC) and 83% to 85% weekly (resets 2026-12-08 06:00 UTC). Before this batch,
  17:48 UTC: **37%** and **85%**. The owner lifted the 86% weekly cap for this batch. After
  step 1, 18:05 UTC: **46%** and **87%** (9 points against an estimate of 4–8). After step 2, 18:19 UTC: **51%** and **87%**
  (5 points against 2–4). After step 3, 18:25 UTC: **52%** and **87%** (1 point against
  6–10). After step 4, 18:39 UTC: **57%** and
  **88%** (5 points against 2–4). The batch in all: 20 points of the window (estimate
  14–26) and 3 weekly (estimate 2–3). Each step
  has a row in `usage-log.md` (model-routing folder) once the owner gives its reading.
- **How the "before" figures were taken:** the backup made before the step, copied to a
  scratch folder with `config/test-site.local.php` added, served with
  `php -S localhost:8082 -t public tools/test-site-router.php`, so old and new code read
  the same test copy in the same minutes. (When copying, do not exclude folders by the
  name `photos`: Windows also drops `src/Photos`.)
- **Follow-ups seen, not done:**
  - **Done (evening job 6, D136):** a plant is listed as "offspring" through its cross too.
  - `storage/logs/php-errors.log` has one entry of 17:58 UTC from this session's own
    scratch profiling script (`App::database()` does not exist); not a fault of the site.
  - `ReportService` (about 555 lines) and `PhotoService` (about 950) are past the 400-line
    aim of `ARCHITECTURE.md`; the listing methods could move to reader classes, as
    `StageRequestReader` did.
  - `PhotoRepository::forPlantsOfGrowout()`, `forSeedCross()` and `forDirectionalCross()`
    are now used only by tests (as the unfiltered list the SQL lists are compared with).
- **Read next:** "Waiting for the owner" and "What is next" below, then
  `docs/agent-backlog.md` for the jobs not yet approved.

## Where the site stands

- Phases 0–7 are built and reviewed. The review of Phase 7 is in
  `docs/agent-reports/2026-12-07-P7-review.md`: no way round any rule was found, in the code
  or by trying it as each role; six small things were fixed. The owner's answers to three of
  its four questions are D122–D124, which are built.
- The night's run of 2026-12-07 (five jobs, each in `CHANGELOG.md`) is finished: D122–D124,
  the direct tests for the stage rules, the split of the two long services, the rest of L9,
  the three missing photo tests.
- Migrations up to `0030` are applied to the real database. 597 tests passed at the last run
  (`C:\xampp\php\php.exe C:\xampp\htdocs\Sarr_Select_Reg\tests\run.php`; run it directly).
- The split and the rest of L9 were checked by the suite only, not seen in a browser.
- Left alone in L9, because the same treatment would change what is saved: `ReportService`
  tidies a report's body with `\r\n` only.

## Waiting for the owner

- D140: the nine "as built" points of the trusted proxy setting (see "Start here").
- D136: the six "as built" points of offspring through the cross (see "Start here").
- D137: the nine "as built" points of self-pollinated crosses (see "Start here").
- Two "as built" choices of D123 (in its row in `DECISIONS.md`): an Admin made a Grower is
  treated like a Moderator made a Grower; a request for a *stage* that the former Moderator
  made stays open.
- Two rules the stage tests pin down that no decision states in so many words: an Admin who
  added a plant may still decide an ICPS suggestion about it; `moderator_approvals` below 1
  is read as 1.
- From the review (report section 4, question 3), not asked yet: one read of the real
  database, to check that every "Request N approved" line of the stage history still names
  its request after migration `0029` (the same question as 2.1 in `REVIEW_QUEUE_PLAN.md`).
- Two "as built" choices of the day session: the test copy has one use at a time, "on" or
  "beside" (D125); a removed Cultivar with **no name** is still restored, because it takes
  nobody's name and a removed record cannot be edited (D126).
- The points under "Not covered" in `PHASE7_PLAN.md` for steps 3b (two left; the first is
  done, D126), 4a (two left; the first is decided by D123) and 4b (four).
- Line endings: the standing rule says LF, but the site folder is mixed (one session found
  CRLF throughout, two found LF in every file they touched). Each file has been kept as it
  was. Whether to make them all one way is the owner's call; not done.

## What is next

Not approved; each needs an estimate, the owner's own yes and `/usage` before and after:

- The evening plan of 2026-12-07 (eight jobs) is finished; no job is waiting to start.
- The owner's review of `HOSTING_CHECKLIST.md`, and the decisions in its section 3.
- Private-photo caching, and photo views once a day (questions 5.1 and 5.2).
- The rest as in `REVIEW_QUEUE_PLAN.md` section 8.

## Open questions for the owner

Written out in `REVIEW_QUEUE_PLAN.md` section 9. In short:

- Database: 2.1 (may the integrity tool read the real database), 2.2 (Growout counts: warn
  or block), triggers for the stage CHECKs.
- Tests: 3.1 (image with script appended: re-saved clean, not refused), 3.2 (which code
  review holds the CSRF-renewal fix; it was not in the seven messages), 3.3 (run the suite
  directly).
- Hosting: 4.1 (password recovery); the rest of `HOSTING_CHECKLIST.md` section 3.
- Deep dive: 5.1 (photo views once a day), 5.2 (private photo caching), 5.3 (new-member
  safeguards), 5.4 (suggest a correction).
- From earlier: agent turn limits for long construction jobs;
  mobile push notifications are off.

## Things the next session should know

- **Usage history** is in `usage-log.md` (model-routing folder), one row per job. The night's
  run closed at 95% of its 5-hour window and 80% weekly (05:13 UTC); a short session that
  only checked this file then cost 3 points of the window ($0.38): a new session is not free.
- **The test copy has no real photos.** It keeps its own, empty photo folder, so pictures
  of the real photos give 404 on the test site (and under "on"); only photos uploaded while
  testing show. Reading the real folder for photos the copy does not have would fix it; not
  asked, not built.
- **Agents and turn limits.** The `fixer` that did 7.1 stopped at its 30-turn limit with no
  report and had to be resumed once (about 140K tokens, 38 tool calls in all). Its three
  seeding runs were the cost: two failed on Windows hard links (backslash paths; at most
  1,023 links per file).
- D127 is "as built" for the owner to confirm: the recommended answer to 5.2 was taken.
  Not closed by it: a photo that was public can stay in a browser up to an hour after it is
  made private.
- **Browser tests.** Use the test site (`beside`, `serve`) so the owner keeps the real one.
  The app's built-in browser kept two sign-ins for the site at once
  during the review (different pages used different ones), so forms were refused as expired
  and messages came a page late. The site was shown not to be the cause. What worked: one
  sign-in per role from the command line with `curl` and a cookie jar per role, and the
  browser only for looking at pages. Never script a sign-in in the browser and move on
  before its page has loaded.
- The test copy makes one Moderator. A second is made by signing in as the Test Admin and
  changing Test Grower B's role (`/admin/users`), on the test copy.
- The ICPS page was seen at phone width on 2026-12-07 (evening job 1); nothing wrong.
- The evidence block is one partial, `templates/partials/evidence-summary.php`. It reads
  every number with a default, so a number added to `EvidenceService::summary()` shows as
  "not recorded" on older requests.
- `storage/logs/php-errors.log` has an older entry, "Array to string conversion" in
  `templates/partials/partial-date-input.php:14` (dated 06-Dec 22:26). Not looked into.
- A scheduled task, "Sarr_Select_Reg: new supervisor session after the 7:20 PM reset", exists
  and is **paused**. Its brief is out of date; the owner can delete it.
- The standing rules are in both `CLAUDE.md` files and in `agent-backlog.md`: the real
  database only through `tools\migrate.php`; a backup before and after each piece of work;
  an estimate before any work, reviews and planning included.

## The owner's plan for the next day (said 2026-12-07, evening)

- After the weekly reset the owner will go through the whole website and send notes as they go
  (dictated, so they arrive as text; audio files cannot be listened to here). The notes are to
  be turned into plans that bring the site into line with how the owner thinks and works.
- So the next session is a **planning** session: take the notes page by page, sort them into
  faults, missing features and wording or layout, group them into jobs with estimates, and
  ask for approval before building anything. Offer the test site with the large data set
  (`tools\test-env.php beside`, `serve`, `seed-test-data.php --size=large`) if the owner
  wants to see paging and "Show more" with a lot of data.
- Still waiting for the owner from the evening: the "as built" points of D136 to D140, and a
  review of `docs/HOSTING_CHECKLIST.md` (a draft).

---

Below is `handoff.md` exactly as it stood up to 2026-12-22. Much of it was already out of date.

---

# Handoff

Written at the end of a session for the next one. **Replace the "Start here" block at the end
of each step; do not stack a new block on top of the old one.** History belongs in
`CHANGELOG.md` and `agent-reports/`. The handoff as it stood up to 2026-12-08, with every
step's block, is in `handoff-archive.md`: read it only when a detail of one past step is needed.

Keep this file under about 150 lines. A session's brief should name the sections of the other
documents it needs (`ARCHITECTURE.md`, `DECISIONS.md`, a plan); no session should read
`DECISIONS.md` or `CHANGELOG.md` whole (search for the decision number or the date).

## Start here (a new conversation)

**2026-12-14 security choices (D202, merged on the PC only; GitHub is suspended, so not
pushed):** approval of new accounts on by default, at most 100 photos a member a day, sign-ins
end after 8 idle hours, session files in `storage/sessions/`. Waiting for the GitHub account:
push `main`; pull request 40 (the review's password fixes S1 and S2, not on this PC); secret
scanning, push protection, Dependabot alerts and protection of `main` (S10); the noreply
commit email (S11). Not yet built, as the review left them for later: S7, S12, S13.

**2026-12-13 update (D171 to D199, `CHANGELOG.md` of 2026-12-12 and 2026-12-13):** the owner's
walk-through has begun; the plan and its state are `WALKTHROUGH_FIX_PLAN.md` in the project's
shared folder. **Built and merged:** round 1 of the owner's notes (D171 to D176); wave 3 (D177
tests on every pull request and PHP 8.4, D178 sortable Crosses and Growers lists, D179 proxy
check and optional https redirect); wave 4, the fixes from the first browser review (D180 to
D185, and breadcrumbs, D191); the Privacy page and account retention (D186); and **wave 5, the
fixes from the second browser review** (D187 to D190; the reviews are
`agent-reports/2026-12-13-wave3-W3.md` and `-review2.md`).
**How work is done now (D170, D177):** each job on its own branch with a pull request; GitHub
runs the whole suite, photo tests included, on PHP 8.4 and 8.5, and it must be green before a
merge. **On the owner's PC:** bring `C:\xampp\htdocs\Sarr_Select_Reg` up to `main`, back up, then
run `tools\migrate.php` (**migrations `0049`, `member_visits`, and `0050`, account retention**;
the next is `0053`), and run the whole suite there once. **Classification (plan section
10.6):** D193 eight species, 25 varieties on the makeup's shares, traits by species (migration
`0051`, run on the owner's database 2026-12-12); D194 Browse by classification, the Variety
filter and the classification line; D195 Admin > Varieties from names (migration `0052`, run on the owner's database 2026-12-12);
D196 the classification on About. The classification batches are complete; the owner decides
the proposals on Admin > Varieties from names himself. **Wave 6, the fixes from the third
browser review** (D197 to D199, `agent-reports/2026-12-13-review3.md`), is merged; no migration.
Still the owner's: the words of "How to reach an Admin" (Admin > Settings; Admin home reminds).
**Next:** the owner's round 2 notes: the Growout page, a plant's page, Parts B and C of the
sheet, and the rest of About (which quotes only the Cultivar guidelines; the Registered
Cultivar ones now exist, D184).
**For the owner to confirm or reword:** D172 points (3) and (4); D179; the first paragraph of
"Who runs the registry" (a draft); and from wave 5, built as the review recommended: the Stage
card under Origin on a plant's page (D189; to put it back last, move the one
`plants/show/stage` call in `templates/plants/show.php` and the mark in `PlantPageCardsTest`),
the menu item "Suggestions (1 to decide)", the wording when a stage is asked for below Select,
and the one-line help texts on Add a plant (D190; listed in `agent-reports/2026-12-13-wave5-X4.md`).
**Small things noted, not done:** the Crosses list is about 50 px too wide at 1024 px (X1
report; likely a nowrap sort link in its parents heading, as the Plants list had); the
breadcrumb could become a `<nav aria-label="Breadcrumb">` (V7 report); a `NATURAL` collation in
`Core\Database` would serve both the Growers list and Admin > Users (V2 report);
`withBackLink()` on the other refusals (V5a); the pagination line still writes bare numbers
(V1); nothing checks that the Registered Cultivar guideline numbers are at or above the
Cultivar ones (V5b); `tests/run.php` stops with no report when a `setUp()` fails and its
`tearDown()` then throws (W1); the Add a plant form still uses only the left 520 px (X4).

**2026-12-11 update (D169, report `agent-reports/2026-12-11-owner-items.md`):** the 20-row
comparison was done for the owner (all 20 match the sheet). By the owner's yes: SARR-000002
merged into SARR-000421; SARR-000333's details and note copied onto SARR-000003, then 333
merged into it; SARR-000365's bracket closed. **496 live plants.** The Plants list stays newest
first (a "Sort" choice is a proposed later job). Left: the owner's walk-through. XAMPP's Apache
was started by that session and left running. Backups: data `2026-12-11_204215` (before) and
`2026-12-11_204508` (after); site folder `2026-12-11_owner-items-before` and `-done`.

Last updated 2026-12-10 by **import step 6, the real run** (report
`agent-reports/2026-12-10-import-real-run.md`, decision **D168**). No other session ran beside it.

- **Batch approval is in force** (the owner, 2026-12-10; REFERENCE.md 7j). One yes approves
  a listed batch of jobs; the supervisor checks each job, reads usage and starts the next
  without asking. It stops and asks only when a check fails, a job passes 1.5 times its
  estimate or the batch its total, the 5-hour window passes 70% (wait for the reset) or the
  week 60%, only the owner can answer, or the next job writes real data or is hard to undo.
  Up to **5 sessions side by side**. Supervisor on Fable, every work session
  `model: "claude-opus-5-5"` (REFERENCE.md 7i).
- **The import is done (D168).** The owner's `DB Sample.xlsx` (503 rows) is in the real
  database: **495 plants SARR-000004 to SARR-000498**, all at Individual, all held by the
  owner, 9 later receipts, 473 public notes, 374 field values, 503 ledger lines, 0 refused,
  no imported name with a quotation mark: exactly the rehearsal's counts. The 20 check rows
  have the rehearsal's SARR numbers. The tool's report:
  `storage\imports\reports\2026-12-11_053408_real_f3b88fdd4559.txt`.
- **How it ran:** the session made the custom fields "Wild locale" and "Lineage note" on the
  real site (Origin, public; the owner's one-time word, D168 (1)). **Claude Code's permission
  check refused the session's `--real` command, so the owner ran `tools\backup.php make` and
  the `--real` command themselves in PowerShell.** From now on a real run is done that way: a
  session prepares and checks, the owner runs it; no session tries to get round the refusal.
- **State:** the real database holds **498 plants** (3 real + 495 imported), 2 custom fields,
  migrations to **`0048`** (the next is `0049`); integrity clean (11 checks); the suite **1251
  pass**. **The test site is OFF** (copy deleted, server on :8081 stopped); the rehearsal
  record stays in `storage\imports\rehearsals`. Backups: site folder
  `2026-12-10_real-run-before` and `-done`; data `2026-12-11_053313` (the owner's, just
  before the import; restoring it undoes the import, `RESTORE_RUNBOOK.md`, only while nothing
  else is entered) and `2026-12-11_053938` (after).
- **What the owner should look at on the real site** (`http://localhost/Sarr_Select_Reg/`):
  the Plants list and their grower page (495 plants); the 20-row table of the report, section
  4, against the sheet; the joined plants SARR-000104 and SARR-000134 (new since D166) and
  SARR-000077, -000100, -000114, -000121, -000126; how to promote a plant (Edit, fill Clone
  name, Save; then "Change the stage"); the ten notes naming a price (public, as all notes).
- **Next:**
  1. **The owner's walk-through** (step 7) with `WALKTHROUGH_SHEET.md`, now on the real
     site with the imported plants: notes page by page, turned into jobs with estimates.
  2. **Three choices left from the rehearsal** (small edits on the site, the owner's to
     make or ask for): rows 339 and 427 imported as separate plants beside real plants 3 and
     2 (SARR-000333 `xMoorei Yellow Hornet HP`, SARR-000421 `Alata (Red/Black 9501
     Botanique x Dark Streak)`); the four names whose brackets are not a cross (SARR-000275,
     -000418, -000476, -000365), as typed; the Plants list order (newest first, so the sheet's
     last rows show first).
  3. The open items under "Waiting for the owner" below.
- **Worth checking on the walk-through:** from 8b, Admin > Users' search and page links, a
  public photo's page no longer "noindex"; from 8a, an unlisted member's My account wording,
  the "motion photo" refusal, a member listed with 0s; from 8e, "My suggestions", "Suggest a
  correction" and "Make this change"; from D166, a sentence on About about the marks (plan
  section 8). Still open from the prep: the Growers table scrolls sideways on a phone. From
  earlier: B9 of the walk-through sheet; the photo-caption question from 8b.
- **File ownership when sessions run side by side:** each brief names the files the session
  owns; the shared documents (`handoff.md`, `DECISIONS.md`, `CHANGELOG.md`,
  `ARCHITECTURE.md`, `DATA_MODEL.md`, `REMAINING_WORK_ESTIMATES.md`, `usage-log.md`) stay
  with one session, the others leave paste-ready lines in their reports; a step with a
  migration does not run beside another that uses the test site.
- **The integrity check:** `C:\xampp\php\php.exe tools\check-integrity.php` (`--all`,
  `--help`); exit 0 clean; 11 checks. On a test copy it reports the photo files as missing.
- **The migration tool:** only `tools\migrate.php run` applies; `status` lists. With the
  test site "beside", a command uses the copy only when `SARRREG_TEST_SITE=1` is set (and is
  refused when it is set with no copy on). curl needs a browser's name (`-A`); the sign-in
  page is `/sign-in` and its token is `_csrf`.
- **Usage (Max plan, read with `get_usage`) at the end of this job:** 5-hour 49% (46% at the
  start; resets 2026-12-11 07:00 UTC), weekly 10%, Fable weekly 6% (reset 2026-12-15 06:00 UTC).

### The import, in short

- **The spreadsheet is `C:\Users\mahlo\Downloads\DB Sample.xlsx`** (503 rows, fingerprint
  `f3b88fdd4559…`). The tool is `tools\import-sheet.php` (`src/Import/`); without `--real` it
  runs only on the test copy; `--real` (D163 (11), D165) needs a rehearsal, a verified backup
  under ten minutes old, `--holder` naming an Admin and the typed words; the ledger makes a
  second run skip every row already imported. Steps 0–4 and 6 of `IMPORT_PLAN.md` section 6
  are done (step 5 left out); the plan is finished. The owner's wider aim (D163): only their
  own sheets for now; a script that finds which column feeds which field is a later job.

## Waiting for the owner

- **`docs/FILL_IN_WORDS.md`:** filled by the owner on 2026-12-10; built in Job B.
- **The import:** done 2026-12-10 (D168). Left to the owner: the 20-row comparison against
  the sheet and the three choices listed in "Start here".
- **The jobs from D161** (the older "as built" decisions, answered 2026-12-10):
  `REMAINING_WORK_ESTIMATES.md` section 8: 8a–8d done 2026-12-10; 8e done (D162, all three build steps).
- **"Who runs the registry"** (`templates/pages/about-who-runs.php`) holds a draft written
  on 2026-12-10; the owner may reword it.
- **From the Phase 8 review:** read `RESTORE_RUNBOOK.md` once and say whether the rehearsal folder
  `C:\xampp\Sarr_Select_Reg_backups\2026-12-08_restore-rehearsal` may be deleted.
- **`HOSTING_CHECKLIST.md`** is a draft to review; its section 3 lists the decisions a public
  launch waits for (password recovery, off-site backups, new-member safeguards, the `http`
  to `https` redirect).
- **Line endings: done 2026-12-10 (item 5c, batch job 2).** Every text file is LF;
  `tests/Core/LineEndingsTest.php` fails on a carriage return outside `storage\`, the
  third-party `public/assets/vendor/` and `config/*.local.php`; `.editorconfig` added.

## What is next

Under batch approval (REFERENCE.md 7j) one yes covers a listed batch; work outside a batch
needs the owner's own yes first. **All of the remaining work, with estimates and a
suggested order, is in `docs/REMAINING_WORK_ESTIMATES.md`** (written 2026-12-10).

1. The import: **done 2026-12-10** (D168). The owner compares the 20 rows and decides the
   three choices left ("Start here").
2. The owner's walk-through (step 7) with `docs/WALKTHROUGH_SHEET.md`: notes page by page,
   turned into jobs with estimates. The prep, with the five untried cases, is done.
3. Files past the 400-line aim (`REMAINING_WORK_ESTIMATES.md` section 4): 4a, 4b and 4c done
   2026-12-10, and 4d too (beside import step 3).

## Things the next session should know

- **Standing rules** (also in both `CLAUDE.md` files and `agent-backlog.md`): the real
  database only through `tools\migrate.php`, a migration tried on a copy first; a site-folder
  backup before and after each piece of work in `C:\xampp\Sarr_Select_Reg_backups\<date>_<reason>`
  (when copying, do not exclude folders by the name `photos`: Windows also drops
  `src/Photos`); an estimate before any work; usage read with
  `mcp__ccd_session_mgmt__get_usage` before and after.
- **Do not ask the owner for `/usage` or `/cost`:** read usage with the tool
  (`mcp__ccd_session_mgmt__get_usage`) and log "cost not read" in `usage-log.md`.
- **A real run of the import (`--real`) is run by the owner in PowerShell** (D168 (3)):
  Claude Code refuses it for a session. A session prepares and checks, before and after.
- **Models (2026-12-10, REFERENCE.md 7i):** the supervisor runs on Fable and does no job
  itself; every work session is started with `model: "claude-opus-5-5"`, and on Fable only
  with the owner's explicit yes for that session.
- **How the owner works now:** one fresh session per step, started by the supervisor session,
  with Remote Control confirmed on (`get_session` shows `remoteControlState` "on"). Over
  Remote Control a session can be started only on a turn that begins with the owner's
  message. Step estimates in Phase 9 were about right (6 to 9 points a step).
- **The suite** takes about 45 seconds; run it directly:
  `C:\xampp\php\php.exe C:\xampp\htdocs\Sarr_Select_Reg\tests\run.php`. A new page goes in
  the list in `tests/Pages/AccessibilityTest.php`; a new pair of colours in
  `tests/Pages/ThemeContrastTest.php`.
- **The test site:** `tools\test-env.php beside`, then `serve`; switch it `off` afterwards
  (`config\test-site.local.php` must be gone). To seed while "beside", set
  `SARRREG_TEST_SITE=1` first. `tools\seed-test-data.php --size=large` gives the large data,
  with a "big copy" of 30 reports and 60 photos. The test copy has no real photo files and
  no custom fields or dropdown lists. It needs `app.debug` on.
- **Signing in as several roles:** the built-in browser kept two sign-ins at once and refused
  forms as expired. What works: one sign-in per role from the command line with `curl` and a
  cookie jar per role; the browser only for looking. Never script a sign-in in the browser
  and move on before its page has loaded. The test copy makes one Moderator; a second is
  made as the Test Admin on `/admin/users`.
- **In the browser:** photos are `loading="lazy"`, so a dark thumbnail has only not loaded
  yet. Many pages can be measured from one by loading each in an `<iframe>` (step 4a's
  method; details in `handoff-archive.md`, the step 4a block).
- **Code habits that tests enforce:** settings are read with `$this->app->settings()`, never
  from the config; the visitor's address and HTTPS only through `App::connection()`; a page
  asks a reader, an action is a service; a public page opens with
  `PageMeta::open('One sentence.', $imagePath)` and every other page is "noindex" by default.
- PHP files are UTF-8 without a byte-order mark. In Git Bash count carriage returns with
  `tr -cd '\r' < file | wc -c`.
- **Test site's variable with no copy on is now refused (2026-12-10, migrate-guard).** With
  `SARRREG_TEST_SITE=1` set and neither "beside" nor "on" in use, every tool that loads
  `bootstrap.php` (`migrate.php run` and `status`, seed, import, check-integrity, backup,
  create-user, rebuild-thumbnails) stops with "Refused: … no test copy is switched on.
  Nothing was read or changed." and exit 1; `test-env.php` ignores the variable. A failed
  `test-env.php on`/`beside` now deletes its half-made copy and ends "The test copy is NOT
  on". The 2026-12-10 slip (0045 applied to the real database) cannot repeat this way. A
  clean pre-`0045` database is still in `2026-12-10_small-fixes-2-before` and
  `2026-12-10_8e-1-before`; whether to restore one is the owner's call (`0045` is now wanted
  by 8e anyway). Report: `docs/agent-reports/2026-12-10-migrate-guard.md`.
- **Restore tool (job 5a, 2026-12-10):** `tools\backup.php restore <name> --to=<folder>`
  restores a backup into a folder outside the site and checks it; `RESTORE_RUNBOOK.md` step 0.
  Tried for real on 2026-12-11_014855; the steps that put it in place on the live site are
  still not rehearsed.
- A scheduled task, "Sarr_Select_Reg: new supervisor session after the 7:20 PM reset", is
  paused and out of date; the owner can delete it.
- **Usage history** is in `C:\Users\mahlo\.claude\model-routing\usage-log.md`, one row a job.
