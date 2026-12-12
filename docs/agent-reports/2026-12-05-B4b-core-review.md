# B4b review of src/Core/ (2026-12-05)

Agent: Explore (Haiku 5.5), read only, 154K tokens, 47 tool uses, 3.7 min. Same brief as A3,
so the models' reviews can be compared. Saved by the supervisor from the agent's reply
(slightly shortened; nothing added).

> **Supervisor check:** M1 confirmed: `TestEnvironment::deactivate()` and `deleteCopyFiles()`
> (src/Core/TestEnvironment.php:134-145, 195-207) delete the copy path without calling
> `assertCopyIsNotReal()`. L1 confirmed: `Request::safeNextPath()` (src/Core/Request.php:154)
> rejects only `//` and `\`, so control characters pass. The other findings are as the agent
> reported them, not yet verified one by one.
>
> **Fixed the same evening (supervisor, owner approved):** M1, L1, M4, and M2 part (a)
> (misnamed files now stop the run; the no-BEGIN/COMMIT/PRAGMA rule is documented). Still
> open: M2 (b) checksums, M3, M5 and the low findings except L1.
>
> **Fixed 2026-12-06 (supervisor, Window 1 step 2):**
> - M2 (b): migration `0013_add_migration_checksums.sql`; `Migrator::changed()`; `migrate()`
>   refuses while an applied file is changed or missing. Tests in `MigratorTest`.
> - M3: confirmed (plain SHA-256 with a fixed prefix). Now `hash_hmac` with `security.secret`
>   from `config.local.php`; the docblock says what the secret does and does not protect.
>   Tests in `tests/Core/RateLimiterTest.php`.
> - M5: `tests/Core/AppRequestTest.php` (400 without or with a wrong token, 405, 404). No
>   code fault found.
>
> Still open: the low findings except L1.

## Summary

The security basics hold: CSRF tokens are random and compared with `hash_equals`; View and
the error page escape every visitor value; SQL values are bound and identifiers whitelisted;
session IDs are regenerated on sign-in and sign-out; cookies are HttpOnly and SameSite=Lax.
No high-severity issue. Findings: **0 high, 5 medium, 13 low.** Phase 4 review finding 4
(array input to PartialDate) is confirmed fixed.

## Findings

**M1. `off` can delete the real database.** `deactivate()` has no `assertCopyIsNotReal()`
guard. If `config.local.php` ever points `database.path` at the copy path, `test-env off`
deletes `registry.sqlite`. Fix: call the guard at the top of `deactivate()` /
`deleteCopyFiles()`; test that it throws and deletes nothing.

**M2. Migrator.** (a) A misnamed `.sql` file (capitals, a dash) is silently skipped;
(b) applied files are not checksummed, so an edited migration goes unnoticed; (c) a
migration with `BEGIN`/`COMMIT`/`PRAGMA` breaks the wrapping transaction (`PRAGMA
foreign_keys = OFF` does nothing inside one; unsure how a future table rebuild behaves).
Fix: throw on misnamed files; store a SHA-256 per applied file; document "no transaction or
PRAGMA statements" and the table-rebuild procedure; tests.

**M3. Rate-limit keys are plain SHA-256 hashes.** IPv4 addresses and email addresses can be
recovered from a copy of the database (backups, test copy). The docblock overstates the
privacy. Fix: `hash_hmac` with a site secret in `config.local.php`; correct the docblock.

**M4. Debug error page can show passwords in stack-trace arguments.**
`zend.exception_ignore_args` is Off and `debug` is true on this PC. Fix:
`zend.exception_ignore_args=1` (php.ini, or `ini_set` if it works on the web server).

**M5. No test that a POST without a valid CSRF token is refused** through `App::handle()`
(`withCsrf: false` is never used). Fix: test 400 for missing/wrong token, 405 for GET on a
POST-only route, 404 for an unknown path.

**L1.** `safeNextPath()` accepts control characters: with `base_url` = `''`,
`next=/%09/evil.example` becomes an open redirect; CR/LF give a 500. Fix: reject
`\x00-\x20`, `\x7F` and backslash; add test cases.

**L2.** `Database::transaction()`: if `rollBack()` throws, the original error is lost.

**L3.** `updateById()` accepts `id` as a column; `run()` binds integer keys as given
(`[5 => 'x']` binds to `?6`).

**L4.** (unsure) The boolean-binding comment may give the wrong reason for the old-site bug.

**L5.** `View::capture()` comment is wrong: templates can see `$file` and `$data`.

**L6.** `App::handle()` builds the View (database + session) before routing, so a 404 fails
with a 500 when the database is missing.

**L7.** `tools/test-env.php`: a failed `on` (other than ValidationException) leaves the copy
on disk; one check there can never fail (dead code).

**L8.** (unsure) Deprecation notices become exceptions, so a PHP deprecation gives visitors
a 500 page. Fix: log deprecations without throwing.

**L9.** The 500 page sends no security headers and uses inline styles (ARCHITECTURE forbids).

**L10.** (unsure) `session.use_strict_mode` is not set (sign-in regenerates the ID, which
mostly covers fixation).

**L11.** RateLimiter check and record are not in one transaction (limit can be exceeded by a
few attempts at once).

**L12.** `PartialDate::fromStored()` does not range-check; a stored `2024-13` gives a 500.

**L13.** (unsure) No `Cache-Control: no-store` on signed-in pages (Back button after sign-out
on a shared PC).

## Maintainability

- `Session`: every method repeats the in-memory / PHP-session branch; a small store interface
  would remove the duplication.
- HTTPS detection is repeated in `Session` and `Response`: one `Request::isHttps()`.
- `App`: say in the top comment that factory methods make new objects on each call.
- `Database::transaction()`: one sentence on how a nested failure rolls back.

## Missing tests

CSRF/404/405 through `App::handle()` (M5); TestEnvironment same-path guard (M1); Migrator
misnamed and changed files (M2); Database failing rollback, `updateById` with `id`, nested
transaction, foreign keys ON; `safeNextPath` TAB/CR/LF/space (L1); ErrorHandler (none at all);
Response security headers and 303; RateLimiter directly; Flash `takeAll()` once; PartialDate
out-of-range stored text (L12).

## Suggested fix order (agent)

M1 (one line and a test), L1, M4, then M2 before the next migration is written.
