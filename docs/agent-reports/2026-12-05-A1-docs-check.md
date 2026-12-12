# A1 docs-against-code check (2026-12-05)

Agent: Explore (Haiku 5.5). Read only; no files edited. Saved by the supervisor from the agent's reply.

> **Supervisor note:** `usage-log.md` is not missing. It lives in
> `C:\Users\mahlo\.claude\model-routing\` (outside the project). The backlog should name that
> full path. Every other finding is listed as the agent reported it; not yet verified one by one.

## Data model vs migrations
- docs/ARCHITECTURE.md:140-141 says records use `deleted_at` and `merged_into_id`. No migration (0001-0010) has either column. Only docs/REBUILD_PLAN.md:214 plans them, for `plants`. Fix: mark as planned, or name the tables that will get them.
- docs/DATA_MODEL.md:10-25 table and column list matches migrations 0001-0010 (no missing or extra columns). `schema_migrations` is created by src/Core/Migrator.php:102, which matches the doc.
- docs/DATA_MODEL.md states few constraints. Not mentioned: exactly-one maker CHECK (0008:29), exactly-one grower CHECK (0009:32), `lost > 0` (0009:42), `seed_count` and `germinated` >= 0 (0008:24, 0009:26-27), UNIQUE(field_id, record_id) (0006:54), UNIQUE(record_type, field_key) (0006:39), option_lists name UNIQUE NOCASE (0005:13). Fix: add a constraints note per table, or point to the migration.
- docs/DATA_MODEL.md:25 says the three struck_* columns are "all set together". database/migrations/0010_strike_out_growout_losses.sql:11-13 has no CHECK for this, only a header comment. Fix: say it is enforced in code, or add a CHECK.
- src/Core/Migrator.php:11: the docblock example is `0003_create_directional_crosses.sql`, but the real file is database/migrations/0007_create_directional_crosses.sql. Fix: change the example name.

## Routes
- src/Crosses/GrowoutController.php:23 documents `/growouts/{code}/losses/{id}/strike`, but config/routes.php:69 uses `{loss_id}`. Fix: rename the placeholder in the docblock.
- src/Crosses/DirectionalCrossController.php:23 documents only `/crosses/{code}/reciprocal` for link and unlink. Unlink is `POST /crosses/{code}/reciprocal/remove` (config/routes.php:53), and no doc mentions it.
- src/Fields/OptionListAdminController.php:19-20 lists two GET pages. Twelve POST routes are documented nowhere (no docblock, CHANGELOG or ARCHITECTURE): config/routes.php:96, 98-108.
- src/Fields/FieldAdminController.php:19-23 does not list `POST /admin/field/{id}/move` (config/routes.php:89). Its prose lists retire, restore and delete only.
- src/Users/AccountController.php:12-19, src/Users/UserAdminController.php:13-16 and src/Pages/PageController.php:11-16 have no route list. These routes are documented nowhere:
  - config/routes.php:29-30 (/, /about)
  - 33-37 (sign-in, sign-out, register)
  - 40-42 (/account and its two POSTs)
  - 75-78 (/admin/users, role, block, unblock)
- Documented routes that do not exist: none.
- Every route's controller method exists.

## Paths
- usage-log.md: see the supervisor note above (not a real gap).
- tools/seed-test-data.php: missing. It is the planned B1 job, so it is not built yet, not a doc error.
- js/dependent-select.js: a relative path at docs/ARCHITECTURE.md:103 and docs/CHANGELOG.md:102. The real file is public/assets/js/dependent-select.js. Fix: write the full path.
- src/Plants/ and src/Photos/: missing. docs/ARCHITECTURE.md:13 lists them as examples of areas that are not built yet. Fix: label them as planned or "e.g.".
- storage/logs/php-errors.log: missing, though storage/logs/ exists. It is probably created on the first logged error. Low priority.
- REBUILD_PLAN.md is named bare at docs/CHANGELOG.md:4 and :131. It resolves to docs/REBUILD_PLAN.md, so it is fine, but the bare name is ambiguous.

## Expected missing (exist only while the test copy is on, or not written yet)
- storage/test-accounts.txt, storage/database/test-copy.sqlite, config/test-env.local.php
- docs/agent-reports/<date>-*.md placeholders
