# B4a review of Phases 2–3: src/Users, src/Fields and their templates (2026-12-05)

Agent: fixer (Sonnet 5.5) with a read-only brief, 145K tokens, 16 tool uses, 4.2 min. Same
brief as A3 and B4b, for comparing models. Saved by the supervisor from the agent's reply
(shortened; nothing added).

> **Supervisor check:** M1 confirmed (src/Fields/FieldValueService.php:302-304 casts each
> date part with `(string)`; an array part gives "Array to string conversion", which the
> error handler turns into a 500). U2 (mojibake) is NOT a problem: RecordType.php and
> custom-field-input.php read correctly as UTF-8 without BOM; it was the agent's console.
> Other findings are as reported, not yet verified one by one. Nothing fixed yet.

## Summary
The permission model holds: every Admin route calls `requireAdmin()` and every service
method repeats the check, so a Grower posting directly gets 403. Role changes and blocks take
effect on the next request (`Auth` re-reads the user). Templates escape consistently. The
time zone setting (D13) is sound. **0 high, 5 medium, 11 low** (plus unsure items).
Suite: 199 passed.

## Medium
- **M1 (fixed 2026-12-05 by the supervisor; test `testDatePartSentAsAListGivesAMessageNotACrash`).** A custom Date field with an array part (`custom[x][year][]=1`) gives a 500 instead
  of a message (FieldValueService.php:301-305). Fix: accept only strings; test.
- **M2 (fixed 2026-12-06 by the supervisor; confirmed first. Tests
  `testDependentFieldCannotBeRestoredWhileItsParentIsRetired`,
  `testActiveFieldCannotDependOnARetiredField`).** The dependency rule can be bypassed: retire the child, retire the parent, restore
  the child; the child then shows every choice and the server no longer checks it against
  the parent (FieldDefinitionService.php:121-139, 223-240; FieldValueService.php:355). Fix:
  refuse restore/create/update while the parent field is retired; tests.
- **M3 (fixed 2026-12-06 by the supervisor. Confirmed for a choice's parent and a field's
  `depends_on_field_id`; a list's parent was already refused while the list had choices, so no
  stored pair could break, but a field using the empty list could be left without, or with the
  wrong, "Depends on" field: now refused while a field uses the list. Tests
  `testChosenItemCannotMoveToAnotherParent`, `testParentListCannotChangeWhileAFieldUsesTheList`,
  `testParentFieldIsLockedOnceRecordsUseTheField`).** Changing a choice's parent, or a list's parent, or a field's `depends_on_field_id`
  after values exist can make stored child/parent pairs disagree (OptionListService.php
  167-190, 255-282; FieldDefinitionService.php:84-87). Fix: refuse those while in use.
- **M4 (fixed 2026-12-06 by the supervisor; confirmed. Every changing method of
  `FieldDefinitionService` and `OptionListService` now reads, checks, writes and logs inside
  one `transaction()`. Tests `testAFieldChangeIsUndoneWhenItsLogEntryCannotBeWritten`,
  `testAListChangeIsUndoneWhenItsLogEntryCannotBeWritten`).** Check-then-write steps and their change-log entries in the field and list services
  are not in one transaction (ARCHITECTURE section 4). Fix: one `transaction()` each.
- **M5 (fixed 2026-12-06 by the supervisor: `tests/Admin/AdminRoutesAccessTest.php` sends every
  `/admin` route in `config/routes.php` as Grower, Moderator and visitor; all were already
  refused, no code fault found).** No test that Growers, Moderators and visitors are refused on every `/admin/*`
  route through `App::handle()`; only the service checks are tested.

## Low
- L1 Passwords over 72 bytes are silently cut by bcrypt (unsure for PHP 8.5's default).
- L2 No rate limit on current-password checks for signed-in people (email/password change).
- L3 A password change leaves other sessions signed in and keeps the session ID.
- L4 Blocking a blocked user (or unblocking an unblocked one) logs false history.
- L5 Two Admins demoting each other at once can leave no Admin (check outside a transaction).
- L6 Role, block and profile changes are not atomic with their log entries.
- L7 Two simultaneous registrations of one email: the second gets a 500, not a message.
- L8 Registration reveals which emails have accounts (probably accepted; record in DECISIONS).
- L9 The change log keeps old and new email/location in clear (note before a history page).
- L10 Choice-label uniqueness: SQLite NOCASE is ASCII-only; the in-batch check uses mb_strtolower.
- L11 The list parent-cycle check is two levels deep (A→B→C→A not caught).
- L12 Short text accepts line breaks and control characters (escaped, only looks odd).
- L13 Decimal custom fields hold about 15 significant figures (document).
- L14 (unsure) Field move swaps with retired neighbours hidden from the form.
- L15 No cap on how many choices one paste adds.
- L16 (unsure) The change log keeps values of private custom fields; a future history view
  must hide them.

## Maintainability
- The Admin controllers repeat the same helpers and try/flash/redirect wrapper (about 80 lines).
- `FieldValueService::readOne()` is about 85 lines in one switch; split per input type.
- `FieldDefinitionService::update()` builds before/after by hand (three places per new column).
- `RecordType::builtInFields()` lists planned record types as if built; mark them planned.
- Explain the `password_form_` error-key prefix in AccountController.
- Two copies of "write sort_order = position × 10".

## Missing tests (by importance)
1. Every `/admin/*` POST as Grower, Moderator and visitor (M5).
2. Date custom field with an array part (M1).
3. Field retire/restore/delete with dependents and a retired parent (M2, M3).
4. Option-list activation, re-parenting in use, three-list cycle.
5. AccountService: >72-byte password, blocked sign-in and the failure counter, wrong current
   password, email change to another user's address.
6. UserAdminService: block twice, unblock twice; Moderator → Admin.
7. AccountController end to end: honeypot, `next` redirect, error-key mapping, blocked mid-session.
8. displayRows / toFormInput with retired fields and choices.

## Suggested fix order (agent)
M1 and M2, then M5 (tests first), then M3 with M4, then L1, L2, L4. The rest can wait for
Phase 5 plant records, which reuse the field-value code.
