# Small fixes (REMAINING_WORK_ESTIMATES.md section 1, items 1a to 1f)

2026-12-10, a fresh session started by the supervisor session. Approved by the owner on
2026-12-10 at 3 to 5 points. No migration. 1074 tests pass (5 new).

## What was done

- **1a, photo corners.** `public/assets/css/site.css` sets `--radius: 6px` in the `:root`
  block (the radius most cards and boxes already use). The three photo rules that used
  `var(--radius)` now have rounded corners. Not looked at in a browser.
- **1b, the header pill.** `TraitState::pillLabel()` gives "Lidless Het." for a carrier (the
  "Het." of its label "Heterozygous (Het.)"). A plant that shows the trait keeps the trait's
  name alone ("Lidless"); the possible carriers and "?" still earn no pill. Tests and the
  header template's comment changed to match.
- **1c, the receipt's history note.** `LaterReceiptService::summary()` now writes plain
  words: "received c. Mar 2025; received as Seedling; number received 4; from Bog Nursery;
  who it came from is shown". The "Received as" choice is shown by its list label, a member
  source by their name (as they were when the line was written). `LaterReceiptService` now
  takes a `UserRepository` (wired in `App::laterReceiptService()`). The real database has
  no receipt history rows yet, so no old note needs rewording. New test:
  `LaterReceiptTest::testTheHistoryNoteNamesAMemberSourceInPlainWords`; two tests updated.
- **1d, wording only (the owner's choice).** A grower's page still shows the grower, a
  Moderator and an Admin the private photos and details inside public reports, marked
  "private". The line under the numbers now says so to them: "Private photos and details
  inside these reports are shown only to you [the grower] / this member [a Moderator or
  Admin], Moderators and Admins, marked "private"." A visitor and other members keep
  "Nothing private is shown." (true for them). The controller passes `isOwnPage` and
  `seesPrivate`; the comments at the top of `templates/growers/show.php` and in
  `GrowerReader` were corrected. New test:
  `GrowerPageTest::testTheLineAboutPrivateThingsIsTrueForEachViewer`.
  **Not changed:** D153 point 1 in `DECISIONS.md` still says the page is "the same for
  everyone" (that file was being edited by another session). The decisions review may want
  to note finding 1's outcome there.
- **1e, "Who runs the registry".** `templates/pages/about-who-runs.php` now holds a
  **draft the owner can reword**, naming no one:

  > The registry is a community record of Sarracenia selections in cultivation, from the
  > crosses growers make to the plants that become Selects, Cultivars and Registered
  > Cultivars. It is run by its owner, who keeps the site online and looks after its rules.
  >
  > Growers enter and document their own records. Moderators and Admins look after the
  > records of everyone, and approve a plant's move to the higher stages as set out above.

  The file's comment says it is a draft. No way to reach the owner is given.
- **1f, "Array to string conversion".** The cause: on 2026-12-06 line 14 of
  `partial-date-input.php` was `$year = (string) ($value['year'] ?? '');`. A hand-made
  request that sent a date box as a list (`report_date[year][]=2026`) was refused by the
  service, and drawing the form again turned the list into text (the backup
  `2026-12-06_before-phase6-step1` has the old line). It had already been fixed that day
  (CHANGELOG, Phase 6 step 1: the partial draws such a box empty), with one controller test.
  Added `tests/Core/PartialDateInputTest.php` (3 tests): the partial itself, with every part
  sent as a list, a plain date, and no value. Nothing new in the error log.

## Usage

5-hour window 50% at the start, 58% before the docs: about 8 points, **over the 3–5
estimate**. The figure is the account's, so another session's use may be in it; the code
was finished when it was read, and only the short docs were written after it.

Backups: site folder `2026-12-10_small-fixes-before` and `-done`.
