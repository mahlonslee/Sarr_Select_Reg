# Walk-through prep (REMAINING_WORK_ESTIMATES.md item 2a)

2026-12-10, a fresh session started by the supervisor session. Approved by the owner on
2026-12-10 at 4 to 6 points. **No code changed**, so no site-folder backup, no CHANGELOG
entry. 1074 tests pass. The sheet is `docs/WALKTHROUGH_SHEET.md`.

Method: the test site "beside" (migrated, then `seed-test-data.php --size=large`, then
`serve` at http://localhost:8081/), one curl cookie jar per role (visitor, Test Grower A as
the holder, Test Grower B as another member, Test Moderator, Test Admin). The data each case
needed was made by hand in the **test copy only**. Then the browser at 375 px. The test site
is **off** again; the real photos are intact (10 records, 20 files).

## 1. The five untried cases

| # | Case | Result |
|---|---|---|
| 1 | **Private custom-field rows in a public report.** Two report fields made in the copy, one public, one private, both filled on Grower A's public grow report 3668 | **Correct.** On the copy's page (`/copies/210`), the plant's page and the grower's page: the public row for everyone; the private row only for the holder, the Moderator and the Admin, marked "(private)"; never for a visitor or Grower B |
| 2 | **A plant whose every photo is private** (SARR-000079, its 5 photos set private) | **Correct.** Visitor and Grower B: no photo linked on the plant, copy, grower or list pages; `/photos/<id>/view` and `/thumb` answer 404; the header says "No photo yet", the Photos card "None yet."; no `og:image`. Holder, Moderator, Admin: all 5, marked private. *Wording note (on the sheet, A8):* the Photos card's intro still says "The main photo above is the one with the most votes" when there is none |
| 3 | **The Family strip, parent and offspring.** The seed links no parents, so DC-000023's pod parent was linked to SARR-000092 | **Correct and the same for all five viewers.** The offspring (SARR-002089, SARR-004715) show SARR-000092 as "pod parent"; SARR-000092 lists both as "offspring" after its 101 same-Growout relatives ("Show 12 more", "Showing 12 of 103."). With all of SARR-002089's photos made private it drops out of the strip for everyone, the holder and the Admin included, as D47 says ("only relatives with a photo every visitor may see"). On the sheet as a point to look at (A8) |
| 4 | **An unlisted member on Home and in "Plants picked out"** (Load User 296, on Home's "Newest growouts", and Grower A, who picked a plant out of GO-000725, switched off the list) | **Correct (D151 point 7, D153 point 2).** Their names stay, as plain text with no link, for all viewers; `/growers/4` answers "not found" to everyone, Grower A themself included; they are gone from the Growers list. *For job 8a (D161 item 3):* a "My Growers page" link on My account would lead an unlisted member to "not found"; on the sheet (B1) as a question |
| 5 | **`/growers` and a grower's page at 375 px** | **No sideways page scroll** (page width 375 on both). `/growers`: the table scrolls inside its card (893 px in 317), so the four counts are off to the right: on the sheet (A11) as a question. `/growers/4` (the big collector): fits; its two tables scroll inside their cards (444 and 608 px in 317) |

Nothing small needed fixing, so no test was added.

## 2. In the browser

- **1a, photo corners:** rounded, 6 px (`--radius` set, every photo `border-radius: 6px`),
  seen on the big collector's page at 375 px, dark theme.
- **1e, "Who runs the registry":** shown at the bottom of `/about`, reads cleanly at 375 px;
  still the draft for the owner to reword (sheet A2).
- **The Plants list's phone blocks (Job B)** at 375 px, both themes: one block per plant
  (photo, ID, name, makeup, parents, stage pill), From / Added by / Added hidden, page width
  375, readable in both themes. The "More filters" fold opened fits (its selects 177 to 256
  px wide). *Note on the sheet (A7):* a plant with no name or makeup shows a "—" line for
  each, so many blocks have two dash lines.

## 3. The sheet

`docs/WALKTHROUGH_SHEET.md`: how to use it, then Part A (13 public pages), Part B (8 member
pages and forms), Part C (10 Moderator and Admin pages), and "Anything else". Each page has
its address, its purpose, what to look at (what is new under D160 and the small fixes, and
what D161 will change, marked "not built yet"), and a "Your notes:" line. It is for the real
site at http://localhost/Sarr_Select_Reg/; the test site is off.

## Points for the supervisor

- **The usage reading changed plan mid-job.** At the start: Pro, 5-hour 6%, weekly 54%. At
  the end: **Max**, 5-hour 1%, weekly 0% (resets unchanged in date). The account seems to have
  moved to a new plan during the job, so this job's points cannot be measured; by tool calls
  (about 60) it was near the estimate. Per the global rules, `/status` is due after a plan
  change, and `model-registry.md` / `usage-baseline.json` may need the new plan (the owner's
  call).
- Seed oddities, not site faults: the large seed writes report dates in the future (e.g.
  "Dec 28, 2026") and links no plant as a parent.
