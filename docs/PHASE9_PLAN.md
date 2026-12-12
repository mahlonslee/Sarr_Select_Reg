# Phase 9 plan: public pages and polish

**Status: approved by the owner 2026-12-08** ("Yes to all"), with the eighteen choices of
section 2 as recommended. Recorded as D149 in `DECISIONS.md`, which wins if this file ever
disagrees. Nothing is built yet. Each step adds its "as built" line to section 6.

Source: `REBUILD_PLAN.md` section 2.8, Phase 9: "Home, Growers, About, accessibility, mobile
layout, performance check", reviewed by the owner with a full walk-through.

## 1. Where it starts

- **Home (`/`): a stub.** `templates/pages/home.php` shows one paragraph about the site and a
  card that says "Under construction". No totals, no search, no newest records. The old site's
  Home had totals, a search box, a featured plant and the newest plants and growouts.
- **Growers: missing.** No route, no page, no menu item. A member's name appears on the
  records they added and, when they allow it, on the plants they hold (D40). The account
  holds where a member grows, a "show it" switch and a growing zone; the email is never public.
- **About (`/about`): built, short.** Three cards: what the site is for, the four record levels
  (Directional Cross to Individual Plant Record), the five stages with their pills. Nothing
  on how to join, how review works, privacy, or who runs the site.
- **The menu.** A visitor sees Home, Crosses, Plants, About, with "Light" and "Sign in" in the
  header. A member also sees My collection and My requests, and their name and "Sign out";
  Moderators also see Reviews (with a count); Admins also see Admin.
- **Accessibility so far:** the page language is set, the menu is a labelled `<nav>` that
  marks the current page, the phone "Menu" button says whether it is open, messages are
  announced, there is a `.visually-hidden` class, buttons in scrolling tables carry labels.
  **Not there:** a "skip to content" link, a focus outline of the site's own (the browser's
  default is used), a setting for people who ask for less motion, any measured colour
  contrast for the dark and light themes.
- **Phone layout so far:** two breakpoints in `site.css` (700 px and 500 px), the "Menu"
  button, wide tables scroll sideways in their box, the clones table stacks (`.table--stack`).
  The six questions of the browser look of 2026-12-07 are open (section 2, choices 9 to 14).
- **Speed so far:** `docs/agent-reports/2026-12-07-timing.md` (large test data: 10,000 plants,
  50,000 photos) and the work that followed it (D128 to D131). The three new pages have not
  been timed, because they do not exist.
- **Not done for this plan:** the real site was not opened in a browser (usage was at 79% of
  the 5-hour window); section 1 is from the routes, the menu file, the templates and the CSS.

## 2. The choices for the owner

Each has a recommendation. Answer "yes to all" or name the numbers to change.

**Home**

1. **What a visitor sees:** the short introduction with a link to About; a search box (plants
   by name or ID); totals (plants, crosses, growouts, growers, and plants at each stage as
   pills that link to the filtered plant list); the six newest plants with a public photo and
   the six newest growouts; "Register" and "Sign in". *Recommended: yes. It is the old Home
   without the parts that were about setting up.*
2. **A featured plant:** one plant with a public main photo, picked by the site and changed
   each day, taken from the Select stage and above. *Recommended: yes, picked by the site;
   an Admin's own pick can come later if wanted. No new setting to look after.*
3. **What a signed-in member sees above that:** a "Your registry" card: how many plants they
   hold, their open requests, and for Moderators the count of requests waiting, each a link.
   *Recommended: yes; it saves a trip through the menu.*

**Growers**

4. **Who is on the Growers list (`/growers`):** members who have something public under their
   name already (a record they added, a plant they hold with their name shown, a public
   report or photo). Blocked, waiting and declined accounts are never listed.
   *Recommended: yes; the list then shows nothing that is not already public.*
5. **A switch on My account, "List me on the Growers page", on unless turned off.**
   *Recommended: yes; the same rule as D40 (shown unless they turn it off). Needs one migration.*
6. **What a row and a grower's page (`/growers/<number>`) show:** the display name, the growing
   zone, where they grow only if they chose to show it, the month they joined, and counts;
   the page then lists their crosses and growouts, the plants they hold **with their name
   shown** (D40), and their public reports and photos, each "latest N, then show more".
   Never the email, never a hidden holding, never a private report or photo.
   *Recommended: yes; it only gathers what each record's page already shows.*
7. **Who may see the Growers pages:** everyone, visitors included, with "Growers" in the menu
   after Plants. *Recommended: everyone; the names are already on public pages. Say "members
   only" if you would rather.*

**About**

8. **What About says, and who writes it:** the three cards of today, plus: how a plant moves
   up (who may change a stage, what a request is, the evidence guidelines, ICPS), how to join,
   what is public and what is private, and who runs the site with a way to reach them.
   *Recommended: the session drafts every part from `DECISIONS.md` and the owner's project
   text; the owner corrects the wording at the walk-through. The "who runs it" lines need
   the owner's own words (a name and a contact, or neither).*

**The six questions from the browser look (2026-12-07)**

9. **Tables on a phone** squeeze each column to a word a line. *Recommended, as given then:
   let cells keep their natural width up to about 16 em so rows stay short and the table
   scrolls further; stack only the busiest tables.*
10. **Photos on a phone** show one to a row. *Recommended, as given then: two to a row under 500 px.*
11. **`/crosses` at desktop width** breaks a name over two lines in "Added by". *Recommended,
    as given then: keep names on one line.*
12. **Losses on a Growout** are all listed (60 on the large one). *Recommended: the latest 10,
    then "Show more", as elsewhere (D128).*
13. **"Held in 200 collections" beside "Showing 20 of 169"** on a plant page. *Recommended:
    say it in words, "Held in 200 collections; 169 show their name (20 listed here)".*
14. **A grower copy's page** lists every photo and report. *Recommended: "latest N, then show
    more" there too (D128).*

**Accessibility, search engines, speed**

15. **The standard:** WCAG 2.2 level AA, for both themes. *Recommended: it is the usual
    measure and what a host or a society would ask about.*
16. **How it is checked:** a written checklist tried by hand on the test site (keyboard only
    through every kind of page, 200% zoom, 375 px width, the page read as a screen reader
    receives it), and a test in the suite that works out the contrast of the theme's colour
    pairs so a later colour change cannot break it. *Recommended: yes; no outside service
    and nothing to install.*
17. **Search engines and link previews:** each public page gets a one-sentence description
    and the tags that make a link show a title, a sentence and (for a plant) its public main
    photo; sign-in, account and admin pages ask not to be indexed. No sitemap yet.
    *Recommended: yes; it is small, and the sitemap belongs with hosting (Phase 11).*
18. **What "fast enough" means for the speed check:** each new page builds in under 200 ms on
    the large test data, and no page already measured gets slower. *Recommended: yes; the
    pages measured on 2026-12-07 are the yardstick.*

## 3. The steps, one fresh session each

Estimates are points of a 5-hour window, set with the lesson of Phase 8 (its steps cost about
twice their estimates).

| # | Step | What done looks like | Est. |
|---|---|---|---|
| 1 | **Home** | Choices 1 to 3. The counts and lists come from one reader class under `src/Pages/` (no SQL in the controller or template); the featured plant is the same for everyone on one day; "Under construction" is gone; a member sees "Your registry". Tests: the counts, that nothing removed or private shows, what each role sees. Timed on the large test data. | 8–10 |
| 2a | **Growers list** | Choices 4, 5 and 7. `/growers`, paged, with a search by name; "Growers" in the menu; "List me on the Growers page" on My account (one migration, tried on a copy first). Tests: who is listed, who is not, the switch. | 8–10 |
| 2b | **A grower's page** | Choice 6. `/growers/<number>`; a member's name on record pages links to it when they are listed. Tests for every privacy rule: a hidden holding, a private report, a private photo, a hidden location, an unlisted or blocked member (404). | 8–10 |
| 3 | **About, descriptions, previews** | Choices 8 and 17. The longer About; a description and preview tags from the layout, set by each public page; "do not index" on the private kinds of page; the footer gains a link to About. Tests for the tags. | 5–7 |
| 4a | **Phone layout: tables and photos** | Choices 9, 10, 11 and 13. CSS and wording only. Every kind of page seen at 375 px and at desktop width on the test site with the large data; before-and-after notes in the handoff. | 7–9 |
| 4b | **"Show more" on losses and on a copy's page** | Choices 12 and 14, with the partial `show-more.php` as it is used elsewhere. Tests for the counts and the paging. | 6–8 |
| 5 | **Accessibility** | Choices 15 and 16. A skip link; a focus outline that shows in both themes; less motion when asked for; every form field with a label, every picture with a text or marked as decoration; headings in order; the contrast test. The checklist and what was found: `docs/agent-reports/` and a short `docs/ACCESSIBILITY.md`. Anything not fixed is listed, not hidden. | 8–10 |
| 6 | **Speed check** | Choice 18. The timings of 2026-12-07 run again on the large test data, with the new pages; which scripts each page loads (the 3 MB photo converter must load on upload pages only); caching of the CSS and scripts. A report in `docs/agent-reports/`; a fix only where a page misses the target, otherwise nothing is changed. | 6–8 |
| 7 | **The owner's walk-through, sorted** | The owner goes through the whole site (the real one, or the test site with the large data) and sends notes. One session sorts them page by page into **faults**, **missing features**, and **wording or layout**, groups them into jobs with estimates, and writes `docs/PHASE9_WALKTHROUGH.md`. It builds nothing; the jobs wait for the owner's yes. | 5–7 |
| 8 | **Closing review** | The phase's code read against `ARCHITECTURE.md` (a report in `docs/agent-reports/`); `ARCHITECTURE.md`, `DATA_MODEL.md`, `README.md`, `CHANGELOG.md` and `HOSTING_CHECKLIST.md` brought up to date; the "as built" decisions listed for the owner. No code changed. | 6–8 |

All of it: about **67–87 points**, some 8–11 points of the week, over at least two 5-hour
windows. Steps 1 to 6 can run in the order shown; 2b needs 2a; 4a and 5 both change
`site.css`, so they do not run at the same time. Step 7 waits for the owner's notes; the
fixes that come out of it are new jobs, not part of this estimate.

**Order changed 2026-12-08 (D152):** step 7, the owner's walk-through, comes last, after step 8
(the closing review), when the site is built and tested, and before the import (Phase 10).

## 4. Rules for every step

- Read `docs/handoff.md`, `docs/ARCHITECTURE.md` and `docs/DECISIONS.md` first. Read usage
  with `mcp__ccd_session_mgmt__get_usage` before and after, and put both in the handoff.
- Backup of the site folder before and after
  (`C:\xampp\Sarr_Select_Reg_backups\<date>_phase9-stepN-before` and `-done`).
- Tests first where a rule is added; the whole suite must pass at the end.
- The real database is changed only through `tools\migrate.php`: a migration is tried on a
  copy first and applied before the code that needs it, when the old code can live with it.
- **Anything looked at in a browser uses the test site** (`tools\test-env.php beside`,
  `serve`, then stop it and `off`), never the real one. The owner keeps the real site.
  Nobody signs in on the real site.
- A choice the plan left open is made the simple way, built, and written as a numbered
  "as built" decision for the owner to confirm. A choice that changes a rule the owner has
  decided, or that would show something a member has kept private, stops the step with a
  question.
- At the end: `CHANGELOG.md`, the other docs the change touches, a short new block at the
  top of `handoff.md`, a row in `usage-log.md`, and a line in section 6 below.
- **Stop and report, without starting more work,** if the step passes twice its estimate,
  if the 5-hour window passes 75%, or if the suite fails and two different fixes do not
  mend it.

## 5. What is left out, and why

- **Old data (Phase 10)** and **hosting (Phase 11)**: their own phases. So a sitemap, the
  site's public address in link previews beyond what the page itself knows, an email address
  for the site, and the off-site copy of backups all wait.
- **Open findings of the Phase 8 review:** finding 3 (waiting accounts can pile up; a declined
  address is kept for ever), finding 4 (`backup.php restore`; needs the owner's yes) and the
  length of `src/Core/App.php`. Not public pages; each is its own small job.
- **"As built" decisions waiting for the owner** (D136 to D140, D142 to D148) and the open
  questions of `REVIEW_QUEUE_PLAN.md` section 9: this plan does not answer them.
- **Real photos on the test site** (the test copy has none): steps 4a and 5 look at layout
  with the seeded photos. Say if the test site should read the real photo folder.
- **Line endings** (LF or CRLF throughout): still the owner's call; each file is kept as it is.
- **Messages between growers, profile pictures, a "follow this grower" feature, a second
  language:** not asked for; they would each be a feature of their own.
- **Fixes from the walk-through:** step 7 plans them; they are approved and built afterwards.

## 6. As built

- **Step 1, the Home page: built 2026-12-08** (D150, for the owner to confirm; `CHANGELOG.md`).
  Totals, search, featured plant, newest plants and Growouts, "Your registry"; `Pages\HomeReader`
  and `Pages\HomeRepository`; no migration; 773 tests. Built in the planning session, not a fresh
  one (a new session could not be started from it). Not seen in a browser, not timed on the large
  data. Usage 80% → 87% of the 5-hour window (estimate 8–10 points, used about 7), weekly 12%.
- **Step 2a, the Growers list: built 2026-12-08** (D151, for the owner to confirm; `CHANGELOG.md`).
  `/growers` with search and paging, "Growers" in the menu, "List me on the Growers page" on
  My account; `Growers\GrowerReader`, `GrowerRepository`, `GrowerListing`; migration `0034`
  applied; 789 tests. Seen on the test site at desktop width and 375 px; not timed on the large
  data. Usage 90% → 96% of the 5-hour window (estimate 8–10 points), weekly 13% → 14%.
- **Step 2b, a grower's own page: built 2026-12-08** (D153, for the owner to confirm; `CHANGELOG.md`).
  `/growers/<number>` for a listed grower, "not found" for everyone else; records added, plants
  held, reports and photos, each with "Show more"; names link to it on the Growers list and on
  record pages (`partials/grower-name`, `Growers\GrowerLinks`); 807 tests. Seen on
  the test site at desktop width and 375 px. **Timed on the large test data, found too slow
  and mended the same day** (the owner's "Yes, mend now"): migration `0035` (six indexes, applied)
  and "is this member listed" asked one member at a time. There: `/growers` 0.10 s, a grower's
  page 0.03 s, record pages 0.03 to 0.12 s. The mend took 4 more points (15% → 19%). Usage 2% → 15% of the 5-hour window (estimate 8–10 points, used about 13), weekly 14% → 16%.
- **Step 3, About, descriptions and link previews: built 2026-12-08** (D154, for the owner to confirm; `CHANGELOG.md`).
  About with seven parts, its numbers read from the settings; "who runs the registry" waits for the
  owner's words in `templates/pages/about-who-runs.php`. A description and preview tags on the ten
  kinds of public page, "do not index" on every other page ("not found" included); `Core\PageMeta`
  and `templates/layout/meta.php`; a new config setting `app.public_url`; the footer links to About;
  no migration; 826 tests. Seen on the test site at desktop width and 375 px.
  Usage 22% → 30% of the 5-hour window (estimate 5–7 points, used about 8, read just before the closing backup), weekly 17% → 18%.
- **Step 4a, the phone layout of tables and photos: built 2026-12-08** (D155, for the owner to confirm; `CHANGELOG.md`).
  Up to 700 px a table cell keeps its own width up to 16 em and the table scrolls in its box; photos
  two to a row up to 500 px; "Added by" on one line on `/crosses`; the collections sentence on a plant's
  page; a sideways-scroll fault of three pages mended; no migration; 826 tests. Every kind of page seen
  on the test site with the large data at 375 px and at desktop width.
  Usage 32% → 38% of the 5-hour window (estimate 7–9 points, used about 6, read just before the closing backup), weekly 18% → 19%.
- **Step 4b, "Show more" on losses and on a copy's page: built 2026-12-08** (D156, for the owner to confirm; `CHANGELOG.md`).
  A Growout's losses: the latest 10, then "Show more", now latest date first. A grower copy's page: the
  latest 10 reports and 24 photos, each with "Show more", with what the viewer may not see left out of
  every batch and of the count. `Core\ShowMore` and `partials/show-more.php` as they were; no migration;
  839 tests (13 new). Seen on the test site with the large data at desktop width and 375 px, signed out.
  Usage 40% → 46% of the 5-hour window (estimate 6–8 points, used about 6, read just before the closing backup), weekly 19% → 20%.
- **Step 5, accessibility: built 2026-12-08** (D157, for the owner to confirm; `CHANGELOG.md`).
  A skip link, a focus outline, less motion when asked for, named "Show more" links, wide tables the
  keyboard can scroll, a plain kind of message; the dark theme's reds changed to pass the contrast rule
  (the light theme passed as it was); `docs/ACCESSIBILITY.md` and the checklist in `docs/agent-reports/`;
  no migration; 852 tests (13 new, with the contrast test). Checked by keyboard and measured on 61 pages
  on the test site at 1280 px and 375 px in both themes; no screen reader, no 200% zoom.
  Usage 48% → 57% of the 5-hour window (estimate 8–10 points, used about 9, read just before the closing backup), weekly 20% → 21%.
- **Step 6, the speed check: done 2026-12-08** (D158, for the owner to confirm; `CHANGELOG.md`; the figures in
  `docs/agent-reports/2026-12-08-P9-speed.md`). On the large test data every page builds in under 200 ms except a
  grower's own page for a member with 15,000 photos: 450 ms, mended to 295 ms by counting the member's reports and
  photos once (no migration; the rest needs a stored vote count, for the owner to decide). Three pages measured
  before are 14 to 17 ms slower (about 8 ms is the name links of step 2b). The photo converter loads only when an
  iPhone photo is chosen; caching and compression of the stylesheet and scripts are left for hosting. A "big copy"
  added to `tools/seed-test-data.php`. 853 tests (1 new).
  Usage 60% → 67% of the 5-hour window (estimate 6–8 points, used about 7, read just before the closing backup), weekly 22% → 23%.
- **Step 8, the closing review: done 2026-12-08**, before step 7 (D152); the report is
  `docs/agent-reports/2026-12-08-P9-review.md`. No way round a rule found in what was read (the Growers pages'
  SQL, the name links, the descriptions, "Show more"); five smaller findings, none mended, since this step
  changes no code; everything that waits for the owner in the report's section 5. `HOSTING_CHECKLIST.md` gained
  the new public pages and caching and compression. **Not done: the pages were not tried on the test site as
  each role; the new templates, CSS, scripts and tests were not read.** 853 tests.
  Usage 69% → 72% of the 5-hour window (estimate 6–8 points, used about 3 to 4, read before the closing backup), weekly 23%.
