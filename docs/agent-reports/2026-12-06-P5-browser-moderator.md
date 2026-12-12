# P5 browser test: Moderator tools on plant pages (2026-12-06)

Summary: 9 PASS / 0 FAIL / 0 BLOCKED / 0 NOT RUN (test copy banner was shown; X = SARR-000004; "Picked One" = SARR-000003, cross DC-000002, growout GO-000002)

| check | result | what you saw |
|---|---|---|
| 1 Grower B view and add | PASS | SARR-000001 had only the sign-out form: no Edit, stage form, Parent plant records or Moderator tools. Added "Layout Check" with no_cross as SARR-000004 (page warned about same-name SARR-000001, SARR-000002). |
| 2 Moderator view | PASS | Edit, parents forms, stage form, and a Moderator tools card with Merge and Remove forms; layout clean, buttons differ (outline vs filled). |
| 3 Remove | PASS | Empty reason: message "Give a reason for removing the record", plant still live. With reason: "This plant record was removed" page (HTTP 410) with remover, date, reason and Restore button; /plants no longer listed it. |
| 4 Restore | PASS | "Restored SARR-000004." and the normal page; listed in /plants again. |
| 5 Merge errors | PASS | (a) "A record cannot be merged into itself." (b) "There is no plant with the ID SARR-999999." (c) "Give a reason for merging the records". Records still live (forms were sent with fetch, same fields and CSRF token). |
| 6 Merge | PASS | Landed on SARR-000001 with "Merged SARR-000004 into SARR-000001. SARR-000004 now forwards here." Opening SARR-000004 ended on SARR-000001 with "SARR-000004 was merged into SARR-000001."; not in /plants; /plants?q=SARR-000004 ended on SARR-000001. |
| 7 Parent links | PASS | Picked One page says parents come from DC-000002 (no forms). DC-000002 had Parent plant records forms. Pod link to SARR-000001: success, "Test Pod P5 (SARR-000001)" on the cross page and on Picked One page; SARR-000001 shows "Used as a parent" card listing DC-000002 (pod parent). Pollen link to SARR-000003: "SARR-000003 comes from this cross, so it cannot be its parent." |
| 8 Remove Picked One | PASS | Removed with "Test removal"; GO-000002 no longer lists SARR-000003 and "Pick out a plant" is offered. |
| 9 Signed out | PASS | Removed page (410) shows heading and reason, no Restore button, no forms; SARR-000001 has no forms. |

Layout notes:
- /plants/SARR-000001 (Moderator tools card): looks fine; labels readable, nothing overlapping. The merge button is outline red and remove is filled red, clearly different.
- /plants/SARR-000001 (merge form): the hint "For example SARR-12." does not match the real ID format (SARR-000012).
- Merge button wording "Merge this record away" is slightly awkward.
- Empty-reason fields are marked `required`, so a real browser blocks empty submits before the server check; the server messages were only reached by script submit. Not a defect.
- Step 7 check of the "Picked One" page pod parent text was read truncated ("Test Pod P5 (SA..."); confirmed as SARR-000001 on a later read of the same page.
- The Moderator tools card also appears on the Picked One page below the Stage form; no overlap seen.
