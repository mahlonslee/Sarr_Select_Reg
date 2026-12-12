# A2: controller tests for src/Crosses/

> **Supervisor review (2026-12-05):** I checked the claims. 176 tests pass, only new files were
> added under `tests/Crosses/`, and none has a byte-order mark. The tests work, but two
> workarounds would puzzle a human developer:
> - The database is put into App's *private* `database` property by reflection.
> - A namespaced `session_status()` override fakes an active PHP session for the rest of the run.
>
> A small, proper change would remove both: let `App` accept a `Database` (and a session store)
> through its constructor or a test factory. Proposed for the owner's Sunday review, not done
> unattended. The agent also noticed that a seed cross with `made_by=nobody` is silently treated
> as "member". That is lenient input handling, worth one validation line.

Result: `tests/run.php` passes, 176 passed (136 before, 40 new). `php -l` is clean on every new file, and none starts with a byte-order mark. No file outside `tests/` was changed.

## Files added (all under `tests/Crosses/`)

- `ControllerTestCase.php` is the shared base class. It extends `FieldsTestCase` and builds a fresh `App` for each request, using the in-memory database. It signs a user in, adds a valid CSRF token to every POST, and creates one sample DC-000001 > SC-000001 > GO-000001 made by the Grower.
- `DirectionalCrossControllerTest.php` has 15 tests.
- `SeedCrossControllerTest.php` has 10 tests.
- `GrowoutControllerTest.php` has 15 tests.
- `session-active-override.php` is a small helper loaded by the base class. See "How it works" below.

## What is covered

- **Show pages:** 200 for visitors on every record type. Unknown codes, codes of another record type and malformed codes give 404, including on edit forms, POSTs and the parent of a "new" form.
- **Standard codes:** `/crosses/dc-1`, `/crosses/DC-1`, `/seed-crosses/sc-1` and `/growouts/go-1` redirect to the standard code. A code without the hyphen (`DC000001`) gives 404, because `RecordCode::parse` requires the hyphen. The search box does accept that form.
- **Signed-out visitors:** every new form, edit form and POST, including losses and strike, redirects to `/sign-in?next=...`. After a POST, `next` is `/`.
- **CSRF:** a POST without a token gives 400 and nothing is saved.
- **Create and update:** valid input redirects to the new or updated record. Invalid input gives 422 and saves nothing. This covers an empty cross, an exact duplicate cross, a bad seed count, a missing sown date and germinated greater than sown.
- **Permissions:** another Grower gets 403 on edit forms and updates, and the record is unchanged. The creator, a Moderator and an Admin can edit. A Moderator's update succeeds and is saved.
- **Reciprocal link:** a Grower gets 403 and a Moderator can link.
- **Growout losses:**
  - The creator can add one and another Grower gets 403.
  - An invalid loss gives a redirect with a flash message and nothing saved.
  - Strike-out gives 403 for the Grower, even the growout's own creator, and works for a Moderator.
  - A strike without a reason leaves the entry counted.
  - An unknown or non-numeric loss id gives 404.
- **Search (`/crosses?q=`):**
  - An existing DC, SC or GO id (`dc 1`, `SC-1`, `go000001`) redirects to the record.
  - An unknown id gives 200 and names the missing id.
  - A name search (`FLAVA x`) gives 200 and finds the cross. A non-matching name does not list it.

## How it works (no code outside tests/ changed)

- `App::db()` only creates a `Database` when its private `database` slot is empty. The tests fill that slot by reflection with the migrated in-memory database.
- `Session` is final and calls `session_status()` and `session_start()`. PHP refuses to start a session, or change session settings, once the runner has echoed its first dot. The first attempt failed with "Session ini settings cannot be changed after headers have already been sent".
- The fix is `session-active-override.php`. It defines `SarrSelectReg\Core\session_status()` returning "active", so `Session::start()` returns early and uses `$_SESSION` directly. PHP looks for a namespaced function first, so only `Core` code is affected.
- Each request resets `$_SESSION`. A signed-in user is just `['user_id' => id]`. `Csrf::token()` creates and stores the token.
- Limitation: the override stays defined for the rest of the test run once a controller test has loaded it. Nothing else in the suite uses `Session`, so nothing is affected today. Anyone adding a test that needs real session behaviour (for example `regenerate()`) would have to know this.

## Not tested, and why

- The reciprocal unlink route and the custom-field values on these pages are not covered. The field builder has its own tests.
- Page content is only checked loosely (record codes and parent names appear). Templates and markup are not tested.
- Sign-in and sign-out through `AccountController` are out of scope. Sessions are faked as described above.

## Site bugs found

None. Two behaviours worth knowing:

- A loss submitted with invalid data gives a 303 redirect with a flash error rather than a 422 form. This is by design in `GrowoutController::addLoss`.
- A growout or seed cross edit form reached from a record the user cannot edit gives 403, but the same URL as a POST with a bad CSRF token gives 400 first. This is expected, because the CSRF check runs before routing to the controller.
