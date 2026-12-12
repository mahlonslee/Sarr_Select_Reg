# A4c Moderator browser test (2026-12-05, deep-reviewer)

Agent: deep-reviewer (Opus 5.5), browser only, no file edits. Saved by the supervisor from the
agent's reply. It hit its 25-turn limit once and was resumed once to finish.

Summary: checks 2 to 5 passed, and check 1 passed in part. The edit to DC-000002 said it saved,
but no change-log row was written, because the edit changed nothing once spaces were tidied (see
below). The banner was shown, nobody was signed in at the start, and the agent signed in as Test
Moderator. The change log was read through a read-only script in the scratchpad.

## Checks
- **1a. PARTIAL**, `/crosses/DC-000002/edit`: the pod parent "Test pod A" was changed to "Test  pod A" (two spaces).
  - The page said "Saved DC-000002." and the name still shows as "Test pod A".
  - No change-log row and no "Last changed" line, because the spacing was tidied and nothing really changed.
  - So the edit was accepted, but the change log could not be checked.
- **1b. PASS**, `/seed-crosses/SC-000002/edit`: harvest month Sep → Oct saved. The page shows "Seed harvested Oct 2024" and "Last changed Test Moderator". "Made by" still showed Test Grower A, which is correct.
- **1c. PASS**, `/growouts/GO-000001/edit`: seeds sown 25 → 26, and germinated set to 20 (not counted before). Saved; the page shows Alive now 20 and "Last changed" by Test Moderator.
- **2. PASS**, reciprocals:
  - "Remove link to DC-000003" left both pages showing no reciprocal.
  - Linking by hand from DC-000003 (typing DC-000002) gave "Linked the reciprocal cross.", and both pages show each other again.
- **3. PASS**, GO-000001:
  - A loss of 1 (Dec 5, 2026) changed Lost 0 → 1 and Alive now 20 → 19.
  - Striking it out with a reason put the numbers back to Lost 0 and Alive now 20.
  - The row stays listed and crossed out: "Test Moderator, 2026-12-06: A4c test: entered in error".
- **4. PASS**, change-log rows for each change (user_id 3 is the Moderator):
  - 1a: no row (no real change)
  - 1b: id 18, edit, seed_cross 2, harvest_date, 2024-09 → 2024-10
  - 1c: id 19, edit, growout 1, seeds_sown, 25 → 26
  - 1c: id 20, edit, growout 1, germinated, null → 20
  - 2 unlink: id 23, unlink, directional_cross 2, reciprocal, DC-000003 → null
  - 2 unlink: id 24, unlink, directional_cross 3, reciprocal, DC-000002 → null
  - 2 relink: id 25, link, directional_cross 3, reciprocal, null → DC-000002, note "linked by hand"
  - 2 relink: id 26, link, directional_cross 2, reciprocal, null → DC-000003, note "linked by hand"
  - 3 loss: id 21, loss, growout 1, lost, null → 1, note "on Dec 5, 2026"
  - 3 strike-out: id 22, strike_loss, growout 1, lost, 1 → null, note "entry of Dec 5, 2026 struck out: A4c test: entered in error"
- **5. PASS**: signed out at the end.

## What a Moderator might find confusing
- An edit that changes nothing still says "Saved DC-000002." There is no "No changes" message and no "Last changed" line.
- Dates disagree:
  - "Added by" and "Last changed" show 2026-12-06, and change-log stamps are in UTC.
  - The local date is 2026-12-05, and GO-000001's loss date shows Dec 5, 2026.
- The page doesn't say that removing a reciprocal link from one cross also removes it from the other. Both sides did update correctly.
- The loss form gives no hint of which dates are allowed (for example, not before the sown date). Not tested.

## Suspected bugs (not fixed)
- **Minor:** an edit with no real change shows "Saved" but writes no change-log row. Not writing a row is probably right; only the message misleads.
- **Change-log wording:** a strike-out row records the lost total as `old_value` 1 → `new_value` null. Null reads as "unknown" rather than "back to 0", so readers rely on the note.

Left changed in the test copy (thrown away by `test-env off`): DC-000002 and DC-000003 are relinked (no net change), SC-000002's harvest is now Oct 2024, and GO-000001 has seeds sown 26, germinated 20 and one struck-out loss.
