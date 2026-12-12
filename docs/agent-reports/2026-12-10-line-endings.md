# Line endings: LF everywhere (item 5c, batch job 2), 2026-12-10

Opus 5.5 side session started by the supervisor. No code behaviour changed, no migration
run, the test site (http://localhost:8081/) left on and untouched, nothing under `storage\`
touched.

## What was found

The site folder was already almost all LF, not "mixed" as the handoff said. Outside
`storage\`, 23 files held a carriage return: 21 binary images (screenshots and a mock-up in
`docs/`, where the byte 0x0D is part of the picture) and 2 text files.

## Files changed, by folder

| Folder | Files | Change |
|---|---|---|
| `docs/agent-reports/` | 2 (`2026-12-05-A4a-visitor.md`, `2026-12-05-prep3-trial.md`) | the last line's CRLF made LF (1 byte each) |
| `src`, `templates`, `tools`, `tests`, `database`, `config`, `public`, top level | 0 | already LF |

Checked: for each changed file, the backup's bytes with `\r\n` replaced by `\n` equal the new
file exactly; `diff -rq` against the backup (outside `storage\`) shows only these two files.
No byte-order mark added; the last line still ends with a newline, as before.

New files: `tests/Core/LineEndingsTest.php` and `.editorconfig` (there was none): LF, UTF-8,
final newline, 4-space indent, trailing spaces kept in Markdown.

## Left alone, and why

- `storage\` (databases, backups, logs, import reports, photos): data, not code.
- Binary files (`.jpg`, `.png`, `.webp`): their 0x0D bytes are image data.
- `public/assets/vendor/heic-to/`: third-party code, kept as shipped (it had no CR anyway).
- `config/*.local.php` (`config.local.php`, `test-site.local.php`): settings for one machine,
  written by the owner or by `tools\test-env.php`; left out of the test so that a hand edit
  in a Windows editor cannot fail the suite. Both are LF today.
- No `.bat` or `.cmd` files exist.

## Migrations

`tools\migrate.php` uses `Core\Migrator`, which records a SHA-256 fingerprint of each applied
file, but `Migrator::checksum()` hashes the file with `\r\n` replaced by `\n` first, so a
change of line endings cannot upset it. The migrations held no carriage return anyway, so
nothing in `database\migrations` changed; they are covered by the test. No migration command
was run.

## The test

`tests/Core/LineEndingsTest.php` (beside the other whole-codebase checks in `tests/Core`; no
byte-order-mark test exists in the suite, despite the brief's mention of one):

- `testNoTextFileHoldsACarriageReturn`: every text file (by extension: php, sql, css, js, md,
  html, json, txt, htaccess, ini, editorconfig, xml, svg, csv, yml, yaml) in the top level and
  in `config`, `database`, `docs`, `public`, `src`, `templates`, `tests`, `tools`; fails
  naming each file that holds `\r`.
- `testTheSearchFindsTheCode`: the search finds over 400 files, the top level and this file,
  and not the vendor folder, so it cannot pass by finding nothing.
- The exclusions are the constants at the top of the class, with the reasons in one comment.
- Proved to fail: a probe file `docs/zz-cr-probe.md` with a CRLF made the suite report
  "1222 passed, 1 failed" naming it; the probe was then deleted.

## Checks

- Suite: **1223 passed, 0 failed** (1221 + 2).
- `tools\check-integrity.php` with `SARRREG_TEST_SITE` not set: exit 0, "10 checks, nothing found".
- `/` and `/plants` answer 200 on the real site (`http://localhost/Sarr_Select_Reg/`) and the
  test site (`http://localhost:8081/`).
- Backups: `2026-12-10_line-endings-before` and `2026-12-10_line-endings-done`.

## Usage (Max plan, `get_usage`)

- Before: 5-hour 32%, weekly 8%, Fable weekly 4%.
- After: 5-hour 33%, weekly 8%, Fable weekly 4%. Estimate 1–2 points; used under 1.

## Not changed

Neither `CLAUDE.md` says files are "kept as they were", so neither was edited.
