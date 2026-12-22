# Architecture

How the code is organised, how a request flows through it, and the rules to
follow when changing it. Read this before writing code for the site.

## 1. Folders

| Folder | What goes there | Web-visible? |
|---|---|---|
| `public/` | `index.php` (front controller) and `assets/` (CSS, JS, images) | **Yes, the only one** |
| `src/` | All PHP classes, one class per file, namespace `SarrSelectReg\…` | No |
| `src/Core/` | General plumbing with no plant knowledge (routing, database, sessions, views) | No |
| `src/<Area>/` | One folder per part of the site (`Crosses`, `Plants`, `Collections`, `Growers`, `Reports`, `Photos`, `Stages`, `Corrections`, `Fields`, `Users`, …) | No |
| `templates/` | HTML templates (PHP files that only display data) | No |
| `config/` | Settings (`config.php`, `config.local.php`), routes, menu | No |
| `database/migrations/` | Numbered SQL files that build and change the database | No |
| `storage/` | Database file, photos, logs, backups | No |
| `tools/` | Command-line scripts (migrate, backup, …) | No |
| `tests/` | Automated tests (`tests/run.php`) | No |
| `tests/Browser/` | Tests in a real browser, for developers (its `README.md`); the site needs nothing in it | No |
| `tests/StaticAnalysis/` | A check of the code without running it (PHPStan), for developers (its `README.md`); the site needs nothing in it | No |
| `docs/` | This documentation | No |

The root `.htaccess` sends every web request into `public/`, so nothing outside
it can be downloaded.

## 2. How a request flows

```
browser ─► public/index.php ─► bootstrap.php (autoloader, config, error handling)
        ─► App::run()
              ├─ App::connection()        the visitor's address, and HTTP or HTTPS
              ├─ Request::fromGlobals()   method + path (base URL removed) + input
              ├─ Router::match()          config/routes.php → [Controller, method]
              ├─ CSRF check on every POST
              ├─ Controller method        checks permission, calls a Service
              │     └─ Service            applies the rules (e.g. "no duplicate cross")
              │           └─ Repository   runs the SQL through Core\Database
              └─ Response                 HTML from a template, or a redirect
        ◄─ Response::send()               status, security headers, body
```

### Responsibilities: what goes where

| Layer | Does | Never does |
|---|---|---|
| **Controller** (`src/<Area>/<Thing>Controller.php`) | Reads the Request, checks who may do this, calls services, picks a template or redirects | SQL, HTML, business rules |
| **Service** (`src/<Area>/<Thing>Service.php`) | Business rules and workflow, e.g. picking a plant out of a growout, stage approval | SQL text, HTML, reading `$_POST` |
| **Repository** (`src/<Area>/<Thing>Repository.php`) | SQL for one table or a closely related group of tables. Returns plain arrays. | Rules, permissions, HTML |
| **Template** (`templates/<area>/<page>.php`) | Displays the data it is given; escapes everything with `$this->e()` | SQL, rules, changing data |

Small areas may not need all three layers at first. Add a Service as soon as a
rule appears, rather than putting the rule in a controller.

A controller that grows past the 400-line aim is split by action group, each part a
controller of its own with its routes in `config/routes.php`. In `Plants`:
`PlantController` (the list and a plant's page), `PlantFormController` (adding, picking
out of a Growout, editing; one form for all three) and `PlantActionController` (the
one-button POST actions: stage, parent link, remove, restore, merge). In `Photos`:
`PhotoController` (a photo's page, its files, votes, pin, frame, edit, take down) and
`PhotoUploadController` (adding photos to a copy, Growout or report); what both read
from a request is in `PhotoInput`.

A service, reader or repository past the aim is split the same way, along lines it already
has; split 4b did this in `Photos`:

| Class | Holds |
|---|---|
| `PhotoService` | Changing a photo once it is there: edit, take down, frame, pin a plant's main photo, rebuild thumbnails. Its class comment lists every photo rule with its decision. |
| `PhotoUploadService` | Adding photos: the file and date checks, the picture work, `MAX_FILES`, `MAX_BYTES`, and the limit of photos a member adds in 24 hours (`photosLeftToday()`, D202). |
| `PhotoVoteService` | Votes (`setVote()`) and views of a photo's page (`recordView()`). |
| `PhotoDetails` | The details typed with a photo (caption, date, privacy, clone), checked the same for upload and edit; `toFormInput()`; `CAPTION_MAX`. |
| `PhotoReader` | Who may see and do what (`canSee()`...), `visibleTo()`, `order()`, `withReportPhotos()`, the main photos, `parent()`. |
| `PhotoSectionReader` | The photo sections of the record pages (`topOf…()`, `topUnderNameOf()`, `TOP`) and `publicCountOfPlant()`. |
| `PhotoRepository` | Photo rows: `find()`, the plain lists (`for…()`), `create()`, `update()`, `markRemoved()`, `addViewOnce()`. |
| `PhotoListRepository` | The lists cut in SQL for a viewer (`topOf…`, `countOf…`), the main photos, and the SQL forms of the visibility and order rules (`seenBy()`, `SEEN_BY_ALL`, `UNDER_UPLOADERS_NAME`, `TOP_FIRST`, `MAIN_FIRST`). |
| `PhotoVoteRepository` | The vote rows and the stored number of votes. |
| `PhotoSql` | The shared joins (`SELECT`, `FROM`) and the "photos of these copies / Growouts" conditions. |

Split 4c did the same in `Collections`, `Crosses` and `Plants`:

| Class | Holds |
|---|---|
| `GrowerCopyService` | The actions on a grower copy: add, change, end, re-open, `endWithLastClone()`, `reasonFrom()`, `guardManageable()`. Its class comment lists every copy rule. |
| `GrowerCopyReader` | What the pages ask: `canManage()` (who may change a copy), `sourceShownTo()` (the one rule for who reads a source, D159), `holdersOf()`, `collectionOf()`, `possibleSources()`; `SOURCE_NOT_SHOWN`, `PER_PAGE`, `HOLDERS_SHOWN`. |
| `GrowerCopyMerger` | What a merge of two plants does with their collection records (D211): move each to the kept plant, or make two of one member into one. |
| `GrowerCopyDetails` | The checks of a copy's form values (`validated()`, `sourceColumns()`, also for later receipts), the "no longer held" boxes of a copy or clone (`endedColumns()`), `toFormInput()`, `tidy()`; `FROM_NAME_MAX`, `ENDED_NOTE_MAX`. |
| `GrowoutService` | Adding and editing a Growout, with its date and count checks; `canEdit()` / `requireCanEdit()`. |
| `GrowoutLossService` | Recording a loss and striking one out (`addLoss()`, `strikeLoss()`); `LOSS_NOTE_MAX`. |
| `DirectionalCrossService` | Recording and editing a cross: duplicates, selfs, the parents' plant links. |
| `ReciprocalLinkService` | Reciprocal links: made by the site inside the cross's own transaction (`linkMatchingReciprocal()`, `removeReciprocalLink()`), and by a Moderator by hand (`linkReciprocal()`, `unlinkReciprocal()`). |
| `PlantRepository` | Plant rows and the plain lists of a plant's chain, offspring and name (`find()`, `for…()`, `offspringOf()`, `namePartsInUse()`...); `SELECT`, `FROM`, `OFFSPRING_IDS`. |
| `PlantListRepository` | The Plants list (`/plants`): `page()` and `count()` with their one WHERE, `filter()`, and `orderBy()`. |

A helper class runs inside the transaction of the service that calls it; it never opens
one for another service's action.

### Wiring: `Core\App`

`App` is the one place where objects are created and connected (database,
session, sign-in, services). For example, `$this->app->accountService()`.
`App.php` itself holds the request handling and the plumbing every page needs
(config, database, session, CSRF, sign-in, settings, change log, the view).
How each feature area's repositories and services are made is in the traits of
`src/Core/Wiring/`, which `App` uses, one per area: `AccountWiring` (accounts,
user admin, backups, the settings page, the change-log pages), `CollectionWiring`
(grower copies, clones, later receipts, the Growers pages), `CorrectionWiring`
(suggested corrections), `CrossWiring`
(Directional Cross, Seed Cross, Growout), `CultivarWiring` (cultivar records), `FieldWiring` (custom fields and dropdown
lists), `GrowerSheetWiring` (importing a member's own spreadsheet), `PhotoReportWiring` (photos, notes and grow reports), `PlantWiring`
(plants, their services and search, the Home page) and `StageWiring` (stage
requests, evidence, votes, ICPS suggestions). Callers do not see the traits: every
factory is still a method of `App`. `App` and these traits are the only `Core`
code that knows about the feature areas. When you add a service, add its factory
to the trait of its area, rather than creating services inside controllers.

### Permissions

- `Controller::requireUser($request)` sends a signed-out visitor to the sign-in page
  and brings them back afterwards. `Controller::requireAdmin($request)` also refuses non-Admins (403).
- Services check permissions again (for example `UserAdminService`), so a rule
  holds no matter which page calls it.
- **A temporary password (D146).** `UserAdminService::issueTemporaryPassword()` makes one
  (`Users\TemporaryPassword`), saves its hash, sets `users.must_change_password` and adds one
  to `users.session_epoch`; `UserAdminController::temporaryPassword()` shows it once, as the
  answer to the POST itself (never through the session or `Flash`). `Users\Auth` keeps the
  epoch a session signed in under and treats a session with an older one as signed out.
  `App::handle()` sends a member whose `mustChangePassword` is true to
  `/account/new-password` whatever they ask for (only that page and `/sign-out` are open);
  `AccountService::chooseNewPassword()` ends it.
- **What ends a member's sign-ins** adds one to `users.session_epoch`: a temporary password, the
  member's own change of password, which leaves the browser making it signed in (D203), and closing
  the account (D186). Anything else that should end them can do the same.
- **Approval of new accounts (D147, D148, D202).** `users.approval` is a `Users\Approval`: approved,
  waiting or declined. `AccountService::register()` makes the account waiting while the
  setting `Setting::ApproveNewAccounts` is on, as it is by default (`App` hands the setting to the service);
  `createAccount()`, which the command-line tool uses, always makes it approved.
  **`User::canSignIn()` (approved and not blocked) is the one question**: `Auth::user()`
  treats any other account as signed out, and `AccountService::signIn()` refuses it with the
  reason, after the password has matched. `AccountController::register()` signs in only an
  approved account and sends a waiting one to `/register/received`.
  `UserAdminService::approve()` and `decline()` are the Admin's decisions (each logged);
  `UserRepository::countWaiting()` is the count, which `Controller::requireAdmin()` shares
  with the admin menu (`partials/admin-nav`).
- **Deleting an account's details (D186).** `UserRepository::erase()` is the one way: the row
  stays (the change log and records point at it), `users.erased_at` is set and `User::isErased()`
  is true from then on; `ChangeLog::forgetAccountDetails()` empties the log's copies in the same
  transaction. Two callers: `Users\AccountRetention::clearExpired()` (declined and waiting
  accounts past their time, run by `UserAdminController::index()`) and
  `UserAdminService::close()` (an Admin closes an account at its member's request). Every other
  `UserAdminService` action refuses an erased account.
- Roles are `Users\Role`: Grower < Moderator < Admin. Use `$user->role->atLeast(Role::Moderator)`
  or `$user->canModerate()`; never compare role strings directly.
- Hiding a menu item (`config/navigation.php`) is only a convenience, never the protection.
- **Who may move a plant to which stage by hand** is `Stages\StageRules`, and nowhere else
  (D79, D80, D89). `Plants\PlantStageService` asks it inside its transaction; the plant page
  asks it for the stages to offer. A new stage rule is a change to that class and its test.
  Which stage can be **asked for** by request is there too (`requestTarget()`, D104), and
  who may **decide** a request (`canDecide()`, D83); the rest of a request's rules are
  `Stages\StageRequestService`, which holds the four actions that change something (`ask()`,
  `withdraw()`, `decide()`, `takeBackApproval()`).
- **What a page may show about a request** (may this person decide, withdraw or take back an
  approval; why a reviewer is kept out; what can be asked for a plant; the queue and the
  other lists) is asked of `Stages\StageRequestReader` (`App::stageRequestReader()`), which
  only reads. The service is given the reader and asks it the same questions inside its
  transactions, so a page and the action behind it cannot answer differently.
- **Who counts as a plant's relative, and in what order,** is `Plants\PlantFamily`
  (`App::plantFamily()`), which builds the "Family" strip of a plant's page (D47, D130). It
  reads only ids for the whole family and loads the plants and photos it shows.
- **A plant's ancestors** are read by `Plants\PedigreeReader` (`App::pedigreeReader()`) for the
  Pedigree page (`/plants/{code}/pedigree`, `PedigreeController`, D236): one query a generation, three
  generations or up to six. It returns a `Pedigree` of `PedigreeEntry` lines, each with its
  `PedigreeSide` and `PedigreeState` (linked, shown above or below, removed, name only, no one plant).
  `templates/plants/pedigree-entries.php` draws them and calls itself for each generation.
  `ParentLinkService::lineage()` is another walk up, for refusing circles: it wants a flat set.
- **A plant's page is a run of cards** (D159): `templates/plants/show.php` calls one partial
  a card from `templates/plants/show/` (header, identity, makeup, traits, origin, more-details,
  collections, foot) and keeps the later sections. **Which card draws a custom field** is
  `Plants\PlantCards::sortRows()` (static, no database), and nowhere else: a field whose
  section heading is a card's title ("Identity", "Makeup", "Traits", "Origin"; capitals do not matter) joins that
  card, every other one goes to "More details". It only sorts the rows
  `FieldValueService::displayRows()` built, so it decides nothing about who sees a value. A
  new card that takes custom fields is one more title in `PlantCards::TITLED_CARDS`. The
  rows themselves are drawn by `partials/custom-field-rows` (inside a card's own fact list)
  or `partials/custom-fields-display` (grouped under section headings).
  `Fields\FieldValueConverter` turns one custom field value between its form, database and
  normalised shapes; `FieldValueService` works on a record's set of fields.
  `Users\AccountPreferenceService` holds the My account settings (time zone, watermark
  default, Growers listing); `AccountService` the account itself.
- **A plant's makeup** (D159) is its hybrid class (`Plants\HybridClass`, three classes fixed
  in the code, chosen by the grower) and its species shares, held together as a
  `Plants\PlantMakeup`. The rules are `Plants\PlantMakeupService` (`App::plantMakeupService()`),
  and nowhere else: `read()` checks what the form sent (errors under `makeup.class`,
  `makeup.row.<n>.species|variety|percent`, `makeup.total`), `save()` writes and logs each change, `of()`
  reads. `PlantService` calls `read()` with its other checks and `save()` inside its
  transaction, as it does for custom fields; picking out of a Growout reads no makeup. The
  species are the choices of the system list `OptionList::SPECIES` (below, "Custom fields").
  A hybrid class that contradicts the shares is saved with a warning, never changed (D205):
  `HybridClass::contradiction()` is the one rule, asked by the plant form
  (`PlantMakeup::classContradiction()`) and by the integrity check.
  `PlantMakeup::line()` is the makeup in words and `barParts()` the parts of the bar, which
  `templates/plants/show/makeup.php` draws as an SVG: the Content-Security-Policy allows no
  inline style, so a width cannot be written in a `style` attribute. A share's colour goes by
  the fixed key of its species or variety (`SpeciesShare::colour()`, `PlantMakeup::SPECIES_COLOURS`),
  so it stays the same whatever the list's order.
  **A share is a species and an optional variety** (D193): `Plants\Variety`, the choices of
  the system list `OptionList::VARIETIES`, which depends on the species list (each variety
  under one species). The form sends `makeup[rows][n][species|variety|percent]`;
  `SpeciesShare::slot()` is a share's key, `name()` its words ("Purpurea var. Venosa") and
  `colour()` its colour (the variety's when it has one). "Pure Species" counts species, so
  two varieties of one species are allowed. `Species::FORMS_MOVED_TO_VARIETIES` is the one
  record of migration `0051`'s move of the six old species forms, read by the Plants list
  filter and the integrity check. On the form the variety dropdown follows its species
  (`dependent-select.js`, which hides an element marked `data-hide-when-empty` when the
  species has no varieties).
- **The generation of a cross or plant** (D230): F1, F2, a backcross. `Plants\Generation` is the
  fixed list (also in the triggers of migration `0057`; `GenerationGuardTest` compares them) and
  `Plants\RecordedGeneration` the choice on one record with, for a backcross, the side it goes back
  to. It holds the form's check, the columns, the words of the change log and `line()` for the
  pages, for `DirectionalCrossService` and `PlantInput` alike. `Plant::$generation` is the cross's
  for a plant from a Growout, as its parents are (D23). `Plants\GenerationHints`
  (`App::generationHints()`) reads what the linked parents and the reciprocal say, for the
  suggestion on the two edit forms (D231); it changes nothing. The fields are
  `partials/generation-fields.php` with `generation.js`.
- **A plant's traits** (D159) follow the makeup's shape. `Plants\TraitState` is the seven
  choices (D164: "Not present (0%)" added in `0046`), fixed in the code, with their words
  carrying the percentage (`label()`: "Homozygous (200%)" … "? (Unsure)") and the words of
  the header pill (`pillLabel()`: only "Shows the trait" and "Carrier" earn one). `Plants\PlantTraits` holds
  the traits that apply to one plant (every trait in use, and a retired one the plant has)
  and what is recorded for each; the form's dropdowns, the card's rows and `pills()` all
  read it. The rules are `Plants\PlantTraitService` (`App::plantTraitService()`), and
  nowhere else: `of()` reads, `none()` is a new plant's, `read()` checks what the form sent
  (errors under `traits.<trait id>`), `save()` writes and logs each change as
  `trait:<name>`. `PlantService` calls it beside the makeup; picking out of a Growout reads
  no traits. The traits are the choices of the system list `OptionList::TRAITS`.
  **A trait occurs in some species** (D193): `PlantTrait::$speciesIds` (table `trait_species`;
  none means every species), `appliesTo()`, `$description` and `shortName()`
  (`SHORT_NAMES` by key: AF, VL, WDwarf). `PlantTraitService::read()` takes the makeup's
  species (`PlantMakeup::speciesIds()`) and refuses only a trait newly set outside them; a
  trait already recorded is never hidden or removed. `trait-species.js` hides the others on
  the form. `PlantTraits::pills()` returns short and full words, drawn by
  `templates/plants/trait-pills.php`. An Admin sets a trait's species and description on
  its list page.
  Each carries an inheritance type, `Plants\TraitInheritance` (Recessive, Dominant,
  Incompletely dominant; `option_items.inheritance`, `0046`): required by
  `OptionItemService::addItems()` / `updateItem()` for that list only
  (`TraitInheritance::forList()`), chosen on its Admin page
  (`templates/admin/lists/inheritance-select.php`), read into `PlantTrait::$inheritance`
  and shown on the Traits card beside each name, with one line per type in use
  (`PlantTraits::inheritanceTypes()`). The Plants list's `TraitMatch::NotPresent` lists
  plants recorded as "Not present", and `TraitMatch::states()` takes the trait's type, so
  "shows" also lists the Heterozygous plants of a dominant or incompletely dominant trait (D205).
  `templates/plants/show.php` wraps the Makeup and Traits cards in `.card-pair`, a grid
  that puts them side by side where both fit and gives one alone the full width.
- **How a plant was received** (D159, step 5). `Collections\CopyReceipt` reads the
  collection record's "Received as", "Number received" and "Show who I received this
  from" (holder only); `GrowerCopyReader::sourceShownTo()` is the one rule for who reads a
  source, used by the record's page and by `holdersOf()` ('sources') for the plant page's
  table (`templates/plants/show/collections.php`). A member always gets their own line.
- **Later receipts** (D159, step 6). `Collections\LaterReceiptService` adds, changes and
  takes off the rows of `copy_receipts` (who may: `GrowerCopyReader::canManage()`, with the
  Moderator's reason), logging each change under the collection record itself so it is in
  that record's history. `LaterReceiptController` serves `/copies/{id}/receipts/new` and
  `/copies/{id}/receipts/{receipt_id}/edit|remove`. `sourceShownTo($viewer, $copy, $receipt)`
  is the same source rule for a receipt; `holdersOf()` returns them as 'receipts' for the
  plant page's further lines. The boxes shared with the record's form are in
  `templates/collections/receipt-fields.php`.
- **A plant's name in parts** (D159). `plants.name` is the full name, the one text every
  page, list and search reads; `Plants\PlantName` (no database) is the only place it is
  worked out: the typed name, or `Sarracenia` and the filled parts, both plain; then
  `PlantName::forStage()` puts the clone name in single quotation marks from Cultivar upward
  (D166, D207): in a made name the clone name is the end, in a typed one it
  must be there once as whole words (`cloneRun()`), else the name is shown as typed. Marks
  typed anywhere are taken out by `Core\NameMarks::strip()` (one rule for the forms, the
  search and the import: `SheetRowMapper` strips the sheet's names, the import ledger keeps
  them as typed, `RowJoiner::nameKey()` compares rows by the plain name); `PlantName::plain()`
  is the stored name without marks and `PlantName::key()` its `ParentName::key()`, which is
  `name_key` at every stage. `PlantInput::columns()` takes the plant's stage; every stage
  write (`PlantStageService::writeStage()`) rewrites `name` in the same transaction, unlogged.
  `CultivarNameRule` asks for a clone name its name holds from Cultivar upward
  (`problemFor()`, `changeErrors()` for an edit, `takenProblem()` alone for a restore).
  `tools\check-integrity.php` checks every stored name and key against `PlantName`
  (`Integrity\PlantNameCheck`); the seed's Cultivars get a clone name so a seeded copy stays
  clean. `PlantInput::nameColumns()` reads the four parts and "Full name"
  from the form and returns the parts, `breeder_code_key`, `name`, `name_key` and
  `name_from_parts` (1 for a made name, which `toFormInput()` shows as an empty "Full
  name"). A made name over `PlantService::NAME_MAX` is refused, never cut. The name rule
  (`CultivarNameRule`), "Same name" and the search go on reading `name` / `name_key`;
  the search also reads `breeder_code_key`. The form group is
  `templates/plants/form-identity.php` (on all three plant forms); its suggestions come
  from `PlantRepository::namePartsInUse()` through the optional `suggestions` of
  `partials/form-field`. The card is `templates/plants/show/identity.php`
  (`Plant::nameParts()`).
- **Browse by classification** (`/classification`, D194): `Plants\ClassificationReader`
  (`App::classificationReader()`) builds the tree from `Plants\ClassificationRepository`, which
  counts one level per grouped query (`countBy()` over class, species, variety, trait;
  `primaryPairs()`) as the Plants list counts (removed plants left out, a trait when shown or
  carried), so each count equals the list it links to. `Plants\ClassificationBranch` is one
  branch. `Plants\ClassificationLine::of()` is the line under a plant's name ("Pure Species ›
  Purpurea › var. Venosa"), from its makeup alone; the class pill leads that line, not the
  pill row. The Plants list's Variety dropdown (`PlantSearch::varietyChoices()`) follows the
  species through `dependent-select.js`. About's card "How plants are classified" (D196) is
  `Plants\ClassificationGuide` (no database), built by `App::classificationGuide()` from the
  species, variety and trait lists, so an Admin's change to a list shows there. Both pages
  share the key to the trait pills, `templates/plants/trait-key.php`, fed the traits
  (`ClassificationGuide::$traits`; `PlantTrait::spelledOut()` is what a short name stands
  for); a trait count's `ClassificationBranch` carries its `PlantTrait`; on `/classification`
  each species' varieties and traits fold into a `<details>` whose summary holds no link (D197).
- **Other names of a plant** (D227): `Plants\PlantOtherNameService` (`App::plantOtherNameService()`)
  holds the rules; `PlantService` calls `read()` and `save()` with the plant's edit form
  (`templates/plants/form-other-names.php`), and `PlantRemovalService` calls `takeOver()` in a merge
  (D229). The search finds them in `PlantListRepository::filter()`; `foundBy()` gives the words "found
  by its other name"; `clashesOf()` the other plants that go by one of the names (`PlantNameClash`).
- **Other names of species, varieties and hybrids** (D228): `Plants\ClassificationNameService`
  reads them all as `ClassificationNames`, which answers what the pages ask without the database:
  the names of an item or a pair, of a plant's makeup (`ofMakeup()`), and what a search text means
  (`named()`). `ClassificationItem` is a species with a variety or none. The Admin's page is
  `ClassificationNameAdminController` (`/admin/classification-names`).
- **Varieties from names** (`/admin/variety-matches`, D195): `Plants\VarietyMatcher` reads a
  name (no database); `Plants\CrossedName` reads the cross a name writes and says how much of
  the plant a word in it speaks for, so a variety named for one parent only is not proposed for
  the whole share (`VarietyMatch::coversShare()`, D205); `VarietyMatchRow` is one share with what was found (a proposal, or
  unclear with `problem()`); `VarietyMatchService` (`App::varietyMatchService()`) gives the
  rows and carries out an Admin's choices, setting a variety only through
  `PlantMakeupService::save()`, so nothing is set without a tick and each change is logged;
  strikes are kept by `VarietyMatchRepository` (`variety_match_strikes`). The page is
  `VarietyMatchAdminController`; `tools/suggest-varieties.php` prints the same list from a
  temporary copy and never writes the real database. The page shows `ROWS_SHOWN` (50)
  proposals a strength, then "Show more" (`VarietyMatchStrength::sectionName()` names the
  group in the address), each group with its own save button in the one form;
  `js/choose-all.js` ticks Set on a group's rows; its tables are `.list-blocks` on a phone
  (D199).
- **A change of variety alone is one row in a plant's history** (D199):
  `PlantMakeupService::save()` pairs a share that goes with one that comes when they are of
  the same species and size and are the only such pair; a change of species or size stays two.
- **The plant form's share rows** are a grid of three areas (species, variety, share), so the
  Share boxes line up; `js/makeup-total.js` writes the running total under them (hidden
  without JavaScript; the server's check stays). An option's `data-short-label` gives its
  words once `dependent-select.js` has narrowed the list (D198).
- **Lists on a tablet held upright** (701 to 980 px): the Plants list's `.table__lesser` and
  the Crosses list's (`cross-list`) `.list-blocks__lesser` columns are hidden (D199). A
  heading that may wrap is `.table__wrap-heading`, on both lists.
- **The test copy's seed data** (`tools/seed-test-data.php`) gives plants classes, shares,
  varieties and traits within `trait_species`, and some names that name a variety, at both
  sizes; the normal size picks 400 plants out of its Growouts (D199).
- **The Plants list** (`/plants`, D159 step 7). What it is narrowed by is a
  `Plants\PlantListFilter`: search text, stage, hybrid class, species (and a variety of it,
  `variety=`, D193; an old address of a species form is read as its species and variety), trait and
  `Plants\TraitMatch` (shows, carries, or either; a possible carrier never counts). The
  filter is read from the address (`fromQuery()`, unknown values ignored) and written back
  into page links (`toQuery()`, only the parts in use); a variety of another species is set aside
  as `$droppedVariety` and the page says so (D205); `describe()` is the line "N plants
  match: …". `Plants\PlantSearch` (`App::plantSearch()`) turns it into a page:
  `PlantListRepository::page()` / `count()` share one WHERE (`filter()`), the species and trait
  parts as `p.id IN (SELECT plant_id …)` on the tables' species and trait indexes. The
  "Find by ancestry" under the filters leads to the species the search text names
  (`PlantSearch::speciesNamedIn()`), to the plants another name in it means
  (`PlantSearch::otherNamesIn()`, D228), or to `/classification` (D205). `with=` adds a second
  species or variety: only plants of those two species and no other are listed. The
  page's makeups and traits come from `PlantMakeupService::ofPlants()` and
  `PlantTraitService::ofPlants()`: a few queries for the whole page, never one per row. The
  Makeup column is `PlantMakeup::shortLine()` ("Flava 50, Leuco. 50"); the class and trait
  pills under the name use the plant page's `.class-pill` / `.trait-pill`. At phone width
  (≤ 700 px) cells with `.table__lesser` ("Added by", "Added") are hidden. An empty cell
  (no name and no pills, or no makeup) carries `plant-list__empty` and is hidden at phone
  width too; the dash before the pills of a plant with no name carries `plant-list__none`.
  The dash keeps the columns in line on a wide screen.
- **Search by ID and suggestions** (D171). `Core\RecordIdSearch` is the one reading of search
  text as an ID, whole or in part, and `sqlMatch()` the one SQL comparison of a code with
  digits. `Crosses\CrossSearch::codeIn()` (whole ID, redirect) asks it; `PlantListFilter::idSearch()`,
  `DirectionalCrossRepository::overview()` and the `withCodeContaining()` methods of the Seed
  Cross and Growout repositories use it. The suggestions under the search boxes are
  `Crosses\SearchSuggestions` (found by the same code as the lists, so they can never offer
  what the search would not list), served as JSON by `SearchSuggestController`
  (`/search/suggest`, rate limited) and drawn by `public/assets/js/search-suggest.js` for any
  `input[data-suggest]`. A suggestion is a `Crosses\RecordMatch`: only what every visitor may
  see. A new kind of record that should be suggested is one more group in
  `SearchSuggestions::for()`.
- **The parents of a cross** (D173). `Crosses\CrossParentReader` (`App::crossParentReader()`,
  in `CrossWiring`) gives the two parents as the Directional Cross, Seed Cross and Growout
  pages show them: the linked plant records, their thumbnails, and who is offered "Create
  this parent's record". Its value is `Crosses\CrossParent`. The thumbnails of the rows in
  the Seed Crosses and Growouts tables are `PhotoReader::topOfSeedCrosses()` and
  `topOfGrowouts()`, beside `topOfDirectionalCrosses()`.
- **A list sorted by its headings** (D175): the list's filter holds a `Core\SortOrder` (its
  columns as `Core\SortColumn`s and a default order), read from and written to the `sort=`
  address value. The repository maps each column name to its own SQL expression, never using
  the address text, and ends the ORDER BY with the ID so pages do not shift.
  `templates/partials/sort-heading.php` draws each sortable heading. The Plants list
  (`PlantListFilter::sortFrom()`, `PlantListRepository::orderBy()`), the Crosses list
  (`CrossListOrder`, `DirectionalCrossRepository::overviewOrderBy()`) and the Growers list
  (`GrowerListOrder`, `GrowerRepository::orderBy()`, which never sorts by a location the member
  keeps private) use it (D178). `templates/partials/sort-line.php` draws the line above such a
  list that says its order. On a phone a sorted list sorts from a "Sort by" dropdown,
  `templates/partials/sort-select.php`, a GET form that keeps the list's other values; give the
  table `table--sort-select` and its headings are hidden there (D180, D187). The Plants,
  Crosses and Growers lists use it.
- **Members' names sort the way a person counts them** ("User 2" before "User 10"; D181, D185,
  D206), by one rule, `Core\NaturalOrder`. `Core\Database` gives it to SQLite as the collation
  `natural_nocase`, so a query says `ORDER BY u.display_name COLLATE natural_nocase`; the
  Growers list and Admin > Users both do. Only in an ORDER BY, never in an index or a table: it
  exists only while the site has the database open.
- **A list in blocks on a phone** (D181). A table with `class="table list-blocks"` (and
  `list-blocks--thumb` when its first cell is a photo) becomes one block per row up to 767 px (D200).
  Mark the cell that names the row `list-blocks__title`, numbers that may share a line
  `list-blocks__count`, a dash-only cell `list-blocks__empty`, a column to drop on a phone
  `list-blocks__lesser`, and give a cell whose value needs its column's name a `data-label`.
  A row's main link that is not its title (`list-blocks__main`) stands at the end of the
  title's line. The Crosses and Growers lists, Home's "Newest growouts" (D187), the record
  pages' tables and My collection (D188), a plant's stage history (D189), suggestions, requests and Reviews (D226) use it; the Plants
  list has its own `.plant-list` rules.
- **The breadcrumb line** above a page's heading is one partial,
  `templates/partials/breadcrumb.php` (a `<nav aria-label="Breadcrumb">`), given `crumbs` (label and path, in order); a template
  never writes its own, and nothing follows the last item (D191). A collection record's is
  `Collections\CopyBreadcrumb::toRecord()` on the record's page and `throughRecord()` on every
  page under it (edit, receipts, photos, notes) (D188).
- **Counts shown to people** go through `Core\Text::number()` ("10,000") (D180).
- **A list where the day only takes room shows the month**, `View::localMonth()` ("Dec 2026"):
  the Plants list's "Added" (D187).
- **Dates shown to people** go through `View::localDate()` ("Dec 12, 2026") or
  `localDateTime()`; only the change log, histories and backups use `View::isoDateTime()`.
  Code that needs a date's parts asks `LocalTime::isoDate()`, never splits a shown date (D185).
- **The "new" tag on a photo** (D182) is `PhotoReader::isNewTo()`: a signed-in member only,
  on photos others added after the member's previous visit (`Users\MemberVisits::newSince()`).
  `Core\App::handle()` calls `MemberVisits::record()` once for each page a signed-in member
  opens; it alone writes `member_visits` (through `MemberVisitRepository`). It is not the
  "new" of the order (`Photo::isNew()`, 14 days, D73), which is the same for everyone. The
  three cross pages show `PhotoSectionReader::CROSS_TOP` photos before "Show more", and a
  plant's page `PLANT_TOP` (6) and `ReportReader::PLANT_LATEST` (3) reports (D189). A report's
  photos are one row (`photo-thumbs.php` with `oneRow`, `.photo-strip--row`). On a plant's page
  the Stage card is a partial (`plants/show/stage`) under Origin (D189, which changes D159's order).
- **The header on a phone** is one row; the Menu button opens every part named in its
  `aria-controls` (the header's tools and the main menu), and comes before them in the page
  (D190).
- **A field's help is one line**; a longer explanation goes in a
  `<details class="form-help-more">` under it (D190).
- **A plant's Collections table** (D183): `GrowerCopyReader::holdersOf()` also says
  ('columns', `HOLDER_COLUMNS`) which of its columns have anything in the lines shown; an
  empty one is left out. The cells are drawn by `templates/plants/show/collections-cells.php`;
  on a phone `.holders-table` writes each value after its column's name.
- **A refusal that knows where the visitor came from** adds
  `->withBackLink($record->path(), $record->code())`; the error page then offers "Back to …"
  as well as Home (D184). Every refusal about a record in hand does (D206). Leave it off where
  the link would tell the visitor something they may not see, as for a private report.
- **Guidelines for a stage** (D184): the three `evidence.registered_cultivar.*` settings join
  `evidence.cultivar.*`. `Stages\EvidenceService` takes both sets (wired in
  `Core\Wiring\StageWiring::evidenceService()`) and picks one with `guidelinesFor(Plant)`.
  The evidence summary has a `guidelinesFor` key (a stage value); its keys are never renamed,
  since summaries are kept with requests.
- **The menu** (D185): `config/navigation.php` lists the items; an item with
  `'menu' => 'account'` is under the member's name (`templates/layout/account-menu.php`, a
  `<details>`; Escape closes it and returns focus to the name), the rest in the main menu
  (`Pages\Navigation`). `'also'` names other addresses whose pages mark the item as current.
- **Work that takes seconds** calls `Session::release()` first, as the photo upload does, or the
  member's other pages wait for it.
- **Theme** (D185): `theme.js` applies the visitor's saved choice, else the device's
  `prefers-color-scheme`, before the page paints; the layout's `data-theme="dark"` is the
  fallback without JavaScript.
- `plant-filters.js` folds the Plants list's second line of filters on a phone when it is not
  in use; loaded by `templates/plants/index.php` only (D180).
- **Parent thumbnails in the lists** (D176): `PhotoReader::mainOfParents()` reads the parents'
  thumbnails of a whole list in one query, beside `mainOfPlants()`. `partials/list-parents`
  draws "pod × pollen" with a small thumbnail (`.list-thumb--small`) in front of each linked
  parent; `partials/list-thumb` takes `small` for it.
- **Who a plant's offspring are** is one piece of SQL, `PlantRepository::OFFSPRING_IDS`
  (D136): the plants that have it linked as a parent on their own record, and the plants of
  a cross that has it linked. "Used as a parent" and the Family strip both read it
  (`offspringOf()`, `countOffspringOf()`, `offspringIdsOf()`).
- **The plant form's built-in fields** are turned into table columns by `Plants\PlantInput`
  (static, no database). `Plants\PlantService` keeps what needs the database: the custom
  fields, the name rule and the room left in a Growout.
- **How many approvals a Registered Cultivar needs is a setting** an Admin can change
  (D86, D99; `Settings\Setting::ModeratorApprovals` and `AdminAlone`, see "Settings an Admin
  can change" in section 4), read into `Stages\ApprovalRule`. The rule in force when an
  approval is given decides what it does; a change leaves open requests as they are (D145).
  `StageRules::approvalSettles()` says whether an approval moves the plant or is the first of
  two; `canTakeBack()` says who may take a first approval back (D110). A new approval rule
  is a change to the setting, or to those two methods, and nowhere else.
- **The ICPS designation** (D100–D103, D115) is `Plants\IcpsService`: set, change, clear, and
  carrying out an approved suggestion. Who may is `StageRules::canSetIcps()` (an Admin) and
  `canSuggestIcps()` (a Moderator); that an ICPS plant stays a Registered Cultivar is in
  `StageRules::allows()` and in triggers of migration `0065`. It is stored on the plant's cultivar (next point);
  `Plant::$icpsRegistered`, `$icpsName` and `$icpsNote` read it from there, for a confirmed plant only. A Moderator's suggestion is a request of
  kind `icps` (`Stages\RequestKind`), made by `Stages\IcpsSuggestionService` and withdrawn,
  decided and closed like any request. The stage pill with the "Registered here" badge
  (at Registered Cultivar, D207) and the "ICPS" label after it is one partial,
  `templates/partials/stage-pill.php`.
- **Cultivar records** (D246 to D249) are `src/Cultivars/`. A `Cultivar` is a name; the plants point to it
  (`plants.cultivar_id` and `cultivar_link`, `CultivarLink`: confirmed or labelled).
  `CultivarLinkService` is the only code that writes that link. The link of a confirmed plant follows its
  stage: every move ends in `PlantStageService::settleCultivar()`, and so does restoring a record.
  `CultivarLabelService` is "Labelled as cultivar" on the plant form: `PlantService` calls its `read()`
  and `save()` as it does those of the makeup and the other names. `CultivarService` is what is done
  by hand on `/cultivars` (add, change the details, confirm the plant of an ICPS cultivar).
  `CultivarReader` is what the pages show: the list and its search (`CultivarListRepository`), which
  cultivar a text names (`called()`), a cultivar's plants, and `aboutProposal()`, what a
  reviewer is told when a name has a record already.
- **The name rule from Cultivar upward** (a name, and a clone name, used once, D105, D247) is `Plants\CultivarNameRule`,
  and nowhere else. It is asked when a request is made and approved, when a plant is placed
  by hand, and when one is renamed (D117). A suggestion to give a plant the ICPS designation asks it too
  (`Stages\IcpsSuggestionService::blocker()`).
- **A request that can no longer be decided is closed by `Stages\RequestCloser`** (D94, D106,
  D109). The service that makes the change (a stage set by hand, a record removed or merged,
  a member blocked) calls it inside its own transaction. A new way for a request to become
  undecidable is one more call to it. It also clears up after someone who stops being a
  reviewer (D123): `Users\UserAdminService` calls `suggestionsOf()` and `firstApprovalsOf()`
  when a Moderator is made a Grower, and `firstApprovalsOf()` when one is blocked.
  It closes suggested corrections too, in two separate calls, since setting the ICPS
  designation closes requests only: `correctionsOfPlant()` when a plant is removed or merged
  (`Plants\PlantRemovalService`) and `correctionsBy()` when a member is blocked
  (`Users\UserAdminService`), both through `Corrections\CorrectionCloser` (D162 (8)).
  Its notes never hold a member's name: the page adds it (`StageRequest::decisionNoteShown()`, D210).
- **Suggested corrections** (D161 point 14, D162; `docs/SUGGEST_CORRECTION_PLAN.md`) are in
  `src/Corrections/` and copy the shape of the stage requests. `CorrectionTarget` names the four
  kinds of record (Plant and the three cross levels); `CorrectionFields` is the one place that
  knows the field keys (built-in keys, `field:<id>` for an active public custom field, `other`),
  reads the record (`CorrectionRecord`) and gives each field's value now as text;
  `CorrectionReader` answers who may suggest, see, withdraw and decide, asking the record's own
  `canEdit()` (never a copy of it), and gives the lists and counts; `CorrectionService` holds the
  actions (`suggest()`, `withdraw()`, `declineAsCreator()`, `decline()`, `acceptAlreadyDone()`,
  `closeAsNotACorrection()`, `markSeen()`), each in a transaction that first writes down any
  creator's decline that has stood for 30 days (`settleLapsedDeclines()`). Its class comment
  lists every rule with its decision. "Make this change" will go through the record's own edit
  form and service, which end the suggestion with `markApplied()` in the same transaction
  (build step 3).
- **The pages of suggested corrections** (build step 2) are `Corrections\CorrectionController`:
  `/corrections/new?kind=&id=` (the form; `kind` is `CorrectionTarget::slug()`, `id` the row id;
  to a member who may not suggest it says why, with status 403, and shows no form),
  `/corrections/{id}` with the POST actions `withdraw`, `accept` ("Already corrected"),
  `decline` (a Moderator's is final, the creator's leaves 30 days; the controller picks the
  service method by `CorrectionReader::canModerate()`) and `close`, and `/my/suggestions`
  (opening it calls `markSeen()`; it and a suggestion's page first call
  `settleLapsedDeclines()`, so the state shown is true). A suggestion that this person may not
  see is "not found", like one that does not exist. Templates: `corrections/new`, `show`,
  `mine`; the partials `correction-table` (the lists) and `correction-link` (the foot of the
  four record pages: the "Suggest a correction" link and the open suggestions this person may
  see, from `CorrectionReader::linkFor()`, which reads nothing for a visitor). The review queue's
  second section is drawn by `Stages\StageRequestController::queue()` (20 a page, its own page
  number `?cpage=`; `partials/pagination` takes `param` and `label` for a second list on a page).
  The menu has "My suggestions" (count `my_suggestions`: the member's own decided since they
  last looked, plus the open ones about records they added) and "Reviews" counts open stage
  requests and open suggestions together (`waiting_reviews`), both in `Core\App::view()`.
- **Making a suggested correction** (build step 3, D162 (5a)): "Make this change" opens the
  record's own edit form with `?suggestion=<id>`. The four edit controllers
  (`PlantFormController`, `DirectionalCrossController`, `SeedCrossController`,
  `GrowoutController`) use the trait `Corrections\AppliesCorrections`: `correctionFor()` reads
  the suggestion through `CorrectionReader::forEditForm()` (refused, by
  `guardApplicable()`: 404 when it does not exist or this person may not see it, 400 when it
  is about another record, 403 when it has ended or this person may not decide it);
  `withSuggestedReason()` fills the Moderator's reason box with "Correction suggested by
  <name>"; the form draws `partials/correction-banner` under its heading and posts back to
  the same `?suggestion=`; `afterSave()` flashes and redirects (to the suggestion's page when
  nothing changed, which leaves it open). The four services' `update()` take an optional
  `Corrections\CorrectionToApply` (made by `CorrectionService::toApply()`) and, when the save
  changed something, call its `markApplied()` inside their own transaction, which calls
  `CorrectionService::markApplied()`: it asks `guardApplicable()` again, ends the suggestion
  as accepted ("Changed through the record's edit form.") and logs `correction_applied` on the
  record itself, naming the suggestion. A refusal there rolls back the record's change too.
  **Why an object and not the service in the constructors:** `CorrectionService` needs
  `CorrectionReader`, which needs the four record services to ask who may edit, so the
  record services cannot be built with `CorrectionService`; `CorrectionToApply` carries it to
  them for one save. The home page's "requests waiting for review" adds the open suggestions,
  as the menu's count does (`Pages\PageController::home()`).
- **Which decline a new request must answer** (D108, D122) is one query,
  `Stages\StageRequestRepository::lastDeclined()`: the latest decided request for that stage,
  when it was a decline. The form (`StageRequestReader::declineToAnswer()`) and `StageRequestService::ask()` both ask
  it there.
- **A button that switches something on and off sends which one it means** (`vote=1` or
  `vote=0`, see `Stages\PlantVoteService::set()`), so a double click or a form sent twice
  changes nothing the second time.
- **A Moderator or Admin who changes someone else's record gives a reason** (D57, D61), kept in
  the change log as action `moderator_edit`. One class holds the rule: `Audit\ModeratorReason`.
  In a service's `update()`: `read()` the reason from `$input['reason']`, run the other checks
  inside `check()` so the form shows every problem at once, and `log()` it when something
  changed. In the controller: send `'reason' => $request->post('reason')` and give the template
  `needsReason` (`ModeratorReason::isNeeded($user, $ownerId)`). In the form: the partial
  `partials/moderator-reason`, just above the buttons. A record's own member is never asked.

- **Reading the change log** (D141, D142) is `Audit\ChangeLogReader` (`App::changeLogReader()`);
  `Audit\ChangeLog` only writes. The whole log (`/admin/change-log`) is for Admins; the
  history of one record (`/history/{kind}/{id}`) is for Moderators and Admins, and for Admins
  only where `Audit\LoggedKind::isAdminOnly()` says so. `LoggedKind` lists every kind of
  record the services log, with its name, its page and its history page; **a service that
  logs a new kind adds a case there** (`tests/Audit/LoggedKindTest.php` reads `src/` and
  fails until it does). What a list is narrowed by is an `Audit\ChangeLogFilter`, turned into
  SQL in one place, `Audit\ChangeLogRepository::where()`. A record's page offers its history
  with the partial `partials/history-link`. An entry about a draft report, or a photo on one,
  is listed for them too, but its old and new values are shown only to the draft's author
  (D58): pass the viewer to `page()` and `historyOf()`.

### Forms and validation

A service throws `ValidationException(['field' => 'message', 'form' => 'message'])`.
The controller catches it and renders the same form again with status 422, the typed
values and the messages. Use `templates/partials/form-field.php` for inputs and
`partials/form-message.php` for whole-form messages.

A field that `form-field` does not draw (a dropdown, a text area) ties its error to itself in
the same way, so that a screen reader reads the two together (D206):

```php
<select id="field-status" name="status" <?= $this->fieldState('field-status', $errors['status'] ?? null) ?>>...</select>
<?= $this->partial('partials/field-error', ['id' => 'field-status', 'error' => $errors['status'] ?? null]) ?>
```

`View::groupState()` does it for a `<fieldset>` whose answer is several boxes, and
`partials/partial-date-input` takes the date's `error` itself. `FormErrorTest` fails on an error
that no field names.

A form is 520 px wide (`.form-stack`). A long one adds `form-stack--wide`, takes the whole card
and puts its fields two to a row with `.form-columns` (Add and Edit a plant, D206).

### Custom fields (the Field Builder)

Every kind of record (`Fields\RecordType`) has **built-in fields** in its own table
(IDs, parents, stage...) and **custom fields** an Admin defines under Admin > Fields.
Custom values live in `field_values`, not in the record's table. To put them on a
record's pages:

```php
$service = $this->app->fieldValueService();
$fields  = $service->formFields(RecordType::Plant);              // active fields, form order
$current = $service->load(RecordType::Plant, $plantId);          // normalised values
// Form:    partials/custom-fields-form with fields, options ($service->formOptions($fields, $current)),
//          input (FieldValueService::toFormInput($fields, $current) or the submitted custom[...]) and errors
// Saving:  $values = $service->readInput(RecordType::Plant, $request->postValue('custom') ?? [], $current);
//          $service->save(RecordType::Plant, $plantId, $values, $user->id);   // inside the record's transaction
// Showing: partials/custom-fields-display with rows = $service->displayRows(RecordType::Plant, $current, $canSeePrivate)
```

Errors from `readInput()` use the keys `custom.<field key>`, so they never clash
with built-in field names. Rules worth knowing:

- A field's key never changes, so renaming a field keeps its values.
- Once a record has a value, the field's input kind, list and "Depends on" field are
  locked; it can be retired (hidden from forms, values kept and still shown) but not deleted.
- Lists and choices in use are retired, never deleted. A retired choice stays
  selectable on a record that already has it.
- Dependent dropdowns: the server checks the child choice belongs to the parent choice;
  `public/assets/js/dependent-select.js` only tidies the form. To keep that check possible:
  - an active field never depends on a retired field (retire the dependent first, restore
    the parent first);
  - a choice that records have chosen keeps its parent choice;
  - a list's parent list changes only while the list is empty and no field uses it.

- **A list the site itself uses** has a `system_key` (`OptionList::isSystem()`).
  There are four: `SPECIES`, `VARIETIES`, `TRAITS` and `RECEIVED_AS`. The code finds it by that key, whatever an Admin names it.
  `OptionListService` refuses to delete or retire it, and `OptionItemService` to delete any of its choices;
  the Admin pages do not draw those buttons. A new one is made by a migration.

Field definitions, lists and choices are settings rather than records, so an unused
one may be deleted for real. Records themselves are never deleted (section 4).

## 3. Adding a page

1. **Route:** add a line to `config/routes.php`, for example
   `$router->get('/growouts/{code}', [GrowoutController::class, 'show']);`
   Placeholder names use only `a-z` and `_` (`{loss_id}`, not `{lossId}`); the router refuses others.
2. **Controller method:** `public function show(Request $request, array $params): Response`.
   Return `$this->render('crosses/growout-show', [...data...], 'Page title')`.
3. **Template:** create `templates/crosses/growout-show.php`. Start it with a
   docblock listing the variables it expects.
   **A page everyone may read** also hands `render()` a `PageMeta::open('One sentence.')` as its
   fifth argument (see "Search engines and link previews" in section 5); without it the page
   asks not to be indexed.
4. **Menu (if needed):** add it to `config/navigation.php`. An item can show how many things
   wait behind it ("Reviews (3)"): give it a `count` name and say how to count it in
   `Core\App::view()`.
5. **Forms:** every `<form method="post">` contains `<?= $this->csrfField() ?>`.
   After a successful POST, always `return $this->redirect(...)` (post/redirect/get),
   with a `$this->flash()->success('…')` message.

## 4. Database

- **Changes only through migrations.** Add a new file `database/migrations/NNNN_short_description.sql`.
  Name it in lower case (`0013_add_something.sql`); the migrator stops on any `.sql` file
  named another way rather than skip it. Each file runs inside one transaction, so it must
  not contain `BEGIN`, `COMMIT` or `PRAGMA` statements.
  Never edit a migration that has already been applied: the migrator keeps a fingerprint
  of each applied file and refuses to run while one has been changed or is missing
  (`tools\migrate.php status` lists it as CHANGED). Run migrations with
  `C:\xampp\php\php.exe tools\migrate.php run`. Back up the database first.
  Only the exact word `run` applies anything: with nothing typed the tool shows its
  usage, and anything it does not know (`--help`, a slip) is refused
  (`Core\MigrateCommand`).
  Migrations never run on page loads.
- **Only repositories touch the database**, through `Core\Database`:
  `run()`, `fetchOne()`, `fetchAll()`, `fetchValue()`, `insert()`, `updateById()`, `transaction()`.
- **Check rules inside the transaction.** `transaction()` starts with `BEGIN IMMEDIATE`,
  which takes the write lock at once. A service that checks a rule against other rows
  (duplicates, totals, linked dates) reads those rows and checks inside the transaction
  closure, so a save at the same moment cannot slip past the check. Permission checks
  can stay outside.
- **`transaction()` keeps its own count** (D177): it sends `BEGIN IMMEDIATE`, `COMMIT` and
  `ROLLBACK` as SQL text and tracks them with its own flag, so it does not depend on how a PHP
  version's PDO tracks transactions.
- **One service may call another inside its transaction.** `transaction()` called while one
  is already open joins it, so the outer one decides. `Plants\PlantService::pickOut()` calls
  `Collections\GrowerCopyService::add()` this way: the plant and its first grower copy are
  saved together or not at all (D37).
- **Always use placeholders** (`?` or `:name`). Never put a value into SQL text.
- Booleans are stored as `INTEGER` 0/1. `Database` binds PHP `true`/`false` as 1/0
  automatically. (On the old site, a text `'1'` compared against the number `1`
  silently made queries return nothing.)
- Dates and times are stored as UTC text: `YYYY-MM-DD HH:MM:SS`. Templates show them
  with `$this->localDate()` or `$this->localDateTime()`, which use the viewer's time zone
  (`Core\LocalTime`, D13); never cut the stored text with `substr()`. A day the viewer typed
  (a date filter) is turned into stored UTC times with `LocalTime::startOfDayUtc()`; a
  controller gets the viewer's `LocalTime` from `App::localTime()`. Partial dates
  entered by people are stored as `YYYY`, `YYYY-MM` or `YYYY-MM-DD`, with a separate
  "approximate" flag.
- Public record IDs (`DC-000004`, `SARR-000017`...) are not stored. `Core\RecordCode`
  builds them from the row's `id` and reads them back from addresses, so they can
  never disagree with the id. `AUTOINCREMENT` makes sure an id is never reused.
- A record without a public ID (a grower copy, a report) is addressed by its row id: `/copies/45`.
- **The Growers list** (`/growers`, D149, D151) is `Growers\GrowerReader`
  (`App::growerReader()`), which only reads. Who is listed is one condition,
  `GrowerRepository::LISTED`: an account that may be listed, with at least one of four kinds
  of public thing under its name (`RECORDS`, `HOLDINGS`, `REPORTS`, `PHOTOS`). The four numbers
  a row shows count the same four pieces of SQL, so the rule "has something public" and the
  numbers cannot drift apart. They use the owning repositories' rules
  (`GrowerCopyRepository::HELD_UNDER_NAME`, `ReportRepository::UNDER_AUTHORS_NAME`,
  `PhotoListRepository::UNDER_UPLOADERS_NAME`), not copies of them. **Each is asked one member at a
  time, from an index on the member's id** (migration `0035`), and the numbers are counted only
  for the rows a page shows; counting every member's things in one query read every photo and
  made each page slow.
  `Growers\GrowerListing` is what a template is given: it never holds the
  email, and drops a location (and the zone with it) the member does not show.
- **A grower's own page** (`/growers/<number>`, D153) is the same reader: `find()` gives a
  listed member or null, and the controller answers "not found" for null, whatever the reason.
  Its four sections list what the member's four numbers count, **each by the same piece of SQL
  as its number**: `GrowerRepository::ADDED` (records added, as `Growers\AddedRecord`),
  `GrowerCopyRepository::HELD_UNDER_NAME` (plants held), `ReportRepository::UNDER_AUTHORS_NAME`
  (`ReportReader::latestUnderNameOf()`) and `PhotoListRepository::UNDER_UPLOADERS_NAME`
  (`PhotoSectionReader::topUnderNameOf()`). The last two add "not about a holding that hides its name"
  to `SEEN_BY_ALL`; they take no viewer, so the page is the same for everyone. A new kind of
  public thing is a new rule used in both places, the count and the list.
- **A member's name that links to their page** is drawn by the partial `partials/grower-name`
  (`id`, `name`), wherever a page names a member as the one who added, grows, holds, wrote or
  photographed something. It asks `Growers\GrowerLinks`, which `App::view()` shares with every
  template: a name is a link only while its member is listed. Each member is asked
  about once in a request (`GrowerRepository::isListed()`). A name on a holding that hides it is drawn without the
  partial, so it never links.
- **The Home page** (`/`, D149, D150, D172) is `Pages\HomeReader` (`App::homeReader()`) with
  `Pages\HomeRepository` for its SQL, in the same shape. "Newest and featured" is
  `HomeReader::newestAndFeatured()`; the featured score is one query,
  `HomeRepository::featuredPlantIds()`, which counts votes by
  `PhotoListRepository::SEEN_BY_ALL`.
- **Who may read a row is decided in a reader class, not the template.** A list that holds
  private rows is passed through the reader first (`Reports\ReportReader::visibleTo()`),
  which drops what the viewer may not read and says what they may do with the rest. The
  template only draws what it is given. The address of one row the viewer may not read answers
  404, as for a number never used, not 403 (D210).
- **Photos and reports each have a service and a reader**, as stage requests do.
  `Photos\PhotoService` (with `PhotoUploadService` and `PhotoVoteService`) and
  `Reports\ReportService` hold the actions that change something (the report's form checks are in
  `Reports\ReportDetails`, as `PhotoDetails` holds a photo's),
  the checks of what was typed, and the guards that refuse with a message (`guardAddable()`,
  `guardChangeable()`, `guardEditable()`...). `Photos\PhotoReader` (`App::photoReader()`, with
  `PhotoSectionReader` for the record pages' photo sections) and
  `Reports\ReportReader` (`App::reportReader()`) only read: who may see, change, vote for,
  add or pin (`canSee()`, `canChange()`, `canEdit()`...), and the lists the pages show.
  Each service is given its reader and asks it inside its transactions, and
  `PhotoReader` asks `ReportReader` who may write on a copy, a Growout or a report, so every
  rule has one copy. A controller asks the reader for what a page shows and the service to
  change something.
- **A list that is cut short is cut in SQL, after leaving out what the viewer may not see.**
  Otherwise the page would have to load every row to find the first ten, and a count
  beside "Show more" would give away hidden rows. `ReportRepository` (`latestFor…`,
  `countFor…`) and `PhotoListRepository` (`topOf…`, `countOf…`) take the viewer's id and whether
  they moderate, and each has one private `seenBy()` that is the SQL form of the reader's
  `canSee()`; `PhotoListRepository::TOP_FIRST` is the SQL form of `PhotoReader::order()`. The
  reader still passes the rows through `visibleTo()`. When a visibility or ordering rule
  changes, change both forms: `tests/Photos/PhotoListingTest.php` and
  `tests/Reports/ReportListingTest.php` compare them for every kind of row and viewer and
  fail when they differ.
- **Photos are looked up from their owner down, never by a condition on the joined chain.**
  A photo reaches its plant or Growout through a CASE, so `WHERE p.id = ?` or
  `WHERE s.directional_cross_id = ?` on the main query reads every photo there is.
  `PhotoSql::ofCopies()` (a plant's photos) and `ofGrowouts()` (a cross's, D129) give
  the photo ids starting from the copies or Growouts instead. They use `CROSS JOIN`, which
  in SQLite means "join in the order written"; without it SQLite starts from the photos
  again. A new "photos of X" list is one more condition for one of those two.
- **Photo files** are not in `public/`. `Photos\PhotoStorage` keeps them in `storage/photos`
  and `Photos\PhotoController` sends them (`/photos/{id}`, `/photos/{id}/thumb`) after
  `Photos\PhotoReader::canSee()`. Only `Photos\ImageResizer` uses the GD image library.
  Uploaded files are read with `Request::uploads()`.
- **The order photos are listed in** (votes, new ones, views) is `Photos\PhotoReader::order()`,
  applied by `visibleTo()`; which photo stands for a plant is `mainOfPlants()`, by the rule
  `PhotoReader::mainAmong()`, which the database applies (`PhotoListRepository::MAIN_FIRST`,
  one row for each plant, D131; `tests/Photos/MainPhotoTest.php` compares the two). Templates and
  SQL do not sort or choose photos themselves. After a change to how thumbnails are made, run
  `tools\rebuild-thumbnails.php`.
- **A photo's number of votes is stored** (`photos.vote_count`, migration 0043, D160 item 24),
  not counted on each read. Only `PhotoVoteRepository::addVote()` and `removeVote()` write a vote,
  and they change the row and the number together, inside `PhotoVoteService::setVote()`'s
  transaction. Never insert into `photo_votes` any other way (tests use `addVote()`).
- Records are not physically deleted. Plant records have `deleted_at` (removed) and
  `merged_into_id` (merged into another record), so history and links survive
  (migration 0016, `Plants\PlantRemovalService`). Other record types have no removal yet.
- Every change to shared records is written to the change log (`Audit\ChangeLog`).
- A value that belongs to a parent record is read from it, not copied: a plant picked out
  of a Growout has no parent names of its own, `PlantRepository` joins them in from the
  Directional Cross, so correcting the cross corrects every plant from it.
- Nothing is hard-deleted. A removed plant keeps its row (`deleted_at`); `PlantRepository::find()`
  still returns it so its address can explain, while every list and count leaves it out.

### Backups of the data: `src/Backups/` (D141, D143, D144)

`Backups\BackupService` (`App::backupService()`) makes, lists and verifies backups of the
database and the photo files. `tools/backup.php` and any page that offers backups call it;
neither holds a rule of its own.

- **One backup is one folder** in `storage/backups/` (`paths.backups`), named after the UTC
  time it was made: `database.sqlite`, `photos/`, `manifest.json` (`Backups\BackupManifest`)
  and `verify.json` (the last verify result, so a list can show it without checking again).
- **The real data is only read.** The database is opened read-only by
  `Backups\SnapshotDatabase` (not `Core\Database`, which could write) and copied with
  `VACUUM INTO`. Everything written goes into the backups folder. The service reads the
  database *file* named in the settings, not the connection `App` holds.
- **Verifying** is `Backups\BackupVerifier`: the files against the manifest, SQLite's
  integrity and foreign-key checks on the copy, the row counts, and the two files of every
  photo that was not taken down (the manifest lists what was copied, so it cannot show a
  photo folder that was not there). It returns sentences that can be shown as they are; none
  means the backup verified. A new check goes there.
- **Photos are copied before and after the database**, so a photo added or taken down while
  the backup runs does not make it fail that last check.
- **Restoring** (`tools\backup.php restore <name> --to=<folder>`) is `Backups\BackupRestorer`:
  it verifies the backup, copies it into a new or empty folder in the site's storage layout
  (`database/registry.sqlite`, `photos/`) and checks the copies (`Backups\RestoreResult`). The
  target may not be inside the site, database, photo or backups folder (`Backups\PathCheck`
  resolves `..`, links and, on Windows, case before comparing); nothing is written over a file
  and nothing is deleted. Putting the files in place stays a step done by hand
  (`RESTORE_RUNBOOK.md` section 4). It is built in `tools/backup.php`, not in `Core\Wiring`.
- **Keeping:** `backups.keep` (14). `make()` verifies the new backup at once and removes the
  older ones only when it verified. The one method that deletes, `removeFolder()`, refuses
  any folder that is not a backup directly inside the backups folder.
- **Never the test copy:** `make()` refuses while `app.test_copy` is set (the site is "on"
  the copy, or the command is marked as the test site's). `all()` and `verify()` still work.
- A refusal the person can act on is a `Backups\BackupException`; its message is shown as it is.
- **The page, Admin > Backups** (`/admin/backups`, D144) is `Backups\BackupAdminController`
  and `templates/admin/backups.php`. What an Admin does there goes through
  `Backups\BackupAdminService` (`App::backupAdminService()`), which checks for an Admin again
  and writes the change-log entry when a backup is made; verifying is not logged, and neither
  is a backup made with `tools/backup.php`. **No route downloads, deletes or restores a
  backup** (D141; restoring is only the command-line tool); `tests/Backups/BackupPageTest.php` fails if a fourth route with "backup"
  in it appears.
- **A backup's number in the change log** is the time in its name as seconds since 1970
  (`Backup::numberOf()`, back again with `nameOfNumber()`), because `change_log.entity_id`
  must be a number. `Audit\LoggedKind::Backup` names it from that number.
- **A long request:** the controller's `withTimeLimit()` gives "Back up now" and "Verify" ten
  minutes (`MAKE_SECONDS`) and lets them finish if the browser is closed. A backup cut off
  anyway leaves a folder ending `.partial`; `BackupService::unfinished()` lists those for the
  page, and nothing removes them automatically.

### Copies off the host: `tools/offsite/`

Two scripts around the backups above; set-up and use are in `OFFSITE_BACKUPS.md`.

- `nightly-backup.sh` (cron, on the host) runs `tools/backup.php make`, prints only when
  something is wrong, and adds to `storage/logs/backup.log`. It holds no rule about backups.
- `copy-backups.ps1` (Task Scheduler, on the PC) fetches backups over SFTP or from this PC's
  own site. It reads `verify.json` (`ok`) and `manifest.json` (`files`, `tables`), so **a change
  to either file's layout must be made there too**. A copy gets its dated name only after every
  fingerprint matched. It must keep working in Windows PowerShell 5.1, in ASCII only.
- Tests: `tests/offsite/copy-backups.tests.ps1` (Windows or Linux) and `offsite.tests.sh` (Linux).
  `tests/run.php` does not run them, because a PC without a Linux shell cannot.

### Checking the data: `src/Integrity/` and `tools/check-integrity.php` (D161 point 13)

`tools\check-integrity.php` prints a report of problems in the data and changes nothing.
`--all` lists every problem (otherwise 20 per check), `--help` shows the usage. Exit code 0:
nothing found; 1: something found; 2: it could not run.

- **It opens the real database read-only** (`database.path`, with the read-only flag, as
  `Backups\SnapshotDatabase` does). D161 point 13 allows this one tool to do so; every change
  to the real database still goes only through `tools\migrate.php`. With the test site
  "beside", `SARRREG_TEST_SITE=1` makes it check the copy and its photo folder instead.
- **The checks are `Integrity\IntegrityCheck`**, each a private method returning an
  `IntegrityFinding` (a title and a list of sentences): SQLite's own integrity check and
  `PRAGMA foreign_key_check` (every `REFERENCES` link: crosses, Growouts, plants, collection
  records, receipts, reports, votes, through `SnapshotDatabase`); stage values outside
  `Plants\Stage` (also in `stage_requests`); photos attached to a missing record or an
  unknown kind; a photo naming another collection record's clone; a plant's pinned main photo
  that is not its own or was taken down; `photos.vote_count` against `photo_votes`; custom-field
  values of a missing record; hybrid classes that contradict the species shares, and shares over
  100 in all (D205); other names of plants, species and hybrids with a wrong key (D227, D228); cultivars with a wrong key,
  and plants out of step with their cultivar (D246, D247); photo rows without their two files, files no row names, and
  files of a photo taken down (D50 deletes them). A new check is one more method, added to
  `run()`. The tables of the kinds of record are listed in `IntegrityCheck::TABLES`.
- **Nothing is repaired.** A problem is looked into and fixed by hand on a copy, or by a
  migration.
- Tests: `tests/Integrity/IntegrityCheckTest.php` plants each kind of fault in a copy of a test
  database and checks that the file itself is left unchanged.

### Settings an Admin can change: `src/Settings/` (D141, D145)

Most settings live only in `config/config.php` and `config.local.php`. A short, fixed list
can also be changed on Admin > Settings (`/admin/settings`):

- **The list is the enum `Settings\Setting`**: for each setting its key (the same as in the
  config file, `'app.name'`), label, help text, kind (`SettingKind`: whole number, yes/no,
  text), limits, built-in value and the number it is logged under. `Setting::read()` checks a
  typed value and is the only check there is.
- **`Settings\Settings` (`App::settings()`) gives each one's value**, from three places, the
  later winning: `config.php`, `config.local.php`, the table `settings`. The first two are
  the setting's default. `App` keeps one `Settings` for the request, so the table is read once.
- **Code that needs one of these settings asks `App::settings()`**, never the config, or a
  change on the page would not reach it. `App` hands the values to `Stages\EvidenceService`,
  `Stages\ApprovalRule` (through `stageRequestReader()`) and the layout (`siteName`).
  `tests/Settings/SettingsPageTest.php` reads `src/` and `templates/` and fails on a direct
  read; it also fails if anything outside `src/Settings/` touches the table.
- **Saving** is `Settings\SettingsAdminService` (`App::settingsAdminService()`): an Admin
  only, every value checked before any is saved, only changed values written, each logged
  with its old and new value (`Audit\LoggedKind::Setting`, under `Setting::number()`,
  because the table has no numeric id). A guideline for a Registered Cultivar may not be set
  below the same one for a Cultivar (`Setting::notBelow()`, D206). "Back to the default" deletes the row; a setting at
  its default has no row.
- **To add a setting:** a case in `Setting` with the next free number (a number is never
  reused), described in each of its methods; a default in `config/config.php`; the reader
  takes it from `App::settings()`; a place for it in `templates/admin/settings.php`; and the
  list in `tests/Settings/SettingTest.php`, which names every setting by hand so that a new
  one is a deliberate act.

## 5. Front end

- One stylesheet, `public/assets/css/site.css`. Colours come **only** from the
  CSS variables at the top (light and dark themes). Class names use BEM style:
  `.block`, `.block__part`, `.block--variant`, state classes `.is-…`. A rule another page
  could use goes in section 4 (components), one page's own rule under that page's name in
  section 5, and whatever changes with the width of the window in section 6, never beside
  the rule itself. Before changing it without changing the look, take a baseline
  (`tests/Browser/README.md`).
- JavaScript is plain (no libraries, no build step), with one small file per
  behaviour in `public/assets/js/`, hooked to `data-…` attributes.
- **No inline `<script>` or `style="…"`.** The Content-Security-Policy header
  (see `Core\Response`) blocks them, so every script and style must live in `public/assets/`.
- **A page's script that needs data asks a JSON address** answered with `Response::json()`;
  the address it asks is written on its own `<script>` tag as a `data-` attribute by the
  layout, so the site's base URL is never guessed in JavaScript (`search-suggest.js`).
- **Outside code** lives in `public/assets/vendor/<name>/`, one folder per library, with its
  licence and a `README.md` saying what it is, where it came from and its checksum. It is
  kept exactly as downloaded and fetched only by the script that needs it. There is one so
  far: `heic-to` (D66).
- **Tests on every pull request** (D177): `.github/workflows/tests.yml` runs `tests/run.php` on
  PHP 8.4 and 8.5 for every pull request and every push to `main`; the run must be green
  before a merge. PHP 8.4 is the oldest version the site supports. While the workflow is
  switched off (`docs/README.md`, "The code on GitHub"), run the suite by hand before a merge.
- Pages must work without JavaScript where possible. JavaScript improves them;
  it is not required.
- **Search engines and link previews (D149 choice 17, D154).** What a page says about itself
  is a `Core\PageMeta`, and the tags are written in one place, `templates/layout/meta.php`,
  which the layout includes. A page is **closed** unless its controller opens it: it gets
  `<meta name="robots" content="noindex">` and nothing else. That covers every page behind a
  sign-in, every form and every error page, with no code in them. A public page hands
  `render()` a `PageMeta::open($sentence, $imagePath)` and gets a description and the `og:` and
  `twitter:` tags. **The sentence and the picture are built only from what every visitor may
  see on the page**, and never depend on who is signed in: a preview is fetched by a visitor
  and copied to other sites. A plant's picture is `PhotoReader::mainOfPlant()`, which gives
  only a photo everyone may see. A photo's own page (`/photos/<id>/view`) is open only when
  `PhotoReader::canSee(null, $photo)`, asked for a visitor whoever is viewing
  (`PhotoController::metaOf()`, D161 point 4); otherwise it stays closed. The page's full address and its picture need the site's own
  address, `app.public_url` in the config (`View::absoluteUrl()`); while that is empty they
  are left out. The address a visitor typed (the `Host` header) is never used for them.
  `tests/Pages/PageMetaTest.php` checks every kind of page.
- **The About page** (`templates/pages/about.php`) quotes rules that are decisions and numbers
  that are settings: each part names its decision in a comment, and `PageController::about()`
  reads the numbers from `App::settings()`. "Who runs the registry" is the owner's own text, in
  `templates/pages/about-who-runs.php` and nowhere else.
- **Every table sits in a `<div class="table-scroll">`.** The phone layout depends on it
  (`site.css` section 6, D155): up to 700 px wide a cell keeps the width of its own text, up
  to 16 em, and the table scrolls sideways inside that box, so the page itself never does. A
  table with long text or small forms in its cells can be given `.table--stack` instead (one
  block a row up to 500 px); only the clones table has it. Photo strips (`.photo-strip`) are
  two to a row up to 500 px. A cell that must not wrap takes `.nowrap`.
- **Accessibility (D149 choices 15 and 16, D157): `docs/ACCESSIBILITY.md` has the rules.** In
  short: the layout gives every page the skip link and the one `<main>`; a page gives one
  `<h1>` and headings that go down a level at a time; every field has a label, every picture
  an `alt`; the focus outline is one rule (`:focus-visible`) and is not removed. Link text is
  `--color-link`; `--color-accent` is only a fill behind `--color-accent-text`. A new pair of
  colours goes in the list of `tests/Pages/ThemeContrastTest.php`, and a new page in a list of
  `tests/Pages/AccessibilityTest.php`. A message is `Flash::info()`, `success()`, `warning()`
  or `error()`; only an error interrupts a screen reader.
- **A `.table-scroll` that is scrolling can take the keyboard focus** (`table-scroll.js`,
  loaded by the layout), so it needs nothing in the template.
- **Inside a `.table-scroll`, name a button with `aria-label`** rather than a
  `.visually-hidden` span: it is shorter and read the same. (The box is `position: relative`,
  so a hidden label in a far column stays inside it and no longer widens the page.)

## 6. Code style

- PSR-12 formatting. `declare(strict_types=1);` at the top of every PHP file.
- Typed parameters and return types everywhere.
- One class per file. The file path matches the class name (see the autoloader in `bootstrap.php`).
- Give every class, and every public method whose purpose is not obvious from its name, a docblock.
  Comments explain **why** and the rule being applied, not what the syntax does.
- No dates, milestone codes or chat history in code comments. History belongs in `docs/CHANGELOG.md`.
- Keep functions short (aim for under about 50 lines) and files focused (aim for under about 400 lines).
  When something grows past that, split it.
- **Typed text is tidied in one place**, `Core\Text`: `oneLine()` for a name, caption or short
  reason, `manyLines()` for a text whose line breaks are kept. A service calls one of them
  and then applies its own rule (required, how long); it does not write the cleaning out again.
- **The plant in an address** (`/plants/{code}/…`) is found by `Core\Controller::plantFrom()`,
  which every controller inherits, so a wrong or unknown code is "not found" the same way
  on every page.
- A long list is shown a page at a time: the repository takes a limit and offset and has a
  matching count method, `Core\Pagination` works out the slice, and
  `templates/partials/pagination.php` draws the links (see `/crosses`).
- A page with several long sections (a plant's page, a Growout's, a cross's, a grower copy's) shows the first
  rows of each and a "Show more" link (D128, D129). `Core\ShowMore` is to a section what `Pagination` is
  to a list: the repository counts the rows, the service builds a `ShowMore` from the number
  in the address (`?photos=2`, read with `ShowMore::batchesFrom()`) and fetches `limit()`
  rows, and `templates/partials/show-more.php` draws the link. The section's element has
  the section's name as its `id`. The controller gives the template one `moreLink` (the
  page's address and `ShowMore::query()` of all its sections), so a link to more of one
  section keeps the others as they are. How many rows a batch holds is a constant of the
  service or controller that owns the section.
- A shared widget (date input, parent picker, photo grid, field renderer) exists in
  **one** place, a template partial plus at most one JS file, and is reused everywhere.

## 7. Errors

- Visitor errors (not found, not allowed): `throw HttpException::notFound('…')` or
  `::forbidden('…')`. `App` shows a friendly page with the right status.
- Programming errors: PHP warnings become exceptions, so they are never ignored.
  `ErrorHandler` logs them to `storage/logs/php-errors.log` and shows details only
  when `app.debug` is true on a development PC. An error that stops PHP at once
  (out of memory or time) gets the same error page, from `handleShutdown()`.
- The log has a size cap, `logs.max_bytes` (5 MB): past it `Core\LogFile` renames it
  `php-errors.log.1`, replacing the one before, and a new file starts.

### Where the site is running: `app.environment` (D139)

`'development'` (the default) or `'production'`; **a public host must set `'production'` in
its `config.local.php`**. `Core\Environment` is the one class that reads it:

- `assertSafeToStart()`, called from `bootstrap.php`: in production the site, and every
  tool, stops when `app.debug` is on or `security.secret` is missing or weak
  (`Core\SiteSecret::weakness()`). Any other word in the setting stops it too.
- `showsErrorDetails()`: only on a development PC with `app.debug` on.
- `allowsDevelopmentTools()`: the same rule, for the test copy below. `Config::load()`
  does not read the test copy's files unless it is true, and `tools/test-env.php`
  (`on`, `beside`, `serve`), `tools/seed-test-data.php` and `tools/test-site-router.php`
  refuse to work.

Code that needs to know where it is running asks `Environment`; it does not read
`app.environment` or `app.debug` itself.

### Who is asking, and over what: `Core\ClientConnection` (D140)

The visitor's IP address and whether the visitor is on HTTPS are decided in one class,
`Core\ClientConnection`, reached as `App::connection()`. Normally they are PHP's
`REMOTE_ADDR` and `HTTPS`. A host with a proxy or load balancer in front of the site lists
the proxy in **`proxy.trusted_addresses`** (addresses or ranges; empty by default); a
request that comes straight from a listed address then has its `X-Forwarded-For` and
`X-Forwarded-Proto` headers believed. From any other sender, and with the list empty, those
headers are ignored, so a visitor cannot fake an address or a secure connection.

- The address goes into the `Request` (`clientIp()`); the rate limiter (sign-in,
  registration) and the photo-view counter read it there and only ever keep a keyed hash.
- A per-visitor limit counts under `Request::visitorKey()`, not `clientIp()`: an IPv4 address
  as it is, an IPv6 address by its first 64 bits (D204). The photo-view counter keeps the
  whole address (D138).
- `isSecure()` sets the session cookie's Secure flag (`App::session()`) and adds
  `Strict-Transport-Security` (`Response::send()`).
- `App::run()` refuses to serve any page while `App::requestSettingProblems()` finds a problem
  in `proxy.trusted_addresses` or `security.redirect_to_https` (D179).
- `Core\HttpsRedirect`: with `security.redirect_to_https` on, a request that is not secure is
  answered with a 301 to the same path on `app.public_url`, before it is handled.

New code that needs either asks `App::connection()` or the `Request`; it does not read
`$_SERVER['REMOTE_ADDR']`, `$_SERVER['HTTPS']` or the forwarded headers itself. A test
(`ClientConnectionTest`) fails if a file under `src/` does.

## 8. Tests

Run `C:\xampp\php\php.exe tests\run.php`. Test files are `tests/<Area>/<Name>Test.php`,
extend `SarrSelectReg\Tests\TestCase`, and have methods starting with `test`.
Add tests for every business rule (parent matching, stage approval, permissions)
as it is built. Run the whole suite before and after every change. `tests/TestRunner.php` runs
one test; a `setUp()` or `tearDown()` that throws fails that test and the run goes on.

Run `C:\xampp\php\php.exe tests\StaticAnalysis\run.php` after a change too. It reads the code and the
templates without running them and names what does not fit together (D220). A template's docblock
is what it goes by: list there every variable the template uses.

Test accounts whose password is never checked use `self::unusedPasswordHash()`; a real
`password_hash()` in every set-up makes the suite take minutes instead of seconds.
`tests/Admin/AdminRoutesAccessTest.php` reads `config/routes.php`, so every new `/admin`
route is checked for refusing non-Admins without adding a test.

`tests/Permissions/RoutePermissionsTest.php` tries every route as a visitor, a blocked member,
the record's owner, another grower, a Moderator and an Admin. Who may use each route is the
table in its `permissions()`, with the decision each line follows: **a new route outside
`/admin` fails the test until it has a line there.** `HiddenContentTest.php` beside it opens
every page and looks for text that only some people may read (a private report, an unshown
source, a removal's reason); something new that is hidden from some viewers gets a line in its
`readers()`. Both use the small registry built by `PermissionsTestCase`.

Tests that send whole requests extend `tests/Crosses/ControllerTestCase.php`. It builds
`new App($config, $database, Session::inMemory(['user_id' => ...]))`: the migrated test
database and an in-memory session are handed to `App`, so no real PHP session or
database file is used. `App` takes those two only from tests and tools; the site
passes just the config.

### Importing the owner's spreadsheet: `src/Import/`

`tools\import-sheet.php` reads the owner's workbook and makes records in the **test copy**
(it refuses anywhere else, with `TestEnvironment::refusalToWrite()`), or, with `--real` and
every safeguard of `RealRunGuard` met, in the real database: the one written exception to
"only `tools\migrate.php` changes the real database" (D163 (11)). The work is split so that
each part can be read and tested alone:

| Class | Its one job |
|---|---|
| `ZipFile`, `XlsxReader` | The cells of a sheet as text. Nothing about plants. |
| `SarraceniaSheet`, `SheetRow` | Which column is what; a row as it was written. Refuses a sheet whose headings differ. |
| `RowPicker` | A random pick of rows that a seed makes repeatable. |
| `SheetRowMapper`, `RowKind`, `PlannedRecord` | What a row becomes, and what is done when it does not fit. Reads and writes nothing. |
| `RowJoiner`, `PlannedPlant` | Which rows are one plant (IMPORT_PLAN.md section 3): rows of one name, except seed and unsure rows and the names in `RowJoiner::KEPT_APART`; the earliest row makes the record, later rows are later receipts. Reads and writes nothing. |
| `SheetImporter`, `ImportedRecord` | Writes a planned plant through the site's own services, one transaction a plant, with a ledger line a row. |
| `ImportLedger`, `SheetSource` | The import ledger (table `import_ledger`, `0047`): which file (by SHA-256 fingerprint), sheet and row made what; a row is imported before when its file, sheet and row, or its list number and name, are there. |
| `ImportRun`, `ImportOutcome`, `ImportReport` | One run: map, join, import or skip each plant; one outcome line per plant or refusal; the report text the tool prints and keeps in `storage\imports\reports`. |
| `RealRunGuard`, `RehearsalRecords` | Where the tool may write (`placeRefusal()`), and the refusals of `--real`: no rehearsal of the same file and sheet (`storage\imports\rehearsals`, written by a run of every row on the test copy with nothing refused, failed or skipped), no verified real-data backup under ten minutes old, a holder who is not an Admin, the confirming words not typed. |

The mapping (IMPORT_PLAN.md section 4) is split by column: `SheetMakeup` (class, species shares, traits), `LocaleCell` (Locale or Genetics → "Wild locale" / "Lineage note"), `SourceCell` (sources, the listed "Multiples" rows); `SheetRowMapper` puts them into a `PlannedRecord` and throws `RowRefused` for a value with no rule. `SiteTerms` turns species keys, trait labels and field labels into the site's ids and lists what is missing; `SheetImporter` writes only through the site's services (`PlantService::createDirect()`, `GrowerCopyService::update()`/`end()`, `LaterReceiptService::add()`, `ReportService::addToCopy()`). `PlanTally` counts mapped values for the tool's output.

The importer never writes a table itself: it calls `PlantService`, `GrowerCopyService` and
`ReportService` as a member's forms would, so the rules, the IDs and the change log are the
same as for a record typed by hand. The one table it writes itself is its own,
`import_ledger`. A change to the mapping belongs in `SheetRowMapper`; to which rows are one
plant in `RowJoiner`; to the sheet's columns in `SarraceniaSheet` (any sheet name, `--sheet`).

### Importing a member's spreadsheet: `src/GrowerSheets/` (D233 to D235)

My collection > Import a spreadsheet: a Moderator or Admin brings a sheet with any columns, matches them to
the site's fields, checks every row, and confirms. Unlike the tool above it is part of the site,
knows no particular sheet, and writes only in the member's own name. It shares with the tool what
is not about one sheet: `XlsxReader`, `ZipFile`, `SheetSource` and `ImportLedger` of `src/Import/`.

| Class | Its one job |
|---|---|
| `SheetImportController` | The pages, one a step. A step whose earlier one is not done leads back to it. |
| `ImportAccess` | Who may import: Moderators and Admins. |
| `SheetImportService` | The steps and their promises: rehearse and undo, all or nothing, only what was confirmed. |
| `SheetFileReader`, `CsvReader`, `SheetTable`, `UnreadableSheet` | An uploaded file, within limits, as headings and cells of text. |
| `ColumnTargets`, `ColumnTarget`, `SheetAnswers` | What a column can be, what its heading proposes, and what the member answered. |
| `RowReader`, `CellReader`, `ReadRow` | What a row says, in the shape the site's forms send it. A cell that is not clear goes in the note; nothing is guessed. |
| `PlantNameRepository`, `PlantMatcher`, `KnownPlant` | Plants on the site with the name of a row. |
| `SheetPlan`, `CheckedRow`, `RowChoice` | Every row with its problem, possible duplicates and choice; `SheetPlan::mark()` stands for exactly that. |
| `RowWriter`, `RowNotImported`, `RehearsalOver` | Writes one row through the services, for the rehearsal and the import alike. |
| `SheetDraft`, `SheetDraftRepository` | The import in progress between the pages (table `sheet_drafts`). |

The rehearsal writes every row for real inside a transaction and undoes it by throwing
`RehearsalOver`, so there is no second set of rules to keep in step. **To let a column be something
new**, add it to `ColumnTargets` and read it in `RowReader`. **A new kind of name a plant can have**
is one more column in `PlantNameRepository`.

### Checking in the browser: the test copy

Never sign in with test accounts or try out changes on the real database. Instead:

```
C:\xampp\php\php.exe tools\test-env.php on      (copy + test accounts; passwords in storage\test-accounts.txt)
C:\xampp\php\php.exe tools\test-env.php status
C:\xampp\php\php.exe tools\test-env.php off     (always, when finished)
```

While it is on, `config/test-env.local.php` (written by the tool, never by hand) points the
site at `storage/database/test-copy.sqlite`, shows a banner on every page, uses a
separate sign-in cookie, and keeps uploaded photos in `storage/database/test-copy-photos`
instead of `storage/photos`. "off" deletes the copy and those photos. Settings load in this order, later winning:
`config.php` → `config.local.php` → `test-env.local.php`.

The test copy is a development tool: it needs `app.debug` on and `app.environment` left at
`'development'` (see section 7). Anywhere else "on", "beside" and "serve" are refused and the
copy's settings files are not read; "off" and "status" always run.
`tests/Core/DevelopmentToolsTest.php` proves it by running the real tools in a scratch copy
of the project set up as a public host.

**The test site, beside the real one (D125).** "on" takes the real site away from whoever
is using it. When that matters, give the copy a second address instead:

```
C:\xampp\php\php.exe tools\test-env.php beside  (copy + test accounts; the site itself stays on the real database)
C:\xampp\php\php.exe tools\test-env.php serve   (runs the test site at http://localhost:8081/ until Ctrl+C)
C:\xampp\php\php.exe tools\test-env.php off     (always, when finished; stop "serve" too)
```

"beside" writes the same settings to `config/test-site.local.php`, with an empty
`app.base_url` because the test site is served from the top of its address.
`Config::load()` reads that file only when the environment variable `SARRREG_TEST_SITE` is
`1` (`TestEnvironment::forTestSite()`). Apache never has it, so the real site cannot end up
on the copy. `tools/test-site-router.php` sets it for every request to the test site; it is
the router "serve" gives PHP's own web server, and it does there what `public/.htaccess`
does for Apache. If the test site has been switched off while "serve" is still running, the
router refuses every page rather than fall through to the real database. A tool that should
work on the copy while it is "beside" (`tools\seed-test-data.php`) needs the variable set
first: `$env:SARRREG_TEST_SITE = '1'`. The copy has one use at a time: "on" or "beside".
PHP's own web server answers one request at a time, so timings taken there say how long a
page takes to build, not how the site behaves under load.

With the variable set but no test copy on, `Config::load()` throws
`Core\TestSiteNotOnException` (on a development PC only), and `bootstrap.php` turns it into a
plain refusal, exit 1 on the command line or a 503 on the web, before any database is opened.
So a command meant for the copy can never fall back to the real database. `tools/test-env.php`
unsets the variable at its top, because it switches the copy on and off rather than using it.

`config.local.php` must set `security.secret` (see `config.local.example.php`): the site
secret that keys the hashes standing in for email and IP addresses in `rate_limits`.
Sign-in and registration stop with a clear error without it. Each computer or host has its
own; it is never copied into `config.php`, docs or chat. The rules for it are in
`Core\SiteSecret`; a public host does not start at all without a strong one.
