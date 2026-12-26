# Changelog

What has been built, newest at the top. Each entry names the phase from
`docs/REBUILD_PLAN.md`.

## 2026-12-23 — How long a new grower waits (D250)

The register page and the page after it said "sign in after [TBD]". They now say "after a few days".
No migration.

## 2026-12-22 — The pedigree of a plant (D236)

Design 4 of D209. No migration, and no record changes. A plant with recorded parents has a Pedigree
link in its Origin card: its parents, their parents and so on as indented text, three generations at
first and up to six. Whoever may edit a plant is led to the parents that are missing or not linked.
Tests: `PedigreeTest`, and two pages in the browser tests.

## 2026-12-22 — Cultivar records (D246 to D249)

Each cultivar name has a record with an ID of its own, CV-000001. **Migration `0065`**, which moves the
ICPS names and publications from the plants to their cultivars. Run `tools\check-cultivar-move.php`
first: it changes nothing and lists the plants that would stop the migration.

- **Cultivars** in the menu lists them, with a search. A cultivar's page has its registrations, what is
  published, the plant that is the cultivar, and the plants received under its name.
- **A plant's page** says "Confirmed as" or "Labelled as", with a link. The plant form has
  "Labelled as cultivar", which suggests the names on record.
- **A clone name is used once from Cultivar upward**, whatever the rest of the name.
- **An Admin** can add a cultivar nobody here has, such as one registered with the ICPS, and a Moderator
  can confirm its plant later.
- `CV-12` works in the search boxes, which suggest cultivars too. The history of a cultivar is logged.
- `tools/check-integrity.php` has two more checks (20 in all).

## 2026-12-22 — A merge keeps the holders' records (D211)

Merging two plants moves the collection records, with their notes, grow reports, photos and clones,
and the votes of interest to the plant that is kept (`Collections\GrowerCopyMerger`). A member who
held both has one record with everything from both. Tests: `GrowerCopyMergerTest`. No migration.

## 2026-12-22 — Other names (D227 to D229)

Design 1 of D209. **Migrations `0054` and `0055`.** No record changes.

- **A plant** can have other names: earlier names, label names and different spellings. They stand
  under its name as "Also known as", are edited on the Edit form, and the search finds the plant by them.
  A rename offers to keep the old name.
- **Species, varieties and hybrids** show what Kew and others call them, on Classification, About and the
  Makeup card. A search for "S. × moorei" or "Burkii" leads to the plants it means. An Admin keeps
  the list under Admin > Dropdown lists.
- **The Plants list** can be narrowed to two species and no other, so the pairs on Classification are links.
- **A merge** gives the kept record the other record's names.
- `tools/check-integrity.php` has two more checks.

## 2026-12-22 — F1, F2 and backcrosses (D230 to D232)

A cross can say which generation it is. **Migration `0057`**, which changes no record.

- **On the forms** of a Directional Cross and of a plant entered directly, after the parents:
  Generation, and for a backcross "Crossed back to". Every plant from a cross shows the cross's.
- **On the pages** of the cross, its Seed Crosses and Growouts, and in a plant's Origin:
  "Generation: Backcross (BC1) to Leucophylla Covington".
- **A suggestion** on the edit form when the linked parents or the reciprocal cross say enough.
- **On the Plants list** a Generation filter under "More filters".
- Members can suggest a correction of it, the change log shows it in words, the integrity check
  reads it, and the test data has some.

## 2026-12-22 — Import a spreadsheet (D233 to D235)

**Migration `0059`.** My collection > Import a spreadsheet takes a grower's own list, whatever its
columns are called.

- The grower says what each column is; the site proposes what it recognises.
- Every row is tried out and undone before anything is kept: what cannot be imported is shown with
  the reason, and a plant that may be on the site already waits for a decision.
- A plant on the site is found by its other names too (D227), and a generation column is read (D230).
- Nothing is added before the last page, and then all the chosen rows or none.
- For Moderators and Admins, each for their own collection.
- `XlsxReader` can limit what a workbook unpacks to, and refuses one that defines its own entities.

## 2026-12-22 — What the holiday reviews found, mended (D210)

The list "Still unfixed" of `plans/holiday/combined/report.md` in the project's shared folder.
**Migration `0053`.**

- **Accounts.** Every try on the Register page counts towards a limit. A display name with
  invisible characters is refused. After signing in again you come back to the whole address. The
  password limit is told in characters.
- **Requests.** The site's own notes no longer store a name (`0053` cleans the old ones). The page
  that asks for a stage says when another Cultivar has the plant's name.
- **Collections.** A holding cannot end before a later receipt arrived.
- **What may be known.** A private note's addresses answer "not found" to whoever may not read it.
  A removed plant is not named on the pages that ask about it.
- **Photos.** More than ten photos sent without JavaScript are refused with a message
  (`max_file_uploads` is 11). Your other pages open while your photos upload (`Session::release()`).
- **A full disk** leaves no half-written photo, and Admin > Backups says what went wrong.
- **Small things.** A dropdown choice of just "0" is kept. "Crosses" is the current menu item on Seed
  Cross and Growout pages. "Grower copy" reads "Collection record" in the change log and Admin >
  Custom fields. Texts on the upload, Settings, Admin and change log pages.
- The documents and comments that no longer matched the code are corrected.

## 2026-12-22 — Layout problems on phones and tablets

What the browser tests had listed as known problems is mended (D226), and their list is empty.

- A plant's name that is one very long word breaks instead of making its page and the Plants list too wide.
- Ended clones, retired choices and plants no longer held are in the muted colour, not faded, so they can be read.
- My collection fits a tablet held upright. Suggestions, Reviews, My requests and a plant's earlier
  requests are blocks on a phone, and on a tablet a suggestion's note has room.
- On a phone "Menu" stays beside the site's name, and the Admin menu shows the page you are on.
- The makeup bar is as wide as its card, and a list with no photos has no empty photo column.

Tests in `tests/Browser/specs/pages/breakpoints.spec.js`. No migration.

## 2026-12-22 — The style sheet put in order

`site.css` looks the same and is easier to work in (D225): what several pages use, one page's own
rules, and what changes with the width of the window each have a section, and the file's first lines
say where a new rule goes. Rules written out several times (the pills, the menus' links, the hidden
column headings of a phone) are written once. The comparison of the browser tests found no
difference on any page. No migration.

## 2026-12-22 — Automatic code checks (D220)

`tests/StaticAnalysis/run.php` reads all PHP and templates with PHPStan, without running them. A tool
for developers: the site needs none of it. It found one fault: the rehearsal of an import was lost
when the workbook's file name was not UTF-8 (`RehearsalRecords`). `assertThrows()` now shows the
message it is given, type notes that did not match the code are corrected, and four methods nothing
used are gone. A test now runs `tools/suggest-varieties.php`, which nothing did before. No migration.

## 2026-12-22 — The holiday work combined

The changes of 2026-12-21 and 22 below were made apart and joined here. With them:

- The designs for other names, cultivar records, F1 and backcross, and a pedigree view are
  accepted, not built (D209).
- **Browser tests** (`tests/Browser/`, its `README.md`): every main page as each role, at phone to
  desktop widths and in both themes, the main tasks from start to end, and a comparison before and
  after a change of the style sheet. A tool for developers: the site needs none of it.
- The two test pages of `tests/browser/` moved to `tests/Browser/`. Windows takes those two names
  for one folder.

## 2026-12-22 — The watermark's font comes with the site

The name on a photo is drawn with DejaVu Sans Bold, kept in `src/Photos/fonts/` with its licence, and
no longer with whichever font the computer has. On a host with none, names came out tiny and lost
their accents. On the PC new watermarks change from Arial Bold; photos already stored keep theirs.
Test in `ImageResizerTest`. No migration.

## 2026-12-22 — Rehearsal on Linux: large photos and the host documents

The site ran on Linux (Apache, PHP-FPM 8.4 and 8.5) with made-up data. Where PHP counts picture
memory and allows 128 MB, a 50 megapixel photo ended the whole upload with an empty page and left
files behind. The site now asks for 512 MB; where a host keeps less, only the photo that does not
fit is refused (`Photos\PictureMemory`); and an error that stops PHP at once shows the error page
(`ErrorHandler::handleShutdown()`). `HOSTING_CHECKLIST.md` and `RESTORE_RUNBOOK.md` are corrected
from the rehearsal. Tests: `PictureMemoryTest`, `ErrorHandlerTest`. No migration.

## 2026-12-22 — A draft's text stays out of the change log's pages

Moderators and Admins could read the text of another member's draft report, and the caption of
a photo on one, in the change log and the record's history. A draft is for its author only
(D58). Those pages still say who changed which field and when, but not the values. Nothing
stored has changed and there is no migration.

## 2026-12-22 — Tests of who may use every route

New tests in `tests/Permissions/`: every route in `config/routes.php` is tried as every kind of
person against a table of who may use it, and every page is searched for text its viewer may not
read. A new route must be given a line in the table. No change to the site and no migration.

## 2026-12-22 — The remaining sign-in security items (D204)

Wrong current passwords on My account count with the failed sign-ins for that email (five in 15
minutes). Per-visitor limits count an IPv6 visitor by the first 64 bits of the address
(`Request::visitorKey()`). `config/config.local.example.php` holds a public host's values, and
a copy does not start until its secret is filled in. Tests: `AccountServiceTest`,
`CurrentPasswordLimitTest`, `ClientConnectionTest`, `VisitorLimitTest`, `DevelopmentToolsTest`.
No migration.

## 2026-12-22 — Scripts for off-site backups (written, not installed)

`tools/offsite/`: a nightly backup for the web host and a weekly, checked copy to another disk
of the PC, from the host or from the PC's own site. Set-up: `OFFSITE_BACKUPS.md`. Tests:
`tests/offsite/`. No migration.

## 2026-12-22 — A backup without its photos no longer passes

A backup made while the photo folder was missing or incomplete was marked "Verified", and the
older, good backups were then deleted. Verifying now also asks for the two files of every
photo in the database (`BackupVerifier`, `SnapshotDatabase::photoFileNames()`). Photos are
copied before and after the database, so one added or taken down meanwhile does no harm.
Tests: `BackupServiceTest`. No migration.

## 2026-12-22 — "Primary Hybrid" is now "Two-species hybrid" (D208)

The label only, everywhere the class is shown; the stored value stays `simple_hybrid`. Lines
already in the change log keep the old words. No migration.

## 2026-12-22 — Single quotation marks for every cultivar, and "Registered here" (D207)

- A clone name is in single quotation marks at Cultivar and at Registered Cultivar.
- A Registered Cultivar has the badge "Registered here" after its stage; "ICPS" stays its own.
- About explains the marks and the two labels.

No migration. The names of plants already at Registered Cultivar keep their double marks until
each is saved once on its Edit page; `tools/check-integrity.php` lists them.

## 2026-12-22 — Classification filters and warnings (D205)

- A hybrid class that contradicts the species shares is saved with a warning, never changed.
- The trait filter's "shows" lists Heterozygous plants of a dominant trait.
- The Plants list says when a variety filter was left out, and links to "Find by ancestry".
- "No variety recorded" no longer counts a plant with a variety on another share of the species.
- A plant just picked out of a Growout is offered "Add makeup and traits".
- Varieties from names no longer proposes a variety named for one parent only, or one that
  describes another species (`Plants\CrossedName`).
- `tools/check-integrity.php` checks classes against shares, and shares over 100.

No migration.

## 2026-12-22 — Small fixes and accessibility gaps (D206)

The list of small things noted and not done, and what `ACCESSIBILITY.md` had open.

- **Forms.** An error is read with its field by a screen reader on every form. Add and Edit a
  plant use the card's whole width, two fields to a row where there is room.
- **Pages.** The breadcrumb is a named `<nav>`; every table heading has a `scope`; checkboxes
  and dropdown lists follow the dark theme; the page numbers under a list have commas.
- **"Not allowed" pages** lead back to the record they are about.
- **Names** sort by one rule on the Growers list and on Admin > Users (`Core\NaturalOrder`).
- **Admin > Settings** refuses a guideline for a Registered Cultivar that is below the same one
  for a Cultivar.
- **The test runner** goes on when a test's `setUp()` and `tearDown()` both fail.

New tests: `NaturalOrderTest`, `FormErrorTest`, `TestRunnerTest`, and cases in
`ErrorPageBackLinkTest`, `SettingsPageTest`, `UserListOrderTest` and `PaginationTest`. No migration.

## 2026-12-16 — Password findings S1 and S2 (D203) and six small fixes

- **Changing a password signs out the member's other browsers** (S1, D203); the browser making the
  change stays signed in.
- **A new password longer than 72 bytes is refused** (S2), because bcrypt ignores the rest.
- **Photo upload.** Choosing photos again quickly keeps each photo with its own date. One unusable
  photo no longer drops the others.
- **Search suggestions** still on their way do not open after typing on, Escape or leaving the box.
- **Wording.** The Home page with nothing to feature; the wait for approval, with a link to how to
  reach an Admin.
- **Tests.** `BackupRestoreTest` compares real paths. Two test pages for the photo and search scripts.

No migration.

## 2026-12-14 — Security choices before launch (D202)

The owner accepted the security review's recommendations. New accounts now wait for an
Admin's approval by default; a member adds at most 100 photos in 24 hours (Moderators and
Admins have no limit), and the upload page says how many are left; a sign-in ends after 8 hours
with nothing done; session files are kept in `storage/sessions/`. Tests: `SessionTest`,
`PhotoControllerTest`, and the approval tests turned round (`AccountApprovalTest`,
`AboutPageTest`, `SettingTest`). No migration.

## 2026-12-14 — The Growers list on a tablet (D201)

The Growers list's two-word headings may wrap, so the list no longer scrolls inside its box
between 768 and about 940 px. No migration.

## 2026-12-14 — Lists in blocks up to 767 px (D200)

Between 701 and 767 px (a phone held sideways) the Plants list scrolled inside its box. The
Plants list and the other lists in blocks are now blocks up to 767 px, with the "Sort by"
dropdown, and tables again from 768 px. One new test in `WideListsTest`. No migration.

## 2026-12-13 — Wave 6: the third browser review's fixes (D197 to D199)

The 17 accepted findings of the third review (`agent-reports/2026-12-13-wave6-Y1.md`, `-Y2.md`,
`-Y3.md`; plan section 11), in three batches side by side, pull requests 42, 41 and 43, with
pull request 38 (the Crosses list at 1024 px). No migration.

- **Classification and About (Y1, D197).** Browse by classification is about a third as long:
  each species' varieties and traits fold away under its name, the species stand in two
  columns on a desktop, the class cards have links at the top, "No variety recorded" is said
  under Pure Species only, and traits are written short (AF, VL, WDwarf) with a key. About's
  classification card explains each trait pill, and its levels use "›".
- **Forms and filters (Y2, D198).** Register links to Privacy above its button. A narrowed
  variety list reads "Venosa", not "Venosa (Purpurea)". On a phone the Plants filters' Search
  button stands after "More filters". The plant form's Share boxes line up, a row is two lines
  on a phone, and a running total stands under the rows (`makeup-total.js`).
- **Admin, layout and test data (Y3, D199).** A plant's page fits a phone again for its grower,
  Moderators and Admins. The Plants and Crosses lists fit a tablet held upright (768 to 980
  px). Varieties from names shows 50 proposals a group with a save button under each, "Choose
  Set for every row shown" (`choose-all.js`), blocks on a phone, and is in the Admin menu.
  Admin home reminds while the Privacy page does not say how to reach an Admin. Setting a
  variety is one row in a plant's history. The seed tool fills makeups, varieties and traits,
  and its normal size makes 400 plants.
- **The Crosses list fits a 1024 px window** (pull request 38): the parents' heading may wrap
  (`.table__wrap-heading`, shared with the Plants list) and "Added" shows the month.
- Open: between 701 and 767 px the Plants list still scrolls inside its box.

## 2026-12-13 — The classification on About (D196)

Batch K4 of plan section 10.6, pull request 36; the last of the classification batches. No migration.

- About has a card "How plants are classified": the levels (All plants, class, species, var.,
  traits), each species with its varieties and traits read from the lists, WDwarf explained
  from the trait's description, and a link to Browse by classification.

## 2026-12-13 — Browse by classification (D194) and varieties from names (D195)

Batches K2 and K3 of plan section 10.6, pull requests 33 and 34, side by side. **Migration `0052`.**

- **Browse by classification** ("Classification" in the menu, `/classification`): plants counted
  by class, species, variety and trait; each count is a link to the Plants list narrowed to it.
  Primary Hybrids are also listed by their two species. About 50 ms on 10,000 plants.
- **The Plants list has a Variety filter**, which follows the species chosen.
- **A plant's page shows its classification under its name** ("Pure Species › Purpurea › var.
  Venosa"); the class pill leads that line.
- **Admin > Varieties from names**: the site reads each plant's name and proposes the variety
  of each species share recorded without one, strongest reading first; an Admin chooses Set,
  Strike or Leave for each. Nothing is set without a choice; each change is in the plant's
  history. Struck proposals are kept (`variety_match_strikes`) until "Propose again".
  `tools/suggest-varieties.php` lists the same proposals from a temporary copy.
- Not built: links for the Primary Hybrid pairs, "No variety recorded" and "Class not
  recorded" (the list has no filter for them); a "Set every proposal in this group" button.

## 2026-12-13 — Species, varieties and the traits of each species (D193)

The first batch (K1, pull request 31) of the owner's classification hierarchy, plan section 10.6:
"treat them as var rather than subspecies". **Migration `0051`.**

- **Eight species.** Purpurea Purpurea, Venosa, Montana and Rosea, Rubra Jonesii and Rubra
  Alabamensis are retired from the species list (not deleted) and are varieties now.
- **25 varieties**, a system list under the species, in the owner's words. The variety is
  recorded on each species share of a plant's makeup ("Purpurea var. Venosa 50%"). The
  migration moves every share of the six forms to its species and variety; no percentage,
  total, name, class or trait changes, and it stops with nothing changed if one would.
- **Add / Edit a plant:** makeup rows of species, variety and share; the variety dropdown
  offers only that species' varieties; the Traits group offers the traits of the species
  chosen, and always a trait the plant already has.
- **Traits by species:** AF in every species but Oreophila; VL in Alata, Flava, Purpurea,
  Leucophylla; Lidless in Flava, Leucophylla; WDwarf in Flava. An Admin changes this under
  Admin > Lists. **"Dwarf" is "WDwarf (Waccamaw Dwarf)"**; pills read AF, VL, WDwarf.
- The Plants list's species filter has the eight species; old addresses of a form still work.
  The importer and the integrity check follow.
- Built as "D192", renumbered D193. Still to come: K2 (browse and variety filter), K3
  (matching existing names to varieties), K4 (About).

## 2026-12-13 — "How to reach an Admin" setting (D192)

- A new setting on Admin > Settings, "How to reach an Admin" (group "Reaching an Admin"), shown on
  the Privacy page. Plain text up to 300 characters; the default names no address. No migration.
- Tests: `SettingTest` (its number, limits and default), `PrivacyPageTest`.

## 2026-12-13 — Wave 5: the second browser review's fixes (D187 to D190), and breadcrumbs (D191)

The 18 accepted findings of the second review (`agent-reports/2026-12-13-review2.md`; plan
section 9) and the four the owner left to its recommendation, in four batches side by side,
pull requests 25, 26, 27 and 29. No migration.

- **Lists and Home (X1, D187).** The Plants list fits a desktop page (the Makeup column is left
  out when empty on the page, the stage pill may wrap, "Added" reads "Dec 2026"); Home's
  "Newest growouts" are blocks on a phone; the Crosses and Growers lists have the "Sort by"
  dropdown on a phone.
- **Record pages and My collection on a phone (X2, D188).** The tables of the cross pages, a
  Growout, a grower's page and My collection show one block per row; My collection's "My
  record" is on each block's first line. Growout counts have thousands separators. Every page
  of a collection record has the same breadcrumb, starting from My collection for its holder.
- **A plant's page (X3, D189).** Six photos and three reports, then "Show more"; a report's
  photos in one row; **the Stage card under Origin** (this changes D159's order); the stage
  history in blocks on a phone; "name hidden" in the report lines; one line of counts on the
  Collections card.
- **Header, requests, reviews and forms (X4, D190).** One header row on a phone, the rest in
  the Menu panel. The menu item "Suggestions", with "(1 to decide)". New wording when a stage
  is asked for below Select. Add a plant's help in one line each, the rest under "More about
  names / makeup / traits" (the short lines are drafts for the owner). No empty table
  headings; no Note column in the Reviews queue; no "By" on My requests; "Accept it".
- **Breadcrumbs (wave 4b V7, pull request 22, D191).** One partial for every page's breadcrumb,
  with no trailing "›". Built as "D186", a number the Privacy page also had; D191 since this
  wrap-up.

Reports: `agent-reports/2026-12-13-wave5-X1.md` to `-X4.md`, `-wave4-V7.md`.

## 2026-12-13 — Privacy page, account retention, closing an account (D186)

The owner accepted the drafts of `plans/drafts-email-privacy-retention.md` as written ("accept
your default for now"). **One migration, `0050` (`users.approval_changed_at`, `users.erased_at`):
run `tools\migrate.php` on the owner's copy.**

- **Privacy page** at `/privacy` (`PageController::privacy()`, `templates/pages/privacy.php`):
  what a visitor and a member leave with the site, who sees it, how long it is kept, and how to
  close an account. Linked from every page's footer and from About. Quotes the periods from the
  code; says it is not legal advice.
- **Accounts never let in are cleared** (`Users\AccountRetention`): a declined account 6 months
  after the decline, a waiting one 60 days after registering. Its name, email address and
  password are deleted and the address may register again. Runs when an Admin opens Admin >
  Users, which now shows a "Cleared on" date in the Waiting and Declined lists.
- **Close account** on Admin > Users (`UserAdminService::close()`, `POST /admin/users/{id}/close`),
  for a member who asks: name, email, password, location and zone deleted, blocked for good,
  records kept under "Former member". The change log's copies of the old details are emptied
  (`ChangeLog::forgetAccountDetails()`, the one edit of a log row).
- **Email texts** for when the site sends email are in `docs/EMAIL_TEXTS.md`; the site still
  sends none.
- Tests: `tests/Users/AccountRetentionTest.php`, `tests/Users/CloseAccountTest.php`,
  `tests/Pages/PrivacyPageTest.php`; `/privacy` added to the visitor pages of
  `tests/Pages/AccessibilityTest.php`.

## 2026-12-13 — Wave 4a: the browser review's fixes (D180 to D185)

The 33 accepted findings of the browser review (`agent-reports/2026-12-13-wave3-W3.md`; plan
section 8), less the breadcrumbs (wave 4b). Seven batches side by side, pull requests 14 to 20.
**One migration, `0049` (`member_visits`): run `tools\migrate.php` on the owner's copy.**

- **Home and the Plants list (V1, D180).** Counts read "10,000" and all four totals are links;
  on a phone "Newest and featured" shows six with "Show more". The Plants list fits a desktop
  page ("Added by" is on the plant's page), its two filter rows line up, and on a phone the
  second row folds and a "Sort by" dropdown replaces the headings.
- **Crosses and Growers lists (V2, D181).** One block per row on a phone; the Growers list
  sorts names in natural order; a short example in the Crosses search box with the hint under it.
- **Cross pages and photos (V3, D182).** Six photos, then "Show more"; captions even, "name
  hidden"; the "new" tag only for a signed-in member, on photos added since their last visit;
  thumbnails in "Plants from this cross". Migration `0049`.
- **A plant's page (V4, D183).** Collections moved below the photos and reports, lists 5
  growers at a time, leaves out a column with nothing in it, and is one block per grower on a
  phone. The Origin card shows a linked parent's thumbnail, as the cross pages do.
- **Members' forms and pages (V5 first half, D184).** Asking for a stage when the name or an
  open request is in the way now links to what to do (the Edit page, a suggested correction, or
  the open request). "Create this parent's record" no longer ticks "I grow this plant". A "Not
  allowed" page can lead back to the record. My collection's last column is named for screen
  readers; a gap below a form group's help.
- **Review pages (V5 second half, D184).** Registered Cultivar has its own, higher guidelines
  in Admin > Settings; the Reviews intro names both cards; the request page's wording, and one
  evidence card when nothing changed; a suggestion's breadcrumb and row labels.
- **Menu, themes, dates and Admin lists (V6, D185).** The member's pages are in a menu under
  their name; the Admin row scrolls on a phone; a first visit follows the device's light or
  dark setting; the dark theme's pills are further apart; one date style for people ("Dec 12,
  2026"), ISO kept in the change log and backups; natural order and taller openers on Admin >
  Users; the seed tool runs on Linux.

Reports: `agent-reports/2026-12-13-wave4-V1.md` to `-V6.md` (V5 as `-V5a` and `-V5b`).

## 2026-12-13 — Wave 3: tests on every pull request, sorting on two more lists, two launch items (D177 to D179)

Drawn from the open points on the books (`WALKTHROUGH_FIX_PLAN.md` section 7, approved by the
owner), three batches side by side, pull requests 9 to 11. No migration.

- **Tests on every pull request; PHP 8.4 (W1, D177).** GitHub Actions runs the whole suite on
  PHP 8.4 and 8.5, with `gd`, for every pull request and push to `main`. The site needs PHP 8.4
  or newer (the docs said 8.3, which never worked; the owner chose 8.4 over rewriting for 8.3).
  Saving inside a transaction no longer depends on how the PHP version's PDO tracks
  transactions. Report `agent-reports/2026-12-13-wave3-W1.md`.
- **Sortable Crosses and Growers lists (W2, D178).** The column headings of /crosses and
  /growers sort the whole list (`?sort=`, server side), as the Plants list's do (D175).
  Crosses: all columns but the photo and Reciprocal. Growers: every column, the four numbers
  included; a hidden location or zone sorts as blank. New: `Crosses\CrossListOrder`,
  `Growers\GrowerListOrder`, `templates/partials/sort-line.php`. Report
  `agent-reports/2026-12-13-wave3-W2.md`.
- **Two launch items (W4, D179).** The site checks `proxy.trusted_addresses` when a request
  starts and refuses to serve pages while an entry is not an IP address or range, naming it in
  the error log. New setting `security.redirect_to_https` (off by default) sends plain http
  visitors on to the same page over https at `app.public_url`. Report
  `agent-reports/2026-12-13-wave3-W4.md`.

## 2026-12-12 — Walk-through round 1, wave 2: sortable Plants list, thumbnails in lists (D175, D176)

The last two batches of round 1 (`WALKTHROUGH_FIX_PLAN.md`), pull requests 6 and 7. No migration.

- **Plants list (B5, D175).** The column headings sort the whole list (`?sort=`, server side):
  a click sorts by the column, a second reverses it, earlier clicks break ties (up to three
  columns), with an arrow and `aria-sort` on the main column and a line saying the order. At
  phone width the sortable headings show as a line of links. The species and trait filters
  stand on a second line, always visible; the "More filters" fold is gone. New:
  `Core\SortOrder`, `SortColumn`, `SortDirection`, `templates/partials/sort-heading.php`.
  Report `agent-reports/2026-12-12-walk-B5.md`.
- **Thumbnails in lists (B6, D176).** Home's "Newest growouts" shows a thumbnail for each
  Growout. The Crosses list and the Plants list show a small thumbnail beside each parent that
  has a plant record with a photo. Report `agent-reports/2026-12-12-walk-B6.md`.

## 2026-12-12 — Walk-through round 1, wave 1: search, Home, cross pages, About (D171 to D174)

The owner's first walk-through notes, planned in `WALKTHROUGH_FIX_PLAN.md` (the project's shared
folder) and built as four batches side by side, each on its own branch with a pull request
(1 to 4), merged the same day. No migration.

- **Search (B1, D171).** Typing digits (`001`) in the Plants or Crosses search lists every
  record whose ID contains them, the exact number first; on /crosses the matching Seed Crosses
  and Growouts are linked above the list. An ID that does not exist lists what holds its
  number. A list of suggestions (ID, name or parents, kind) appears under the Home, Plants and
  Crosses search boxes while typing, from the new JSON address /search/suggest (public data
  only, rate limited). New: `Core\RecordIdSearch`, `Response::json()`, `Crosses\RecordMatch`,
  `SuggestScope`, `SearchSuggestions`, `SearchSuggestController`,
  `public/assets/js/search-suggest.js`. Report `agent-reports/2026-12-12-walk-B1.md`.
- **Home (B2, D172).** The cards are reordered (Your registry, Newest and featured, Newest
  growouts, then the registry card with the stages before the totals). "Newest plants" became
  "Newest and featured": the six newest plants with a public photo, then up to six plants with
  the most photo votes and collections. The daily featured card is gone. Report
  `agent-reports/2026-12-12-walk-B2.md`.
- **Cross pages (B3, D173).** The Directional Cross, Seed Cross and Growout pages show their
  photos second, right under the record's card. The Seed Cross and Growout pages list the
  cross's two parents, as the Directional Cross page does; a parent with a plant record shows
  that plant's thumbnail. The Seed Crosses table of a Directional Cross and the Growouts table
  of a Seed Cross show a thumbnail for each row. A signed-in member can create the plant record
  of a cross's parent from the cross's pages ("Create this parent's record"); it is linked to
  the cross on saving. An empty photo section says "No photos yet." Report
  `agent-reports/2026-12-12-walk-B3.md`.
- **About (B4, D174).** Stages now come first; Directional Cross, Seed Cross and Growout have
  their own pills tied to the first stage; "Who runs the registry" says it is run with the
  community's help. Report `agent-reports/2026-12-12-walk-B4.md`.

Each branch passed the whole suite on the owner's computer. The four merged together pass the
same tests as before plus 47 new ones under PHP 8.5 in a container without `gd` (1262 pass; the
36 that need `gd` or a Windows path fail there on the old code too). **The full run on the
owner's computer with all four merged is still to do.**

## 2026-12-11 — After the import: two merges and a name (D169)

The owner's 20-row comparison was done for them (all 20 match the sheet). By the owner's yes,
through the site's services with the owner acting: SARR-000002 merged into SARR-000421;
SARR-000333's purchase details and note copied onto the owner's holding of SARR-000003, then
SARR-000333 merged into it; SARR-000365's missing closing bracket added. 496 live plants.
Integrity clean, 1251 pass. No code changed, no migration. Report
`agent-reports/2026-12-11-owner-items.md`.

## 2026-12-10 — Phase 10, import step 6: the real import (D168)

**The owner's spreadsheet `DB Sample.xlsx` is in the real database.** A session switched the
test site off (copy deleted, rehearsal record kept) and made the custom fields "Wild locale"
and "Lineage note" on the real site through `FieldDefinitionService` (by the owner's word,
D168 (1)). Claude Code's permission check refused the session's `--real` command, so the
owner ran `tools\backup.php make` and `tools\import-sheet.php --rows=all --real` themselves
(report `storage\imports\reports\2026-12-11_053408_real_f3b88fdd4559.txt`, 14.5 s). Result,
the rehearsal's counts exactly: 503 rows, **495 plants SARR-000004 to SARR-000498** (498 in
all), all at Individual and held by the owner, 9 later receipts, 473 public notes, 374 field
values, 503 ledger lines, 0 refused, no imported name with a quotation mark; the 20 check rows
have the rehearsal's SARR numbers. The second run was checked from the ledger, not run.
Integrity clean, 1251 pass, the pages answer. No code changed, no migration. Report
`agent-reports/2026-12-10-import-real-run.md`.

## 2026-12-10 — Name marks, build B: the import, the seed, and the rehearsal again (D166)

The import takes the quotation marks out of every plant name (`SheetRowMapper` with
`Core\NameMarks::strip()`); the import ledger's `row_name` keeps the sheet's text. Rows are
joined, and a row's name-mates picked for `--rows=N`, by the plain name (new
`RowJoiner::nameKey()`); `ImportReport` has a line counting the rows whose marks were taken
out. `tools/seed-test-data.php` gives its Cultivars and Registered Cultivars a clone name and
the name `PlantName::forStage()` gives, so the name check is clean on a seeded copy (tried on
a throw-away large seed). Tests: the two groups newly one name in `RowJoinerTest`, the marked
names in `SheetRowMapperTest`, the ledger keeping the sheet's text in `ImportLedgerTest`.
1251 pass. **The rehearsal run again** on a fresh test copy: 503 rows, **495 plants**, 9
later receipts, 0 refused, no imported name with a mark, the second run skipped all; one plant
(SARR-000266) moved up and down by hand to show the marks. No migration. D167. Report
`agent-reports/2026-12-10-name-marks-b-rehearsal.md`.

## 2026-12-10 — Name marks, build A: the rule and the site (D166)

Quotation marks in plant names follow the stage: none below Cultivar, single around the
clone name at Cultivar, double at Registered Cultivar, worked out by `PlantName::forStage()`
and stored in `plants.name` wherever a name or a stage is written (the three stage writes of
`PlantStageService` go through one `writeStage()`). From Cultivar upward a plant needs a
clone name its name holds (made: the end; typed: once, as whole words), asked by
`CultivarNameRule` everywhere it was asked before and on an edit of the clone name. Marks
typed in a name, a part, a plant's or cross's parent, or the ICPS registered name are taken
out by the one rule of new `Core\NameMarks` (apostrophes inside words stay), with an info
line on the saved page; the form help says so. `name_key`, "Same name" and the search compare
the plain name. Migration `0048` (keys only; on the real site plant 3's key). New integrity
check `Integrity\PlantNameCheck`. 1248 pass. Report `agent-reports/2026-12-10-name-marks-build-a.md`.

## 2026-12-10 — Name marks: the plan, and the owner's decision D166

No code, no migration; read-only queries on the rehearsal copy and the real database. The
owner's rule recorded as D166 (amends D159 (a)): the clone name in single quotation marks at
Cultivar, double at Registered Cultivar, none below, added by the site from the stage; the
import strips all marks from the sheet's names. New `NAME_MARKS_PLAN.md` (where the clone
name is, what is stored, the stripping rule, brackets, the two pairs of rows newly one name
so 495 plants, the 3 real plants, the build in two sessions with migration `0048`, what the
rehearsal again checks; no question needs the owner) and `NAME_MARKS_NAMES.md` (the 193
marked names, each after stripping). 1223 pass. Report
`agent-reports/2026-12-10-name-marks-plan.md`.

## 2026-12-10 — Line endings: LF everywhere, kept so by a test (item 5c)

No code behaviour changed, no migration. The site was already almost all LF: only two
reports (`agent-reports/2026-12-05-A4a-visitor.md`, `2026-12-05-prep3-trial.md`) ended in one
CRLF each, now LF. New `tests/Core/LineEndingsTest.php` fails on a carriage return in any
text file of the site, naming the files; left out (written in the test): `storage\`, the
third-party `public/assets/vendor/`, `config/*.local.php` and binary files. Migrations are
covered too: `Migrator::checksum()` already reads CRLF as LF. New `.editorconfig` (LF, UTF-8,
final newline). 1223 pass. Report `agent-reports/2026-12-10-line-endings.md`.

## 2026-12-10 — Import step 4: the rehearsal (IMPORT_PLAN.md section 5)

No code, no migration, nothing real written. A fresh test copy (`test-env.php beside`), the
custom fields "Wild locale" and "Lineage note" made through Admin > Fields as the owner will,
and `tools\import-sheet.php --rows=all` of `DB Sample.xlsx` (fingerprint `f3b88fdd4559…`,
unchanged) under Test Grower A: 503 rows, 498 plants (SARR-000004 to SARR-000501), 6 later
receipts, 473 public notes, 377 custom-field values, 503 ledger lines, 0 refused, 2.9 s; the
second run skipped all 503. The rehearsal record that `--real` needs is in
`storage\imports\rehearsals`. Every page timed under 35 ms with the 498-plant collection; no
page wider than a phone. No sheet name equals a real plant's (rows 339 and 427 are near
names). The real database now holds 3 plants (the owner added one on 2026-12-10). **The
test site is left on** at http://localhost:8081/ for the owner's look. Report
`agent-reports/2026-12-10-import-step-4.md`.

## 2026-12-10 — Import step 3: joined rows, the import ledger and the real-run switch (D163, D165)

Migration `0047` (`import_ledger`, applied to the real database; no row imported there). Rows of
one name become one plant (`Import\RowJoiner`, `PlannedPlant`; IMPORT_PLAN.md section 3): the
earliest row makes the collection record, later rows become later receipts with their own
notes; seed and unsure rows and the two doubted names are never joined; row 134 is a later
receipt passed on. The import ledger (`ImportLedger`, `SheetSource`: file fingerprint, sheet,
row, list number → plant, record, receipt, note) replaces the note's first-line marker: a
second run, an edited note or an edited copy of the file adds nothing; another sheet does not
collide. `ImportRun`, `ImportOutcome` and `ImportReport` give one line per plant and the
report, kept in `storage\imports\reports`; `--sheet` for any sheet name. `--real`
(`RealRunGuard`, `RehearsalRecords`) refuses without a rehearsal of the same file, a verified
backup under ten minutes old, an Admin holder and the typed confirming words: built and
tested, **not used**. A full run on the test copy: 503 rows, 498 plants, 6 later receipts,
473 public notes, 503 ledger lines; the second run skipped all 503. 23 new tests
(`RowJoinerTest`, `ImportLedgerTest`, `RealRunGuardTest`). Report
`agent-reports/2026-12-10-import-step-3.md`.

## 2026-12-10 — Split 4d: the four files just over 400 lines

Refactoring only, no behaviour change, no migration. `FieldValueService` (442 → 280) gives one
value's conversions to `Fields\FieldValueConverter`; `ReportService` (438 → 322) gives the form
checks to `Reports\ReportDetails` (`BODY_MAX`, `toFormInput()` moved there); `AccountService`
(415 → 355) gives the My account settings to `Users\AccountPreferenceService`; `OptionListService`
(428 → 197) gives the choices' actions to `Fields\OptionItemService` (`requireAdmin()` now public).
Report: `docs/agent-reports/2026-12-10-split-4d.md`.

## 2026-12-10 — Import step 1: trait words, "Not present (0%)" and inheritance (D163, D164)

Migration `0046`. The trait states' words carry their percentage ("Homozygous (200%)",
"Heterozygous (Het., 100%)", "66% / 50% / 25% pHet.", "? (Unsure)"); a seventh state,
"Not present (0%)" (`not_present`), is saved, shown on the Traits card (no pill) and found
by a new "not present (0%)" choice of the Plants list's trait filter; the importer maps a
trait cell of 0 to it instead of refusing the row. Each trait of the "Plant traits" list
carries an inheritance type (`Plants\TraitInheritance`: Recessive, Dominant, Incompletely
dominant; `option_items.inheritance`), required when an Admin adds or saves a trait under
Admin > Dropdown lists, logged, and shown on the Traits card beside each trait with one
line saying what each type in use means. The four traits are Recessive. 12 new tests
(`tests/Plants/TraitStepOneTest.php`, one in `tests/Import/SheetCellsTest.php`), 1201 pass;
looked at on the test site (plant page, Admin > Dropdown lists > Plant traits, the Plants
filter) at desktop and phone width. Report `agent-reports/2026-12-10-import-step-1.md`.

## 2026-12-10 — Import step 2: the mapping (D163)

- Import step 2, the mapping (`src/Import/`): rows map to the plant's makeup and traits, the custom fields "Wild locale" and "Lineage note" (IMPORT_PLAN.md 4a), the collection record's Received as and Number received, a count of 0 as an ended holding "Passed on", the "Multiples" rows 228/229 with a later receipt; notes imported Public. New `SheetMakeup`, `LocaleCell`, `SourceCell`, `SiteTerms`, `PlannedReceipt`, `PlanTally`, `RowRefused`; a value with no rule refuses the row. `SheetImporter::forApp()`. Tests: `tests/Import/SheetCellsTest.php` and the two Import tests reworked. No migration. Report `agent-reports/2026-12-10-import-step-2.md`.

## 2026-12-10 — Job 8e, build step 3 of 3: making a suggested correction (D162)

No migration. "Make this change" now works: the four edit forms (plant, Directional Cross,
Seed Cross, Growout) take `?suggestion=<id>`, show the suggestion above the form
(`partials/correction-banner`), fill a Moderator's reason with "Correction suggested by
<name>", and saving a change accepts the suggestion in the same transaction as the record
(`Corrections\AppliesCorrections`, `CorrectionToApply`, `CorrectionService::markApplied()`,
`CorrectionReader::forEditForm()` and `guardApplicable()`). The record's change log gets a
`correction_applied` entry naming the suggestion. Saving nothing leaves it open; a suggestion
for another record, one that has ended, or one the person may not decide is refused. The home
page's "requests waiting for review" counts open suggestions too. 7 tests
(`tests/Corrections/CorrectionApplyTest.php`) and the edit form with a suggestion in the
accessibility list. Job 8e is complete. Report `agent-reports/2026-12-10-8e-build-3.md`.

## 2026-12-10 — Guard: the test site's variable with no test copy on

With `SARRREG_TEST_SITE=1` and no test copy on, `Config::load()` refuses
(`Core\TestSiteNotOnException`, caught in `bootstrap.php`), so `migrate.php`, seed, import,
check-integrity, backup, create-user and rebuild-thumbnails stop with exit 1 instead of using
the real database. `test-env.php` ignores the variable; a failed `on`/`beside` deletes its
half-made copy and says the copy is NOT on. Five tests in `DevelopmentToolsTest`. Report
`agent-reports/2026-12-10-migrate-guard.md`.

## 2026-12-10 — Job 8e, build step 2 of 3: the pages of suggested corrections (D162)

No migration. `Corrections\CorrectionController` and its routes: `/corrections/new?kind=&id=`
(choose the field, each choice showing its value now; what it should say; why), one
suggestion's page `/corrections/{id}` (when suggested, now, suggested, why, "changed since by",
the creator's decline and the Moderators' 30 days, the decision) with its POST actions
(withdraw; accept as already corrected; decline, final for a Moderator; close as not a
correction, Moderators only) and `/my/suggestions` ("What I suggested" and "For my records").
On the Plant, Directional Cross, Seed Cross and Growout pages a "Suggest a correction" link for
a member who cannot edit the record, and for the creator, Moderators and Admins the line "N
suggested corrections wait for a decision" with a link to each (the suggester sees their own).
The review queue has a second section, "Suggested corrections", oldest first, 20 a page; the
menu's "Reviews" count adds the open suggestions, and a new menu item "My suggestions" counts
the member's own decided since they last looked plus those waiting on their records. "Make
this change" links to the record's edit form with `?suggestion=<id>`, which the forms handle
from step 3. Every new page is "noindex" and in `AccessibilityTest`. 22 new tests
(`tests/Corrections/CorrectionPageTest.php`, `CorrectionActionPageTest.php`, one in
`AccessibilityTest`); 1164 pass. Part A of the same session merged the notes of jobs 5a,
small fixes 2 and import step 0 and recorded D163. Report: `agent-reports/2026-12-10-8e-build-2.md`.

## 2026-12-10 — Job 5a: restoring a backup into a folder

`tools\backup.php restore <name> --to=<folder>` restores a backup into a new or empty folder
outside the site (`Backups\BackupRestorer`, `PathCheck`, `RestoreResult`): verifies the backup
first, copies the database to `database\registry.sqlite` and the photos, checks the file count,
every fingerprint and that the database opens with the right row counts. Refuses a non-empty
folder or one inside the site, database, photo or backups folder; never writes into the site.
`tools\backup.php --help` describes it. 9 tests (`tests/Backups/BackupRestoreTest.php`);
`RESTORE_RUNBOOK.md` step 0 uses it. Report: `agent-reports/2026-12-10-5a.md`.

## 2026-12-10 — Small fixes 2

On a phone, the Plants list's blocks no longer show lines that hold only "—": an empty
Name or Makeup cell is left out there. The dash stays on a wide screen, and "Not from a
recorded cross" stays everywhere. The Photos card on a plant's page speaks of "the main
photo above" only when there is one. It says why there is none when only private photos
exist, and what will become the main photo when there are no photos yet. 2 new tests,
1137 pass. Migration `0045` was applied to the real database by mistake during this job
(report section 1). Report: `agent-reports/2026-12-10-small-fixes-2.md`.

## 2026-12-10 — Import step 0: the owner's answers worked into the plan (D163)

Documents only. `IMPORT_PLAN.md` revised for the owner's answers to its section 2 (sections
2 to 6), with nine questions left in its section 9; the plan as it was is kept in
`agent-reports/2026-12-10-import-plan-before-step-0.md`. Most of the old custom-field step
was built since with the plant page (D159, D160). Estimate still to spend: 36–49 points.
The answers recorded as **D163**, with the owner's later answers to section 9 (in
`IMPORT_ANSWERS.md`); `IMPORT_PLAN.md` section 9 is not yet reworked for those. Report:
`agent-reports/2026-12-10-import-step-0.md`.

## 2026-12-10 — Job 8e, build step 1 of 3: suggested corrections, table and rules (D162)

The owner's "Yes to all" to `SUGGEST_CORRECTION_PLAN.md` recorded as **D162**. Migration
**`0045_create_correction_suggestions.sql`**: the table `correction_suggestions` (CHECKs on
kind, status, the creator's decline and who decided; one open row per suggester, record and
field) and `users.suggestions_seen_at`. New area `src/Corrections/`: `CorrectionTarget`,
`CorrectionRecord`, `CorrectionSuggestion`, `CorrectionRepository`, `CorrectionFields`,
`CorrectionReader`, `CorrectionService` (suggest, withdraw, creator's decline, Moderator's
decline, accept as already corrected, close as not a correction, mark seen; a creator's
decline stands after 30 days), `CorrectionCloser`; wiring `Core\Wiring\CorrectionWiring`;
`Audit\LoggedKind::CorrectionSuggestion`. `Stages\RequestCloser` gains `correctionsOfPlant()`
(called on a plant's removal and merge) and `correctionsBy()` (on a member's block). No page
yet (step 2); no change through the edit forms yet (step 3, `markApplied()`). New
`tests/Corrections/` (22 tests). Report: `agent-reports/2026-12-10-8e-build-1.md`.

## 2026-12-10 — Job 8b: photo page previews and Admin > Users paging (REMAINING_WORK_ESTIMATES 8b)

No migration. (4) A photo's own page (`/photos/<id>/view`) is a public page when a visitor
may see the photo (`PhotoReader::canSee(null, ...)`, whoever is viewing): it may be indexed
and its preview shows that photo, with one sentence naming the plant (ID, name, stage) or
the Growout, never the caption or the uploader (`PhotoController::metaOf()`). A private
photo's page, one on a private report, and a page shown with form errors stay closed; a
copy's and a request's page are unchanged. (6) Admin > Users lists the approved accounts 50
a page (`UserAdminController::PER_PAGE`) with a search by name or email
(`UserRepository::countApproved()`, `::approved()`); the waiting and declined lists are as
before; each action's form keeps the search and page in its address and the redirect comes
back to them. Two photo-page tests added to `PageMetaTest` (the photo page left its "closed"
list), new `tests/Users/UserListPagingTest.php` (four tests); 1104 pass. Report:
`agent-reports/2026-12-10-8b.md`.

## 2026-12-10 — Job 8a: nine small points of D161 (REMAINING_WORK_ESTIMATES 8a)

No migration. (1) A photo's view day turns over at midnight Pacific: `PhotoViewCounter::dayOf()`
(`America/Los_Angeles`), used by `PhotoVoteService::recordView()`. (2) `BackupService::removeOld()`
never removes the newest backup that passed its check (coded by the supervisor session; test
added). (3) My account's "Growers page" card links to "My Growers page" when the member is
listed (`GrowerReader::isListed()`), and otherwise says why there is no page. (5) A Growout's
losses are listed earliest first, 10 then "Show more" (`GrowoutRepository::firstLosses()`,
was `latestLosses()`; amends D149 choice 12). (7) The note typed when a holding or clone was
ended shows to signed-in members only (`showEndedNotes`). (8) Reports and photos about an
ended holding stay listed on the grower's page but leave the grower's numbers
(`GrowerRepository::NOT_ENDED`; `GrowerListing::$reportsListed` and `$photosListed` give the
sections' "Show more" totals). (9) A removed plant's page shows who removed it and why to
signed-in members only. (10) An upload with anything after the picture is refused with a
message (new `PictureEnd`, called by `ImageResizer::process()`; a phone's "motion photo" is
refused too). (11) Signing in drops the form token (`Auth::signIn()` removes
`Csrf::SESSION_KEY`). Nine new tests, three changed (losses order, the view day, the removed
page); 1098 pass. Report: `agent-reports/2026-12-10-8a.md`.

## 2026-12-10 — File split 4c: grower copies, Growouts, crosses, plants (REMAINING_WORK_ESTIMATES 4c)

Refactoring only; no behaviour, query result, URL or page text changed; no migration.
`GrowerCopyService` (572 → 267) keeps the actions; new `GrowerCopyReader` (178: `canManage()`,
`sourceShownTo()`, `holdersOf()`, `collectionOf()`, `possibleSources()`) and
`GrowerCopyDetails` (193: the form checks, shared with later receipts and clones).
`GrowoutService` (520 → 392); new `GrowoutLossService` (182: add and strike out losses).
`DirectionalCrossService` (451 → 328); new `ReciprocalLinkService` (174: reciprocal links,
by the site inside the cross's transaction and by hand). `PlantRepository` (454 → 350); new
`PlantListRepository` (129: the Plants list's page, count and filter). Wired in
`CollectionWiring`, `CrossWiring`, `PlantWiring`; controllers, `LaterReceiptService`,
`GrowerCopyCloneService`, `PlantSearch` and four templates ask the new classes. Eleven test files that
named a moved method or constant were adjusted; 1089 pass. Report:
`agent-reports/2026-12-10-split-4c.md`.

## 2026-12-10 — File split 4b: the Photo classes (REMAINING_WORK_ESTIMATES 4b)

Refactoring only; no behaviour, query result, URL or page text changed; no migration.
`PhotoRepository` (661 → 184) keeps photo rows, the plain lists and view counts; new
`PhotoListRepository` (332: the lists cut in SQL for a viewer, the main photos, and the one
SQL form of each visibility and order rule), `PhotoVoteRepository` (68) and `PhotoSql` (150:
the shared joins). `PhotoService` (602 → 305) keeps edit, take down, frame, pin and rebuild;
new `PhotoUploadService` (231), `PhotoVoteService` (81) and `PhotoDetails` (88: the details
checked for upload and edit). `PhotoReader` (459 → 309) keeps the permissions, `visibleTo()`
and the main photos; new `PhotoSectionReader` (181: the photo sections of the record pages).
Wired in `PhotoReportWiring`; controllers, `EvidenceService`, `HomeReader`, `PlantFamily` and
`GrowerRepository` ask the new classes. Five tests that named a moved method were adjusted;
1089 pass. Report: `agent-reports/2026-12-10-split-4b.md`.

## 2026-12-10 — File split 4a: App, PlantController, PhotoController (REMAINING_WORK_ESTIMATES 4a)

Refactoring only; no behaviour, URL or page text changed; no migration. `Core\App` (757 →
273 lines) keeps the request handling and the shared plumbing; the factories of the
feature areas moved unchanged into seven traits in `src/Core/Wiring/` (`AccountWiring`,
`CollectionWiring`, `CrossWiring`, `FieldWiring`, `PhotoReportWiring`, `PlantWiring`,
`StageWiring`), so every `$this->app->…()` call stays as it was. `PlantController` (588 →
220) keeps the list and a plant's page; new `PlantFormController` (add, pick out, edit) and
`PlantActionController` (stage, parent link, remove, restore, merge). `PhotoController`
(434 → 277) keeps a photo's page, files and actions; new `PhotoUploadController` (adding
photos) and `PhotoInput` (what both read from a request). `config/routes.php` names the new
controllers. No test changed; 1089 pass. Report: `agent-reports/2026-12-10-split-4a.md`.

## 2026-12-10 — Jobs 8c and 8d: stage guards and the integrity check (D161 points 12, 13)

**8c.** Migration `0044_add_stage_guards.sql`: four triggers refuse an INSERT or UPDATE that
puts a value outside `Plants\Stage` into `plants.stage` or `plant_stage_history.from_stage` /
`to_stage` ("not a known stage"). Every stored value was checked first (real database and the
large test copy: all known). Tried on the test copy, then applied to the real database (data
backup `2026-12-10_212704`). `tests/Plants/StageGuardTest.php` compares each trigger's list
with `Stage::cases()`, so a new stage cannot be added in code without the guard.
**8d.** `tools\check-integrity.php` (`src/Integrity/`): opens the database read-only, prints a
report of ten checks (SQLite integrity, every `REFERENCES` link, stage values, photos and their
record, clone and main photo, vote numbers, custom-field values, photo files both ways), exit
0 clean, 1 found, 2 could not run; `--all`, `--help`. Repairs nothing. On the real database:
nothing found. 15 new tests, 1089 pass. Report: `agent-reports/2026-12-10-jobs-8c-8d.md`.

## 2026-12-10 — Small fixes (REMAINING_WORK_ESTIMATES.md 1a to 1f)

No migration. Photo corners rounded (`--radius: 6px` in `site.css`). The header pill for a
carrier reads "Lidless Het." (`TraitState::pillLabel()`). A receipt's history note is in
plain words, with the "Received as" label and a member source's name
(`LaterReceiptService::summary()`, which now takes a `UserRepository`). A grower's page tells
the grower, Moderators and Admins that they see private photos and details inside reports,
marked "private"; others keep "Nothing private is shown." (wording only, the owner's
choice). "Who runs the registry" holds a draft text for the owner to reword. The old "Array
to string conversion" in `partial-date-input.php` (fixed 2026-12-06) now has a test of the
partial itself. 5 new tests, 1074 pass. Report: `agent-reports/2026-12-10-small-fixes.md`.

## 2026-12-10 — D160 Job C: the big collector's page sped up

Item 24 of D160 (the P9 speed report's choice C). Migration `0043`: each photo stores its
number of votes (`photos.vote_count`, filled from the votes already cast), and the index
`idx_photos_uploader_votes` (`uploaded_by`, `vote_count`) replaces `idx_photos_uploaded_by`.
The photo lists read the stored number (`PhotoRepository::SELECT`, `MAIN_FIRST`);
`addVote()` and `removeVote()` change the vote row and the number together, inside
`PhotoService::setVote()`'s transaction. A grower's first 24 photos are now read in index
order: 140 ms became 7 ms for a member with 15,000 photos. `/growers/4` on the large test
data: 297–305 ms before, about 155 ms after; other pages unchanged. 6 new tests
(`tests/Photos/PhotoVoteCountTest.php`), 1069 pass. Report: `agent-reports/2026-12-10-job-c.md`.

## 2026-12-10 — D160 Job B: words, lists, the Plants list at phone width

Items 1, 9, 11, 12, 14 and 21 of D160, words from `FILL_IN_WORDS.md`. Migration `0042`.
Classes read Pure Species, Primary Hybrid, Complex Hybrid; trait states Homozygous,
Heterozygous (Het.), 66/50/25% pHet., "?"; the sheet's help lines. The history shows plain
words for its fields, old rows too (`Audit\FieldWords`). The species list gains Purpurea
Purpurea, Venosa, Montana, Rosea and Rubra Jonesii, "Alabamensis" becomes "Rubra
Alabamensis", in the sheet's order. Short names come from a fixed table by key
(`PlantMakeup::SHORT_NAMES`). "Received as" is the Admin list `received_as` (Division,
Seedling, Seed, Unique Plant, Unsure; Tissue culture gone), still stored by key
(`Collections\ReceivedAs`; `CopyReceipt::RECEIVED_AS` removed). At phone width the Plants list
shows one block per plant, no sideways scroll. 12 new tests, 1063 pass. Report:
`agent-reports/2026-12-10-job-b.md`.

## 2026-12-10 — D160 Job A: page changes

Items 1, 3, 5, 6, 13, 15, 18 and 19 of the owner's answers (D160). Migration `0041`
(`option_items.system_key`). The Plants list hides "From" at phone width and folds the
species and trait filters under "More filters" (opens by itself when one is in use); its
trait filter gains "carries (possible carriers too)" (`TraitMatch::CarriesOrPossible`). A
holder who hides their name hides their sources too, on the record page and everywhere
(`GrowerCopyService::sourceShownTo()`). The viewer's own line comes first in the plant
page's Collections table. Each species has a fixed bar colour keyed by its stored key
(`Species::colour()`, `--species-<key>` for 14 species and a plain `other`). The Traits card
lists the six choices. Name-part suggestions ignore case. 9 new tests, 1051 pass. Report:
`agent-reports/2026-12-10-job-a.md`.

## 2026-12-10 — The plant page, step 8: the closing check

Step 8 of `PLANT_PAGE_PLAN.md`, which ends the plan. No code changed and no migration. The
plant page, both plant forms, the collection record, the receipt form and the Plants list
tried on the test site with the large data as each role (curl), and at desktop and phone
width in both themes (browser); privacy held for every role; speed figures taken. 1042
tests pass. Report, with one list of the owner's 25 open points (section 5):
`agent-reports/2026-12-10-plant-page-step8.md`.

## 2026-12-10 — The plant page, step 7: the Plants list

Step 7 of `PLANT_PAGE_PLAN.md` (D159, question i, answer B). No migration. Filters for
hybrid class, species ("every plant with Flava in it") and trait (shows, carries, or
either) beside the search box and the stage filter, all working together, kept in the
address and in the page links (`Plants\PlantListFilter`, `Plants\TraitMatch`); a line
saying what is filtered and how many plants match. A "Makeup" column in short
(`PlantMakeup::shortLine()`) and the class and trait pills under each name, read for the
whole page at once (`ofPlants()` on the makeup and trait services). No column removed;
"Added by" and "Added" hide at phone width. 15 new tests, 1042 pass. Timed with the large
test data (45–70 ms a page, filtered or not) and checked in a browser. Report:
`agent-reports/2026-12-10-plant-page-step7.md`.

## 2026-12-09 — The plant page, step 6: later receipts

Step 6 of `PLANT_PAGE_PLAN.md` (D159, question f, answer (2)). Migration
`0040_create_copy_receipts.sql` (table `copy_receipts`), applied to the real database in the
agreed order. A collection record's later receipts, each with its own date, "received as",
number, source and "Show who I received this from" box: added, changed and taken off by the
holder, Moderators and Admins (with a reason), each change in the record's history
(`Collections\LaterReceiptService`, `LaterReceiptController`, `/copies/{id}/receipts/...`).
Listed on the record's page and as further lines in the plant page's Collections table,
under the same source rule (`sourceShownTo()` with a receipt). 1027 tests pass. Checked in a
browser (holder desktop and phone; visitor and Moderator by curl). Report:
`agent-reports/2026-12-09-plant-page-step6.md`.

## 2026-12-09 — The plant page, step 5: the Collections table

Step 5 of `PLANT_PAGE_PLAN.md` (D159, e, f, g). Migration `0039_add_copy_receipt_columns.sql`
(`grower_copies.received_as`, `number_received`, `show_source`, 0 to start), applied to the
real database in the agreed order. "Received as", "Number received" and "Show who I received
this from" on the collection record (`Collections\CopyReceipt`); one source rule,
`GrowerCopyService::sourceShownTo()`; the table on the plant page with month-and-year dates
(`PartialDate::formatMonthYear()`). 1017 tests pass. Not looked at in a browser. Report:
`agent-reports/2026-12-09-plant-page-step5.md`.

## 2026-12-09 — The plant page, step 4: the name in parts

Step 4 of `PLANT_PAGE_PLAN.md` (D159, answer a). A plant has four optional parts (Species
or hybrid, Variety, Clone name, Breeder code) and an optional typed "Full name". The full
name (typed, or `Sarracenia` + species or hybrid + variety + the clone name in double
quotation marks) is worked out by `Plants\PlantName` and stored in `plants.name` on every
save, so nothing that reads a name changed. Migration `0038_add_plant_name_parts.sql`,
tried on the test copy and then applied to the real database through
`tools\migrate.php run`; the two plants there keep their names as typed. The "Identity"
group on the add, edit and pick-out forms, with suggestions for species and variety; the
Identity card's rows; the search finds the breeder code; each changed part is in the
history. 36 new tests; 1006 pass. Report: `agent-reports/2026-12-09-plant-page-step4.md`.

## 2026-12-09 — `tools\migrate.php` applies only on the word "run"

After `tools\migrate.php --help` applied migration `0037` to the real database by accident
(the entry below), the tool no longer treats every call as "apply". `run` applies what is
pending; `status` (or the older `--status`) lists; with nothing typed it shows its usage;
anything else is refused with exit code 2 and nothing is applied. The rule is in
`Core\MigrateCommand`, apart from the tool so it is tested without a database (6 new tests;
970 pass). `README.md`, `ARCHITECTURE.md`, `HOSTING_CHECKLIST.md` and `RESTORE_RUNBOOK.md`
now write the command as `migrate.php run`. No change to the database.

## 2026-12-09 — The plant page, step 3: Traits

Step 3 of `docs/PLANT_PAGE_PLAN.md` (D159, answer d). A plant has **traits**: for each trait
of a list (Anthocyanin-free, Lidless, Veinless, Dwarf to start; an Admin adds, renames,
reorders and retires under Admin > Dropdown lists > "Plant traits") one of six choices fixed
in the code (`Plants\TraitState`: Shows the trait; Carrier; 66%, 50%, 25% possible carrier;
Unsure) or "Not recorded". All optional, entered in a "Traits" group on the add and edit
forms and kept by `Plants\PlantTraitService`, with every change in the plant's history and a
Moderator's reason on someone else's record. The plant page has a Traits card beside Makeup
(under it on a phone; a row for each trait once one is recorded; hidden for visitors when
empty; custom fields of a section "Traits" inside it) and trait pills in the header for a
shown trait ("Anthocyanin-free") and a carrier ("Lidless carrier"). The pill's colours in
both themes are in `ThemeContrastTest`. The merge warning names the traits as not copied.
**Migration `0037_add_plant_traits.sql` is applied to the real database**, through
`tools\migrate.php` but out of order: before the copy run and the data backup (the report's
section 0 says how, and what was checked). 28 new tests; 964 pass. Report:
`docs/agent-reports/2026-12-09-plant-page-step3.md`.

## 2026-12-09 — The plant page, step 2: Makeup

Step 2 of `docs/PLANT_PAGE_PLAN.md` (D159, answer c). A plant has a **hybrid class** (Pure
species, Simple hybrid, Complex hybrid; chosen, never worked out) and **species shares**
(percent, decimals allowed, never more than 100 in all, the rest "Unknown"; "Pure
species" cannot have two species), all optional, entered in a "Makeup" group on the add
and edit forms and kept by `Plants\PlantMakeupService`, with every change in the plant's
history and a Moderator's reason on someone else's record. The plant page has a Makeup
card (one line and a coloured bar; hidden for visitors when empty, "Not recorded" with a
link for the editor; custom fields of a section "Makeup" inside it) and a class pill in
the header. The species are the list "Sarracenia species" under Admin > Dropdown lists,
starting with nine; it is marked as the site's own (`option_lists.system_key`), so it and
its species cannot be deleted, only added to, renamed, reordered and retired. New colours
in both themes are in `ThemeContrastTest`. The merge warning names the makeup as not
copied. **Migration `0036_add_plant_makeup.sql`, applied to the real database** after it
ran on a copy. 936 tests pass (36 new). Report: `agent-reports/2026-12-09-plant-page-step2.md`.

## 2026-12-09 — The plant page, step 1: the cards

Step 1 of `docs/PLANT_PAGE_PLAN.md` (D159). The plant page is a run of cards in the
mock-up's order: a header card (the main photo as a thumbnail that opens the photo, or a
grey square; the ID; the name or "Not named"; the stage pill; Edit), Identity (Name, Same
name), Origin (parents with their links, From, the date, the "Parent plant records" forms),
More details (hidden when empty), Collections and the later sections as before, and one
foot line "Added by … · last changed by …" with the history link beside it. A custom
field whose section heading is "Identity" or "Origin" is drawn inside that card; every
other one under More details (`Plants\PlantCards`). Each card is a template of its own in
`templates/plants/show/`. Who sees what is unchanged, with tests for a visitor, another
grower, the editor and a Moderator. **No migration; the real database untouched.** 900
tests pass. Report: `agent-reports/2026-12-09-plant-page-step1.md`.

## 2026-12-09 — The plan for the plant page

`docs/PLANT_PAGE_PLAN.md`, to the owner's mock-up `docs/mockups/2026-12-09-plant-page.webp`
(the owner set the import aside for now): the page card by card (header with pills,
Identity, Makeup, Traits, Origin, Collections as a table, "Added by" at the foot), with
where each value would be stored, who sees it and what an empty card does; nine questions
for the owner with options, costs and a recommendation each (the name in parts, custom
fields or built-in columns, the species list and shares, the traits and their pills, "Kind
of plant" and "Received as", the Collections table and whether a source is named, month-
and-year dates, the foot line, the Plants list); effects elsewhere and on the import plan;
build steps 0 to 8, about 58 to 78 points, five with a migration. **Not approved; nothing
built; only documents changed.**

The same day the owner answered "Yes to all": recorded as D159 (which amends D6 and D8);
the plan's status and its "as built" section say so. No building approved.

## 2026-12-09 — Phase 10: the plan for the real import

`docs/IMPORT_PLAN.md`: eleven questions for the owner with options, costs and a
recommendation each (whose account, holder shown, notes, custom fields, seed rows, counts,
repeated names, sources, trait numbers, unsure rows, and an exception to "the real database
only through `tools\migrate.php`"); what could be settled in the sheet first, with row
numbers; the rehearsal, the run, its checks and its undo; seven build steps, about 38 to 51
points. **Not approved; nothing built; only documents changed.**

## 2026-12-09 — Phase 10: an import tool, and a test import of 100 rows

A trial of the owner's spreadsheet (`DB Sample.xlsx`, sheet "Sarracenia", 503 rows) on the
**test copy** only. The mapping was approved by the owner on 2026-12-09 for the test only.
The real database was not written to; no migration. 879 tests pass (26 new). The report:
`docs/agent-reports/2026-12-09-P10-test-import.md`.

- **New: `tools\import-sheet.php`** (`--file`, `--rows`, `--seed`, `--holder`, `--dry-run`).
  It picks rows at random by a seed, so the same rows can be picked again, and refuses to run
  unless the test copy is in use. A row already imported is skipped.
- **New: `src/Import/`.** `ZipFile` and `XlsxReader` read the .xlsx directly with zlib (PHP's
  zip extension is not on, and no dependency manager was added); `SarraceniaSheet` knows the
  columns and refuses a sheet whose headings differ; `SheetRowMapper` holds the mapping;
  `SheetImporter` writes through `PlantService`, `GrowerCopyService` and `ReportService`,
  one transaction a row.
- **The mapping:** a row becomes a plant with no recorded parents, a record in the holder's
  collection (source as a typed name, date received) and one private note holding what has no
  field: count, type, Pure / SH / CH, locale or genetics, species shares, traits, the notes.
  A seed row is marked as grown from seed; no cross, Seed Cross or Growout is made. An unsure
  type is treated as a division and listed.
- **`TestEnvironment::refusalToWrite()`**: why a tool that may only write to the test copy
  may not run.
- **Run:** 100 rows with seed `20261209` into a test copy made new for the job (the earlier
  copy was already gone): 61 divisions, 33 seed, 6 unsure; 11 rows needed a judgement.
- **The test site is left ON ("beside")** so the rows can be looked at; "off" would delete them.

## 2026-12-08 — Phase 9: the by-role check of the public pages

The pages were tried on the test site as visitor, two Growers, Moderator and Admin, which the
closing review had not done. No leak found; finding 1 of the review confirmed (an Admin sees
it too); stopped at the usage limit with a list of what was not tried. Nothing but documents
changed. The report: `docs/agent-reports/2026-12-08-P9-by-role-check.md`.

## 2026-12-08 — Phase 9 step 8: the closing review

The review of Phase 9 (`PHASE9_PLAN.md` step 8), done before the owner's walk-through (D152).
**No code, CSS, test or migration was changed**, as the plan's line for the step says; 853
tests pass, as before. The report: `docs/agent-reports/2026-12-08-P9-review.md`.

- **No way round a rule was found** in what was read: who is listed, what is counted and
  what is listed on the Growers pages come from the same pieces of SQL; a holding that hides
  its name is in no number, list or link; descriptions hold only public facts.
- **Found, not mended:** a grower's page shows the grower and Moderators the private photos
  inside a public report, though D153 point 1 says the page is the same for everyone (not a
  leak; wording or behaviour, for the owner); `var(--radius)` is never set in `site.css`;
  three repository methods are used by tests only; eight files are past the 400-line aim.
- **Not done:** the pages were not tried on the test site as each role (usage); the new
  templates, the phone CSS, the scripts and the tests were not read. The report says exactly
  what was read.
- **Documents:** `HOSTING_CHECKLIST.md` section 2.13 gained the new public pages and a point
  on caching and compressing the stylesheet and scripts (D158 point 5).

## 2026-12-08 — Phase 9 step 6: the speed check

The eighth step of `PHASE9_PLAN.md` (D149 choice 18: each new page under 200 ms on the large
test data, and no page already measured slower; the points the plan left open are D158, for
the owner to confirm). A measuring step: one small mend, one addition to a tool, no
migration, the database not touched. Backups of the site folder
`2026-12-08_phase9-step6-before` and `-done`. 853 tests pass (1 new). The figures are in
`docs/agent-reports/2026-12-08-P9-speed.md`.

- **Measured** on the test site with the large test data, as a visitor and as a Grower, a
  Moderator and an Admin: about seventy pages and views, each seven times. All build in under
  200 ms but one: a grower's own page for a member with 15,000 photos (450 ms).
- **A grower's page counts once.** The page counted the member's reports and photos for the
  numbers at its top and again for each section's "Showing N of M". `GrowerController::show()`
  now hands the member's own numbers to `ReportReader::latestUnderNameOf()` and
  `PhotoReader::topUnderNameOf()` (a new `$total` argument each), as "Records added" and
  "Plants held" already did. `ReportRepository::countUnderNameOf()` and
  `PhotoRepository::countUnderNameOf()` are removed; nothing called them any more. For that
  member 450 ms became 295 ms; nothing a visitor sees changed.
- **Tests (`tests/Growers/GrowerPageTest.php`):** a long list of photos says "Showing 24 of
  26", the member's number, and leaves out a photo of a holding that hides its name; the
  test that the lists and the numbers agree now gives each list the member's number.
- **`tools/seed-test-data.php --size=large` makes a "big copy":** the big collector's first
  copy gets 30 reports and 60 photos of its own (`BIG_COPY_REPORTS`, `BIG_COPY_PHOTOS`), its
  holder's name shown, and the tool prints its address. The totals are as before.
- **Looked at and left as it is:** which scripts each page loads (the 3.2 MB photo converter
  is fetched only when an iPhone photo is chosen); the caching and compression of the
  stylesheet and scripts (a server matter, for the hosting checklist); the size of Admin >
  Users (1.1 MB with 306 accounts, no paging).

## 2026-12-08 — Phase 9 step 5: accessibility

The seventh step of `PHASE9_PLAN.md` (D149 choices 15 and 16: WCAG 2.2 level AA in both
themes, checked by a written checklist and a contrast test; the points the plan left open are
D157, for the owner to confirm). Templates, CSS, one small script and one method; no
migration, the database was not touched. Backups of the site folder
`2026-12-08_phase9-step5-before` and `-done`. 852 tests pass (13 new).

- **The layout (`templates/layout/base.php`):** a "Skip to content" link, the first stop of
  the Tab key, which moves the focus to `<main id="main">`; a message that is an error is
  `role="alert"`, the others stay `role="status"`.
- **`site.css`:** one focus outline for every control (`:focus-visible`, section 2), in the
  header's text colour on the header; the skip link (section 3); a "less motion" rule; the
  site name in the header no longer takes the page's link colour under the mouse.
- **Colours.** The light theme passed as it was. The dark theme failed in four places (a link
  on a card 3.8 to 1; white on a filled button 4.1, under the mouse 2.9, on the "delete"
  button 2.4), because `--color-accent` was both link text and the fill behind white text.
  It is now the fill only; link text is the new `--color-link` and `--color-link-hover`.
  Also new: `--color-focus`, `--color-field-border` (a field's edge was 1.3 to 1.6 to 1 in
  both themes; now at least 3.6) and `--color-danger-text`. The dark theme's `--stage-5`
  follows the accent. The numbers are in the report.
- **"Show more" (`partials/show-more.php`):** each link has an `aria-label` that ends with
  what its section holds, "Show 10 more photos": the section's name with spaces, or the
  template's own word (`'what' => 'relatives'` for the family photos).
- **Wide tables (`public/assets/js/table-scroll.js`, new):** a `.table-scroll` that is
  scrolling becomes a stop for the Tab key, named "Table, scrolls sideways", so the arrow
  keys scroll it; a table that fits is left alone.
- **`Core\Flash::info()`** and `.flash--info`: a plain message. "Nothing was changed" and
  "That setting was at its default already" on the settings page use it; they were in the
  warning colour.
- **`partials/form-field.php`:** the error under a field is tied to the field
  (`aria-describedby`), as its hint already was.
- **A plant's page:** the first card has a hidden `<h2>` "Details"; its sub-heading "Parent
  plant records" was an `<h3>` straight after the `<h1>`.
- **Tests:** `tests/Pages/ThemeContrastTest.php` (5) reads both themes from `site.css` and
  works out the contrast of each pair of colours used together; it also fails when a colour
  is written out below section 1. `tests/Pages/AccessibilityTest.php` (8) draws about fifty
  pages for a visitor, a grower, a Moderator and an Admin and checks the skip link, one
  `<main>`, one `<h1>`, the heading order, `alt` on pictures, a label on every field, a name
  on every link and button, no `id` twice; and the "Show more" names, the kinds of message
  and a field's hint and error. Three assertions of `SettingsPageTest` now expect `info`.
- **Checked** on the test site (a copy of the real data) in the built-in browser: by keyboard
  and eye, the skip link, the phone menu, signing out and in, the outline in both themes;
  measured on 61 pages at 1280 px and 375 px in both themes, every control's focus outline
  and every text's contrast. **Not checked:** a screen reader (none available), 200% zoom,
  "Show more" in the browser, Safari, a real phone. The checklist and what is left open:
  `docs/agent-reports/2026-12-08-P9-accessibility.md` and the new `docs/ACCESSIBILITY.md`.

## 2026-12-08 — Phase 9 step 4b: "Show more" on losses and on a copy's page

The sixth step of `PHASE9_PLAN.md` (D149 choices 12 and 14; the points the plan left open are
D156, for the owner to confirm). No migration; the database was not touched. Backups of the
site folder `2026-12-08_phase9-step4b-before` and `-done`. 839 tests pass (13 new).

- **A Growout's page, "Losses":** the latest 10 entries, then "Show 10 more" with "Showing 10
  of 60." beside it, in the way of D128 (`?losses=2`, the page comes back to the section).
  **The order changed: latest date first** (it was earliest first). Struck-out entries are
  listed and counted as before; "Lost" and "Alive now" still count every entry.
  `GrowoutRepository::latestLosses()` and `countLosses()`; the constant
  `GrowoutController::LOSSES_SHOWN`. `losses()` stays for the sums of `GrowoutService`.
- **A grower copy's page (`/copies/<number>`):** the latest 10 notes and grow reports and the
  first 24 photos, each with "Show more"; the order of both is as it was. What a viewer may
  not see is left out in SQL before the cut, so no batch holds it and the count does not
  give it away. `ReportReader::latestForCopy()`, `ReportRepository::latestForCopy()` and
  `countForCopy()`; `PhotoReader::topOfCopy()`, which shares a private `topOfSubject()` with
  `topOfGrowout()`. No second mechanism: `Core\ShowMore` and `partials/show-more.php` as they were.
- **Tests:** `tests/Crosses/GrowoutLossesSectionTest.php` (7) and
  `tests/Collections/CopyPageSectionsTest.php` (6): the first batch, the count, the next
  batch and the last, the order, that each section keeps the other as it is, and that a
  visitor or another grower is never given a private report, a draft or a private photo in
  any batch, while the holder and a Moderator are given, and counted, what they may see.
- **Seen in a browser** on the test site with the large test data, signed out, at desktop
  width and 375 px: the big Growout's losses followed to the end (10, 20 ... 60 of 60) and a
  copy's photos (24, 48, 56 of 56) and reports (10, 20, 30, 34 of 34); no page scrolled
  sideways. The large test data has no copy with more than 14 photos or 12 reports, so 55
  photos and 23 reports were moved onto one copy in the test copy for the look.

## 2026-12-08 — Phase 9 step 4a: the phone layout of tables and photos

The fifth step of `PHASE9_PLAN.md` (D149 choices 9, 10, 11 and 13; the points the plan left
open are D155, for the owner to confirm). CSS, one template sentence and one table cell; no
migration, the database was not touched. Backups of the site folder
`2026-12-08_phase9-step4a-before` and `-done`. 826 tests pass (none new; three assertions
added to `tests/Plants/PlantPageSectionsTest.php`).

- **Tables on a phone (up to 700 px).** A cell keeps the width of its own text, up to 16 em,
  and the table scrolls sideways in its box; before, every column was squeezed to a word a
  line first. One rule in `site.css` for every table in a `.table-scroll`. On the large test
  data at 375 px the big Growout's two tables went from 7,066 and 8,476 px tall to 2,145 and
  3,630; a row of the Losses table from 5 lines to one or two. No further table stacks.
- **Photos on a phone (up to 500 px)** are two to a row, in every photo strip.
- **A little more room on a phone:** the page's edge is 12 px and a card's 16 px up to 500 px.
- **`/crosses`:** a name in "Added by" stays on one line.
- **A plant's page, "Collections":** the three numbers are one sentence, "Held in 200
  collections; 169 show their name (20 listed here)." (D155 point 6 for the other cases).
- **A fault mended:** at 375 px the big Growout's page, Admin > Users and the change log
  scrolled sideways as whole pages, because a hidden label in a far column of a table lay
  outside the scrolling box. `.table-scroll` is now `position: relative`, which keeps such a
  label inside the box.
- **Seen on the test site with the large data**, at 375 px and at desktop width (1280 px), as
  Admin, as a Grower and signed out: no page scrolls sideways as a whole. The list of pages is
  in `handoff.md`.

## 2026-12-08 — Phase 9 step 3: About, page descriptions and link previews

The fourth step of `PHASE9_PLAN.md` (D149 choices 8 and 17; the points the plan left open are
D154, for the owner to confirm). No migration; the database was not touched. Backups of the site
folder `2026-12-08_phase9-step3-before` and `-done`. 826 tests pass (19 new,
`tests/Pages/PageMetaTest.php` and `tests/Pages/AboutPageTest.php`).

- **About is filled out.** The three cards it had, and four new ones: **How a plant moves up**
  (Candidate and Select by the grower; a request for Cultivar and who decides it; the three
  guidelines; Registered Cultivar and who approves it; requests are open; placing by a Moderator
  or Admin; ICPS), **How to join**, **What is public and what is private**, and **Who runs the
  registry**. The numbers it quotes (the guidelines, the approval rule, whether a new account
  waits) are read from the settings, so a change on Admin > Settings shows on About.
- **"Who runs the registry" waits for the owner's own words.** They go in one file,
  `templates/pages/about-who-runs.php`, lines 17 to 19; until then it holds one plain sentence
  saying the names and a contact will be added.
- **Every public page has a description and link-preview tags**: Home, About, `/crosses`, a
  Directional Cross, a Seed Cross, a Growout, `/plants`, a plant, `/growers` and a grower's page.
  A record's sentence gives its ID, parents, name and stage; a plant's preview shows its main
  photo and Home's shows the featured plant's, both always photos every visitor may see.
- **Every other page asks not to be indexed** (`<meta name="robots" content="noindex">`) and
  describes nothing: sign-in, register, account, My collection, requests, reviews, admin, every
  form, and every refusal, "not found" included. That is the default, so a new page is closed
  until its controller opens it.
- **A new setting in the config file, `app.public_url`** (the site's address on the internet,
  e.g. `https://registry.example.org`; empty on this PC). A preview's address and picture are
  written only when it is set; `HOSTING_CHECKLIST.md` step 2.5 says to set it.
- **The footer of every page links to About.**
- **Code.** New: `Core\PageMeta` (closed, or open with a sentence and a picture) and
  `templates/layout/meta.php`, the one place the tags are written. `Controller::render()` and
  `View::page()` take a `PageMeta`; `View::absoluteUrl()` gives a full address. The ten public
  pages hand `render()` a `PageMeta::open(...)`.

## 2026-12-08 — Phase 9 step 2b: a grower's own page

The third step of `PHASE9_PLAN.md` (D149 choice 6; the points the plan left open are D153, for
the owner to confirm). One migration, `0035` (indexes only; see the last point). Backups of the site folder
`2026-12-08_phase9-step2b-before` and `-done`. 807 tests pass (18 new, `tests/Growers/GrowerPageTest.php`).

- **`/growers/<number>`**, open to everyone and the same for everyone: the grower's name, the
  growing zone and where they grow (only when they show it), the month they joined, their four
  numbers, and then what the numbers count: **Records added** (crosses, Seed Crosses, Growouts
  and plant records, newest first), **Plants held** (with their name shown), **Notes and grow
  reports** and **Photos**. Each section shows its first rows and "Show more" (D128); an empty
  section is left out. Never the email, a holding that hides its name, or a private, draft or
  struck-out report or a private or removed photo.
- **"Not found" for anyone who is not on the Growers list** (an unknown number, a blocked,
  waiting or declined account, the listing switched off, nothing public), with the same words
  each time and for every viewer.
- **Names link to the page**, for a listed grower only: each row of `/growers`, "Added by",
  "Made by", "Grower" and "Held by" on record pages and lists, and the author of each report
  and photo (the full list is D153 point 8). A name on a holding that hides it never links.
- **Code.** `Growers\GrowerReader` gained `find()`, `recordsAdded()` and `plantsHeld()`;
  `GrowerRepository` gained `find()`, `isListed()` and `addedBy()`. New: `Growers\AddedRecord`
  and `AddedKind` (a line of "Records added"), `Growers\GrowerLinks` and the partial
  `partials/grower-name` (a name that links when its member is listed), `templates/growers/show.php`.
  `ReportReader::latestUnderNameOf()` and `PhotoReader::topUnderNameOf()` list a member's public
  reports and photos. `partials/report-list` can say what each report is about (`linkSubject`).
- **One rule for each number and its list.** The rules "held under the member's name", "a
  report under its author's name" and "a photo under its uploader's name" moved out of
  `GrowerRepository::PUBLIC_THINGS` into public constants of the repository that owns the table
  (`GrowerCopyRepository::HELD_UNDER_NAME`, `ReportRepository::UNDER_AUTHORS_NAME`,
  `PhotoRepository::UNDER_UPLOADERS_NAME`), and "records added" into `GrowerRepository::ADDED`.
  The Growers list counts by them and the page lists by them. What the list shows did not change.
- **Tests.** `tests/Growers/GrowersTestCase.php` now holds the helpers both Growers test files
  use (they were private to the list's test).
- **Seen** on the test site with the large test data, at desktop width and 375 px (no sideways
  scrolling). **Timed there** and found too slow at first, which the next point mended.
- **The speed mend (same day, on the owner's "Yes, mend now").** "Who is listed" was one query
  that counted every member's public things at once and so read every photo: about 300 ms with
  50,000 photos, on every page that shows a member's name. Now:
  migration `0035_add_member_indexes.sql` (indexes on `created_by` of `directional_crosses`,
  `seed_crosses`, `growouts`, `plants` and `reports`, and on `photos.uploaded_by`; tried on a
  copy of the real data, then applied to the real database); `GrowerRepository` asks one
  member at a time (`LISTED` is four `EXISTS` over `RECORDS`, `HOLDINGS`, `REPORTS` and
  `PHOTOS`; `COLUMNS` counts the same four, only for the rows a page shows); and
  `GrowerLinks` asks `isListed()` for each name instead of reading every listed member.
  `PUBLIC_THINGS` and `listedIds()` are gone. The rules and what the pages show did not change.
  On the large test data: `/growers` 0.10 s (was 0.7), a grower's page 0.03 s (was 0.7), Home,
  `/crosses` and `/plants` 0.03 to 0.05 s, a plant's page 0.10 s and a Growout's 0.06 s (were
  0.38 to 0.45). Backups `2026-12-08_phase9-step2b-speed-before` and `-speed-done`.

## 2026-12-08 — Phase 9 step 2a: the Growers list

The second step of `PHASE9_PLAN.md` (D149, choices 4, 5 and 7; the points the plan left open
are D151, for the owner to confirm). Migration `0034_add_growers_listing_switch.sql` (one
column on `users`; tried on a copy, then applied to the real database: every existing account
is listed unless it has nothing public). Backups of the site folder
`2026-12-08_phase9-step2a-before` and `-done`. 789 tests pass (16 new,
`tests/Growers/GrowersListTest.php`).

- **Growers (`/growers`), open to everyone**, with "Growers" in the menu after Plants. It
  lists the members who already have something public under their name: a record they added,
  a plant they hold with their name shown, a public report or a public photo. Never listed: a
  blocked account, one waiting for approval or declined, and a member who switched the
  listing off. In name order, 50 to a page, with a search by name.
- **A row shows** the display name, the growing zone and where they grow (both only if the
  member shows where they grow), the month they joined, and four numbers: records added,
  plants held, reports, photos. Never the email. A row is not a link yet (step 2b).
- **"List me on the Growers page"** on My account, in a card of its own, on unless the member
  turns it off. The change is written to the change log.
- **Kept private:** a holding that hides its name is not counted, and neither is a public
  report or photo about such a holding (the site shows those as by "a member").
- **Where the code is:** `Growers\GrowerReader` (paging), `Growers\GrowerRepository` (who is
  listed and the counts, in one piece of SQL), `Growers\GrowerListing` (what a row may show),
  `Growers\GrowerController`, `templates/growers/index.php`; `AccountService::setGrowersListing()`.
  `ReportRepository::SEEN_BY_ALL` is new and `PhotoRepository::SEEN_BY_ALL` is now public, so
  the list counts by the same rules as the record pages.
- **Seen in a browser** on the test site at desktop width and at 375 px (one listed member):
  the page does not scroll sideways on a phone; its table scrolls inside its box, like the
  other tables (step 4a). Not timed on the large test data (step 6).

## 2026-12-08 — Phase 9 step 1: the Home page

The first step of `PHASE9_PLAN.md` (D149, choices 1 to 3; the points the plan left open are
D150). No migration; the real database was not touched. Backups of the site folder
`2026-12-08_phase9-step1-before` and `-done`. 773 tests pass (10 new, `tests/Pages/HomePageTest.php`).

- **Home (`/`) is no longer a stub.** A visitor sees the introduction, a search box (sent to
  the plant list, so a name or any record ID works), "Register" and "Sign in", the totals
  (plants, crosses, growouts, growers), the plants at each stage as pills that link to the
  filtered plant list, a featured plant, the six newest plants that have a public photo, and
  the six newest Growouts. "Under construction" is gone.
- **A featured plant**: a plant at Select or above with a photo everyone may see, picked by
  the site, the same for everyone during one day (counted in UTC) and a different one the
  next day. The card is left out when no plant qualifies.
- **"Your registry"** for a signed-in member: plants in their collection now, their open
  requests, and for Moderators and Admins the requests waiting for review, each a link.
- **Where the code is:** `Pages\HomeReader` (the rules) and `Pages\HomeRepository` (the SQL),
  reached through `App::homeReader()`; `GrowoutRepository::newest()`; the template
  `templates/pages/home.php`; styles under "Home page" in `site.css`.
- **Not done:** the page was not looked at in a browser and not timed on the large test data
  (usage was at 86% of the 5-hour window). The real page, signed out, answered 200 in 0.03 seconds.

## 2026-12-08 — After Phase 8: the older patterns end in `\z` too

The follow-up to the two fixes below, chosen by the owner. No migration; the real database
was not touched. Backups of the site folder `2026-12-08_pattern-endings-before` and `-done`.
763 tests pass (1 new, and two tests with a new check).

- **Every pattern under `src/` that checks a whole value now starts with `\A` and ends with
  `\z`**, so a value followed by a line break is refused by the pattern itself. Twenty-two
  patterns in fifteen files: the seventeen named in the handoff, and five the first search
  missed (three built from pieces in `Crosses\GrowoutService` and `SeedCrossService`, the
  one in `Core\RecordCode`, and the pattern `Core\Router` builds for each address).
- **None was a way round a rule.** Nineteen are only ever given text that was trimmed first
  (form fields, query strings) or that the code made itself (template names, table names,
  photo file names from the database, migration file names). Three could be given a line
  break and gave a harmless answer:
  - `Core\Router`: an address such as `/plants` followed by `%0A` matched the `/plants`
    route. It is a 404 now. (On this PC Apache already refuses such an address with a 403
    before the site sees it; another host might not.)
  - `Core\Pagination::pageFrom()`: `"3\n"` was page 3; it is page 1 now, as any other text
    that is not a plain number. (The controllers trim the value first, so no address
    changed its answer.)
  - `Photos\PhotoService::isRealDay()`: a day followed by a line break was accepted. Its
    one caller passes a date the code built from a photo's own data, so nothing changed.
- **Searching by ID is as forgiving as before.** `Crosses\CrossSearch::codeIn()` allows
  white space after the number on purpose, and a line break is white space: `go-3` with a
  line break after it still finds GO-000003 (a new check in the test says so).
- **Left as it was:** `Photos\ImageResizer.php:201` reads the first ten characters of a
  camera's date and time, so it has no ending to tighten. In an address with a code
  (`/plants/SARR-000001` followed by `%0A`) the line break is still carried to
  `RecordCode::parse()`, which trims it, as it always did.

## 2026-12-08 — Phase 8: two small fixes from the review

Findings 1 and 2 of `docs/agent-reports/2026-12-08-P8-review.md`, at the owner's request.
No migration. Backups of the site folder `2026-12-08_p8-review-fixes-before` and `-done`.
762 tests pass (2 new, and one test with a new check; all three failed before the change).

- **A name or number followed by a line break is refused by the pattern itself.** A backup's
  name is now checked in one place, `Backups\BackupService::isName()`, whose pattern ends in
  `\z` (in PHP, `$` also matches just before a final line break). The number in
  `/history/<kind>/<number>` is checked the same way: `/history/plant/999` followed by a
  line break answered 200 before and answers 404 now.
- **An account that waits for approval or was declined cannot be given a role or blocked**
  (`Users\UserAdminService::requireApproved()`). The Users page never offered either, but a
  hand-made request could make a waiting account a Moderator or Admin, to be let in as one
  by a later approval. The Admin approves it first.

## 2026-12-08 — Phase 8 step 6: the restore runbook, a rehearsal and the review (D141)

The last step of Phase 8, which is now built. No code of the site was changed; no
migration. Backups of the site folder `2026-12-08_phase8-step6-before` and `-done`.
760 tests pass (as before).

- **The rehearsal.** A fresh backup (`2026-12-08_165449`) was made and verified, then
  restored into a scratch folder outside the site
  (`C:\xampp\Sarr_Select_Reg_backups\2026-12-08_restore-rehearsal`) and served there with
  PHP's own web server. The home page, the plant list, a plant's page, a photo and the style
  sheet answered 200, and all 24 tables held the rows the backup's manifest names (71). The
  real database and photos were not touched; the server was stopped afterwards.
- **`docs/RESTORE_RUNBOOK.md`** (new): when to restore, what a restore does not bring back,
  choosing and verifying a backup, the seven steps on this PC with the commands, the
  differences on a host, what to check afterwards, and the dated note of the rehearsal with
  what was not rehearsed.
- **Docs:** `README.md` (the runbook replaces "restoring is by hand for now"; a new section
  on what an Admin does on the site: Users, Settings, Change log, Backups),
  `HOSTING_CHECKLIST.md` (item 1.12 and the off-site backup row of section 3: the tool and
  the runbook exist; the copy off the host, a schedule and a rehearsal on the host do not),
  `PHASE8_PLAN.md` and `agent-backlog.md` (Phase 8 built).
- **The review of the phase:** `docs/agent-reports/2026-12-08-P8-review.md`. No way round a
  rule was found. Nothing was changed in the code; four small things and eight "as built"
  points are listed there for the owner.

## 2026-12-08 — Phase 8 step 5b: Admin approval of new accounts (D141, D147, D148)

An Admin can be asked to let each new account in. **Off by default** (D147): until an Admin
switches it on, registering works exactly as before. Migration `0033` (one column on
`users`; tried on a copy, then applied to the real database: every existing account is
approved). Backups of the site folder `2026-12-08_phase8-step5b-before` and `-done`.
760 tests pass (749 before).

- **Admin > Settings: "New accounts wait for an Admin's approval"**, Yes or No, default No
  (`accounts.approve_new` in `config/config.php`; the seventh setting on the page).
- **With Yes:** someone who registers is not signed in. They see "Your account is waiting
  for approval", which says no email is sent and to try signing in later. Until an Admin
  approves, the sign-in page says the account is waiting, and only to someone who typed its
  password, so a stranger learns nothing. The registration form says beforehand that an
  Admin looks at each new account.
- **Admin > Users: "Waiting for approval"** at the top, the oldest first, with when each
  registered and **Approve** and **Decline**. The admin menu shows "Users (2)" and the Admin
  home says how many wait.
- **Decline** keeps the account, as declined: it cannot sign in and its email address cannot
  register again. A "Declined" list on the same page offers "Approve after all".
- **Never waiting:** accounts that existed before, and accounts made with
  `tools\create-user.php`. Switching the setting back to No lets later registrations
  straight in; accounts already waiting still wait for a decision, and the page says so.
- **Also:** a waiting or declined account is not offered a role, a block or a temporary
  password on the page (a temporary password is refused: approve it first), counts as signed
  out everywhere, and is not offered as the source of a copy. Each approval and decline is
  written to the change log; a registration that waits is noted there. The Users page now
  has the admin menu, which it lacked.

## 2026-12-08 — Phase 8 step 5a: a temporary password from the Users page (D141, D146)

A member who has forgotten their password can be let back in by an Admin. Migration `0032`
(two columns on `users`; tried on a copy, then applied to the real database). Backups of the
site folder `2026-12-08_phase8-step5a-before` and `-done`. 749 tests pass (738 before).

- **Admin > Users: "Temporary password…" in each row** but the Admin's own. The site makes
  the password and shows it **once**, on the page that follows, for the Admin to pass on
  outside the site. Only its hash is kept; no email is sent.
- **For the member:** the old password stops working, every browser they were signed in on
  is signed out, and when they sign in with the temporary password the only page that opens
  is **"Choose a new password"** (and Sign out) until they have saved one of their own.
- **Refused:** the Admin's own account (My account is for that) and a blocked account
  (unblock it first). Another Admin's account is allowed.
- **Change log:** one entry, "temporary password" on the member's account, by the Admin,
  never with the password. The Users page marks an account whose temporary password has not
  been replaced yet.
- **Sign-in page:** "Forgotten your password? Ask a site Admin for a temporary one."
- The choices made are D146 in `DECISIONS.md`, for the owner to confirm.

## 2026-12-08 — Phase 8 step 4: the settings page (D141, D145)

An Admin can now change six settings from the site instead of in a file. No migration (the
table `settings` of migration `0001` is used as it is). Backups of the site folder
`2026-12-08_phase8-step4-before` and `-done`. 738 tests pass (709 before).

- **`/admin/settings`, Admins only**, with exactly the settings the owner chose (D141): the
  **site name**; the three **guidelines for a Cultivar** (collections, growers with a public
  grow report, public photos); and the **Registered Cultivar approval rule** (one or two
  Moderators; whether an Admin can approve alone). Everything else (the secret, debug, the
  environment, the proxy, paths, the database, how many backups are kept) stays in the files.
- **One "Save settings" button** for the whole page. Each value is checked: a guideline is a
  whole number from 1 to 999, Moderators 1 or 2, an Admin alone Yes or No, the site name not
  empty and at most 80 characters. A refused value has its message beside its field, what was
  typed stays in the form, and nothing is saved until every value is good.
- **A change is in force at once**, on the very next page: the name in the header, footer,
  Home page and browser tab; the guidelines beside every plant's evidence; the approval rule.
- **"Back to the default"** beside each setting that has been changed returns it to the value
  in the settings files. The page shows each setting's default.
- **Change log:** each changed value is logged with the old and the new value (kind
  "Setting", for Admins only), and so is "Back to the default". Saving the same values again
  changes and logs nothing.
- **A rule changed while a request is open** (D145 point 6): nothing already done is gone
  back over. A request with its first approval keeps it and stays open; the next approval,
  from a different person, settles it under the rule then in force.
- **Where a value comes from**, the later winning: `config/config.php`, `config.local.php`,
  then what an Admin saved on the page. A stored value the setting would refuse (a row changed
  by hand) is ignored and the default is used.
- **Admin home and menu:** a "Settings" card (how many are changed from their default) and a
  link in the Admin menu.
- **Code:** new `src/Settings/`: `Setting` (the list: label, help, kind, limits, the number
  each is logged under), `SettingKind`, `Settings` (`App::settings()`, the one place a value
  is asked for), `SettingsRepository` (the only SQL on the table), `SettingsAdminService`
  (`App::settingsAdminService()`: the Admin check, the checks, the log), `InvalidSetting`,
  `SettingsAdminController`; `templates/admin/settings.php`. `App` now gives the evidence
  guidelines, `Stages\ApprovalRule` and the site name their values from `Settings`;
  `EvidenceService::DEFAULT_CULTIVAR_GUIDELINES` is gone (the built-in values are in
  `Setting::builtIn()`). `Audit\LoggedKind` has a `Setting` case. One small CSS class
  (`setting-default`).
- **Tests:** `tests/Settings/SettingTest.php` (7: the list and its numbers, every check, a
  config value brought inside the limits) and `tests/Settings/SettingsPageTest.php` (22:
  visitor, Grower, Moderator and Admin on all three addresses and on the service; each
  setting saved and read back where it is used; the open-request cases; every refusal; the log
  entries; back to the default; the three sources in order; and two that read the source:
  nothing under `src/` or `templates/` asks the config for one of these settings, and only
  `src/Settings/` touches the table).
- **Seen on the test site** at desktop width and at 375 px (no sideways scrolling): a value
  saved, put back to its default, and both entries in the change log. No setting was changed
  on the real site, whose `settings` table is still empty.

## 2026-12-08 — Phase 8 step 3: the Backups page (D141, D144)

An Admin can now make, see and check backups from the site, without the command line. No
migration. Backups of the site folder `2026-12-08_phase8-step3-before` and `-done`.
709 tests pass (694 before).

- **`/admin/backups`, Admins only:** every backup, newest first: when it was made (the
  viewer's time zone) and its folder name, its size, its number of photo files and the result
  of its last check ("Verified", "FAILED: do not rely on it" with what was found, or "Not
  checked yet"). A backup whose manifest cannot be read is still listed.
- **"Back up now"** makes a backup, checks it at once and keeps the newest 14, exactly as
  `tools\backup.php make` does (the same `BackupService`). **"Verify"** beside each backup
  checks it again. Both are forms with the site's CSRF token. A refusal (no backup on the test
  copy, a name that is not a backup) is shown as its message.
- **No download, no delete, no restore** (D141): the page says where the folder is on the
  host and that the files are fetched there.
- **Change log:** a backup made from the page is logged (kind "Backup", who, verified or
  failed, size, photo files, seconds, old backups removed). One made with the command-line
  tool is not, and verifying is not (D144).
- **A long backup:** the request may run up to 10 minutes and survives a closed browser; the
  page says what to do if the host cuts it short, and points out a backup that was started
  and not finished (a folder ending `.partial`).
- **Admin home and menu:** a "Backups" card (how many are kept, when the newest was made)
  and a link in the Admin menu.
- **Code:** `Backups\BackupAdminController`, `Backups\BackupAdminService`
  (`App::backupAdminService()`: the Admin check and the log entry), `Backups\ByteSize` (a
  size in words, now also used by `tools/backup.php`), `templates/admin/backups.php`.
  `BackupService` gained `unfinished()`, `backsUpRealData()` and `folder()`; `Backup` gained
  `madeAt()`, `numberOf()` and `nameOfNumber()`; `Audit\LoggedKind` has a `Backup` case;
  history addresses accept ten digits. Four small CSS classes (`status-word--good`,
  `status-word--bad`, `table__when`, `path`).
- **Tests:** `tests/Backups/BackupPageTest.php`, 15 tests on a scratch folder: visitor,
  Grower, Moderator and Admin on all three addresses (and on the service); the empty list;
  "Back up now" with its log entry; the change log naming the backup; newest first, the
  viewer's time zone and a backup without a manifest; verify on a good and on a damaged
  backup; many problems; five bad names; a form without its token; the test copy; an
  unfinished backup; the Admin home card; that only the three addresses exist.
- **Seen on the test site** at desktop width and at 375 px: the notice and the refusal of
  "Back up now" there, "Verify" on the real backup, the Admin home card. At 375 px the folder
  path ran off the screen and a hidden label widened the page; both were mended.
- **Not done here:** `HOSTING_CHECKLIST.md` still says there is no backup tool (step 6).

## 2026-12-08 — Phase 8 step 2: the command-line backup tool (D141, D143)

The site's data (the database and the photo files) had no backup of its own; only the
copies of the whole project folder. Now a tool makes one, lists them and checks them. No
migration; the real database was only read. Backups of the site folder
`2026-12-08_phase8-step2-before` and `-done`. 694 tests pass (677 before).

- **`tools\backup.php make`:** one backup is a folder in `storage/backups/` named after the
  UTC time it was made (`2026-12-08_151341`), holding `database.sqlite` (a complete copy made
  with `VACUUM INTO`, safe while the site is in use), `photos/` (every file of the photo
  folder), `manifest.json` (when it was made, the last migration applied, the number of rows
  in each table, the size and SHA-256 fingerprint of each file) and `verify.json` (the result
  of the last verify). It is built in a folder ending `.partial` and renamed when complete.
- **`tools\backup.php verify [name]`** (the newest when no name is given): every file against
  the manifest (missing, changed, or not listed), SQLite's `PRAGMA integrity_check` and
  `PRAGMA foreign_key_check` on the copy, and the row count of each table against the
  manifest. Each problem is one plain sentence; the tool ends with code 1 when there is one.
- **`tools\backup.php list`:** every backup, newest first, with its size, number of photo
  files and last verify result.
- **The newest 14 are kept:** a new setting, `backups.keep` in `config/config.php` (0 keeps
  them all). Every new backup is verified at once, and older ones are removed only when it
  verified.
- **No backup while the site is on the test copy** (D143): the tool refuses and says how to
  go on. Listing and verifying still work.
- **Code:** new `src/Backups/`: `BackupService` (`App::backupService()`; make, all, newest,
  find, verify), `BackupVerifier` (the checks), `BackupManifest`, `SnapshotDatabase` (a
  read-only connection: copy, row counts, the two checks), `Backup` and `BackupRun` (what a
  list and a "make" give back) and `BackupException` (a refusal with a message to show).
  `tools/backup.php` only reads the command and prints.
- **Tests:** `tests/Backups/BackupServiceTest.php`, 17 tests on a scratch folder and a small
  database built there: a backup is made and verifies; a changed photo, one changed without
  changing size, a missing file, an added file, a missing manifest, a damaged database (also
  when its fingerprint matches), a wrong row count and a broken link each fail with their
  message; the keep rule, keep 0, and nothing removed when the new backup fails; refusals.
- **One real backup made and verified:** `2026-12-08_151341`, 4.8 MB (database 304 KB, 20
  photo files), 69 rows in 24 tables, 0.1 seconds to copy and verify. The real database
  file was the same before and after (same SHA-256).

## 2026-12-08 — Phase 8 step 1: the change-log browser (D141, D142)

Every service has written to the change log since Phase 1, and no page showed it. Now two do.
No migration; the real database was not touched. Backups `2026-12-08_phase8-step1-before`
and `-done`. 677 tests pass (662 before).

- **`/admin/change-log`, Admins only:** every entry, newest first, 50 a page. Filters for
  the member (or "command-line tool"), the kind of record, the action and a range of days
  (days in the viewer's time zone, both included). Each row: when (the viewer's time zone),
  who, the action, the record with a link to its page where it has one and a link to its
  history, the field, the old and new value, the note. A card on the Admin home (with the
  number of entries) and "Change log" in the Admin menu.
- **`/history/<kind>/<number>`, Moderators and Admins:** every change to one record, paged
  the same way. The history of a member account, a custom field, a dropdown list or a list
  choice is for Admins only. A "History of changes" link at the foot of the page of a plant,
  Directional Cross, Seed Cross, Growout, grower copy, request and photo, shown only to
  those who may open it, and "History" under each name on the Users page.
- **Code:** new in `src/Audit/`: `ChangeLogReader` (`App::changeLogReader()`),
  `ChangeLogRepository` (the SQL), `ChangeLogFilter`, `ChangeLogEntry`, `LoggedKind` (the 13
  kinds of record the services log: name, page, history page, who may read) and
  `ChangeLogController`. `ChangeLog` is the writer only; its unused `forEntity()` is gone
  (five tests that read the log through it now use the repository).
  `Core\LocalTime::startOfDayUtc()` and a public `App::localTime()` for the date filter.
  Templates `audit/change-log`, `audit/history`, partials `change-log-table` and
  `history-link`; a few lines of CSS (`.filter-form`, `.change-log__…`, `.history-link`).
- **No index added.** Measured on a scratch database of 200,000 entries: the filters by
  member and by record use the two indexes of migration `0003`; the others read the table
  newest first; the slowest list took 32 ms and the list of actions 81 ms (D142, point 8).
- **Tests:** `tests/Audit/ChangeLogPagesTest.php` (who may open what as visitor, Grower,
  Moderator and Admin; each filter alone and together; the days in two time zones; paging
  and that page links keep the filter; the links to records, a deleted field, an unknown
  kind, values shown as text; the links on record pages, the card and the menu),
  `tests/Audit/LoggedKindTest.php` (every kind the services log is known, read from
  `src/`), one more in `LocalTimeTest`. The route `/admin/change-log` is also covered by
  `AdminRoutesAccessTest`.
- **Looked at on the test site** as Moderator and Admin, at desktop width and 375 px: the
  table scrolls sideways inside its box on a phone, the page itself does not. Test site
  stopped, test copy off; the real site answers 200 on `/`, `/plants` and `/sign-in`.

## 2026-12-07 — Hosting checklist drafted (evening job 8, items 4.5 and 4.8)

A document only: no code, settings, tests or migration changed, and the real database was
not touched. Backup `2026-12-07_evening-job8-done` (before: `2026-12-07_evening-job7-done`).
This was the last job of the evening plan.

- **New `docs/HOSTING_CHECKLIST.md`**, a draft for the owner to review, in four parts:
  what a host must offer and how to check each point (PHP, the extensions the code really
  uses, the web root or Apache with `mod_rewrite`, a command line, a writable `storage/`,
  HTTPS, upload limits, backups); the steps before launch in order (what to upload and what
  never to upload, the host's own `config.local.php` written out in full, permissions,
  migrations, the first Admin, the addresses that must not be reachable, the security
  headers and cookie, uploads, the error log); what is not built yet and must be decided
  before a public launch (password recovery 4.1, off-site backups 4.6, new-member
  safeguards 5.5, and others); and a list of what could not be checked on this PC.
- **Checked while writing:** eleven private addresses asked of the real site on this PC all
  answered 403 or 404. `fileinfo`, listed in `README.md` under Requirements, is not called
  anywhere in `src/` (left in the README; the checklist says so). The site does not
  redirect `http://` to `https://` itself; the checklist tells the owner to switch that on
  at the host.
- `docs/README.md`: "Hosting" and the "Start here" table point to the checklist.

## 2026-12-07 — Trusted proxy setting (evening job 7, item 4.2, D140)

Some hosts put a proxy or load balancer in front of the site. PHP then sees the proxy's
address for every visitor (so one person's wrong passwords would lock everyone out) and
plain HTTP even when the visitor uses HTTPS. A new setting lets such a host name its proxy;
it is off by default, so nothing changes on this PC. No migration; the real database and
`config\config.local.php` were not touched. 662 tests (24 new). Backups
`2026-12-07_evening-job7-before` and `2026-12-07_evening-job7-done`.

- **New setting `proxy.trusted_addresses`** in `config/config.php`: a list of IP addresses
  or ranges (`'10.0.0.0/8'`), empty by default. `config/config.local.example.php` says when
  a host needs it and what to write.
- **New `Core\ClientConnection`**: the one place that decides the visitor's address and
  whether the visitor is on HTTPS. Only when the request came straight from a listed
  address does it read `X-Forwarded-For` and `X-Forwarded-Proto`; otherwise, and with the
  list empty, the headers are ignored completely, as before. A header that makes no sense
  is ignored too, never an error. In a chain it takes the first address from the right that
  is not a listed proxy, so an address a visitor types into the header is not believed.
- **Everything asks that place**, through `App::connection()`: `Request::fromGlobals()` is
  now given the address (the rate limiter and the photo-view counter read it from
  `Request::clientIp()` as before); `Session` is given the Secure flag for its cookie;
  `Response::send()` is given whether to add `Strict-Transport-Security`. `Request`,
  `Session` and `Response` no longer read `$_SERVER['REMOTE_ADDR']` or `$_SERVER['HTTPS']`.
- New `tests/Core/ClientConnectionTest.php`: the setting off; a trusted sender (address and
  scheme, ranges, IPv6, chains, a faked first entry); an untrusted sender; malformed
  headers and malformed settings; the read from `$_SERVER` and the config; the
  `Strict-Transport-Security` decision; and a check that no other file under `src/` reads
  the address or the scheme for itself.
- Checked on the real site, signed out: `/`, `/plants` and `/sign-in` answer 200 when sent
  faked `X-Forwarded-For` and `X-Forwarded-Proto: https` headers, and the answer carries no
  `Strict-Transport-Security` and a session cookie without Secure (the headers are ignored).
  Not tried behind a real proxy: there is none on this PC.

## 2026-12-07 — A plant is the offspring of a parent through its cross too (evening job 6, D136)

A plant's page listed as its offspring only the plants that name it as a parent on their own
record. A plant picked out of a Growout of a Directional Cross that has it linked as pod or
pollen parent was missed, in "Used as a parent" and in the Family strip. Both now list them.
No migration; the real database was not touched. 638 tests (7 new). Backups
`2026-12-07_evening-job6-before` and `2026-12-07_evening-job6-done`.

- **`Plants\PlantRepository`**: the constant `OFFSPRING_IDS` is the one piece of SQL that
  says who a plant's offspring are: three parts joined with `UNION` (own pod link, own pollen
  link, the plants of a cross with either link), so a plant linked two ways, or through a
  self-pollinated cross (D98), comes out once, and each part starts from an index. Three
  methods use it and leave removed plants out: `offspringOf()` (the list, with a limit),
  `countOffspringOf()` (the number beside "Show more") and `offspringIdsOf()` (ids only, for
  the Family strip; it replaces `idsWithParentPlant()`).
- `withParentPlant()` of the plant repository is now **`withOwnParentLink()`**, used only by
  a merge, which moves a plant's own links (removed plants included); `countWithParentPlant()`
  of the plant repository is gone. The cross repository's methods of those names are unchanged.
- **`Plant::parentRoleOf()`** gives the words beside each offspring ("pod parent", "pollen
  parent", "both parents", "self-pollinated"); the template had this written out, for own
  links only.
- `templates/plants/show.php`: a plant that comes through a cross says so, with a link:
  "(pod parent, through DC-000001)". The list keeps its 20 rows and "Show more" (D128).
- `Plants\PlantFamily`: "offspring" now reads `offspringIdsOf()`; nothing else changed (12 a
  batch, only relatives with a photo everyone may see, D130).
- New `tests/Plants/OffspringThroughCrossTest.php`: through the cross as pod parent and as
  pollen parent, a plant linked both ways listed once, the offspring of a selfing, a removed
  plant neither shown nor counted, "Show more", and the Family strip. Before the change the
  seven failed (the strip gave one plant of three).
- Seen on the test site with 23 seedlings added to the test copy: the first 20 and "Show 3
  more" at desktop width, all 23 at 375 px, no sideways scroll. Test site stopped, test copy off.

## 2026-12-07 — The photo and report services split into service and reader (evening job 5)

No change to what the site does: the methods moved as they were, so no message, order of
checks, query or transaction changed, and no template's output. 631 tests, the same count,
with no assertion changed. No migration; the real database was not touched. Backups
`2026-12-07_evening-job5-before` and `2026-12-07_evening-job5-done`. Done the way
`StageRequestReader` was made from `StageRequestService` earlier the same day.

- **`Photos\PhotoService`: 961 lines → 602.** It keeps the actions that change something
  (`upload()`, `update()`, `remove()`, `frame()`, `rebuildThumbnails()`, `setVote()`,
  `recordView()`, `pinMain()`), the checks of what was typed and uploaded, the two guards
  that refuse with a message (`guardAddable()`, `guardChangeable()`), `toFormInput()` and
  `isRealDay()`. What only reads moved to the new **`Photos\PhotoReader`** (417 lines,
  `App::photoReader()`): `canSee()`, `canChange()`, `canVote()`, `canAddTo()`,
  `canPinMain()`, `canPinAsMain()`, `canStandFor()` (was private; public now, because
  `pinMain()` asks it), `fileFor()`, `parent()`, `visibleTo()`, `withReportPhotos()`, the
  five `topOf…()` lists, `publicCountOfPlant()`, `mainOfPlant()`, `mainOfPlants()`,
  `topOfDirectionalCrosses()`, the static rules `order()` and `mainAmong()`, and the
  constant `TOP`. The service is given the reader and asks it inside its transactions; it
  no longer takes the Growout and report repositories or `ReportService` (eight constructor
  arguments, eleven before).
- **`Reports\ReportService`: 553 lines → 438.** It keeps `addToCopy()`, `addToGrowout()`,
  `update()`, `changeKind()`, `strike()`, the three guards (`guardWritableCopy()`,
  `guardWritableGrowout()`, `guardEditable()`), the checks of what was typed and
  `toFormInput()`. What only reads moved to the new **`Reports\ReportReader`** (164 lines,
  `App::reportReader()`): `canSee()`, `canWriteOnCopy()`, `canWriteOnGrowout()`,
  `canEdit()`, `needsReason()`, `canStrike()`, `visibleTo()`, `latestForPlant()`,
  `latestForGrowout()`, and the constant `LATEST`. The service is given the reader in
  place of `GrowoutService`, which only `canWriteOnGrowout()` used.
- **One copy of each rule.** The services' guards call the readers' `can…()` methods;
  `PhotoReader::canAddTo()` asks `ReportReader` who may write on a copy, a Growout or a
  report, as `PhotoService` asked `ReportService` before.
- **Who asks which.** The controllers ask the reader for everything a page shows
  (`CollectionController`, `PlantController`, `GrowoutController`, `SeedCrossController`,
  `DirectionalCrossController`, and the showing and file-sending parts of `PhotoController`
  and `ReportController`) and the service to change something or to guard a form.
  `Plants\PlantFamily` and `Stages\EvidenceService` take the `PhotoReader` (each used one
  reading method of the service).
- **Tests:** five files changed only in which object they call (`photoReader()` or
  `reportReader()` in place of the service, `PhotoReader::order()` and `::mainAmong()`),
  their imports and comments. `tests/Reports/ReportServiceTest.php` has a second property,
  `$reader`, beside `$reports`. One assertion's message text names `PhotoReader::order()`
  now; what it compares is unchanged.
- Comments and docs that named a moved method (`PhotoRepository`, `ReportRepository`, eight
  templates, `ARCHITECTURE.md`, `DATA_MODEL.md`) name the reader.

## 2026-12-07 — Hosting safety: environment setting, tool guards, log cap (D139; evening job 4)

Items 4.3, 4.4 and 4.7 of `REVIEW_QUEUE_PLAN.md`. No migration; nothing a visitor sees has
changed, and a PC whose `config.local.php` has no new setting runs as before.

- **A new setting, `app.environment`** (`config/config.php`): `'development'` (the default)
  or `'production'`. **A public host must set `'production'` in its `config.local.php`.**
  One new class answers every question that depends on it, `src/Core/Environment.php`.
- **4.4, the site refuses to start on a public host with unsafe settings.** `bootstrap.php`
  calls `Environment::assertSafeToStart()` right after the error handler is installed. In
  production it stops (logged; the plain "Something went wrong" page, status 500; a tool
  prints the reason and exits 1) when `app.debug` is on, or when `security.secret` is not
  set, is shorter than 32 characters, or has fewer than 8 different characters. The message
  names the settings and never contains the secret. Any other word in `app.environment`
  (`'prod'`, `'live'`) stops the site too, so a typing mistake cannot pass for development.
  In production error details are never shown, whatever `app.debug` says.
- **The secret's rules are in one place**, `src/Core/SiteSecret.php`: `assertLongEnough()`
  (what `RateLimiter` and `PhotoViewCounter` each checked for themselves; same rule, same
  message) and `weakness()` (the stricter start-up rule for a public host).
- **4.3, the development tools take effect only on a development PC with `app.debug` on**
  (`Environment::allowsDevelopmentTools()`). The tests showed four gaps, each now closed:
  `Config::load()` no longer reads `test-env.local.php` or `test-site.local.php` anywhere
  else, so a file left behind on a host, or `SARRREG_TEST_SITE` set there, cannot move the
  site off its real database; `tools/test-env.php` refuses `on`, `beside` and `serve`
  (`off` and `status` always run, so a copy can be removed wherever one is found);
  `tools/seed-test-data.php` refuses; `tools/test-site-router.php` now loads the settings
  itself and answers 503 unless they really are the test copy's (before, it would have
  served the real database). The test accounts are made only by `test-env.php on|beside`,
  so they are covered by the same refusal.
- **4.7, a size cap for `storage/logs/php-errors.log`.** New `src/Core/LogFile.php`; the
  error handler calls it at the start of every request and command. Past the cap
  (`logs.max_bytes`, 5 MB; 0 means no cap) the file is renamed `php-errors.log.1`, replacing
  the one before, and the next error starts a new file: about 10 MB on disk at most.
- **`config/config.local.example.php`** has `app.environment` with a comment saying what a
  host must set.
- **Tests: 631 pass (25 new).** `tests/Core/EnvironmentTest.php` (10: the rules one by one),
  `tests/Core/LogFileTest.php` (5), and `tests/Core/DevelopmentToolsTest.php` (10), which
  runs the real `bootstrap.php`, the real tools and the real router (under PHP's own web
  server on a free port) in a scratch copy of the project set up as a public host, and as a
  PC with debug off. Two tests in `TestEnvironmentTest.php` now give their settings
  `debug` on, since the test copy needs it. The scratch copies add about 7 seconds: the
  suite takes about 45 seconds here, from 38.
- **Checked by hand:** the real site answers 200 (home and `/plants`); `beside` and `serve`
  still give a working test site at `http://localhost:8081/` with its banner; `off` after.
  The error log was not touched (347 bytes, as before).

## 2026-12-07 — Photo views counted once per visitor per day (D135, D138; evening job 3)

A photo's page used to add a view every time anyone but the uploader opened it, so one person
reloading, or a search engine's crawler, could push a photo up the lists (D73 sorts by views
after votes). Now a view is counted **once per visitor per photo per day**.

- **The rules** are in one new class, `src/Photos/PhotoViewCounter.php`: the uploader's own
  views are not counted (D73, as before); a known bot's are not (a short list of words matched
  against the browser's name, `BOT_WORDS`; no browser name at all counts as a script); anyone
  else once a day, the UTC day. A signed-in member is told by their id, a visitor by their IP
  address.
- **No address is stored.** A visitor is remembered for the day as `visitor:` + a hash of the
  address and the day made with the site secret (HMAC-SHA-256, the secret the rate limiter
  uses); a member as `member:` + their id. The day is hashed in, so one address has a
  different key each day.
- **Where it is recorded** has not moved: `PhotoController::show()` calls
  `PhotoService::recordView()` after the page is made, now passing the address and the
  browser's name; the service hands them to the counter with today's date.
  `PhotoRepository::addViewOnce()` (in place of `addView()`) inserts the row, adds one to
  `photos.view_count` only if the row was new, and deletes the rows of earlier days, in one
  transaction.
- **Database:** migration `0031_create_photo_views.sql` adds the table `photo_views`
  (`photo_id`, `visitor_key`, `view_day`, together the primary key) and an index on the day.
  Tried on a copy of the real database, then applied to it; the ten real photos and their
  counts are unchanged.
- **Old rows** are cleared as views are counted, so the table holds about a day (D138).
- **Tests:** `tests/Photos/PhotoViewTest.php`, 9 new (606 in all): a second view the same day,
  the next day, visitor and member and photo each separate, bots and ordinary browsers, the
  uploader, no address stored, a weak secret refused, old rows cleared, and the page itself
  under the same rules. `ControllerTestCase::send()` now gives every request an ordinary
  browser's name, since a request without one is taken for a script.
- Seven "as built" points are in D138 for the owner to confirm. Not looked at in a browser:
  the page did not change, and the tests open it through `App::handle()`.

## 2026-12-07 — Self-pollinated crosses (D98, D134, D137; evening job 2)

A Directional Cross can now be a **self**: the pod parent pollinated with its own pollen.

- **The form** (`templates/crosses/directional-form.php`): a "Self-pollinated" box follows the
  pod parent. Ticked, the pollen parent box is hidden (`public/assets/js/self-cross.js`) and
  whatever it held is ignored; unticking brings it back empty.
- **Shown as "<pod parent> × Self"** everywhere a cross's parents are shown: the cross page,
  `/crosses`, the Seed Cross and Growout pages and forms, the page title and the "Recorded"
  message, the plant list and the page of a plant picked from its Growouts, and "Used as a
  parent" on the pod parent's own page ("self-pollinated" in place of "both parents"). One
  method decides it: `DirectionalCross::pollenLabel()` (`Plant::pollenParent()` for a plant).
  The searches on `/crosses` and `/plants` find it as "self" ("flava x self").
- **No reciprocal:** none is matched, a Moderator cannot link one, and the cross page has no
  reciprocal row and no link or unlink controls. It has one parent to link to a plant record,
  the pod parent.
- **What is the same cross** (`DirectionalCrossService::guardAgainstDuplicate()`): one self per
  pod parent, per plant record when the pod parent is linked, so two plant records of one name
  each have their own (D134). A self never clashes with an ordinary cross, nor with "A × A"
  typed by hand, which is not turned into a self.
- **Ticking "Self" on an existing cross** removes its reciprocal link on both crosses, one made
  by hand included, each with a change-log entry noted "now a self" (D134); the pollen parent's
  plant link goes too, logged the same way. Unticking asks for a pollen parent and links a
  matching reverse cross again.
- **Database:** migration `0030_add_self_crosses.sql` adds `is_self`, makes the table again to
  drop the old UNIQUE rule, and puts two unique indexes in its place (see `DATA_MODEL.md`).
  Tried on a copy of the real database first (rows, IDs and foreign keys unchanged), then
  applied to the real database with `tools\migrate.php`.
- **Also changed:** `Plants\ParentLinkService` (a self's link, and the refusals of D137),
  `Plants\PlantRemovalService` (a merge moves a self's link; refused when both records have a
  self), `DirectionalCrossRepository` (`findSelf()`, `POLLEN_SEARCH_KEY`), `PlantRepository`,
  `Plant`, `DirectionalCrossController`, `templates/crosses/directional-show.php`,
  `templates/plants/show.php`.
- **Tests:** 19 new in `tests/Crosses/SelfCrossTest.php` (597 in all): recording and editing a
  self, the duplicate guard, the reciprocal link removed with its log entries, plant links,
  merging, and "× Self" on the cross, Seed Cross, Growout and plant pages and the two lists.
- **Seen on the test site** at desktop and phone width (375 px): the form (ticking hides the
  pollen box, unticking brings it back empty and required), a self's page, its edit form and
  `/crosses`. Nothing scrolls sideways.
- Backups `2026-12-07_evening-job2-before` and `-done`.

## 2026-12-07 — Today's pages seen in a browser; three small layout points fixed (evening job 1)

The work of D128–D130 had been checked by tests and `curl` only. It was looked at on the
test site with the large test data, at 1280 px and at 375 px (phone), as a visitor, a
Grower, a Moderator and an Admin. Nothing behaved wrongly; styles and one template changed.

**Seen, and working at both widths** (no page scrolls sideways; wide tables scroll inside
their own box):

- `/crosses`: 50 a page, "Page 1 of 100 (1–50 of 5000)", Next goes to page 2.
- Directional Cross (DC-000003): Seed Crosses 20 of 26, photos 24 of 140; "Show more" opens
  the next batch, lands on its own section and keeps the other sections' batches.
- Seed Cross (SC-002934): plants 50 of 300, photos 24 of 1,748.
- Growout (GO-000002): plants 50 of 300, its two photo sections 24 of 763 and 24 of 804,
  reports 10 of 230; each "Show more" as above.
- Plant (SARR-000003): collections 20 of 169, photos 24 of 2,476, reports 10 of 917.
- Family strip (SARR-000008): 12 of 104, then 24.
- My collection (Test Grower A): 50 a page of 1,509, pages 1 and 2.
- ICPS page at phone width, never seen there before: the Moderator's "Suggest a change" and
  the Admin's "Set the designation" both fit, with nothing cut off.

**Fixed** (the three points left from the Phase 6 review), all in `public/assets/css/site.css`:

- **Clones table on a phone.** Under 500 px each clone is a block: label, status, then its
  small forms at full width, instead of three narrow columns. New class `.table--stack`
  (section 5 of the stylesheet), used by the table in `templates/collections/show.php`; any
  other table can take it.
- **Space under date help text and radio groups.** `.form-field__group` reset every margin,
  which cancelled `.form-field`'s 14 px below a `<fieldset>`; it now resets the side margins
  only. Every date and radio group on every form gains the same space as other fields.
- **The "Strike out" button** in its fold-out, and "Save label", "Record" and the other
  buttons in `.block-form` forms, keep their own width instead of stretching across.

**Three more small faults found on the way, fixed:**

- "Approximate" in the clones table's "No longer held" form had its tick box above its text.
- An open fold-out form ran straight into the next "…" link below it (10 px added).
- "Strike out" beside the reason box of a Growout loss broke over two lines.

Seen but **not changed**, because they are choices: see "Questions from the browser look" in
`docs/handoff.md`. No PHP class, test or migration changed; 578 tests pass.

## 2026-12-07 — A gallery of 100 thumbnails measured (item 7.4); no code changed

The fourth of the four performance jobs: a measurement that ends in a question.

- A thumbnail sent by PHP takes about 9.5 ms on the test site, the same file as a plain
  file 1.4 ms. A first view of 100 is about 1 second of server work in all; a second view
  within the hour asks for nothing. No page shows more than 50 at first since D128–D130.
- Real thumbnails average 45 KB (the test ones 3.5 KB), so the download is the larger
  cost for a visitor.
- The numbers and five options, with a recommendation (leave the serving as it is; look at
  smaller thumbnail files), are in `docs/agent-reports/2026-12-07-timing.md`,
  "A gallery of 100 thumbnails". The choice is the owner's; nothing is built.

## 2026-12-07 — The main photo is chosen in the database (D131, item 7.3)

The third of the four performance jobs.

- `PhotoService::mainOfPlants()` used to load every photo of each plant that everyone may
  see (1,200 for a popular plant) and choose one in PHP. The choice is now made in SQL
  and one row comes back for each plant: `PhotoRepository::mainOfPlants()`. The same for
  the photo that stands for a cross in the list of crosses
  (`PhotoRepository::mainOfDirectionalCrosses()`). Both use one private method,
  `firstOfEach()`, which numbers each plant's or cross's photos with `ROW_NUMBER()`.
- **The order is the one the code had:** the pinned photo while everyone may see it, then
  the most votes, then the newest upload. Views play no part (see D131).
- The rule stays written in the service, as `PhotoService::mainAmong()`; its SQL form is
  `PhotoRepository::MAIN_FIRST`. `tests/Photos/MainPhotoTest.php` (7 tests) holds the two
  together: pinned, votes, ties, views, hidden photos, a plant with no photo, crosses.
- Removed, no longer used: `PhotoRepository::seenByAllOfPlants()`,
  `seenByAllOfDirectionalCrosses()`, `pinnedOfPlants()`.
- On the large test data: the main photo of the popular plant 39.5 ms to 19.1 ms (its page
  111 ms to 91 ms); five popular plants at once 205 ms to 85 ms; the photo of the big cross
  31.6 ms to 15.9 ms. Lists of ordinary plants were already quick (2.3 ms to 1.6 ms for 50).
- The existing tests pass unchanged. 578 pass.

## 2026-12-07 — The "Family" strip loads only what it shows (D130)

The second of the four performance jobs.

- The strip on a plant's page showed the main photo of **every** relative: for a plant of a
  big Growout, every sibling was loaded as a full record and all their photos read. It now
  shows the first 12 relatives that have a main photo, with "Show 12 more" and
  "Showing 12 of 104." like the other sections (`?family=2#family`).
- The rule moved out of `PlantController` into a small class, `Plants\PlantFamily`
  (`App::plantFamily()`): who is a relative and in what order (parents, same Growout,
  offspring; unchanged). It reads only ids for the whole family
  (`PlantRepository::idsForGrowout()`, `idsWithParentPlant()`), asks which of them have a
  photo everyone may see (`PhotoRepository::plantsSeenByAll()`), and loads the plant
  records (`PlantRepository::findAll()`) and main photos of the 12 it shows.
- On the large test data, as a visitor: a plant of the big Growout (SARR-000008, 299
  siblings, 104 of them with a photo) 74.2 KB and 104 thumbnails to 15.7 KB and 12; 44 ms
  to 34 ms. Other plant pages are unchanged (the popular plant has few relatives).
- Tests: `tests/Plants/PlantFamilyTest.php` (6). 571 pass.

## 2026-12-07 — "Show more" on the cross pages, and a quicker list of crosses (D129)

The first of four performance jobs done as one batch.

- **A Directional Cross's page** shows its first 20 Seed Crosses, 50 plants and 24 photos;
  **a Seed Cross's page** its first 20 Growouts, 50 plants and 24 photos. Each section has
  the same "Show 24 more" and "Showing 24 of 1,748." as a plant's page (D128), from the same
  helper and partial (`Core\ShowMore`, `partials/show-more.php`; `partials/plants-from-cross`
  now takes `more` and `moreLink`). Before, both pages listed every Seed Cross, Growout and
  plant, and loaded every photo to show 24.
- The photos are cut and counted in SQL after leaving out what the viewer may not see:
  `PhotoRepository::topOfSeedCross()`, `countOfSeedCross()`, `topOfDirectionalCross()`,
  `countOfDirectionalCross()`, and `PhotoService::topOfSeedCross()` and
  `topOfDirectionalCross()`. The plants and the short lists take a limit and have a count
  (`PlantRepository::countForSeedCross()`, `countForDirectionalCross()`,
  `SeedCrossRepository::countForDirectionalCross()`, `GrowoutRepository::countForSeedCross()`).
- **Why `/crosses` was slow.** Not the per-cross counts (0.4 ms for a page of 50): the
  first-column thumbnail. `seenByAllOfDirectionalCrosses` put its condition on the far end
  of a chain of joins, so it read all 50,000 photos (505 ms). Photos of a cross are now
  found from the cross down (`PhotoRepository::OF_GROWOUTS`, the counterpart of
  `OF_COPIES`): 8 ms.
- **Join order.** Left to itself SQLite ran those "photo ids" lists backwards, from every
  photo of a kind to its copy or Growout (15 to 50 ms each time). `OF_COPIES` and
  `OF_GROWOUTS` now use `CROSS JOIN`, SQLite's way of keeping the order written (about
  1 ms). This also made the pages of item 7.2 quicker; nothing about what they show changed.
- On the large test data, as a visitor (median of 7): `/crosses` 510–608 ms to 26 ms; the
  cross of the big Growout 640–752 ms / 151 KB to 45 ms / 51 KB; its Seed Cross 531 ms to
  41 ms; the plant list 56 to 36 ms; the popular plant 180 to 107 ms; the big Growout 76 to
  42 ms. Details: `docs/agent-reports/2026-12-07-timing.md`, "After the cross pages".
- No migration, no new index. Tests: `tests/Crosses/CrossPageSectionsTest.php` (4) and one
  more in `tests/Photos/PhotoListingTest.php` (the cross lists against `canSee()` and
  `order()` for every viewer, and that a cross is given only its own photos). 565 pass.

## 2026-12-07 — "Latest N, then show more" on the three heavy pages (D128, item 7.2)

The pages the timing run found heavy no longer print everything they have.

- **A plant's page** shows the latest 10 reports, 24 photos, 20 holders' names, and 20
  crosses and 20 plants under "Used as a parent". **A Growout's page** shows 50 plants, the
  latest 10 reports, 24 photos of the batch and 24 photos of its plants. Under each is
  "Show 24 more" and "Showing 24 of 1,200."; the link adds the next batch and returns to
  that section (`?photos=2#photos`), leaving the other sections as they are. It works
  without JavaScript.
- **My collection** is paged, 50 copies a page, with the same Previous / Next links as the
  plant list (`GrowerCopyService::collectionOf()`).
- One helper and one partial: `Core\ShowMore` and `templates/partials/show-more.php`
  (`ARCHITECTURE.md`, section 6). `partials/photo-strip` and `partials/report-list` take an
  optional `more`.
- The cut is made in SQL, after leaving out what the viewer may not see, so a private
  report or photo is neither shown nor counted for someone who may not see it:
  `ReportRepository::latestFor…/countFor…`, `PhotoRepository::topOf…/countOf…`, each with
  a `seenBy()` that is the SQL form of the service's `canSee()`, and `TOP_FIRST`, the SQL
  form of the photo order (D73). The services still pass the rows through `visibleTo()`.
- The evidence summary counts in SQL (`ReportRepository::publicGrowReportsOfPlant()`,
  `PhotoService::publicCountOfPlant()`, `GrowerCopyRepository::countGrowingForPlant()`)
  instead of loading every report and photo of the plant; `EvidenceService` needs two
  fewer helpers. `holdersOf()` counts in SQL too.
- **Found while timing:** every "photos of this plant" query read all the photos there
  are, because the grower copy is joined through a CASE that no index serves. They now
  start from the plant's copies (`PhotoRepository::OF_COPIES`): `forPlant()`,
  `forPlantsOfGrowout()`, `seenByAllOfPlants()` (the main photo, also used by the plant
  list and My collection) and the new lists. No migration and no new index.
- Timings on the test site with the large data set, in
  `docs/agent-reports/2026-12-07-timing.md` ("After item 7.2"): the popular plant 984 ms
  and 4.7 MB to 184 ms and 60 KB; My collection 554 ms and 1.1 MB to 121 ms and 39 KB; the
  big Growout 333 ms and 2.1 MB to 75 ms and 117 KB; the plant list 155 ms to 56 ms.
- 29 tests (560): `ShowMoreTest`, `PhotoListingTest` and `ReportListingTest` (the SQL
  against `canSee()` and `order()` for every kind of row and five viewers), and the first
  view, "show more" and hidden rows of each page (`PlantPageSectionsTest`,
  `GrowoutPageSectionsTest`, `CollectionPagingTest`). Seen in a browser on the test site.
- Not changed: the cross pages still cut their photos to 24 in PHP; `mainOfPlants` still
  chooses in PHP (item 7.3); a plant's "family" strip still loads every sibling of its
  Growout.

## 2026-12-07 — A large test data set and page timings (review-queue item 7.1)

- `tools\seed-test-data.php --size=large` makes about 10,000 plants, 5,000 Directional
  Crosses, 20,000 reports, 50,000 photos, 20,000 photo votes and 5,000 grower copies in the
  test copy, with five "popular" plants, one member with 1,500 copies and one big Growout.
  The default size is unchanged. It still refuses any database but the test copy, and works
  on the test site's copy when `SARRREG_TEST_SITE` is `1`. Photos are hard links to 64 base
  pictures, so 50,000 photos take about 26 MB.
- Timings on the test site, 7 runs each, in `docs/agent-reports/2026-12-07-timing.md`. Fine:
  the plant list, search, stage filter (about 0.15 s) and a photo's page. Heavy, because
  nothing is paged: a popular plant's page (about 1 s, 4.7 MB, 4,104 images), My collection
  with 1,500 copies (0.55 s, 1.1 MB), a big Growout (0.33 s, 2.1 MB). `/crosses` is paged
  but takes 0.37 s; its counts were not profiled.
- Done by a `fixer` agent; nothing under `src/` or `templates/` changed. 531 tests.
- Also seen in a browser this day: the test site signed in, the banner, "I grow this
  plant" and a photo upload, which went to the test copy's own photo folder.

## 2026-12-07 — Private photos are asked for each time (D127)

Question 5.2 of `REVIEW_QUEUE_PLAN.md` (item 5.3), built as recommended there.

- A photo every visitor may see is still kept by a browser for an hour. Any other photo (a
  private one, or one of a private report) is now sent with `Cache-Control: private,
  no-cache` and an `ETag`: the browser keeps it but asks before each use, and gets "304
  unchanged" only while that person may still see it. Code: `PhotoController::file()`.
- `Core\Request::header()`: request headers by name, filled from `$_SERVER` in
  `fromGlobals()`. `ControllerTestCase::send()` takes headers.
- Not closed, as the plan says: a photo that was public can sit in a browser for up to an
  hour after it is made private. Changing its address would close that; not built.
- 1 test (531). Tried on the test site: public `max-age=3600`; made private, `no-cache` with
  a mark; asked again with the mark, 304 and no bytes; a visitor with the mark, 404.

## 2026-12-07 — A test site beside the real one (D125)

So that browser checks and timing runs no longer take the real site from the owner.

- `tools\test-env.php beside` makes the test copy and its accounts as "on" does, but leaves
  the site on the real database; `tools\test-env.php serve` runs the test site at
  `http://localhost:8081/` with PHP's own web server. "off" ends either use; "status" shows both.
- `Core\TestEnvironment`: `activate(beside: true)`, `isBeside()`, `forTestSite()`,
  `siteAddress()`; the settings go in `config/test-site.local.php`. `Core\Config::load()`
  reads that file only when `SARRREG_TEST_SITE` is `1`.
- New `tools/test-site-router.php`: sets that variable for each request to the test site,
  serves the files in `public/`, and refuses every page once the test site is switched off.
- Apache's settings were not changed. Tried for real: the home page, `/plants`, the CSS and a
  sign-in as the Test Admin on port 8081, with the banner; the real site at the same moment
  on the real database, without the banner, and not accepting the test sign-in.
- 1 test (530). No migration. How to use it: `ARCHITECTURE.md`, "Checking in the browser".

## 2026-12-07 — A removed Cultivar is not restored while another has its name (D126)

The gap left open in step 3b of Phase 7: a removed record does not hold its name, so
another plant could become a Cultivar under it, and restoring the first gave two Cultivars
one name.

- `Plants\PlantRemovalService::restore()` now asks `CultivarNameRule` and refuses, naming
  the plant that has the name and saying what would free it. Below Cultivar nothing
  changes (D20), and a record with no name is restored as before.
- 2 tests in `tests/Plants/CultivarNameRuleTest.php` (529). No migration; the real
  database was not touched. Backups `2026-12-07_day-session-before` and
  `2026-12-07_day-session-done`.

## 2026-12-07 — The three photo tests missing since Phase 6

Tests only, in `tests/Photos/PhotoControllerTest.php`: a holder who hides their name is not named with their photos (D40); a cross page shows its first 24 photos in the order of `PhotoService::order()`; galleries show a report's photos only to those who may read the report.
527 tests (524 before). No file under `src/` or `templates/` changed; no code was found wrong. No migration; the real database was not touched.
Backups `2026-12-07_photo-tests-before` and `2026-12-07_photo-tests-done`.

## 2026-12-07 — One home for the text cleaners and for `plantFrom()` (review L9, the rest)

No change to what the site does. 524 tests, the same count; no test file changed. No
migration; the real database was not touched. Backups `2026-12-07_l9-rest-before` and
`2026-12-07_l9-rest-done`.

- **New `Core\Text`** with the two ways typed text is tidied: `oneLine()` (outer spaces off,
  every run of spaces and line breaks made one space) and `manyLines()` (outer spaces off,
  line breaks made the same). The same two expressions were written out in 15 places in 15
  files; each now calls `Text`. Six private methods that did nothing else are gone
  (`clean()` in `FieldDefinitionService` and `OptionListService`, `oneLine()` in
  `IcpsService` and `ReportService`, `tidy()` in `GrowoutService`, `cleanText()` in
  `StageRequestService`, now 313 lines). `ParentName::clean()` and
  `GrowerCopyService::tidy()` are public and used by other classes, so they stay and pass
  the text on to `Text::oneLine()`.
- **`Core\Controller::plantFrom()`** finds the plant an address names. The three private
  copies (`PlantController`, `IcpsController`, `StageRequestController`) and the two written
  out in place (`CollectionController::add()`, `PlantVoteController::vote()`) are gone; all
  five gave the same "There is no plant with that ID." Imports those files no longer need
  were removed.
- **Left as it is:** `ReportService` tidies a report's body with `\r\n` only (a lone `\r` is
  kept), which is not quite `Text::manyLines()`; making it the same would change what is
  saved, so it was not touched. `IcpsSuggestionService` checks its reason's length itself
  rather than through `StageRequestService::textErrors()` (private, and worded differently
  when empty).

## 2026-12-07 — Two long service classes split (review L9, part)

No change to what the site does: no message, order of checks or transaction changed. 524
tests, the same count, with no assertion changed. No migration; the real database was not
touched. Backups `2026-12-07_split-services-before` and `2026-12-07_split-services-done`.

- **`Stages\StageRequestService`: 449 lines → 318.** It keeps the four actions that change
  something (`ask()`, `withdraw()`, `decide()`, `takeBackApproval()`). The methods that only
  read moved, unchanged, to the new **`Stages\StageRequestReader`** (194 lines):
  `canDecide()`, `approvalSettles()`, `canTakeBackApproval()`, `canWithdraw()`,
  `whyNotDeciding()`, `target()`, `blockers()`, `declineToAnswer()`, `queue()`,
  `openCount()`, `madeBy()`, `open()`, `forPlant()`, `find()`, and the constant `PER_PAGE`.
  The service is given the reader (in place of the `ApprovalRule`, which the reader now
  holds) and asks it for `blockers()` in `ask()` and for `whyNotDeciding()` and
  `approvalSettles()` in `decide()`, so there is one copy of each.
- **`decide()` is 45 lines** (was 69): the checks at the top of its transaction are one
  private method, `plantToDecideFor()`, in the same order with the same messages. It returns
  the plant, or null when the same decision was sent twice.
- **`Plants\PlantService`: 465 lines → 355.** The handling of the form's built-in fields,
  which uses no database, moved to the new **`Plants\PlantInput`** (156 lines, static):
  `columns()` (the name, date and parent columns, which `validated()` used to put together
  itself), `columnsOf()` and `toFormInput()`. `validated()` stays in the service, because it
  also reads the custom fields, and which of those exist is in the database; so do the name
  rule (`guardRename()`) and `NAME_MAX`.
- **Callers.** New `Core\App::stageRequestReader()`; the menu's count of open requests,
  `StageRequestController` (the pages) and `PlantController` (the plant page, and
  `PlantInput::toFormInput()`) ask the reader. No template changed.
- **Tests** changed only where they name what moved: five test files gained a `$reader`
  beside `$requests`, `StageRequestRulesTest` asks the reader for `approvalSettles()`, and
  the one test that builds a `StageRequestService` by hand passes it a reader holding the
  same `ApprovalRule(2, false)`.
- **Still open from L9:** the two small text cleaners written out five times, and the four
  copies of `plantFrom()`.

## 2026-12-07 — Direct tests for the stage rules (review L7)

Tests only; nothing under `src/` or `templates/` changed. 524 tests (18 new), and none of
them showed the code to be wrong. No migration; the real database was not touched. Backups
`2026-12-07_stagerules-tests-before` and `2026-12-07_stagerules-tests-done`.

- **New file `tests/Stages/StageRequestRulesTest.php`** (17 tests) asks `Stages\StageRules`
  and `Stages\ApprovalRule` directly, where before they were tested only through the
  services: `requestTarget()` for every stage (D104); `canDecide()` as a table of who may
  decide (a Grower never; not the requester, the person who added the plant, or whoever gave
  the first approval; an ICPS suggestion only by an Admin who did not make it; nobody who is
  blocked); `approvalSettles()` with the defaults, with `admin_alone` off and with
  `moderator_approvals` 1, before and after a first approval; `canTakeBack()`;
  `canSetIcps()` and `canSuggestIcps()`; `ApprovalRule::fromSettings()` (missing keys give
  D86, a number above 2 is read as 2, D120). It builds each `StageRequest` by hand, so a
  check names exactly who asked, who added the plant and who approved first.
- **The site reads the setting.** One test builds the `App` with
  `review.registered_cultivar.admin_alone` false and checks that an Admin's approval is then
  kept as the first of two; another `App` with `moderator_approvals` 1 lets one Moderator
  settle it. For this `ControllerTestCase::app()` takes an optional second argument, further
  parts of the configuration.
- **`tests/Stages/StageRulesTest.php`** keeps the moves by hand and gains one test: with the
  ICPS designation nobody moves the plant, an Admin included, and after it is cleared an
  Admin can again (D115).

## 2026-12-07 — Three fixes after the review of Phase 7 (D122–D124)

The owner's answers to questions 1, 2 and 4 of the review report, section 4 ("Yes to all
three"), recorded as D122–D124 and built. 506 tests (5 new). No migration; the real database
was not touched. Backups `2026-12-07_p7-fixes-before` and `2026-12-07_p7-fixes-done`.

- **D122.** `Stages\StageRequestRepository::lastDeclined()` now gives the plant's latest
  *decided* request for the stage, and only when that was a decline. A later approval clears
  it, so a plant that was approved and then moved back down is not asked "what has changed"
  about a decline that was already answered. Withdrawn and closed requests are passed over.
  Its two users, `StageRequestService::ask()` and `declineToAnswer()`, did not change.
- **D123.** `Users\UserAdminService::changeRole()` now runs in one transaction and, when
  someone stops being a reviewer (a Moderator or Admin made a Grower), calls two new methods
  of `Stages\RequestCloser`: `suggestionsOf()` closes their open ICPS suggestions (status
  "closed", note "The member who suggested this is no longer a Moderator"), and
  `firstApprovalsOf()` empties a first approval they gave on a request that still waits for
  its second. That request stays open; the change log gets a `lapse_approval` line.
  `block()` calls `firstApprovalsOf()` too (it already closed every request the member made).
  A Moderator made an Admin, or an Admin made a Moderator, keeps both. A stage request the
  former Moderator made stays open: any member may ask for a stage.
- **D124.** `Core\Session::start()` sets `session.use_strict_mode` before `session_start()`.
  There is no test of it: the suite never starts a real PHP session (it prints before any
  could start, and PHP then refuses to change a session setting), and a test that only read
  the setting back would prove nothing about the browser's cookie.
- Tests: `testAnApprovalSinceTheDeclineLeavesNothingToAnswer` in
  `tests/Stages/StageRequestTest.php`; four in the new `tests/Stages/FormerReviewerTest.php`
  (demoting and blocking each clear a first approval and leave the request open; demoting
  closes the suggestion and keeps a stage request; blocking closes the suggestion, which
  the review's M2(d) had found untested; promoting to Admin changes nothing).

## 2026-12-07 — Review after Phase 7 step 4

A code review by one helper agent, tests role by role on the test copy, and fixes. The full
report is `docs/agent-reports/2026-12-07-P7-review.md`. No way round any rule was found.
501 tests (7 new). No migration. Backups `2026-12-07_phase7-review-before` and
`2026-12-07_phase7-review-done`.

- `partials/evidence-summary.php` shows "not recorded" for a number an older kept summary
  does not have, instead of failing the request page. This matters as soon as a number is
  added to `EvidenceService::summary()` (D111).
- `stages/request-show.php`: the message of a refused decision is drawn above the Decide
  card, so it is also shown when the request was decided meanwhile and the form is gone.
- `Stages\IcpsSuggestionService::blocker()` asks `Plants\CultivarNameRule`: a suggestion to
  give the designation to a plant that has no name of its own is refused when it is made,
  not only when an Admin approves it.
- `StageRequestController::takeBack()` says "taken back" only when there was an approval.
- Wording: the "My requests" introduction, the reason shown to an Admin beside their own
  suggestion, and the message for a request on a removed plant.
- New tests for the refusals of `StageRequestService::decide()`: the same decision sent
  twice, a plant no longer at the stage the request started from, an ICPS suggestion the
  plant can no longer take.

## 2026-12-07 — Phase 7 step 4b: the ICPS designation

The second half of step 4 (D100–D103, D112, D115). Migration
`0029_add_icps_designation.sql`, tried first on a copy of the database, then applied to the
real one. 494 tests (19 new: `tests/Plants/IcpsDesignationTest.php`). Backups
`2026-12-07_phase7-4b-before` and `2026-12-07_phase7-4b-done`.

- `plants.icps_registered`, `icps_name`, `icps_name_key`, `icps_note`. A CHECK keeps a plant
  with the designation at Registered Cultivar.
- `Plants\IcpsService`: only an Admin sets, changes or clears the designation (D100). Setting
  it makes the plant a Registered Cultivar at once, whatever its stage (D102), with a stage
  history entry; the name rule from Cultivar upward applies (D105). The Admin who clears it
  chooses the stage and gives a reason (D115). Setting or clearing closes the plant's open
  requests.
- `Stages\StageRules::allows()`: nobody moves a plant with the designation from Registered
  Cultivar (D103, D115).
- `/plants/{code}/icps` (`Plants\IcpsController`): the Admin's forms; for a Moderator, the
  form that suggests a change. `/plants/{code}/icps/suggest` (POST).
- A Moderator's suggestion is a request of kind `icps` (`Stages\RequestKind`,
  `Stages\IcpsSuggestionService`): it has its page at `/requests/{id}`, waits in `/reviews`,
  is on "My requests", can be withdrawn, and is approved or declined by an Admin with a note.
  Approving carries it out. `stage_requests` was made again for this (new CHECKs,
  `icps_action`, `icps_name`, `icps_note`); a plant may have one open stage request and one
  open suggestion.
- `Stages\RequestCloser`: a stage set by hand closes the stage request only; a removed or
  merged record closes both kinds.
- The "ICPS" label directly after the stage (D101): one partial,
  `templates/partials/stage-pill.php`, on the plant page, the plant list and the ICPS page.
  The plant page says under which name it is registered and where that is published.
- Plant search matches the registered name (D112). The list's "Registered Cultivar" filter
  includes the ICPS plants, which are always at that stage.

The choices made while building are in `PHASE7_PLAN.md`, "Step 4b as built", for the owner
to confirm.

**Checked:** tests. **Not checked in a browser signed in**, nor at phone width.

## 2026-12-07 — Phase 7 step 4a: requests for Registered Cultivar

The first half of step 4 (D86, D99, D104, D110). Step 4 was split in two because its
estimate as one piece was over the 25% gate; the ICPS designation and the search are step 4b.
Migration `0028_add_request_first_approval_and_kind.sql`, applied to the real database.
475 tests (17 new: `tests/Stages/RegisteredCultivarRequestTest.php`). Backups
`2026-12-07_phase7-4a-before` and `2026-12-07_phase7-4a-done`.

- `Stages\StageRules::requestTarget()`: Registered Cultivar is asked for from Cultivar, and
  only from there (D104). A Cultivar's page now offers the request.
- The approval rule is a setting, `review.registered_cultivar` in `config/config.php`
  (`moderator_approvals` 2, `admin_alone` true), read into `Stages\ApprovalRule` (D99).
  `StageRules::approvalSettles()` applies it: an Admin alone, or two different Moderators.
  None may be the requester or the person who added the plant (`canDecide()`, D86).
- `StageRequestService::decide()`: an approval that is the first of two is kept on the
  request (`first_approved_by`, `first_approved_at`, `first_note`) and the request stays
  open; the second, from someone else, approves it and moves the plant. One reviewer declines.
- `StageRequestService::takeBackApproval()` and `/requests/{id}/take-back` (POST): whoever
  gave the first approval can take it back until the second is given (D110).
- A request closed between the two approvals (the plant moved by hand, the record removed or
  merged, the requester blocked) is closed by `Stages\RequestCloser` as before; the first
  approval lapses with it and stays on the request as a record.
- The request page says whether an approval would be the first or the last, shows the first
  approval and its note, and offers "Take back my approval" to whoever gave it. The review
  queue and the plant page say when a request has one approval and waits for a second.
- `stage_requests.kind` is added (`stage` for every row); nothing writes `icps` until 4b.

The choices made while building are in `PHASE7_PLAN.md`, "Step 4a as built", for the owner
to confirm.

**Checked:** tests. **Not checked in a browser signed in**, nor at phone width.

## 2026-12-07 — Phase 7 step 3b: deciding a request, the review queue, My requests

The second half of step 3 (D114), with D117 and D118. Migration
`0027_add_stage_history_request.sql`, applied to the real database. 458 tests (23 new:
`tests/Stages/StageDecisionTest.php`, `tests/Plants/CultivarNameRuleTest.php`). Backups
`2026-12-07_phase7-3b-before` and `2026-12-07_phase7-3b-done`.

- `Stages\StageRequestService::decide()`: one Moderator or Admin who neither made the request
  nor added the plant approves or declines, with a required note (D83). Who may decide is
  `Stages\StageRules::canDecide()`. Opening a request decides nothing; a form sent without a
  choice is refused. Approving moves the plant to Cultivar in the same transaction
  (`Plants\PlantStageService::moveByRequest()`), writes the stage history with the request's
  id and the change log, and checks the name rule again (D105). The evidence summary is kept
  in `stage_requests.evidence_decided` for an approval and a decline (D107). A decided
  request cannot be decided again.
- `/requests/{id}/decide` (POST); the request page shows the decision form to a reviewer who
  may decide, and tells a Moderator or Admin who is kept out why.
- `/reviews`: the open requests, oldest first, for Moderators and Admins; in the menu as
  "Reviews (3)" with the number waiting (`config/navigation.php`, `Pages\Navigation`).
- `/my/requests`: the member's own requests, newest first, with who decided and the note (D93).
- `plant_stage_history.request_id`: the stage history links the request a change came from.
  The Stage card says in one line when Cultivar or above was reached without a request, with
  who placed it and when (D113, `PlantStageService::placedDirectly()`).
- `Stages\RequestCloser`: an open request is closed by the site, status `closed`, with a
  note, in the same transaction as what caused it: the plant moved by hand ("Placed directly
  by <name>", D106), the requester blocked (D109), the record removed or merged (D94, D118).
  `Users\UserAdminService::block()` now runs in a transaction.
- `Plants\CultivarNameRule`: the one place for the name rule from Cultivar upward (D105). It
  is now also asked when a plant is placed by hand and when a plant at Cultivar or above is
  renamed (D117).

The choices made while building are in `PHASE7_PLAN.md`, "Step 3b as built", for the owner
to confirm.

**Checked:** tests. **Not checked in a browser signed in**, nor at phone width: the decision
form, the review queue, My requests, the menu count.

## 2026-12-07 — Phase 7 step 3a: asking for Cultivar, withdrawing, the request page

The first half of step 3 (D114). Migration `0026_create_stage_requests.sql`, applied to the
real database. 435 tests (13 new, `tests/Stages/StageRequestTest.php`). Backups
`2026-12-07_phase7-3a-before` and `2026-12-07_phase7-3a-done`.

- `Stages\StageRequestService::ask()`: any signed-in member asks for a Select to become a
  Cultivar, with a reason (D82, D104). One open request per plant, held by the code and by a
  unique index. The plant needs a name that no plant at Cultivar or above has (D105). After a
  decline the new request must say what has changed (D108). The evidence summary is kept with
  the request as it stood (D107).
- `withdraw()`: the member who asked, while it is open (D92); sent twice it changes nothing.
- `Stages\StageRules::requestTarget()` says which stage can be asked for. Registered Cultivar
  is not open to requests until step 4.
- Pages: `/plants/{code}/requests/new` (the evidence and the reason box), `/requests/{id}`
  (open to everyone, D90: the reason, the evidence when asked and today, the plant's other
  requests), `/requests/{id}/withdraw`. The plant page's Stage card shows the request in
  progress, or the link to ask, and the earlier requests.
- The evidence block is now one partial, `partials/evidence-summary`, used on all three pages.
- Asking and withdrawing are written to the change log as `stage_request`.

**Not built yet (step 3b):** deciding, the review queue, My requests, and the automatic
closing of an open request (D94, D106, D109). Until then an open request can only be
withdrawn by the member who asked. See `PHASE7_PLAN.md`, "Step 3a as built".

**Checked:** tests; the real site's public pages answer. **Not checked in a browser signed
in**, nor at phone width.

## 2026-12-07 — The photo vote button no longer undoes itself on a double click

Open item from the review of Phase 6 step 4. The photo page's vote form now says what it
means (`vote=1` gives, `vote=0` takes back), as the plant vote does, so sending it twice
changes nothing the second time. `PhotoService::toggleVote()` became `setVote()`. No
migration. 422 tests (one extended). Backup `2026-12-07_photo-vote-fix-done`. D97 recorded
(the evidence choices stand).

## 2026-12-07 — Phase 7 step 2, second half: the evidence summary

Phase 7 step 2 is complete (D84, D85). No migration. 422 tests (4 new). Backup
`2026-12-07_phase7-step2-done`. The owner confirmed the earlier "as built" choices (D96).

- `Stages\EvidenceService::summary()`: collections growing the plant now, the growing zones
  they cover (`GrowerCopyRepository::growingZonesOfPlant()`; a number, never a place), public
  grow reports and how many growers wrote them, public photos, votes of interest, the year
  first recorded. It asks the report and photo services as a visitor, so their privacy rules
  decide what is counted.
- The Cultivar guidelines (3 collections, grow reports from 2 growers, 3 photos) are shown as
  "met" or "not yet" and stop nothing. The numbers are in `config.php`, `evidence.cultivar`.
- The plant page's "Interest" card became "Evidence", with the vote button under it.

**Checked:** tests; the real site's public plant page shows the card. **Not checked in a
browser signed in**, nor at phone width.

## 2026-12-07 — Phase 7 step 2, first half: votes of interest in a plant

Phase 7 step 2, the votes (D88); the evidence summary is the second half, not built yet.
Migration `0025` (table `plant_votes`), applied to the real database. 418 tests (6 new).
Backups `2026-12-07_phase7-step2a-before`, `…-done`.

- `Stages\PlantVoteService`, `PlantVoteRepository`, `PlantVoteController`;
  `POST /plants/{code}/vote`. Any signed-in member, one vote per plant; not for a plant they
  added; none while the record is removed. Not in the change log.
- The form says whether it gives the vote (`vote=1`) or takes it back (`vote=0`), so a
  double click changes nothing the second time (unlike the photo vote button, see
  `agent-backlog.md`).
- The plant page has an "Interest" card: the count for everyone, the button for members.

**Checked:** tests; the real site's public plant page shows the new card. **Not checked in a
browser signed in:** the vote button.

## 2026-12-07 — Phase 7 step 1: Select by hand, and one place for the stage rules

Phase 7 step 1 (D79–D81, D89; the owner's "yes to all" on `PHASE7_PLAN.md` is D79–D95).
No migration. 412 tests (7 new, 3 changed). Backups `2026-12-07_phase7-step1-before`, `…-done`.

- **`Stages\StageRules`** (new area `src/Stages/`): who may move a plant from which stage to
  which by hand. The person who added the plant: one stage at a time, up or down, as far as
  Select. A Moderator, on someone else's plant: any stage up to Cultivar. An Admin: any stage.
  `Stage::isSetDirectly()` is gone; `Plants\PlantStageService` asks `StageRules` inside its
  transaction and no longer holds the rule.
- **Select** can now be reached: `POST /plants/{code}/stage` as before, with the required note.
- **The plant page's stage form** lists the stages the viewer may move the plant to, each with
  what it means (`Stage::meaning()`); with more than one, a drop-down
  (`PlantStageService::targets()`).
- **"Backed up in N other collections"** on the plant page from Select upward, or a suggestion
  to back it up when there is none (`GrowerCopyService::holdersOf()`, new key `backups`:
  growing copies held by anyone but the person who added the plant).
- The plant list's stage filter already offered every stage.

**Checked:** tests; the real site's public plant page and list answer. **Not checked in a
browser signed in:** the new stage form (the owner is using the real site, so the test copy
was not switched on).

Choices made while building, for the owner's yes or changes (`PHASE7_PLAN.md`, "Step 1 as built").

## 2026-12-07 — Phase 7 plan (stage progression and community review)

`docs/PHASE7_PLAN.md` written for the owner's approval: Select by hand, requests for Cultivar
and Registered Cultivar with a review queue, the evidence summary, votes of interest in a
plant, the ICPS label; four steps and a review; 16 questions (Q1–Q16). No code, no migration.
Backups `2026-12-07_phase7-plan-before`, `…-done`.

## 2026-12-07 — The watermark name is kept with the photo (D78)

Migration `0024` adds `photos.watermark_name`, filled at upload and used whenever a thumbnail
is made anew (`PhotoService::frame()`, `rebuildThumbnails()`), in place of the uploader's
display name of the moment. Applied to the real database. 405 tests (1 new). Backups
`2026-12-07_watermark-name-before`, `…-done`.

## 2026-12-07 — Review of Phase 6 step 4, and its fixes

A second reviewer (helper agent, read only) read the step 4 code; the supervisor tested the
signed-in pages in a browser on the test copy (photo page, thumbnail form with click and
sliders, saving it, the strip's order, votes, pinning, a Moderator's reason, the lists). No
privacy leak or permission hole was found. No migration. 404 tests. Backup
`2026-12-07_step4-review-done`.

Fixed:

- A pinned main photo that was later made private was still called "pinned by hand" on the
  plant's page, and its pin could not be removed. The page now compares the photo shown with
  the pin; a pin can always be removed from the pinned photo's page; taking a pinned photo
  down removes the pin (`PhotoService::unpinIfMain()`, logged on the plant).
- `PhotoService::frame()` made the thumbnail inside the database transaction, holding up every
  other save meanwhile. The picture work is now done first, as in `upload()`.
- `POST /photos/{id}/main` told a member whether a photo they may not see exists. It now
  answers 404 like the other photo addresses.
- The rule "only a photo everyone may see can be pinned" was in the controller as well as the
  service: now `PhotoService::canPinAsMain()` only.
- A page with reports asked the database for the viewer's votes once per report: now once.
- A zoomed thumbnail of a small photo was given the wrong size on the page (`Photo::thumbSide()`).
- A Moderator voting for a photo of a removed plant was told "your own photo".

Left as they are (see `docs/agent-backlog.md`): the thumbnail watermark uses the uploader's
name as it is now; a double-clicked vote button gives and takes back the vote.

## 2026-12-06 — Phase 6 step 4: framing, votes, views, main photo, family gallery

Phase 6 step 4 (D47–D49, D51, D73, D75). Migrations `0022` (table `photo_votes`; `photos.view_count`,
`frame_x`, `frame_y`, `frame_zoom`) and `0023` (`plants.main_photo_id`), both applied to the real
database. 404 tests (8 new, 4 changed). Backups `2026-12-06_phase6-step4-before`, `…-done`.

- **Square thumbnails (D51).** Every thumbnail is a square: the centre of the photo until
  someone frames it. `ImageResizer::squareThumb()`, `PhotoStorage::replaceThumb()`. The photo's
  edit page has a "Thumbnail" form (three sliders; `photo-frame.js` adds the picture with the
  square drawn on it, which can be clicked or dragged). `POST /photos/{id}/frame`,
  `PhotoService::frame()`. The thumbnail's address then carries `?f=…` so browsers fetch the
  new one. The ten photos already on the real site were made square with the new tool
  `tools\rebuild-thumbnails.php`.
- **A page for each photo.** `GET /photos/{id}/view` (`photos/show.php`): the picture large,
  its details, votes and views. Thumbnails now link to it. Opening it counts a view
  (`PhotoService::recordView()`), except for the uploader.
- **Votes (D49).** `POST /photos/{id}/vote` gives a vote or takes it back
  (`PhotoService::toggleVote()`); signed-in members, never for their own photo. Not in the
  change log.
- **Order (D73).** `PhotoService::order()`, used by `visibleTo()`: most votes; then new photos
  that have no vote yet; then most views; then newest.
- **Main photo (D48).** The most voted photo everyone may see, the newest among equals
  (`PhotoService::mainOfPlants()`). The plant's adder, Moderators and Admins pin another from
  the photo's page (`POST /photos/{id}/main`, `PhotoService::pinMain()`, logged on the plant).
- **Family gallery (D47).** Seed Cross and Directional Cross pages show the photos of their
  Growouts and plants (24 at most); the Growout page also shows those of its plants; the plant
  page has a "Family" strip with the main photos of its linked parents, the plants from the
  same Growout and its offspring; the list of crosses has a thumbnail column.

**Checked:** tests; the real site's public pages answer after the migrations; `photo-frame.js`
with a stand-in form in a browser. **Not checked in a browser signed in:** the photo page,
voting, pinning and the thumbnail form as real pages (the test copy was not switched on, because
the owner is using the real site).

## 2026-12-06 — Step 3 after the owner's review of its choices: D69–D72 built (D73 recorded)

**Added later the same evening, D74:** each chosen photo has its own date box on the upload
form, filled with the date found in it (`photo-upload.js`, `PhotoService::readOwnDates()`);
"When taken" now fills only the photos whose own box is empty. 396 tests. Backups
`2026-12-06_photo-date-boxes-before`, `…-done`. **Not looked at in a browser:** the test copy
was switched off again at once, because the owner had begun testing on the real site.

No migration. 396 tests (3 new, 2 changed). Backups `2026-12-06_step3-changes-before`, `…-done`.

- **D69, the usable photos are saved.** `PhotoService::upload()` now saves every file that
  can be used and returns a line for each that cannot; the page shows "Added 2 photos" and
  "Not added: …". Only an upload with nothing usable is refused.
- **D70, the date taken.** `ImageResizer` hands back the day the camera recorded (JPEG).
  `photo-upload.js` reads it from every chosen file before a HEIC photo is converted, lists
  it under the file box and sends it in `photo_dates[]`. With no date typed for the whole
  upload, each photo gets its own. The server checks the day is real.
- **D71, a removed plant's photos.** Moderators and Admins still see them, on the page that
  says the record was removed; they cannot be changed or taken down until it is restored.
- **D72, the watermark on the thumbnail.** Drawn into both pictures. Photo strips now show
  the whole thumbnail (`object-fit: contain`), so the corner with the name is not cut off.
- **D73 recorded, not built:** order by votes, then views. It needs step 4.
- Checked in the browser on the test copy: a mixed upload (a dated JPEG, a text file, a
  PNG), the date list for a JPEG and for a HEIC-style block, the watermarked thumbnails.
  **Still not checked: a real HEIC photo**, including whether its date is found.

## 2026-12-06 — Phase 6 step 3: photos

Migrations `0020_create_photos.sql` and `0021_add_user_watermark_default.sql`. New area
`src/Photos/`. 393 tests (18 new). Backups `2026-12-06_phase6-step3-before`, `…-done`.

- **Adding photos.** Up to 10 at once, each at most 20 MB and 50 megapixels: JPEG, PNG, WebP,
  and iPhone HEIC (D45, D46). On a grower copy by its holder, on a Growout by whoever may
  edit it, on a note or grow report by its author (D47). One form: `/copies/{id}/photos/new`,
  `/growouts/{code}/photos/new`, `/reports/{id}/photos/new`. A caption, the date taken and
  private/public are optional and go on every photo sent; each can be changed afterwards.
  An upload is all or nothing: one unusable file and none is saved.
- **HEIC.** `public/assets/js/photo-upload.js` converts HEIC files to JPEG in the browser
  with the heic-to library (D66), fetched only when a HEIC file is chosen. Without
  JavaScript the form still sends JPEG, PNG and WebP.
- **What is kept.** `Photos\ImageResizer` (the only class that uses GD) makes a display copy,
  at most 2000 pixels on its longest side, and a 400-pixel thumbnail, both JPEG; turns a
  photo taken on its side upright; and leaves out the camera's hidden data, GPS included.
  The original is not kept. Files live in `storage/photos` under random names
  (`Photos\PhotoStorage`).
- **Watermark (D46, D67).** A tick-box on the form, unticked to start with; "© name" is drawn
  into the display copy. A setting on My account makes the box start ticked.
- **Who sees a photo.** Every picture is sent by `PhotoController` (`/photos/{id}`,
  `/photos/{id}/thumb`) after `PhotoService::canSee()`: a private photo is for its uploader,
  Moderators and Admins; a photo of a report follows the report (a draft: its author only);
  nothing is shown while the plant record is removed. Anyone else gets "not found".
- **One clone (D60).** A photo of a grower copy can be marked as showing one of the clones
  listed in that copy.
- **Details and take down (D50).** `/photos/{id}/edit` for the uploader, Moderators and
  Admins; a Moderator or Admin gives a reason (D61). Taking a photo down deletes its two
  files for good; the row stays, with who uploaded and who removed it.
- **Where photos show.** A "Photos" section on the grower copy and Growout pages; a report's
  photos under the report; on the plant page the main photo (the newest one everyone may
  see, D48) and a strip of all its copies' photos; a small thumbnail in the plant list and
  in My collection.
- **Around it.** `Request::uploads()` reads file boxes; a form too large for the server gets
  an explanation (413) instead of "this form has expired"; `public/.htaccess` and
  `public/.user.ini` set the upload limits; the test copy keeps its photos in
  `storage/database/test-copy-photos`, deleted with it; the Content-Security-Policy gained
  `worker-src 'self' blob:` for the converter (D66).
- **Checked in the browser on the test copy:** upload of a JPEG and a PNG with a watermark,
  the copy, plant and list pages at desktop and phone width, the edit page, take down, and
  that the converter loads and starts its worker under the site's security header.
  **Not checked: converting a real HEIC photo.** That is the owner's test, from an iPhone
  and from a desktop folder.
- **Left for step 4:** framing the thumbnail, votes, the family gallery on cross pages, and
  with it a thumbnail in the cross lists.

## 2026-12-06 — The owner's answers after the review: D59, D61, D62 built (D60 recorded)

No migration: the three changes are rules and pages only.

- **D59, the last clone ends the copy.** When the last clone still growing in a copy is
  recorded as no longer held, the copy ends with it, with the same date and note, and is no
  longer counted in "Held in N collections" (`GrowerCopyCloneService::end()`, which now says
  whether the copy ended; `GrowerCopyService::endWithLastClone()`). The page says so. While
  another clone is growing nothing changes (D54). To undo: set the copy back to growing,
  then the clone. A copy with no clones listed is not affected.
- **D61, a Moderator's reason everywhere.** A Moderator or Admin changing someone else's
  record must give a reason, kept in the change log as `moderator_edit`: on the edit forms
  of a Directional Cross, Seed Cross, Growout, plant and grower copy, and on every form of
  a copy's page (no longer held, set back to growing, add / relabel / end / set back a
  clone). The record's own member is never asked. One class holds the rule,
  `Audit\ModeratorReason`, and one partial draws the box, `partials/moderator-reason`;
  reports (D57) now use the same class. Nothing is saved without the reason.
  Stage change, remove, merge and strike out already ask for a note or reason.
- **D63, the remaining Moderator actions (added later the same evening).** The reason is also
  required, and logged, when a Moderator or Admin links a parent of someone else's plant or
  cross to a plant record (`ParentLinkService`), records a loss on someone else's Growout
  (`GrowoutService::addLoss()`), and always when linking or unlinking reciprocal crosses by
  hand (`DirectionalCrossService`). The owner allowed some notes to be optional; all are
  required for now, to be loosened where the owner says. 375 tests (3 extended). Backups
  `2026-12-06_d63-before`, `2026-12-06_d63-done`.
- **D64:** the "as built" choices of steps 1 and 2 are confirmed by the owner.
- **D62, holders' names for Moderators.** On the plant page's "Collections" line, Moderators
  and Admins see every holder; one who does not show their name is marked "(name not shown
  to others)". Everyone else still reads "N members who do not show their name"
  (`GrowerCopyService::holdersOf()` now takes the viewer).
- **D60** (no clone numbers on the plant page; a photo can be marked as one clone) is
  recorded for step 3; nothing to build now.
- Tests: 375 pass (5 new, 13 changed to give the reason; a shared check
  `ControllerTestCase::assertModeratorMustGiveAReason()`). Tried on the test copy as a Grower
  and a Moderator. Backups `2026-12-06_d59-d62-before`, `2026-12-06_d59-d62-done`.

## 2026-12-06 — Review of Phase 6 steps 1 and 2, finished: the rest of the code, and the pages in a browser

Read (no helper agents; the files were small enough to read directly): `PlantService::pickOut()`
and `createDirect()` with "I grow this plant", `PlantController`, `GrowoutController`,
`CollectionController`, the SQL in `GrowerCopyRepository` and `ReportRepository`,
`templates/plants/show.php`, `partials/report-list.php`, migrations 0017–0019, and the test
lists of `tests/Collections/` and `tests/Reports/`. Nothing wrong found in them.

Signed in on the test copy, in a browser, as a Grower, a second Grower and a Moderator, at
desktop and phone width (375 px): My collection; a copy page with two clones (one ended);
the report form for a note and a grow report with a period; Public, Private and Draft; the
Moderator's reason box and the "Change the label" card; the report lists on the copy,
Growout and plant pages. All of it works as decided (D36–D58): a draft is listed for its
author only, a private report for its author and Moderators, a holder who hides their name
is "a member who does not show their name" on the plant page and in the report list, and a
Moderator is not offered Draft. No page scrolls sideways on a phone; wide tables scroll
inside their card.

- **Fixed:** a hand-made request that sent a date box as a list (`report_date[year][]=2026`)
  was refused by the service, but drawing the form again then failed with a server error
  (500). `templates/partials/partial-date-input.php` now shows such a box empty. This is the
  one date input of the whole site, so the fix covers every date form. Test:
  `ReportControllerTest::testADateSentAsAListIsAMistakeNotAnError`.
- Other hand-made requests tried (text boxes sent as lists, an unknown member as "received
  from", an unknown label, a copy ended before it was acquired, a Moderator opening a draft):
  all refused with a message or the right status; nothing in the error log.
- Noted, not changed (see `docs/agent-backlog.md`): layout notes for a phone, the order of
  year-only dates in a report list, and the open questions for the owner.
- Tests: 370 pass. Backup `2026-12-06_phase6-review-done`.

## 2026-12-06 — Review of Phase 6 steps 1 and 2, part 1: the supervisor's read of the rules

Read: `ReportService`, `GrowerCopyService`, `GrowerCopyCloneService` and how the copy,
Growout and plant pages list reports. Helper-agent review and browser tests are still to do.

- **Fixed:** a Moderator or Admin could set someone else's report to Draft, which hides it
  from every Moderator (D58). Only the author can now; the form no longer offers it to others.
- **Fixed:** a clone could be ended on a date before the plant was acquired. Same check as
  for the copy itself.
- **Fixed (part 2, controllers and templates read):** "Received from <member>" on a copy
  page named a member who keeps their own name off that plant (D40). Visitors and other
  members now read "a member who does not show their name"; the copy's holder, Moderators,
  Admins and that member still see the name (`GrowerCopyService::sourceShownTo()`).
  Nothing else found there: every value in the new templates is escaped, every POST checks
  the form token, and every address asks the service for permission. Tests: 369 pass.
- **Fixed (part 3):** the "received from" list no longer offers blocked members, unless
  the copy already names one.
- Noted, not changed (see `docs/agent-backlog.md`): `reports` has no CHECK against `is_public` and `is_draft`
  both being 1; draft text is written to the change log, which matters once a page shows
  the log.
- Tests: 368 pass.

## 2026-12-06 — Reports: period, drafts, label change, Moderator's reason (D55–D58)

The owner's answers on step 2. Migration `0019_add_report_period_and_drafts.sql`, applied.

- **Period (D55).** A grow report has "from" and an optional "to". One date alone is the
  period. A note keeps one date. Lists show "Mar 2026 – Oct 2026".
- **Draft, Private, Public (D58).** Three choices on the form instead of the "Private" box
  (`Reports\ReportVisibility`). A draft is seen, edited and listed for its author only; a
  Moderator or Admin cannot open, edit or strike it out.
- **Label change (D56).** The edit page has a "Change the label" card
  (`POST /reports/{id}/kind`, `ReportService::changeKind()`), for the author, Moderators and
  Admins, with a required note that goes in the change log (action `relabel`). A grow report
  with no text cannot become a note. Turning a grow report into a note drops its "to" date
  (logged) and hides its custom field values, which are kept.
- **Moderator's reason (D57).** A Moderator or Admin editing someone else's report must
  give a reason; it is logged as one `moderator_edit` entry next to the field changes.
- Tests: 368 pass (8 new). Checked on the test copy with curl as a test grower, a visitor,
  a test Moderator and a test Admin. The pages were not looked at in a browser.

## 2026-12-06 — Phase 6 step 2: notes and grow reports

Rules: D42–D44. Migration `0018_create_reports.sql`, applied.

- **Notes and grow reports** on a grower copy (written by its holder) and on a Growout
  (written by whoever may edit it). One kind of record with two labels, chosen with "Add a
  note" or "Add a grow report". New area `src/Reports/` (`Report`, `ReportKind`,
  `ReportRepository`, `ReportService`, `ReportController`), form in `templates/reports/`,
  list in `templates/partials/report-list.php`.
- Each has the date it describes (today is filled in), text, and a "Private" box. A grow
  report also shows the custom fields of record type `report`; a note does not.
- **Shown** on the copy page, the Growout page, and the plant page (the reports of all its
  copies, each linked to the grower's record). Private ones are seen by their author,
  Moderators and Admins. A holder who does not show their name is not named as author.
- **Edit:** the author, Moderators and Admins. **Strike out:** Moderators and Admins, with a
  reason; the entry stays on record, hidden from everyone but its author, Moderators and
  Admins, and closed to edits.
- Reports of a removed plant's copies are hidden and locked with it.
- Tests: 360 pass (23 new, in `tests/Reports/`), including permissions and the form token on
  every POST address and a rollback test.
- Checked on the test copy with curl as a test grower, a visitor and a test Moderator: add
  (public, private, grow report), refuse an empty note, edit, strike out, and what each
  viewer sees on the copy and plant pages. The pages were not looked at in a browser.

## 2026-12-06 — Picking out is for the Growout's own grower (D53)

After step 1 the owner decided that Moderators and Admins do not pick plants out of someone
else's Growout (D53, replacing part of D17). `PlantService::canPickOut()` now allows only the
person who added the Growout; the button is hidden and the address refused for everyone else.
D54 records the owner's wording on clones; the code already worked that way.

## 2026-12-06 — Phase 6 step 1: grower copies ("My collection")

Rules: D36–D41, D47 (first half), D52. Migration `0017_create_grower_copies.sql`, applied.

- **Grower copies.** A signed-in member records that they hold a plant with "I grow this
  plant" on the plant's page: one copy per plant per member, no approval. New area
  `src/Collections/` (`GrowerCopy`, `GrowerCopyClone`, `GrowerCopyRepository`,
  `GrowerCopyService`, `GrowerCopyCloneService`, `CollectionController`), templates in
  `templates/collections/`.
- **Automatic copy (D37).** Picking a plant out of a Growout gives the person picking it a
  copy in the same transaction. The direct-entry form has "I grow this plant", ticked by default.
- **The copy page** `/copies/{id}` is open to everyone: plant, holder, status, date acquired,
  received from (a member or a typed name), custom fields (`grower_copy`). The holder,
  Moderators and Admins edit it, record it as no longer held (date required, short note) and
  set it back to growing; both are logged.
- **Clones (D38).** Inside a copy the holder can list clones, one line each with a label;
  each can be relabelled, ended on its own and set back to growing.
- **"Held in N collections" (D40)** on the plant page counts growing copies and names the
  holders who allow it. Only the holder can turn their name off; it is then hidden on the
  copy page too.
- **My collection** (`/my/collection`), in the menu for signed-in members.
- **Cross pages (D47).** A Directional Cross page and a Seed Cross page list the Individual
  Plant Records that come from them through their Growouts (ID, name, stage, Growout);
  removed plants are left out. No photos yet.
- **Removed and merged plants.** Their copies stay with the record, hidden and locked; a
  restore brings them back. A merge does not move copies. (For the owner to confirm; see
  `PHASE6_PLAN.md`, "Step 1 as built".)
- Tests: 337 pass (37 new, in `tests/Collections/`), including permissions and the form token
  on every POST address, and a rollback test (a pick-out whose copy fails saves nothing).
- Checked on the test copy with curl as a test grower: add, details, clone, end clone, end
  copy, plant page, My collection. The pages were not looked at in a browser.

## 2026-12-06 — Phase 6 plan (no code)

`docs/PHASE6_PLAN.md`: grower copies, notes and grow reports, photos; proposed tables, code
layout, four steps with estimates, and 17 questions for the owner. Waiting for answers.

## 2026-12-06 — Phase 5 review fixes

From the review of the Phase 5 code (`docs/agent-reports/2026-12-06-P5-plants-review.md`,
0 high / 3 medium / 6 low) and two signed-in browser tests (18 of 18 checks passed).

- **M1 (D35):** a parent linked to a plant record that was later removed keeps its link; the
  ID is shown as "removed" on the cross and plant pages.
- **M2:** a merge now also moves the links held by removed plants, so one restored later names
  the kept record. The ancestor check treats a merged record as the record it was merged
  into, so an old link cannot hide a circle.
- **M3:** a Growout's sown date cannot be moved to after a date one of its plants was picked out.
- **L1, L3:** one check, `PlantService::guardEditable()`, runs before and inside the saving
  transaction of an edit, a stage change and a parent link. A removed record is refused with
  "has been removed", also for Moderators.
- **L2:** the `/plants` search reads the text the same way as `/crosses`
  (`CrossSearch::searchKey()`, `podAndPollen()`): "flava x purpurea" finds the plant, and a
  lone "×" no longer lists plants that have no parents.
- **L4:** `ARCHITECTURE.md` no longer says the removal columns are unbuilt; a comment cited D28 for D32.
- **Layout:** space above sub-headings inside a card; "Show all" stays on one line; ID hints
  show the full form (SARR-000012); the same-name message appears only when an edit changes
  the name; the merge button reads "Merge into that record".
- Tests: 300 pass (8 new, in `PlantRemovalTest` and `PlantServiceTest`). The layout changes
  were not looked at again in a browser.
- Left for later: L5 (logic written twice; the long `PlantController`).

## 2026-12-06 — Phase 5 step 3: parent links, same-name warning, remove and merge

Phase 5 is now complete. Rules: D9, D20, D27, D28.

- **Parent links.** A parent of a Directional Cross, or of a plant entered directly, can be
  linked to that parent's own plant record: type its ID in "Parent plant records" on the
  cross or plant page; save the box empty to unlink. For whoever may edit the record. The
  typed name always stays. A plant from a Growout shows its cross's links and is linked
  there. A linked parent shows its SARR- ID beside the name, and the parent's page lists
  where it is "Used as a parent".
- A link is refused when the record does not exist or was removed, and when it would make a
  plant its own ancestor (directly, through other links, or through the cross it came from).
- **Same-name warning.** After saving a plant whose name another plant already has, a
  message names the other records; the plant page shows them under "Same name".
- **Remove** (Moderators and Admins, reason required): the record is hidden from lists,
  searches and the Growout's count; its address answers "removed" (status 410) with who and why.
- **Merge** (same people, reason required): for two records of one plant. The record merged
  away is hidden and its address forwards to the kept one, also when that one is merged later.
- New code: `Plants\ParentLinkService`, `Plants\PlantRemovalService`,
  `templates/plants/removed.php`, `templates/partials/parent-link-form.php`; addresses
  `POST /plants/{code}/parents|remove|restore|merge` and `POST /crosses/{code}/parents`;
  migration `0016_add_parent_links_and_plant_removal.sql` (applied to the site database
  after backup `2026-12-06_phase5-step3-before`).
- Tests: 292 pass (23 new: `ParentLinkTest`, `PlantRemovalTest`). Checked on the test copy:
  linking, the same-name message, merge and remove sent as the test grower and test
  moderator; the resulting pages looked at in the browser as a visitor. The link forms and
  the Moderator tools were not looked at in the browser signed in.

Choices made while building, confirmed by the owner on 2026-12-06 and recorded as D29–D34:

1. **Restore.** A removed record can be brought back by a Moderator or Admin from its
   "removed" page, unless its Growout has since filled up. A merged record cannot.
2. **What a merge moves.** Only parent links that pointed at the merged record. Its name,
   stage, stage history and custom fields stay with it and are not copied to the kept record.
3. **Merging relatives is refused**: two plants where one is recorded as an ancestor of the other.
4. **A link is dropped when that parent's typed name is changed** to a different name
   (a change of capitals or spacing keeps it), on plants and on crosses.
5. **The same-name warning comes after saving**, as a message, not as an extra confirm step.
6. A removed plant frees its place in the Growout's "germinated" count.

Known gap: two Directional Crosses whose parents are typed differently but linked to the same
two plant records are not detected as the same cross; the duplicate check still compares names.

## 2026-12-06 — Phase 5 step 2: Candidate stage and stage history

A plant can now be marked as a Candidate, and the list can be narrowed by stage. Rule: D26.

- **Mark as a Candidate / set back**, on the plant page, for the person who added the plant,
  Moderators and Admins. A note saying why is required (one line, up to 500 characters).
  Only Individual Plant Record and Candidate are set by hand; the higher stages wait for
  community review (Phase 7) and are refused here.
- **Stage history** on the plant page, visible to everyone: when, from, to, note, by whom.
  Kept in the new table `plant_stage_history`, written in the same transaction as the stage
  and the change log entry. Entries are never edited or deleted.
- **Stage pill** beside the plant's ID in the page heading, as well as in the list.
- **Stage filter** on `/plants` (a dropdown beside the search box, `?stage=candidate`). It
  works together with the search text and is kept in the page links.
- New code: `Plants\PlantStageService` (rules), `StageHistoryRepository`, `StageChange`,
  `Stage::isSetDirectly()`; address `POST /plants/{code}/stage`; migration
  `0015_create_plant_stage_history.sql` (applied to the site database after backup
  `2026-12-06_phase5-step2-before`). `PlantRepository::page()` / `count()` and
  `PlantSearch::plantsNamed()` take an optional stage.
- Tests: 269 pass (11 new, `tests/Plants/PlantStageTest.php`). Checked on the test copy: the
  stage change sent as the test grower (missing note refused, then saved); the plant page with
  its history and the filtered list looked at in the browser as a visitor. The stage form
  itself was not looked at in the browser signed in.

## 2026-12-06 — Phase 5 step 1: Individual Plant Records

A unique plant now gets a permanent ID (`SARR-000001`) and its own page. Rules: D17–D24.

- **Pick out a plant from a Growout** (button on the Growout page, for whoever may edit that
  Growout). The plant belongs to the Growout and shows the parents of its Directional Cross;
  correcting the cross corrects the plant. The Growout page lists its plants and says how many
  of the germinated seedlings have a record.
- **Add a plant directly** at `/plants/new` (any signed-in member): both parents as typed
  names, or "Not from a recorded cross".
- No more plants can be picked than germinated, when that number is recorded; and
  "germinated" cannot then be edited below the number picked. Both are checked inside the
  saving transaction.
- **Plant page** `/plants/SARR-000017`: name, stage pill, parents, where it came from (with
  links up the chain), date picked out or acquired, custom fields (private ones only for the
  person who added it, Moderators and Admins). **Edit** for the same people.
- **Plant list** `/plants`: newest first, 50 a page, search by name or parent. Either search
  box (`/plants`, `/crosses`) accepts any record ID, now including `SARR-`. "Plants" is in the menu.
- Every plant starts as an Individual Plant Record. The stage list (`Plants\Stage`) is in
  place; changing stage comes in step 2.
- New code: `src/Plants/` (`Plant`, `Stage`, `PlantRepository`, `PlantService`, `PlantSearch`,
  `PlantController`), `templates/plants/`, migration `0014_create_plants.sql` (applied to the
  site database after backup `2026-12-06_phase5-step1-before`). `GrowoutService` and
  `CrossSearch` now take a `PlantRepository`.
- Tests: 258 pass (23 new in `tests/Plants/`). Checked on the test copy: list, plant page and
  Growout section in the browser as a visitor; add, validation and permissions signed in as
  the test grower by sending the forms. The add form's layout was not looked at in the browser.
- Not yet (steps 2 and 3): Candidate and stage history; parent links to plant records; the
  same-name warning; remove and merge.

## 2026-12-06 — `/crosses` page by page; Phase 5 plan

- The crosses overview shows 50 crosses a page, newest first, with Previous / Next links and
  "Page 2 of 5 (51–100 of 201)". A search is counted and paged on its own and keeps its text
  in the links. A page number past the end shows the last page; nonsense shows page 1.
  With 201 crosses the page is about 35 KB instead of about 128 KB.
- Reusable parts for later lists (plants): `Core\Pagination`, `templates/partials/pagination.php`
  and the `.pagination` styles. `DirectionalCrossRepository::overview()` now takes a limit and
  offset, with `overviewCount()` sharing its filter; `CrossSearch::crossesNamed()` returns the
  page's rows and its `Pagination`.
- Checked in the browser on the test copy with the seeded data (201 crosses).
- Tests: 235 pass (10 new: `PaginationTest`, paging in `CrossSearchTest` and
  `DirectionalCrossControllerTest`).
- `docs/PHASE5_PLAN.md`: the plan for Individual Plant Records, with 13 questions for the
  owner. Approved the same day; the answers are D17–D28 in `docs/DECISIONS.md`. Nothing of
  Phase 5 is built yet.

## 2026-12-06 — Core fixes and request tests (B4a M5, B4b M5, M3, M2b)

- Rate-limit keys (email and visitor addresses in `rate_limits`) are now hashed with a site
  secret (`hash_hmac`), so a copy of the database alone no longer lets someone work the
  addresses out (`Core\RateLimiter`). Fixes B4b M3.
  - New setting `security.secret`, set per computer in `config/config.local.php` (example and
    how to make one in `config.local.example.php`). Sign-in and registration stop with a clear
    error if it is missing or shorter than 32 characters. This PC has one.
  - Attempts counted before the change no longer match; they expire within a day.
- Migrations are fingerprinted (B4b M2b): migration `0013_add_migration_checksums.sql` adds
  `schema_migrations.checksum`; `Core\Migrator` records a SHA-256 for each applied file and
  refuses to run while an applied file has been changed or is missing.
  `tools\migrate.php --status` lists such files as CHANGED. The 12 files applied earlier were
  fingerprinted as they are now. Applied to the site database (backup
  `2026-12-06_w1-step2-before` taken first).
- New tests through `App::handle()`:
  - every `/admin` route refuses Growers and Moderators (403) and sends visitors to sign-in;
    the routes are read from `config/routes.php` (`Router::routes()` is new), so new admin
    routes are covered automatically. Covers B4a M5.
  - a POST without, or with a wrong, form token is refused (400) and saves nothing; wrong
    method gives 405 with `Allow`; unknown addresses give 404. Covers B4b M5.
  - Neither set found a fault in the site.
- The suite runs in about 11 seconds instead of about 2 minutes: test accounts whose password
  is never checked share one cheap hash (`TestCase::unusedPasswordHash()`).
- Tests: 225 pass (17 new).

## 2026-12-06 — Field Builder rule fixes (B4a M2, M3, M4)

- Dependent dropdowns could lose their check: retire the dependent field, retire its parent,
  restore the dependent, and the form offered every choice with nothing to check it against.
  Now a dependent field cannot be restored while its parent field is retired, and a new or
  active field cannot be pointed at a retired field (`FieldDefinitionService`). Fixes M2.
- Stored parent and child choices can no longer be made to disagree (M3):
  - a choice that records have chosen cannot move to another parent choice (rename still works);
  - once records use a field, its "Depends on" field is locked, with its input kind and list;
  - a list's parent list cannot change while a field uses the list (it was already refused
    while the list had choices).
- Every changing method in `FieldDefinitionService` and `OptionListService` now reads the
  current rows, checks the rules, saves and writes the change log inside one
  `Database::transaction`, so a failure part-way leaves nothing half-saved and two saves at
  the same moment cannot slip past a check. Fixes M4.
- `docs/ARCHITECTURE.md` (Custom fields) lists the new rules.
- Tests: 7 new in `FieldDefinitionServiceTest` and `OptionListServiceTest` (208 pass).
- No migration; the database is unchanged.

## 2026-12-05 — Late fixes: "A × B" search, Date field input (B3c, B4a M1)

- Cross search: text with × or x in it ("flava x purpurea") now also finds crosses whose pod
  parent contains the first half and pollen parent the second half, in that direction
  (`CrossSearch::podAndPollen`, `DirectionalCrossRepository::overview`). Fixes the B3c FAIL.
- Custom Date fields: a year, month or day sent as a list now gives a message on the form
  instead of an error page (`FieldValueService`). Fixes B4a M1.
- Tests: `CrossSearchTest::testPodAndPollenCanBeNamedShortly`,
  `FieldValueServiceTest::testDatePartSentAsAListGivesAMessageNotACrash` (201 pass).

## 2026-12-05 — Batch B part 2 (agents): timing, browser tests, Phases 2–3 review

No code changes; reports only (`docs/agent-reports/2026-12-05-B2…`, `B3a…`, `B3b…`, `B4a…`).
- B2: every crosses page answers in 8–12 ms on 200 crosses / 1,500 growouts; `/crosses` has
  no paging (128 KB at 200 crosses).
- B3a (visitor, Grower B) 15/15 and B3b (Grower A, Moderator, rules D14/D16, loss cap,
  strike-out) 15/15 passed in the browser. B3c (search and time zones) not run yet.
- B4a review of `src/Users/`, `src/Fields/`: 0 high, 5 medium, 11 low; not fixed yet.

## 2026-12-05 — Fixes from the Core review (B4b M1, L1, M4, M2a)

- `tools/test-env.php off` refuses, deleting nothing, if the copy path is the real database
  (`TestEnvironment::deactivate()` and `deleteCopyFiles()` now check, as `on` already did).
- The "back to this page after sign-in" address refuses spaces, control characters and
  backslashes, so `/<tab>/evil.example` can no longer become a link to another site.
- Stack traces leave out function arguments (`zend.exception_ignore_args`), so the debug
  page never shows a password.
- The migrator stops on a `.sql` file that is not named `0001_lower_case.sql`, instead of
  skipping it silently. ARCHITECTURE: no `BEGIN`/`COMMIT`/`PRAGMA` in migrations.
- Still open from that review: migration checksums (M2b), keyed rate-limit hashes (M3),
  a CSRF test through `App::handle()` (M5) and the low findings. 199 tests.

## 2026-12-05 — Batch B part 1 (agents): test data tool, docs fixes, Core review

- `tools/seed-test-data.php` (B1): fills the test copy only (refuses otherwise) through the
  services: 10 accounts, 200 crosses (20 reciprocal pairs), 600 Seed Crosses, 1,500 Growouts,
  about 3,000 losses, in about 15 seconds. Same data on every run.
- Docs fixes from the A1 check (B5): route lists in every controller docblock, constraints
  in DATA_MODEL, planned items labelled, full paths. Comments and docs only.
- Review of `src/Core/` (B4b): 0 high, 5 medium, 13 low; see
  `docs/agent-reports/2026-12-05-B4b-core-review.md`. Not fixed yet.

## 2026-12-05 — Review fixes, step 3: test clean-up

- `App`'s constructor also takes an optional `Database` and `Session` (for tests and tools).
- `Session::inMemory()`: a session kept in the object, with no cookie or PHP session.
- The controller tests use both, so the reflection trick and
  `tests/Crosses/session-active-override.php` (a namespace function override) are gone.
- The site's behaviour is unchanged. 197 tests.

## 2026-12-05 — Review fixes, step 2: each person's time zone (D13)

- Times stay stored in UTC; pages now show them in the viewer's time zone. Visitors and
  members who have not chosen one see the site default, `app.display_timezone`
  (America/Los_Angeles).
- My account has a "Time zone" section (`POST /account/time-zone`,
  `AccountService::setTimeZone()`, change logged). An empty choice goes back to the default;
  a stored zone PHP no longer knows also falls back to it.
- New `Core\LocalTime`; templates use `View::localDate()` / `localDateTime()` instead of
  cutting the stored text.
- Migration `0012_add_user_time_zone.sql` (`users.time_zone`).
- 194 tests.

## 2026-12-05 — Review fixes, step 1: rules and bugs (from the Batch A reports)

- Transactions start with `BEGIN IMMEDIATE`; rule checks (duplicate crosses, loss totals,
  reciprocal links, date rules) now run inside the transaction, so two saves at the same
  moment cannot both pass.
- D14: a growout cannot be sown before its Seed Cross's harvest date, when one is recorded.
- A Seed Cross's cross or harvest date cannot be moved after one of its growouts was sown.
- Before germination is counted, losses cannot pass the seeds sown, and seeds sown cannot
  be lowered below the losses.
- D16: reciprocal links a Moderator made by hand survive parent-name edits.
  Migration `0011_mark_hand_made_reciprocals.sql` (`directional_crosses.reciprocal_by_hand`).
- Seed Cross "Made by" rejects unknown values with a message; tampered date boxes (arrays)
  give a form error instead of a crash.
- Saving an unchanged form says "No changes to save."; removing a reciprocal link that is
  already gone says so. Service `update()` methods now return whether anything changed.
- Strike-out: the role is checked before the ids; the log records the new value as `0`.
- The loss note limit in the template comes from `GrowoutService::LOSS_NOTE_MAX`.
- 184 tests.

## 2026-12-05 — Phase 4 step 4: crosses overview and search; growout fixes

- `/crosses` overview (`Crosses\CrossSearch`, `DirectionalCrossRepository::overview()`):
  - each cross shows how many Seed Crosses and Growouts it has
  - a search box: a record ID (DC-4, sc 12, GO000003, any case) goes straight to that record, or
    says there is no such record; other text finds crosses whose parents contain it, compared like
    duplicate crosses (case, spaces and "x"/"×" ignored; "flava x" works too)
  - breadcrumbs were already on every crosses page
- Growout rules (`GrowoutService`):
  - the sown date cannot be moved after a recorded loss
  - "germinated" cannot be cleared once counted while losses count against it
  - Moderators and Admins can strike out a wrong loss entry with a reason: it stays listed,
    crossed out, with who/when/why, no longer counts towards the total lost, and is change-logged.
    Migration `0010_strike_out_growout_losses.sql`; route `POST /growouts/{code}/losses/{loss_id}/strike`.
- `Core\Router` now refuses a route placeholder with a bad name (such as `{lossId}`) instead of
  silently never matching it.
- Tests: 136 passing. Browser check on the test copy: Grower A chain, both new edit errors, no
  strike-out button for growers, Moderator strike-out, ID and name search.

## 2026-12-05 — Test copy of the database (tooling for browser checks and helper agents)

- `tools/test-env.php on|off|status` (`Core\TestEnvironment`):
  - `on` copies the real database with `VACUUM INTO` (read-only connection) to
    `storage/database/test-copy.sqlite`, makes five test accounts in the copy only
    (`Users\TestAccounts`: Admin, Moderator, Grower A, Grower B, a blocked Grower; passwords in
    `storage/test-accounts.txt`), then writes `config/test-env.local.php` to point the site at it.
  - While on, every page shows a "Test copy" banner, and the sign-in cookie has its own name, so a
    test sign-in can never carry over to the real database (whose future ids match the test accounts').
  - `off` deletes the override, the copy and the accounts file. `status` says which database is in use.
  - Refuses if the copy path is the real database, or if the copy is already in use.
- `Config::load()` lays `test-env.local.php` on top of `config.local.php`; `Config::with()` added.
- `Users\TemporaryPassword` now makes the passwords for both `tools/create-user.php` and the test accounts.
- Tests: 126 passing. Checked by hand: on, sign in as test Admin and Grower A, blocked account refused,
  off, real database checksum unchanged.

## 2026-12-05 — Phase 4: breeding hierarchy (in progress)

Step 1, Directional Crosses:
- Migration `0007_create_directional_crosses.sql`.
- Pages (`Crosses\DirectionalCrossController`, rules in `DirectionalCrossService`):
  - `/crosses`: every cross, newest first (in the menu for everyone)
  - `/crosses/new`: record a cross (signed-in growers)
  - `/crosses/DC-000001`: the cross, its reciprocal and its custom fields; `dc-1` also works
  - `/crosses/DC-000001/edit`: for its creator, Moderators and Admins
- The same pod × pollen pair can be recorded only once. Capital letters, extra spaces and
  "x" for "×" are ignored when comparing (`Crosses\ParentName`). The form links to the existing cross.
- A × B and B × A are linked as reciprocals automatically. Moderators can link or unlink them by hand.
- `Core\RecordCode` builds and reads public IDs (DC-000001) from the database id.
- Owner decisions D9–D12 added to `DECISIONS.md`.
- Tests: 95 passing.

Step 2, Seed Crosses:
- Migration `0008_create_seed_crosses.sql`.
- Pages (`Crosses\SeedCrossController`, rules in `SeedCrossService`):
  - "Add a Seed Cross" on each Directional Cross page, which also lists its Seed Crosses
  - `/seed-crosses/SC-000001`: who made it, cross date, harvest date, seeds, custom fields
  - `/seed-crosses/SC-000001/edit`: for its creator, Moderators and Admins
- Made by: the person adding the record, or a typed name (someone without an account).
- Cross date required (year alone is fine, can be approximate); the harvest cannot be before it.
- Tests: 103 passing.

Step 3, Growouts:
- Migration `0009_create_growouts.sql` (`growouts` and `growout_losses`).
- Pages (`Crosses\GrowoutController`, rules in `GrowoutService`):
  - "Add a Growout" on each Seed Cross page, which also lists its Growouts
  - `/growouts/GO-000001`: grower, sown date, seeds sown, germinated, lost, alive now, losses, custom fields
  - `/growouts/GO-000001/edit`: for its creator, Moderators and Admins
- Grower: the person adding the record, or a typed name (someone without an account).
- Sown date required (year alone is fine, can be approximate); it cannot be before the cross was made.
- Germinated cannot be more than seeds sown, and cannot be edited below the total already lost.
- Losses are dated entries (date, number, note) added by the creator, Moderators and Admins. They cannot be
  edited or deleted. The total lost cannot be more than the number germinated.
- `Core\PartialDate` gained `fromFormArray()`, `isSurelyBefore()` and `toFormArray()`, shared with Seed Crosses.
- Tests: 119 passing.

## 2026-12-05 — Phase 3: Field Builder

- Migrations: `0005_create_option_lists.sql` (lists and their choices) and
  `0006_create_field_definitions.sql` (custom fields and their values).
- Admin home (`/admin`) links to Users, Fields and Dropdown lists. The Admin menu item now goes there.
- **Admin > Dropdown lists** (`Fields\OptionListAdminController`, rules in `OptionListService`):
  - add, rename, retire, restore and delete lists
  - add choices in bulk (one per line, duplicates skipped), rename, reorder, sort A–Z, retire, delete
  - dependent lists: each choice belongs to a choice in a parent list (Variety → Species)
  - a list or choice that is in use can only be retired, never deleted
- **Admin > Fields** (`Fields\FieldAdminController`, rules in `FieldDefinitionService`):
  - for each kind of record (Directional Cross, Seed Cross, Growout, Plant, Grower copy, Report):
    its built-in fields, plus custom fields you add, edit, reorder, retire and delete
  - input kinds: short text, long text, whole number, decimal, yes/no, date (year only is fine,
    can be approximate), dropdown, tick boxes
  - options per field: help text, section heading, required, public or private
  - once a record has a value, a field's input kind and list are locked, and it can only be retired
  - a **form preview** for each kind of record runs the real checks without saving anything
- `FieldValueService` reads, checks, saves (with change-log entries) and displays custom values.
  The record pages in Phases 4–6 use it.
- `Core\PartialDate` for dates like "2024", "Apr 2024" or "c. 2024". Years from 1800 to next year.
- `public/assets/js/dependent-select.js` shows only the Varieties of the chosen Species on forms.
- Tests: 78 passing (adds partial dates, lists, fields and field values).
- No fields or lists were prefilled. They are added with the owner, one kind of record at a time.

## 2026-12-05 — Phase 2: accounts and roles

- Migrations: `0002_create_users.sql`, `0003_create_change_log.sql`, `0004_create_rate_limits.sql`.
- Accounts (`src/Users/`): register, sign in and out, a My account page (name, email, where you
  grow, whether to show it, growing zone) and password changes.
  - Passwords are hashed with PHP's `password_hash`.
  - Changing your email needs your current password.
- Abuse protection:
  - a sign-in lock after 5 failures per email (or 20 per visitor) in 15 minutes
  - at most 5 new accounts per visitor per day
  - a hidden anti-spam field on registration
  - visitor addresses are stored only as hashes
- Roles: Grower, Moderator, Admin (`Users\Role`).
  - Admin > Users can change roles and block or unblock accounts. Blocking needs a reason.
  - Admins cannot change their own role or block themselves, and cannot block another Admin.
- The change log (`Audit\ChangeLog`) records every account creation, profile field change,
  password change (not the password), role change and block.
- The menu shows items by role (`config/navigation.php`). The header shows Sign in, or your name and Sign out.
- `tools/create-user.php` creates accounts of any role from the command line. The first Admin is
  made this way, never through a web form.
- Tests: 50 passing (account rules, admin rules, menu visibility, safe redirects).
- Not yet: password reset by email (needs a mail service, so it comes with hosting in Phase 11).

## 2026-12-05 — Phases 0 and 1: setup and foundation

- Created the project at `C:\xampp\htdocs\Sarr_Select_Reg`. Moved `CLAUDE.md` and the rebuild plan here.
- Recorded the owner's decisions in `docs/DECISIONS.md`.
- Core plumbing (`src/Core/`):
  - front controller and router with clean URLs
  - request and response objects, with security headers and a Content-Security-Policy
  - template views and the site layout
  - sessions, CSRF protection on every POST, one-time messages
  - a database wrapper with typed binding (booleans as integers)
  - a migration runner and error handling with logging
- The site layout follows the old site's look: dark green theme with a light-mode switch,
  rose accent, cards, stage pills, and a phone menu.
- Home, About and error pages.
- First migration: `0001_create_settings.sql`.
- Command-line tools: `tools/migrate.php`. Test runner: `tests/run.php`, with 28 tests
  covering the router, requests, database, migrations, config and views.
