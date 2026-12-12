# B3b browser test: Grower A and Moderator editing rules (test copy)

Agent: fixer (Sonnet 5.5), 95K tokens in all, 131 tool uses. Hit its 30-turn limit after
check 3; resumed once with "one script per form", then finished: **15 PASS, 0 FAIL.**
Checks 12–15 used scripted posts of the page's own forms (with its CSRF token), not clicks.

> **Supervisor check (read-only query of the test copy):** DC-203/204 auto-linked; SC-602
> cross 2024-05, harvest 2024-09; only one growout (GO-1502, sown 2024-10: the July sowing
> was refused, D14); its loss of 4 struck out with reason "test strike"; DC-205/206 linked
> "by hand", then the pollen-parent edit on 206 was logged with no unlink until the
> deliberate removal afterwards (D16 holds).

| Check | Expected | Result | Notes |
|---|---|---|---|
| 1 Record cross alpha pod x alpha pollen | Saves; Edit shown | PASS | DC-000203, Edit link shown |
| 2 Record reverse | Auto-linked reciprocals | PASS | DC-000204 shows reciprocal DC-000203 |
| 3 Seed Cross 2024-05 / 2024-09 | Saves | PASS | SC-000602 under DC-000203 |
| 4 Growout sown 2024-07 | Refused, D14 message | PASS | "Seed cannot be sown before it was harvested (Sep 2024)." (HTTP 422) |
| 5 Growout sown 2024-10, 10 sown | Saves | PASS | GO-001502 |
| 6 Loss 11, then loss 4 (2024-12) | 11 refused; 4 saves | PASS | "Only 10 seedlings are left, so no more than that can be recorded as lost."; Lost = 4 |
| 7 Harvest to 2024-11 | Refused naming growout | PASS | "The harvest cannot be after GO-001502 was sown (Oct 2024)." |
| 8 Growout edit, no changes | "No changes to save." | PASS | shown on growout page |
| 9 No strike-out for Grower A | None shown | PASS | find "strike" returned no matches |
| 10 Moderator sees strike-out | Form shown on loss | PASS | Strike out form for the loss entry present |
| 11 Strike out "test strike" | Entry stays, struck, Lost = 0 | PASS | Entry still listed with "Test Moderator, 2026-12-05: test strike"; Lost 0. Crossed-out styling not visually checked |
| 12 Two differently typed crosses; hand link | Not auto-linked; manual link works | PASS | DC-000205, DC-000206 not auto-linked; typing DC-000206 gave "Linked the reciprocal cross." |
| 13 Name fix on DC-000206 pollen | Link kept (D16) | PASS | After saving pollen = "S. beta var. one", reciprocal still DC-000205 |
| 14 Remove link | "Removed the reciprocal link." | PASS | exact message shown |
| 15 Moderator opens Grower A's cross edit | Opens | PASS | /crosses/DC-000203/edit returned 200 with form fields |

Counts: 15 PASS, 0 FAIL, 0 NOT RUN. (Steps done by script fetch for 12-15 using the page's own CSRF token and forms.)
