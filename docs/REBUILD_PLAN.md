# Sarr_Select_Reg — Review of the Old Site and Rebuild Plan

Written: 2026-12-05
Status: **APPROVED 2026-12-05** with the owner's answers in Part 3. Where this plan and
`docs/DECISIONS.md` disagree, DECISIONS.md wins (for example the stage is "Select", not
"Selection", and plant IDs use the prefix SARR-).

This document has three parts:

1. **Review** of the old site (`C:\xampp\htdocs\sarracenia`): what it does, how it is built, what to keep, and what to leave behind.
2. **Plan** for the new site (`Sarr_Select_Reg`): stack, folder structure, data model, coding standards, and build phases.
3. **Decisions needed** from the owner before work starts.

---

## Part 1 — Review of the old site

### 1.1 What it is

| Item | Old site |
|---|---|
| Location | `C:\xampp\htdocs\sarracenia` (plus `sarracenia - Copy` and `sarracenia_test` copies) |
| Stack | PHP 8.5 (XAMPP), SQLite via PDO, plain JavaScript, one CSS file. No framework, no Composer, no build step. |
| Size | About 11,000 lines of PHP/JS/CSS. Many lines are very long, so the files are larger than the line counts suggest. |
| Entry point | `index.php?page=<name>` loads `pages/<name>.php` inside a shared header and footer. |
| Database | `data/registry.sqlite`, schema version 6, 24 tables. It holds 26 plants, 5 crosses, 5 seed batches, 6 grow-outs, 22 photos and 4 users. Most of this is sample or test data. |
| Version control | None. Changes were protected by copying folders (`sarracenia_backups\<date>`) and keeping a test copy. |
| Tests | None automated. Testing was done with manual checklists and a throwaway crawler script. |
| Docs | Seven text files (`Readme`, `PROJECT_STATE`, `ROADMAP`, `REVIEW_PLAN`, `Checklist`, `DEPLOY`, `INSTALL`) plus an Excel workbook. They read mostly as LLM hand-off logs, and some are out of date. |

### 1.2 Pages and features (what the user sees)

| Page | File | Purpose |
|---|---|---|
| Home | `pages/home.php` | Totals, search box, featured plant, "initial setup" Established Clone reminder, newest plants and grow-outs |
| Plants | `pages/plants.php` | Search plus filters (stage, record type, species, hybrid, grower), sorting, paging, thumbnails |
| Plant | `pages/plant.php` | Stage pill bar, main photo, details grid with parent thumbnails, other names, family (siblings, same cross, offspring), growers who have it, stage history |
| Add/Edit plant | `pages/add.php` (2,270 lines) | Six-section form: record kind, classification, parents, name, details, your grower copy. Also delete and live duplicate warnings. |
| My copy | `pages/mycopy.php` | A grower's own copy: status, source, nickname, dated public/private notes, photos, "is this the true clone?" |
| Crosses & Grow-outs | `pages/crosses.php` (1,182 long lines, 27 sub-pages chosen by `?kind=`) | Lists, new/edit forms and detail pages for Directional Cross, Seed Batch and Grow-out. Also picking out seedlings, counts and losses, photos, reciprocal linking. |
| Seedling Groups | `pages/group.php` | Retired legacy record type, now read-only |
| Change stage | `pages/stage.php` | Direct stage changes, grower suggestions, reviewer decisions, the two-Moderator Registered Cultivar rule |
| Requests | `pages/requests.php` | Global review queue. Nothing in the menu links to it. |
| Admin | `pages/admin.php` | Species, varieties, hybrids and sources lists; user roles and blocking; initial-setup switch |
| Backups | `pages/backup.php`, `includes/backup.php`, `tools/backup.php` | Zip backups with a checksum manifest and a verify step; nightly scheduled task |
| Account, Growers, About | | Sign in and register, profile with location privacy and USDA zone lookup; grower list; about text |

### 1.3 Good ideas worth carrying forward

These concepts were worked out over many sessions and are sound. The new site keeps them, implemented cleanly.

**Records and identity**
- Each plant has one stable public ID (`SAR-000017`) that is never reused.
- A **grower copy** records that a person holds a plant. It is not a new plant identity.
- Parents are **ordered** (pod × pollen). Each parent is either a link to a plant record or free text (for example "OP", "N/A" or an unrecorded name).
- **Partial and approximate dates** ("2024", "Apr 2024", "c. 2024") are stored as `YYYY`, `YYYY-MM` or `YYYY-MM-DD`, with an "approximately" flag.
- Records are **soft-deleted** and **merged with a forwarding pointer**, never hard-deleted.

**Breeding hierarchy**
- A × B and B × A are separate directional crosses that can be **linked as reciprocals**.
- The same parents in the same direction cannot be recorded twice.
- A family photo gallery on a grow-out page shows parents, siblings, the same seed batch, the same cross and reciprocal siblings.

**Community review**
- Growers suggest stage changes, and Moderators or Admins review them.
- Opening a request never accepts it. The reviewer must write a note and confirm.
- History keeps who submitted, what they said, who reviewed, the decision and the reviewer's note.
- Registered Cultivar can be set by an Admin, or by two different Moderators (one proposes, the other approves).

**Audit, privacy and safety**
- A `change_log` records old and new values for every changed field.
- Location privacy: email and postal code are never shown publicly.
- CSRF tokens, prepared statements everywhere, sign-in rate limits, IP addresses stored only as hashes, security headers, private folders denied by `.htaccess`.

**Photos**
- Thumbnails can be framed (the owner picks a square crop and zoom).
- iPhone HEIC photos are converted and large photos shrunk in the browser before upload.
- Public/private photos, votes, and photos ranked by votes and views.

**Backups**
- A database snapshot made with `VACUUM INTO`, plus photos, a CSV export and a SHA-256 manifest, with a verify command and a rehearsed restore.

**Appearance (to reuse as the visual basis)**
- Dark green theme with a light-mode toggle, rose/pink accent buttons and cards with soft borders.
- Coloured stage "pills" across the top of a plant page.
- A two-column details grid with small parent thumbnails.
- A breadcrumb chain (Cross → Seed Batch → Grow-out).
- A compact list table with a thumbnail, ID, name, classification, stage tag and grower count.
- Works on phones, with a "Menu" button.

### 1.4 Problems with how it is built (why we are rebuilding)

1. **Page files do everything at once.** Each file in `pages/` mixes URL handling, permission checks, SQL, business rules, form processing and HTML. `crosses.php` alone handles 27 sub-pages. This is the "spaghetti" the owner was worried about. A developer cannot change one rule without reading thousands of lines.
2. **Helper functions are defined inside page files.** For example, the `phase3_*` functions live in `crosses.php`. Similar logic is written several times in slightly different ways:
   - Name normalisation exists in `search_plain()`, `phase3_parent_key()` and an inline closure in `phase3_suggest_plants()`.
   - The date-entry widget exists separately in `group.php`, `crosses.php`, `add.php` and `mycopy.php`, and the month names do not even match between them.
3. **Database migrations run on every page load.** `db()` calls `migrate_schema()`, which calls `ensure_current_columns()`, which re-runs the legacy Seedling-Group migration and dozens of `ALTER TABLE` checks on every request. This is slow and risky.
4. **Leftover legacy schema.** Examples: `seedling_groups`, `plants.group_id`/`group_seq`, `photos.group_id`, the `seedling_group_migration` table, and duplicate columns (`suggestions.decided_by` and `resolved_by`, `new_value` and `suggested_value`).
5. **Confusing core terms.** `record_type` and `stage` overlap: both have "Individual Plant Record", "Candidate" and "Select". The stored stage keys do not match their labels (`seedling` means "Individual Plant Record", `evaluation` means "Cultivar"). "Seed Batch" in the code is "Seed Cross" in CLAUDE.md. "Select" in the code is "Selection" in CLAUDE.md.
6. **Lists are hard-coded.** Stages, record types, origins, source types, growing setups, copy statuses and the species/variety/hybrid starter lists are written into PHP. The owner cannot shape the forms without a code change.
7. **Searches load whole tables into PHP.** Finding an existing cross or matching a typed parent name loops over every row on every request. This is fine for 26 plants but will not scale.
8. **Styles and scripts are scattered.** About 45 lines of CSS and about 210 lines of JavaScript are embedded in `layout.php`, tagged with milestone codes ("M10e", "M11a", "M12b"). The HEIC converter loads from an outside CDN.
9. **Two known SQLite traps** were found the hard way: `"? = 1"` with a bound value is always false in SQLite, and booleans are inconsistent between integers and text. Nothing in the code structure prevents them from happening again.
10. **No version control and no automated tests.** Safety depends on manual folder copies and checklists.
11. **First-run admin setup is done through the web form**, and there is a "sign in as anyone" testing helper. Both are risky if they ever reach a live host.
12. **URLs are not clean** (`index.php?page=crosses&kind=growout&id=GO-000002`). The page list in `index.php` is still annotated with build "milestones".

**Conclusion:** the old site's **concepts and look** are good and worth keeping. Its **code structure** is not a good base for a long-lived site. A clean rebuild, using the old site only as a reference for behaviour and appearance, is the right call.

---

## Part 2 — Plan for the new site

### 2.1 Guiding rules (from CLAUDE.md)

- A human developer must be able to maintain the code **without AI help**.
- Use **accepted, conventional structure**. Every file has one clear job. Comments explain *why*, not *what*.
- **Do not copy** the old site's menu and dropdown contents. Only the items defined in CLAUDE.md are pre-filled. Everything else (species, origins, sources, and so on) is built by the owner through an admin **Field Builder**, and we will go through those lists together as we reach them.
- Workflow and naming follow CLAUDE.md exactly:
  - **Directional Cross → Seed Cross → Growout → Individual Plant Record → Candidate → Selection → Cultivar → Registered Cultivar.**
  - ICPS Registered Cultivars are labelled as such, and are also counted in the Registered Cultivar category.

### 2.2 Technology (recommendation)

| Choice | Recommendation | Why |
|---|---|---|
| Language | **PHP 8.3+** (8.5 is installed), with `declare(strict_types=1)` | Already installed, runs on almost any web host, and is widely known |
| Framework | **None: a small, conventional MVC structure written by hand** (front controller → router → controller → service → repository → template) | Nothing needs installing (Composer, Node and Git are not on this PC), there are no third-party upgrade treadmills, and every line is readable. *Alternative: Laravel. It has strong conventions, but needs Composer and adds framework upgrades to maintain. See Decision D2.* |
| Database | **SQLite** through PDO, with SQL kept portable so a switch to MySQL/MariaDB later (XAMPP includes it) is a configuration change plus migration review | Zero setup, a single file, and easy to back up. Fine for a community-sized site. |
| Front end | Server-rendered HTML, **one CSS file built on CSS variables** (dark/light themes), small separate vanilla JS files | No build tools needed. The HEIC converter library is served locally, not from a CDN. |
| Version control | **Git**, recommended (needs a one-time install) | Replaces the manual folder copies and gives a full history of every change |
| Tests | A small test runner in `tests/` covering rules (parent matching, partial dates, permissions, stage transitions). PHPUnit can be added later if Composer is installed. | Catches regressions without manual checklists |
| Coding style | **PSR-12** formatting, **PSR-4**-style namespaces (`SarrSelectReg\...`) with a small autoloader | Industry standards any PHP developer recognises |

### 2.3 Folder structure

```
Sarr_Select_Reg/
├── public/                    ← ONLY folder the web server exposes
│   ├── index.php              ← front controller (≈30 lines: load bootstrap, dispatch)
│   ├── .htaccess              ← clean URLs, security headers
│   └── assets/
│       ├── css/site.css       ← all styles; theme colours as CSS variables
│       ├── js/                ← one small file per behaviour (theme.js, photo-upload.js,
│       │                         photo-frame.js, parent-lookup.js, autogrow.js)
│       └── vendor/heic-to/    ← local copy of the HEIC converter
├── src/                       ← all PHP classes, one class per file
│   ├── Core/                  ← framework-like plumbing, no plant knowledge
│   │   ├── App.php, Router.php, Request.php, Response.php, View.php
│   │   ├── Database.php, Migrator.php, Session.php, Csrf.php, Flash.php
│   │   ├── Auth.php, Permissions.php, Validator.php, PartialDate.php
│   │   └── ErrorHandler.php, Logger.php
│   ├── Crosses/               ← Directional Cross, Seed Cross, Growout
│   │   ├── DirectionalCrossController.php / …Service.php / …Repository.php
│   │   ├── SeedCrossController.php / …Service.php / …Repository.php
│   │   └── GrowoutController.php / …Service.php / …Repository.php
│   ├── Plants/                ← plant records, parents, search, pick-out from growout
│   ├── Collections/           ← grower copies (who holds which plant; backups in other collections)
│   ├── Reports/               ← dated notes and seasonal grow reports
│   ├── Photos/                ← upload, thumbnails, framing, privacy, votes
│   ├── Stages/                ← stage changes, requests, reviews, Registered Cultivar rules
│   ├── Fields/                ← Field Builder: custom fields and dropdown lists
│   ├── Users/                 ← accounts, profiles, roles, blocking
│   ├── Audit/                 ← change log writer and browser
│   └── Admin/                 ← settings, backups, dashboards
├── templates/                 ← HTML only (no SQL, no business rules)
│   ├── layout/ (base.php, header.php, footer.php, nav.php)
│   ├── partials/ (stage-pills, photo-grid, breadcrumb, field-renderer, date-input, parent-input …)
│   └── crosses/ plants/ collections/ stages/ fields/ users/ admin/ pages/
├── database/
│   ├── migrations/            ← numbered SQL files: 0001_create_users.sql, 0002_… (run once, recorded)
│   └── seeds/                 ← ONLY CLAUDE.md-defined values (stages, hierarchy labels)
├── config/
│   ├── config.php             ← defaults, documented
│   └── config.local.php       ← per-machine settings (not in version control)
├── storage/                   ← NOT web-exposed: database, photos, logs, backups
├── tools/                     ← command-line scripts: migrate.php, create-admin.php, backup.php, verify-backup.php
├── tests/
└── docs/
    ├── README.md              ← how to install, run, and where things live
    ├── ARCHITECTURE.md        ← how a request flows; where to put new code
    ├── DATA_MODEL.md          ← every table and why it exists
    ├── DECISIONS.md           ← owner decisions with dates (replaces PROJECT_STATE logs)
    └── CHANGELOG.md
```

**How a request flows** (documented in ARCHITECTURE.md):
`public/index.php` → `Router` matches `/growouts/GO-000004` → `GrowoutController::show()` checks permission → `GrowoutService` applies the rules → `GrowoutRepository` runs the SQL → the controller passes plain arrays to `templates/crosses/growout-show.php` → `View` wraps it in the layout.

### 2.4 Clean URLs

| URL | Page |
|---|---|
| `/` | Home |
| `/plants`, `/plants/SAR-000017`, `/plants/new`, `/plants/SAR-000017/edit` | Plant list, plant page, add, edit |
| `/crosses`, `/crosses/DC-000004` | Breeding overview, Directional Cross page |
| `/seed-crosses/SC-000004` | Seed Cross page |
| `/growouts/GO-000004` | Growout page (counts, losses, pick out a plant, photos) |
| `/collection/SAR-000017` | My copy of a plant |
| `/reviews` | Review queue for Moderators and Admins, **linked in the menu with a count** |
| `/admin/fields`, `/admin/users`, `/admin/log`, `/admin/backups`, `/admin/settings` | Admin area |
| `/growers`, `/about`, `/account` | Public and personal pages |

### 2.5 Data model

#### A. Fixed core tables (structure defined by CLAUDE.md)

| Table | Holds | Key points |
|---|---|---|
| `users` | Accounts | role (`grower`/`moderator`/`admin`), location privacy, blocked flag |
| `directional_crosses` | Same pod clone × same pollen clone, in that direction, by anyone | `code` DC-xxxxxx. Pod/pollen parent: `plant_id` **or** text. A stored **normalised parent key** with a UNIQUE index enforces "no duplicates" in the database, without PHP loops. `reciprocal_cross_id` links B×A. |
| `seed_crosses` | One person's specific cross event (person A, 2025 ≠ person A, 2026) | `code` SC-xxxxxx, `directional_cross_id`, maker (user or text), cross date (partial/approx), harvest date, seed count |
| `growouts` | One person's stratification and germination of seed from a seed cross | `code` GO-xxxxxx, `seed_cross_id`, grower, sown date, counts (received/sown/germinated/lost) |
| `plants` | Individual Plant Records | `code` SAR-xxxxxx, optional `growout_id` (null for plants with no recorded growout, such as divisions or old clones), ordered parents, `stage_id`, `icps_registered` flag + ICPS name, soft delete, `merged_into_id` |
| `stages` | The progression ladder | Seeded from CLAUDE.md (see 2.6). Ordered and admin-renamable. Stored keys match their labels. |
| `grower_copies` | Who holds a plant (including backup copies in other collections) | one per plant per grower, status, acquired date |
| `reports` | Dated notes and seasonal grow reports | attached to a plant (through a grower copy) or to a growout. Public/private. |
| `photos` | Photos | one owner: `entity_type` (`plant_copy`, `growout`, `seed_cross`, `directional_cross`, `report`) + `entity_id`. Frame crop, privacy, views. |
| `photo_votes`, `plant_votes` | Community interest | one vote per user |
| `stage_requests` | Suggestions and proposals | submitter, from/to stage, reason, status, reviewer, decision, reviewer note. One clean set of columns. |
| `stage_history` | Every stage change | who, from, to, note, linked request |
| `change_log` | Field-level audit | user, action, entity, id, field, old, new, note |
| `settings`, `schema_migrations`, `rate_limits` | Site plumbing | |

#### B. Field Builder tables (owner-defined fields and dropdowns)

This is how the owner builds the "text entry boxes, pull-down menus and such" without code changes.

| Table | Holds |
|---|---|
| `option_lists` | A named, reusable dropdown list (for example "Species", "Growing setup", "Origin"). Optional **parent list** for dependent dropdowns (for example Variety depends on Species). |
| `option_items` | The choices in a list: label, sort order, active flag, optional parent item |
| `field_definitions` | A custom field on a record type: record type (`directional_cross`, `seed_cross`, `growout`, `plant`, `grower_copy`, `report`), label, help text, **input type** (short text, long text, whole number, decimal, yes/no, partial date, dropdown, multi-select, plant lookup), linked option list, required, section/group heading, sort order, who can edit (creator / grower / moderator), public or private, active |
| `field_values` | The value of a custom field for one record, stored as typed columns (`value_text`, `value_number`, `value_option_id`, `value_date`) so it stays searchable |

Admin screens let the owner add, reorder, rename and retire fields and options. Options that are in use are **retired, not deleted**, so old records keep their meaning, and every change is logged. Forms and detail pages render custom fields automatically, in the owner's chosen sections and order. Plant list filters can be switched on per field (for example a "Species" filter).

#### C. What is pre-filled (only from CLAUDE.md)

- **Hierarchy labels:** Directional Cross, Seed Cross, Growout.
- **Stages, in order:** Individual Plant Record, Candidate, Selection, Cultivar, Registered Cultivar.
- **ICPS Registered Cultivar** as a flag/label shown on the plant and included in the Registered Cultivar category.
- **Roles:** Grower, Moderator, Admin. These come from the old site's working rules, and CLAUDE.md's "community approval" requires them. I will confirm them with you.

**Not pre-filled**, and to be built and reviewed together as we reach them: species, varieties, primary/complex hybrids, sources and source types, record types/origins (seed, division, tissue culture, NOID…), growing setups, climates, copy statuses, evaluation traits, and any seed-cross or growout detail fields beyond the hierarchy links and counts.

### 2.6 Workflow rules (from CLAUDE.md, built in as service rules)

1. **Directional Cross:** created by anyone. Unique per ordered parent pair. The reciprocal (B×A) is a separate record, linked automatically when its parents match and adjustable by Moderators.
2. **Seed Cross:** belongs to one Directional Cross and records who made the cross and when. A repeat cross by the same person in another year is a **new** Seed Cross.
3. **Growout:** belongs to one Seed Cross and is owned by the grower who stratified and germinated it. Many growouts per seed cross.
4. **Individual Plant Record:** picked out of a growout (inheriting parents and provenance), or entered directly with parents and no growout (for divisions, old clones and unknown provenance). Gets a permanent SAR ID.
5. **Candidate:** a plant flagged to follow up. Its owner or creator can set this directly.
6. **Selection:** the grower-level goal. The plant page encourages a **backup copy in another grower's collection** and shows how many collections hold it.
7. **Cultivar:** set through community review once the plant is documented in several growers' conditions. The page shows the evidence: number of collections, climates/zones, grow reports and photos.
8. **Registered Cultivar:** exemplary, widespread and well documented. Approval rule to confirm with you (the old site used an Admin, or two Moderators). ICPS-registered plants carry an "ICPS Registered" label and appear in this category.

Exact permissions for each step (who may promote directly and who must request) are set in one place, `src/Core/Permissions.php`, and listed in DECISIONS.md.

### 2.7 Coding standards (written into docs/ARCHITECTURE.md)

- PSR-12 formatting, `declare(strict_types=1)`, typed parameters and return types everywhere.
- One class per file. Classes and methods named for what they do (`GrowoutService::pickOutPlant()`).
- A docblock on every class and public method. Comments explain intent and rules, not syntax. No milestone tags or chat history in code.
- **Templates contain no SQL and no rules.** Controllers contain no HTML and no SQL. Repositories contain only SQL.
- Every query is a prepared statement. Booleans are always bound as integers (avoids the SQLite trap).
- All output is escaped with one helper, `e()`. All forms carry CSRF tokens. All input is validated on the server.
- Shared widgets live in **one place only**: date input, parent picker, field renderer and photo grid.
- Database changes go **only** through numbered migration files, run by `tools/migrate.php`, never on page load.
- Rough limits: functions under ~50 lines, files under ~400 lines. A file that grows past that is split.
- Each phase ends with tests passing, docs updated and an owner review.

### 2.8 Build phases

Each phase ends with a working, testable site and a checkpoint where you review before the next one starts.

| Phase | Work | You review |
|---|---|---|
| **0. Setup** | Create the folder and Git repository (if approved), skeleton folders, docs stubs, config, Apache access (`/Sarr_Select_Reg/`) | Folder and URL work |
| **1. Foundation** | Front controller, router, request/response, views and layout with the old site's look (dark/light themes, cards, pills), error handling and logging, database class, migration runner, test runner | Empty site with navigation and theme |
| **2. Accounts and roles** | Register, sign in/out, password hashing, rate limits, profile with location privacy, roles and blocking; first Admin created with `tools/create-admin.php` (not a web form) | Sign-up and roles |
| **3. Field Builder** | Option lists (with dependent lists), field definitions, admin screens, automatic form and detail rendering, validation, audit logging | **We walk through each record type and build its fields and dropdowns together** |
| **4. Breeding hierarchy** | Directional Cross (duplicate guard, reciprocal link), Seed Cross, Growout (counts, losses), overview list with search, breadcrumbs, detail pages | Create real crosses and growouts |
| **5. Plant records** | Pick out a plant from a growout, direct entry with parents, parent lookup widget, plant page, plant list with search and filters, duplicate warnings, soft delete and merge | Plant pages |
| **6. Collections, reports, photos** | Grower copies, backup copies, dated notes and grow reports, photo upload (local HEIC conversion, resize, thumbnails, framing), privacy, votes, family galleries | Phone photo tests |
| **7. Stage progression and review** | Stage changes, requests, review queue in the menu, stage history, evidence summary, Registered Cultivar approval, ICPS label | The approval flow, role by role |
| **8. Admin and audit** | Users, change-log browser, settings, backups (command line and web, with verify), restore runbook | Backup and restore rehearsal |
| **9. Public pages and polish** | Home, Growers, About, accessibility, mobile layout, performance check | Full walk-through |
| **10. Old data (optional)** | If wanted, a one-time import script for real records from the old database (not its dropdown lists), with a report | Decide what to bring over |
| **11. Hosting preparation** | Production config, deploy guide, host checks | When you are ready |

---

## Part 3 — Decisions needed before starting

**Owner answers (2026-12-05):** D1 yes · D2 plain PHP · D3 no Git for now; take local
folder backups between big changes · D4 **SARR-** for plants; DC-, SC-, GO- as proposed ·
D5 **"Select"** (not "Selection") · D6 yes · D7 start empty.

| # | Question | Recommendation |
|---|---|---|
| D1 | **Where should the new site live?** You said "the same folder as Sarracenia", which is `C:\xampp\htdocs\`. This CLAUDE.md is currently in `C:\LLM Projects\Sarr_Select_Reg`. | Create `C:\xampp\htdocs\Sarr_Select_Reg` (browse at `http://localhost/Sarr_Select_Reg/`) and move CLAUDE.md and this plan there |
| D2 | **Framework:** plain structured PHP vs Laravel | Plain structured PHP: no installs, readable, conventional layout |
| D3 | **Install Git** for version control (one-time download from git-scm.com) | Yes |
| D4 | **ID prefixes:** SAR- (plant), DC- (directional cross), SC- (seed cross), GO- (growout) | Keep these |
| D5 | **Stage name:** "Selection" (CLAUDE.md) instead of the old "Select" | Use "Selection" |
| D6 | **Drop the separate "record type"** field. Stage covers progress; origin (seed, division, tissue culture, NOID…) becomes an owner-defined field. | Yes. It removes the old Stage/Record-type confusion. |
| D7 | **Bring old real data over later?** (plants, crosses, photos — not the dropdown lists) | Decide at Phase 10; start empty |
