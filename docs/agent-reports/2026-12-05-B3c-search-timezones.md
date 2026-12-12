# B3c: search and time zones (test copy, browser)

> **Supervisor note:** agent fixer (Sonnet 5.5), 64K tokens, 17 tool uses, 55 s; the
> "one script per form" brief kept it well inside its turn limit. The check-3 FAIL is
> confirmed and explained: the search matches the literal text "pod × pollen", so
> `flava × s. purpurea` finds the cross but `flava × purpurea` does not (the stored key is
> `s. purpurea`). Not a regression. Fix for later: when the text contains ×, match the
> part before it in the pod parent and the part after it in the pollen parent.

Searches were run as a visitor, using page requests from the browser tab (fetch) and reading the returned pages. Time-zone steps used the real forms.

| # | Check | Expected | Result | Notes |
|---|-------|----------|--------|-------|
| 1 | `flava` | Only crosses with flava in a parent; count; Show all link | PASS | "Show all 80 crosses match "flava"", every row has flava; Show all links to /crosses |
| 2 | `FLAVA` | Same as `flava` | PASS | Same 80 crosses, same order |
| 3 | `flava x purpurea` and `flava × purpurea` | Crosses with flava pod and purpurea pollen | FAIL | /crosses?q=flava%20x%20purpurea and ?q=flava%20%C3%97%20purpurea both show "No crosses have a parent matching "flava x purpurea"" (and with ×). Matching crosses exist, e.g. DC-000155, DC-000062, DC-000114. |
| 4 | `DC-150`, `dc 150` | Jump to /crosses/DC-000150 | PASS | Both end at /crosses/DC-000150 |
| 5 | `SC-300`, `GO-1200` | Jump to the record page | PASS | /seed-crosses/SC-000300 and /growouts/GO-001200 |
| 6 | `DC-999999` | Clear not-found message | PASS | "There is no record DC-999999." on the crosses list (HTTP 200) |
| 7 | `zzzz` | Clear no-match message | PASS | "No crosses have a parent matching "zzzz"." |
| 8 | `<b>bold</b>` | Shown as text, escaped | PASS | Message shows the literal text; no <b> element in the page; source has &lt;b&gt; |
| 9 | Account Time zone section | "Site default (America/Los_Angeles)" selected | PASS | Section "Time zone" present; 420 options, first value empty |
| 10 | Save Asia/Tokyo | "Your time zone is saved." | PASS | DC-000001 date before: "Added by Dan Slee, 2026-12-05" |
| 11a | DC-000001 date in Tokyo time | Date shown in Tokyo time | PASS | Now "2026-12-06" (one day later) |
| 11b | Unknown value `Mars/Base` | "Choose a time zone from the list." | PASS | Shown (page served with HTTP 422, at /account/time-zone) |
| 12 | Set back to Site default; sign out | Saved; "You are signed out." | PASS | Saved message shown, "Site default (America/Los_Angeles)" selected; sign-out message shown |

**Fixed 2026-12-05 (supervisor):** check 3. "A x B" now splits at × and matches pod and
pollen parents separately; covered by `CrossSearchTest::testPodAndPollenCanBeNamedShortly`.

Counts: PASS 12, FAIL 1 (check 3), NOT RUN 0. (Rows 11a and 11b are two parts of check 11; 13 rows, 12 PASS, 1 FAIL.)
