# B5 docs fixes from A1 (2026-12-05)

Agent: fixer (Sonnet 5.5), 77K tokens, 31 tool uses, 2.5 min. Result: PASS in one pass.
Saved by the supervisor from the agent's reply.

> **Supervisor check:** compared the 7 changed PHP files with backup
> `2026-12-05_before-batchB1`: every changed line is a comment or docblock line, no code
> changed. Suite 197 passed.

## A1 findings

| Finding | Result |
|---|---|
| ARCHITECTURE `deleted_at` / `merged_into_id` | Fixed: marked as planned for plant records (docs/REBUILD_PLAN.md) |
| DATA_MODEL constraints (exactly-one maker/grower, `lost > 0`, counts >= 0, UNIQUE rules) | Fixed: constraints table with migration file and line |
| `struck_*` columns "set together" | Fixed: says the code sets them (`GrowoutRepository::strikeLoss`), no database CHECK |
| Migrator docblock example name | Fixed: `0007_create_directional_crosses.sql` |
| GrowoutController `{loss_id}` | Already fine (fixed in review step 1) |
| DirectionalCrossController reciprocal unlink route | Fixed |
| OptionListAdminController POST routes | Fixed: all 12 listed |
| FieldAdminController move/retire/restore/delete | Fixed |
| AccountController, UserAdminController, PageController route lists | Fixed (includes `POST /account/time-zone`) |
| `js/dependent-select.js` path | Fixed in ARCHITECTURE and CHANGELOG |
| `src/Plants/`, `src/Photos/` | Fixed: labelled planned |
| Bare `REBUILD_PLAN.md` in CHANGELOG | Fixed at line 4; the second mention no longer exists |
| `usage-log.md` full path in agent-backlog | Already given; the one bare mention also given the full path |
| `tools/seed-test-data.php` missing | Not a doc error: job B1 |
| `storage/logs/php-errors.log` missing | Left: created on the first logged error (low) |
| Test-copy files missing | Expected: exist only while the test copy is on |

## Checks
- `php -l` on the 7 changed PHP files: no errors. No BOM.
- Suite: 197 passed, 0 failed.

## Files changed
docs/ARCHITECTURE.md, docs/DATA_MODEL.md, docs/CHANGELOG.md (two path fixes),
docs/agent-backlog.md, src/Core/Migrator.php, src/Crosses/DirectionalCrossController.php,
src/Fields/OptionListAdminController.php, src/Fields/FieldAdminController.php,
src/Users/AccountController.php, src/Users/UserAdminController.php, src/Pages/PageController.php.
