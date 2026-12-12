# P5 browser test, plant pages, as Test Grower A (2026-12-06)

9 PASS / 0 FAIL / 0 BLOCKED (check 9 partly skipped, see table)

| check | result | what you saw |
|---|---|---|
| 1 Sign in, /plants | PASS | Test-copy banner shown; signed in; "Add a plant" button present on /plants; menu has Plants. (First sign-in attempt from a script raced a navigation and did not stick; second worked. Not a site fault.) |
| 2 /plants/new | PASS | Empty submit: HTTP 422, form again with "Please fix the problems marked below." and a message by each parent field. Layout Check with S. flava x S. leucophylla redirected to /plants/SARR-000001, "Added SARR-000001." |
| 3 Second plant, no_cross | PASS | SARR-000002 created; success plus warning "Another plant is also named ... SARR-000001. That is allowed..."; page shows "Same name" row. |
| 4 Parent links | PASS | Pod link to SARR-000002 gave "Linked the parent to SARR-000002." and "S. flava (SARR-000002)". Pollen linked to SARR-000001 gave error "A plant cannot be its own parent." |
| 5 Stage | PASS | Empty note: "Add a note saying why the stage is changing." With note: "SARR-000001 is now: Candidate.", Candidate pill in heading, history row, form now "Set back to Individual Plant Record" / "Set back" button. |
| 6 Edit | PASS | Pod parent changed to S. rubra: "Saved SARR-000001."; page shows "S. rubra" with no ID (link dropped), pollen unchanged. |
| 7 /plants?stage=candidate | PASS | Lists SARR-000001 only (shows S. rubra x S. leucophylla); stage dropdown sits beside the search box. |
| 8 Pick-out | PASS | DC-000002, SC-000002 (2 calls: made_by + cross year only), GO-000002 (germinated 1). Pick-out form saved "Picked One" as SARR-000003: shows Test Pod P5 / Test Pollen P5, "Picked out of GO-000002 (SC-000002, DC-000002)", breadcrumb links back. Reopening pick-out address redirected to GO-000002 with "All 1 seedlings that germinated in GO-000002 already have plant records." |
| 9 Moderator tools | PASS (partly skipped) | No "Moderator tools" text on SARR-000001/2/3. No plant by another grower exists, so the "no Edit / no stage form on someone else's plant" part was skipped. |

Layout notes:
- /plants/SARR-000001 (all plant pages): the "Parent plant records" heading sits directly against the bottom edge of the details card, with almost no space above it, and its first line of help text is cramped. Stage card has the same look: the history table touches the "Set back to Individual Plant Record" sub-heading (no gap).
- /plants?stage=candidate: the "Show all" link next to the Search button wraps onto two lines ("Show / all") at this viewport width (about 800 px wide). The search box placeholder is cut off ("ID (SARR-4), name or pare").
- Pod/pollen link inputs on the plant page show the placeholder "SARR-12" while the real IDs have six digits (SARR-000002); minor, but could confuse.
- /plants/SARR-000001/edit and /plants/new: labels, help text and fields are aligned and readable; no overlap. The Name and parent fields are narrower than the card, fine.
- /growouts/GO-000002/plants/new: layout clean; Year/Month/Day, Approximate checkbox and buttons all visible.
- Editing a plant re-shows the "Another plant is also named ..." warning on every save (SARR-000001 edit); harmless but may be noisy.
- Viewport was a narrow pane; wider screens not checked. Default dark theme only.
