# B3a - Visitor and Grower B permission test (test copy)

Run 2026-12-05 on http://localhost/Sarr_Select_Reg/ (test copy banner shown). Visitor pages were read by page-context fetch and the accessibility tree; the new cross and the no-change save were done through the form.

| Check | Expected | Result | Notes |
|---|---|---|---|
| 1 Visitor /crosses | Lists crosses, no "Record a cross" | PASS | Only link matching is "Sign in"; list shows DC-000201 etc. |
| 2 Visitor /crosses/DC-000050 | Seed Crosses table; no Edit, no Add a Seed Cross, no reciprocal form | PASS | No forms on page; reciprocal DC-000155 shown as plain text only. |
| 3 Visitor SC-000050 and GO-000050 | No Edit, no Record a loss form, no strike-out | PASS | No forms or buttons on either page. GO-000050 shows an existing struck-out loss as text. |
| 4 Visitor /crosses/DC-000050/edit and /crosses/new | Sent to sign in | PASS | Both end at /sign-in?next=... with "Please sign in first." |
| 5 Visitor /account and /admin/users | Sent to sign in | PASS | Both end at /sign-in?next=... |
| 6 Dates "Added by ..., YYYY-MM-DD" | Shown | PASS | "Added by Seed User 7, 2026-12-05" on DC-000050; same format on SC and GO. |
| 7 Sign in as Grower B | Header shows "Test Grower B" | PASS | Header link "Test Grower B" -> /account. |
| 8 Grower B /crosses | "Record a cross" shown | PASS | |
| 9 Grower B DC-000050 | No Edit, no reciprocal form | PASS | Only the header Sign out form is on the page. |
| 10 Grower B DC-000050/edit | Refused | PASS | HTTP 403 "Not allowed. Only the person who added this cross, Moderators and Admins can edit it." |
| 11 Grower B SC-000050/edit and GO-000050/edit | Refused | PASS | Both 403 "Not allowed" with matching owner/Moderator/Admin wording. |
| 12 Grower B GO-000050 | No strike-out buttons | PASS | Buttons on page: Light, Sign out, Menu only. |
| 13 Grower B /admin/users | Refused | PASS | HTTP 403 "Only Admins can open this page." |
| 14 Record cross "S. test pod B" x "S. test pollen B" | Saves, shows Edit; no-change save says "No changes to save." | PASS | Created DC-000202 ("Recorded DC-000202"), Edit link and "Add a Seed Cross" shown, Added by Test Grower B, 2026-12-05. Saving /edit unchanged redirected to DC-000202 with "No changes to save." |
| 15 Sign out | "You are signed out." | PASS | Message shown on Home. |

Note: DC-000202 was left in the test copy (thrown away when testing ends).

Summary: 15 PASS / 0 FAIL / 0 NOT RUN
