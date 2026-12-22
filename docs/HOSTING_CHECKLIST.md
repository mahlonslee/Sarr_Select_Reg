# Hosting checklist

**A draft for the owner to review** (written 2026-12-07; items 4.5 and 4.8 of
`REVIEW_QUEUE_PLAN.md`). It says what a web host must offer, what to do before the site
goes public and in what order, and what is not built yet.

Every statement here was checked against the code and settings of 2026-12-07, on this PC
(XAMPP, Apache, PHP 8.5.13). **The site has never run on a real host.** On 2026-12-22 it ran on
Linux in a cloud container laid out like shared hosting (Apache 2.4, PHP-FPM 8.4 and 8.5, made-up
data); what that showed is marked "Rehearsed" below. Where something
could not be checked on this PC, the text says "not checked" and why. Treat the first real
host as the test of this document, and correct it there.

Commands are written as on this PC (`C:\xampp\php\php.exe`, backslashes). On a Linux host
the same commands are `php tools/migrate.php run` and so on, run from the site's folder.

---

## 1. What the host must offer

| # | Needed | Why | How to check |
|---|---|---|---|
| 1.1 | **PHP 8.4 or newer** | `docs/README.md` states 8.4: the backups, the integrity check and the test copy use `Pdo\Sqlite`, which is new in 8.4 (D177). The site is built on 8.5. The tests have passed on 8.4 and 8.5 on Linux (`.github/workflows/tests.yml`; switched off for now, see `docs/README.md`). | `php -v` on the host. Then upload the site and run `php tests/run.php` there: it must end with every test passing. The tests use an empty database held in memory, never the real one. |
| 1.2 | PHP extension **`pdo_sqlite`** | The database is one SQLite file. | `php -m` lists `pdo_sqlite`. |
| 1.3 | PHP extension **`mbstring`** | Names and text lengths. | `php -m` lists `mbstring`. |
| 1.3a | PHP extensions `dom` and `simplexml` (only for the tests and the spreadsheet import) | Not needed to run the site. Without them 13 tests stop with "not found" errors. Many Linux hosts have them in one package, `php-xml`. | `php -m` lists `dom` and `SimpleXML`. |
| 1.4 | PHP extension **`gd`, with JPEG, PNG and WebP support** | Every uploaded photo is opened and saved again as a JPEG, and a thumbnail is made (`src/Photos/ImageResizer.php`). | `php -m` lists `gd`. Then `php -r "var_dump(function_exists('imagecreatefromwebp'), function_exists('imagecreatefromjpeg'), function_exists('imagecreatefrompng'));"` must print `true` three times. |
| 1.4a | **A font for the watermark** | The name on a photo is drawn with DejaVu Sans Bold, Liberation Sans Bold or Arial Bold, whichever is there. Rehearsed: with none of them the name is tiny and "Zoë Müller" becomes "Zo?? M??ller", and it cannot be redone later, because the original photo is not kept. | `ls /usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf /usr/share/fonts/dejavu/DejaVuSans-Bold.ttf /usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf`: one must be found. If none is, do not let members upload until the site has a font of its own (`ImageResizer::FONT_FILES`). |
| 1.5 | PHP extension `exif` (wanted, not required) | Reads what the camera wrote into a JPEG. The code uses it when it is there and carries on without it. | `php -m` lists `exif`. |
| 1.6 | A **web root that points at `public/`**, or **Apache with `mod_rewrite` and `.htaccess` files allowed** | Only `public/` may be reachable from the web. See section 1a below. | Step 2.9 of the pre-launch list. |
| 1.7 | **A command line (SSH) with the same PHP** | `tools\migrate.php` and `tools\create-user.php` run only from a command line; both refuse to run from a browser. | Sign in over SSH and run `php -v`. On some hosts the command-line PHP is an older version than the web one: compare with what a page reports. If the host has no command line at all, see section 1b. |
| 1.8 | **A writable `storage/` folder on the host's own disk** | The database (`storage/database/`), the photos (`storage/photos/`) and the error log (`storage/logs/`) are written there. The database uses write-ahead logging, so SQLite also makes two helper files beside `registry.sqlite` (`-wal` and `-shm`): the *folder* must be writable, not only the file. | Step 2.5. Ask the host whether the disk is a local one; SQLite is not safe on a network share (general SQLite advice, not checked here). |
| 1.9 | **HTTPS** with a valid certificate | Passwords and the sign-in cookie travel over it. When the visitor is on HTTPS the site marks the sign-in cookie Secure and sends `Strict-Transport-Security` by itself. | Open the site with `https://`. **The site does not redirect `http://` to `https://` itself** (no such code was found); switch on the host's "force HTTPS" option. |
| 1.10 | **Upload limits: 20 MB a file, 10 files, 210 MB a form** | DECISIONS D46. The site asks for these in `public/.htaccess` (PHP inside Apache) and `public/.user.ini` (PHP-FPM, FastCGI). A host may cap them lower, and a proxy or nginx in front may have its own limit on the size of a request. | Step 2.11. |
| 1.11 | **Enough memory and time for large photos** | The site opens pictures of up to 50 megapixels and allows itself 180 seconds for an upload. Rehearsed, real memory of one PHP process: 12 megapixels about 90 MB; 24 about 130 MB; 50 as JPEG about 230 MB, as PNG 350 MB, as WebP 400 MB. The site asks for `memory_limit` 512M in the same two files as item 1.10. PHP with its own copy of GD counts pictures against that limit, PHP with the system's GD does not; either way a host may stop an account that uses too much in total. | `php -r "var_dump(GD_BUNDLED);"`: `1` means pictures are counted. Ask the host how much memory all of an account's processes may use together. Then step 2.11. |
| 1.12 | **Scheduled backups of `storage/`** kept somewhere else | The site makes its own backups into `storage/backups/` (`tools/backup.php`, Admin > Backups), but on the same disk and only when asked (section 3). The host's backups are still the only ones kept somewhere else. | Ask the host: how often, kept how long, and can *you* restore a single folder yourself. Do one restore as a test before launch. |

Listed in `docs/README.md` but not found in use: the `fileinfo` extension. A search of
`src/` found no call to it (the site reads a picture's type with `getimagesize`). It does
no harm if the host has it.

Not needed: a mail service (the site sends no email), MySQL, Composer or any other
installer, Node. The site is plain PHP files.

### 1a. Which web server

- **Best: the web root points at `public/`.** Then `src/`, `config/`, `storage/`, `tools/`,
  `tests/` and `docs/` are outside what the web server can reach at all, and the root
  `.htaccess` is not needed.
- **Otherwise: upload the whole folder and keep the root `.htaccess`.** It passes every
  request into `public/`, so the other folders cannot be asked for. It needs Apache with
  `mod_rewrite`; without `mod_rewrite` the file refuses every request rather than expose
  the folders. `storage/.htaccess` refuses everything a second time.
- **Both ways need** `public/.htaccess` to work (it sends every address that is not a real
  file to `index.php`), so `.htaccess` files must be allowed (`AllowOverride`).
- **nginx, LiteSpeed, IIS: not checked.** The site has only run on Apache. nginx does not
  read `.htaccess` at all: there the web root *must* be `public/`, and the host's own
  settings must send every address that is not a real file to `index.php`. Do step 2.9 with
  extra care on such a host.

### 1b. A host with no command line

Not tried. The way that should work: on this PC, set up a fresh copy of the site, run the
migrations and make the first Admin there (steps 2.6 and 2.7), then upload that copy's
`storage/database/registry.sqlite` with the rest. Later migrations would need the same
round trip (download the database, migrate, upload) with the site closed meanwhile. A host
with SSH is much the better choice.

---

## 2. Before launch, in this order

### 2.1 Back up this PC first

```powershell
robocopy C:\xampp\htdocs\Sarr_Select_Reg "C:\xampp\Sarr_Select_Reg_backups\<date>_before-hosting" /E
```

### 2.2 Decide what data the host starts with

Either an empty database (made by the migrations in step 2.6; DECISIONS D7 says "start
empty") or this PC's records: `storage/database/registry.sqlite` and the whole of
`storage/photos/`. If you take this PC's database, first make sure the test copy is off
(step 2.3) and Apache is stopped, so the file is complete when copied.

### 2.3 Switch the test copy off on this PC

```powershell
C:\xampp\php\php.exe tools\test-env.php off
```

This deletes the test copy and its files, so they cannot be uploaded by mistake.

### 2.4 Upload the files

**Upload:**

- `bootstrap.php`
- `public/` (with its `.htaccess` and `.user.ini`; some upload programs hide files whose
  names start with a dot, so look for them on the host afterwards)
- `src/`, `templates/`, `config/config.php`, `config/routes.php`, `config/navigation.php`
- `database/migrations/` (every file, unchanged: the migration tool refuses to run if an
  applied file was edited or is missing)
- `tools/migrate.php`, `tools/create-user.php`, `tools/rebuild-thumbnails.php`,
  `tools/check-integrity.php`, `tools/backup.php` (the restore runbook needs it on the host), and
  `tools/offsite/nightly-backup.sh` for the nightly backup (`OFFSITE_BACKUPS.md`)
- `storage/.htaccess`, and the empty folders `storage/database/`, `storage/photos/`,
  `storage/logs/`, `storage/backups/` (the site makes the first three itself if it is
  allowed to)
- the root `.htaccess`, unless the web root points at `public/`
- `tests/`, only to run the tests once on the host (step 2.8); it can be deleted afterwards

**Never upload:**

| File or folder | Why |
|---|---|
| `config/config.local.php` | It holds this PC's secret and has debug on. The host gets its own (step 2.5). |
| `config/test-env.local.php`, `config/test-site.local.php` | They exist only while the test copy is in use and point the site at it. |
| `storage/database/test-copy.sqlite`, `storage/database/test-copy-photos/` | The test copy and its photos. |
| `storage/test-accounts.txt` | The test accounts and their passwords. |
| `storage/logs/` contents | This PC's error log; it names this PC's folders. |
| `storage/backups/` contents, and anything from `C:\xampp\Sarr_Select_Reg_backups\` | Old copies of the database and of the local config. |
| `tools/test-env.php`, `tools/test-site-router.php`, `tools/seed-test-data.php` | Development tools. They refuse to run in production, but a host has no use for them. |
| `docs/`, `CLAUDE.md` | Not needed to run the site. |

### 2.5 Write the host's own `config/config.local.php`

Make it on the host (or make it on this PC under another name and upload it as
`config/config.local.php`). The whole file for an ordinary host:

```php
<?php

declare(strict_types=1);

return [
    'app' => [
        'environment' => 'production',
        'debug'       => false,
        'base_url'    => '',
        'public_url'  => 'https://THE-SITE-S-OWN-ADDRESS',
    ],
    'security' => [
        'secret' => 'PUT THE HOST\'S OWN NEW SECRET HERE',
    ],
];
```

Save it as UTF-8 **without** a byte-order mark.

| Setting | What to put | Notes |
|---|---|---|
| `app.environment` | `'production'` | Must be exactly this word. Any word other than `'production'` or `'development'` stops the site. In production the site never shows error details and the test copy and its tools cannot be used. |
| `app.debug` | `false` | With `'production'` and `true` the site refuses to start. |
| `app.base_url` | `''` when the site is the whole domain (`https://example.org/`); `'/folder'` (no slash at the end) when it lives in a folder | The default is `'/Sarr_Select_Reg'`, right for this PC only. Links, style sheets and the sign-in cookie's path all follow it; a wrong value shows as an unstyled page with broken links. |
| `app.public_url` | The address visitors type, scheme and host only: `'https://registry.example.org'` (no slash at the end, and without the folder of `base_url`) | For link previews (DECISIONS D154): without it a link to the site shows a title and a sentence but no picture. Check it after launch by reading a plant page's source: `og:url` and `og:image` must be full addresses that open. |
| `security.secret` | A new random text of at least 32 characters | Make it on the host: `php -r "echo bin2hex(random_bytes(32));"`. **Not this PC's secret.** In production the site refuses to start if it is missing, shorter than 32 characters, or made of too few different characters. Never put it in an email, a document or `config.php`. |
| `proxy.trusted_addresses` | Leave it out on ordinary hosting | Only for a host with a proxy or load balancer in front (DECISIONS D140). Signs that it is needed: after step 2.10 the sign-in cookie is not marked Secure although you are on `https://`, or everyone is locked out of sign-in after a few wrong passwords by anyone. Then add `'proxy' => ['trusted_addresses' => ['<the proxy's address or range>']]`, with the address taken from the host's documentation or support. A mistyped entry stops the site, and `storage/logs/php-errors.log` names it (D179); an address visitors can connect from must never be listed. Full explanation in `config/config.local.example.php`. **Not tried behind a real proxy.** |
| `session.cookie_name` | Leave it out | The default `sarrreg_session` is fine. The rest of the cookie is not a setting: it is always HttpOnly, SameSite=Lax, ends when the browser closes, is Secure whenever the visitor is on HTTPS, and PHP's strict session mode is on (D124). |
| `session.idle_minutes` | Leave it out | A sign-in ends after 480 minutes (8 hours) with nothing done on the site (D202). The site checks this itself, whatever the host's PHP clean-up does. |
| `session.save_path` | Leave it out | Session files go in `storage/sessions/`, the site's own folder, not PHP's shared one that other sites on the server might read (D202). The site makes the folder; PHP must be able to write in it (folder permissions, below). |
| `photos.daily_limit` | Leave it out, or another number | A member adds at most 100 photos in 24 hours; Moderators and Admins have no limit; 0 = no limit (D202). Watch the host's free disk space either way. |
| `logs.max_bytes` | Leave it out | The error log is capped at 5 MB, with one older file kept beside it (D139). |
| `app.display_timezone` | Leave it out, or a PHP time zone name | The zone times are shown in for visitors; the default is `America/Los_Angeles`. |

**Folder permissions** (Linux hosts; rehearsed 2026-12-22 with PHP running as the account's own user,
as most shared hosts do):

- **Close `storage/` to the server's other customers: `chmod 700 storage`.** Files are made readable
  by every account on the server. In the rehearsal another account could read `registry.sqlite`,
  which holds every member's email address and password hash, until this was done. The site worked
  afterwards in both set-ups of section 1a. If pages then fail, PHP runs as a different account from
  yours: put it back to 755 and ask the host.
- The account PHP runs as must be able to **write** in `storage/database/`,
  `storage/photos/`, `storage/logs/` and `storage/sessions/` (the site makes the last one
  itself when `storage/` is writable). Folders the site makes itself are made with
  mode 775.
- Everything else only needs to be **readable** by PHP. If the host allows it, make
  `config/config.local.php` readable by your account and PHP only (mode 600 or 640).
- If the command line and the web server run as *different* accounts, the database file
  made by `tools/migrate.php` in step 2.6 may not be writable by the web server. The sign
  is that pages load but nothing can be saved, with "readonly database" in the error log.
  Ask the host how to make files in `storage/` belong to the web server's account.

### 2.6 Make or update the database

From the site's folder on the host:

```
php tools/migrate.php status
php tools/migrate.php run
php tools/migrate.php status
```

The first shows what is pending, the second applies it, the third must show every file as
`applied` and none as `PENDING` or `CHANGED`. On an empty host this makes
`storage/database/registry.sqlite`. If you uploaded this PC's database, it is already up to
date and the second command has nothing to do.

If a command answers "The site will not start with these settings", it names the setting in
`config/config.local.php` to correct (step 2.5). The tools run the same start-up check as
the website.

### 2.7 Make the first Admin

```
php tools/create-user.php --name="Your Name" --email=you@example.org --role=admin
```

It prints a temporary password **once**. Sign in on the website with it, then change it on
the My account page. There is no web page that makes an Admin, on purpose: a stranger
cannot claim one on a new site. Skip this step if you uploaded a database that already has
your Admin account.

### 2.8 Run the tests once on the host

```
php tests/run.php
```

It must end with every test passing when the whole project is there (a Git checkout, `docs/` and
`tools/` included). With only the files of step 2.4, exactly 10 fail: eight in `DevelopmentToolsTest`
and two in `LineEndingsTest`, which look for files that were left out on purpose. Any other failure
is a real one. This is the check that the host's PHP version and
extensions do what the code expects (items 1.1–1.5). The tests do not touch the real
database. Delete `tests/` from the host afterwards if you wish.

### 2.9 Check that only `public/` can be reached

In a browser, with the site's real address in place of `https://example.org`, open each of
these. **Every one must give "not found" or "forbidden"; none may show or download a file.**

```
https://example.org/config/config.php
https://example.org/config/config.local.php
https://example.org/src/Core/App.php
https://example.org/bootstrap.php
https://example.org/tools/migrate.php
https://example.org/storage/database/registry.sqlite
https://example.org/storage/logs/php-errors.log
https://example.org/storage/photos/
https://example.org/database/migrations/
https://example.org/.user.ini
https://example.org/public/index.php
```

Tried on this PC on 2026-12-07 under `http://localhost/Sarr_Select_Reg/`: the three
`storage/` addresses and `.user.ini` answered 403 (forbidden), all the others 404 (the
site's own "not found" page, because the root `.htaccess` hands them to `public/`). Rehearsed on
Linux 2026-12-22: the same with the root `.htaccess`; with the web root at `public/`, all are 404
except `.user.ini` (403). If any address shows PHP code, settings or starts a download, **take
the site offline** and fix the web root before anything else: `config.local.php` holds the
secret and `registry.sqlite` holds every member's email address and password hash.

### 2.10 Check the security headers and the cookie

In the browser's developer tools (F12, Network, click the page's first line, Headers), or
from a command line with `curl -I https://example.org/`. The page must send:

| Header | Value |
|---|---|
| `X-Content-Type-Options` | `nosniff` |
| `X-Frame-Options` | `SAMEORIGIN` |
| `Referrer-Policy` | `strict-origin-when-cross-origin` |
| `Content-Security-Policy` | starts with `default-src 'self'` |
| `Strict-Transport-Security` | `max-age=15552000`. Sent only over HTTPS. |

Then sign in and look at the cookie `sarrreg_session` (F12, Application or Storage,
Cookies): **Secure** and **HttpOnly** must be ticked, SameSite must be `Lax`.

If `Strict-Transport-Security` is missing or the cookie is not Secure although the address
bar shows `https://`, the host has a proxy in front: set `proxy.trusted_addresses`
(step 2.5) and check again.

Also open `http://example.org/` (no "s"): the host must send you on to `https://`
(item 1.9).

### 2.11 Check uploads

Signed in, add to a plant: one photo of about 15 MB, then ten photos at once. Both must
succeed and show their thumbnails. Then try one file over 20 MB: the site must refuse it
with its own message ("is larger than 20 MB"), not with a blank page or a server error.

If large uploads fail, check the limits PHP really has: on the command line
`php -i | findstr /i "upload_max_filesize post_max_size max_file_uploads memory_limit"`
(Linux: `grep -i -E` in place of `findstr /i`). The web server's PHP can differ from the
command line's; the host's control panel usually shows the web values. A change to
`.user.ini` can take a few minutes to be read (PHP re-reads it every five minutes by
default).

### 2.12 Check the error log

After all the steps above, read `storage/logs/php-errors.log` on the host (over SSH or the
file manager; it cannot be opened from the web). It should be empty or hold only the
mistakes you made on purpose. Then make sure a real error stays private: with debug off,
the plain error page must show no file names, no SQL and no settings. Look at this log
again after the first day and then weekly; nothing else reports errors to you.

### 2.13 Last look before telling anyone

- Sign out, and view the home page, `/plants`, `/crosses`, `/growers`, `/about` and
  `/sign-in` as a visitor.
- **Check that the stylesheet and scripts are cached and compressed** (D158 point 5; the site
  does not set this itself, the web server does). In the browser's developer tools, Network
  tab, reload a page and click `site.css`: the answer should carry `Content-Encoding: gzip`
  (or `br`) and a `Cache-Control` with a long `max-age` (a month or more is safe: the
  address of each file ends in `?v=...`, which changes whenever the file does). If either
  is missing, ask the host how to switch on compression for text and "expires" headers for
  `.css` and `.js` under `public/assets/` (on Apache: `mod_deflate` and `mod_expires`).
  Not set up or tried on this PC.
- Register a second, ordinary account at `/register` and check what it can and cannot do.
  **Registration is open to anyone** (section 3, new-member safeguards).
- **"New accounts wait for an Admin's approval"** is on by default (Admin > Settings, D202;
  D147 had it off). A new account cannot sign in until an Admin approves it on Admin > Users;
  nothing is emailed, so look at that page (the admin menu shows a count) as often as you
  want new members to wait.
- Confirm the host's backup has run at least once and that you know how to restore from it.
- Write down, somewhere that is not the host: the host's `security.secret` is *not* needed
  to restore (a new one only resets the counters of sign-in attempts and of photo views
  for that day), but the database file and `storage/photos/` are everything.

---

## 3. Not built yet: decide before a public launch

Taken from `REVIEW_QUEUE_PLAN.md` (sections 4, 5 and 9) and `handoff.md`. Nothing here is
approved; each needs the owner's decision and an estimate.

| Item | Where it stands | What it means on a public site today |
|---|---|---|
| **Password recovery** (4.1, question 4.1) | **Built 2026-12-08, option (a)** (D146): on Admin > Users an Admin issues a temporary password for a member; it is shown once, the member is signed out everywhere and must choose a new password at the next sign-in. Option (b), an emailed reset link, is not built: it needs a mail service. | A member who forgets a password asks an Admin (the sign-in page says so) and the Admin passes the temporary password on outside the site; the site sends no email. An Admin cannot do it for their own account: with a single Admin, a forgotten Admin password needs the host's command line (`tools\create-user.php` makes a second Admin, who can then issue one). **Keep two Admins on a public site.** |
| **Off-site backups and a restore test** (4.6) | **Partly built (Phase 8, 2026-12-08):** `tools/backup.php` and Admin > Backups make and verify backups in `storage/backups/` (the newest 14 are kept), and `RESTORE_RUNBOOK.md` is the written restore, rehearsed on the PC. **Written 2026-12-22, not installed:** a nightly backup on the host and a weekly copy to the PC (`OFFSITE_BACKUPS.md`). **Not done:** a rehearsal on the host. | The backups are on the same disk as the site: they protect against a mistake or a damaged database, not against losing the host. Until those two are set up, make a backup regularly and fetch its folder from the host by hand (SFTP); rehearse the runbook's section 5 on the host before launch. |
| **New-member safeguards** (5.5, question 5.3) | **Built 2026-12-08; on by default since 2026-12-14** (D147, D148, D202): the setting "New accounts wait for an Admin's approval" at Admin > Settings. With it on, a new account cannot sign in until an Admin approves it on Admin > Users (Approve or Decline; a declined account is kept so its email address cannot register again). The other options (an email check; first records reviewed) are not built. | **While the setting is off,** anyone who finds `/register` gets a Grower account at once and can add records and photos; sign-in and registration are rate-limited, and that is all. With it on, nobody new gets in without an Admin, and an Admin has to look: the site sends no email, so the new member is told to try signing in later. |
| **Email of any kind** | The site sends none. The texts for when it does are agreed (`EMAIL_TEXTS.md`, D186). | No email check at registration, no notices, no reset links. Tied to 4.1 and 5.5. |
| **Redirect from `http://` to `https://`** | **Built 2026-12-13 (D179)**, off unless switched on. | The host's "force HTTPS" option is still the recommended way (item 1.9). A host without one: `'security' => ['redirect_to_https' => true]` in `config.local.php`, with `app.public_url` set; behind a proxy, `proxy.trusted_addresses` first. |
| **A check of `proxy.trusted_addresses` at start-up** | **Built 2026-12-13 (D179).** | A mistyped entry stops the site, and `storage/logs/php-errors.log` names it. |
| **A database integrity check** (2.2, question 2.1) | **Built 2026-12-10** (D161 point 13): `tools/check-integrity.php` opens the database read-only and reports broken links between records, orphaned photos and other faults (15 checks). It repairs nothing. | Nothing runs it by itself. Run it by hand before and after moving the data; it must end "nothing found". |
| **Bringing over the old site's records** (DECISIONS D7) | "Decide at Phase 10; start empty." | Step 2.2. |
| **The full hosting guide** | `docs/README.md` promised it for Phase 11. | This checklist is the first draft of it. |
| **Owner confirmations still open** | D140 (proxy) and the others listed in `handoff.md`, "Waiting for the owner". | D140's nine "as built" points matter most here, if the host uses a proxy. |

Also undecided and worth a thought before launch, though no plan lists them: who else holds
an Admin account in case the owner cannot sign in, and how members report a problem. How to
reach an Admin is the setting "How to reach an Admin" (Admin > Settings, D192), shown on the
Privacy page; **put the real way there before launch** (its default only says to ask a
Moderator or Admin). The Privacy page itself is built (`/privacy`, D186); once the host is
chosen, add what its own logs keep to the page's first section.

---

## 4. What could not be checked on this PC

Gathered from the text above, so the first real host can be used to close each one:

1. ~~PHP 8.3 and 8.4 (item 1.1).~~ Answered by D177: PHP 8.4 or newer; the tests have passed on 8.4 and 8.5 on GitHub (switched off for now, see `docs/README.md`).
2. Any web server other than Apache (section 1a).
3. A host with no command line (section 1b).
4. ~~Linux file permissions~~ (rehearsed 2026-12-22, step 2.5). Still open: two different accounts for
   the command line and the web server.
5. ~~The memory a 50-megapixel photo needs~~ (measured 2026-12-22, item 1.11). Still open: what the
   real host allows.
6. The site behind a real proxy or load balancer (step 2.5, D140).
7. The oldest SQLite version the site works with. The tests pass with 3.46.1 (2026-12-22, Linux); an
   older one is not checked. The tests on the host (step 2.8) are the check.
8. ~~`.user.ini` on a PHP-FPM host.~~ Rehearsed 2026-12-22: its limits are used, with the web root at
   `public/` too. A change to the file takes up to five minutes to count.
