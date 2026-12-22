<?php

declare(strict_types=1);

namespace SarrSelectReg\Tests\Permissions;

use SarrSelectReg\Audit\LoggedKind;
use SarrSelectReg\Core\Response;
use SarrSelectReg\Core\Router;
use SarrSelectReg\Users\AccountController;

/**
 * Who may use every address in config/routes.php, tried as every kind of
 * person through App::handle().
 *
 * permissions() is the table of who may do what, with the decision each line
 * follows. A route that is not in it fails the test, so whoever adds a page
 * has to say who it is for. The addresses under /admin need no line: they are
 * for Admins (tests/Admin/AdminRoutesAccessTest.php checks them too).
 *
 * For a form, the table holds values the site accepts. A person who may send
 * it must change something with it, and a person who may not must change
 * nothing, so a refusal is never just a badly filled-in form.
 */
final class RoutePermissionsTest extends PermissionsTestCase
{
    /** Who added the record, Moderators and Admins (D12, D19, D36, D42). */
    private const EDITORS = [self::OWNER, self::MODERATOR, self::ADMIN];
    private const MODERATORS = [self::MODERATOR, self::ADMIN];
    /** Members who did not add the plant or photo: nobody votes for their own (D49, D88). */
    private const NOT_THE_OWNER = [self::OTHER, self::ASKER, self::MODERATOR, self::ADMIN];
    private const EVERYONE = [...self::SIGNED_OUT, ...self::SIGNED_IN];

    private const YEAR = ['year' => '2026'];

    public function testEveryRouteAnswersOnlyThoseWhoMayUseIt(): void
    {
        $problems = [];
        foreach ($this->routes() as $route) {
            [$allowed, $path, $post, $query, $files] = $this->permissionFor($route);
            foreach (self::EVERYONE as $person) {
                $this->sendAndUndo($person, $route['method'], $path, $post, $query, $files, function (Response $response, bool $changed) use ($route, $path, $person, $allowed, &$problems): void {
                    $problem = in_array($person, $allowed, true)
                        ? self::problemWhenAllowed($route, $response, $changed)
                        : self::problemWhenRefused($person, $response, $changed);
                    if ($problem !== null) {
                        $problems[] = "{$route['method']} $path as $person: $problem";
                    }
                });
            }
        }

        $this->assertSame([], $problems);
    }

    /** The table holds no line for a route that has been taken away or renamed. */
    public function testEveryLineOfTheTableIsARoute(): void
    {
        $routes = array_map(static fn (array $route): string => $route['method'] . ' ' . $route['pattern'], $this->routes());
        $this->assertSame([], array_values(array_diff(array_keys($this->permissions()), $routes)));
    }

    /** Every form needs the token that only the site's own pages hold, whoever sends it. */
    public function testNoFormIsAcceptedWithoutItsToken(): void
    {
        foreach ($this->routes() as $route) {
            if ($route['method'] !== 'POST') {
                continue;
            }
            [, $path, $post, $query, $files] = $this->permissionFor($route);
            $this->sendAndUndo(self::ADMIN, 'POST', $path, $post, $query, $files, function (Response $response, bool $changed) use ($path): void {
                $this->assertSame(400, $response->status(), $path);
                $this->assertFalse($changed, "$path changed something without a token.");
            }, withCsrf: false);
        }
    }

    /** With a temporary password, everything but choosing a new one and signing out waits (D146). */
    public function testATemporaryPasswordOpensOnlyThePageToReplaceIt(): void
    {
        $this->db->updateById('users', $this->admin->id, ['must_change_password' => 1]);
        foreach ($this->routes() as $route) {
            if (in_array($route['pattern'], [AccountController::NEW_PASSWORD_PATH, AccountController::SIGN_OUT_PATH], true)) {
                continue;
            }
            [, $path, $post, $query, $files] = $this->permissionFor($route);
            $this->sendAndUndo(self::ADMIN, $route['method'], $path, $post, $query, $files, function (Response $response, bool $changed) use ($path): void {
                $this->assertRedirect($response, AccountController::NEW_PASSWORD_PATH, $path);
                $this->assertFalse($changed, "$path changed something.");
            });
        }
    }

    /** A photo is seen by whoever may see what it belongs to (D44, D58, D71). */
    public function testWhoMaySeeEachPhoto(): void
    {
        $this->assertAnswers([
            self::PUBLIC_PHOTO            => self::EVERYONE,
            self::PRIVATE_PHOTO           => self::EDITORS,
            self::PHOTO_OF_PRIVATE_REPORT => self::EDITORS,
            self::PHOTO_OF_DRAFT          => [self::OWNER],
            self::PHOTO_OF_STRUCK_REPORT  => self::EDITORS,
            self::PHOTO_OF_REMOVED_PLANT  => self::MODERATORS,
        ], ['/photos/%s', '/photos/%s/thumb', '/photos/%s/view']);
    }

    /** A private report is its author's, Moderators' and Admins' to edit; a draft its author's alone; a struck-out one nobody's (D42, D58). */
    public function testWhoMayEditEachReport(): void
    {
        $this->assertAnswers([
            self::PUBLIC_REPORT  => self::EDITORS,
            self::PRIVATE_REPORT => self::EDITORS,
            self::DRAFT_REPORT   => [self::OWNER],
            self::STRUCK_REPORT  => [],
        ], ['/reports/%s/edit']);
    }

    /** Moderators read the history of records; that of accounts and settings is for Admins (D141, D142). */
    public function testWhoMayReadTheHistoryOfEachKindOfRecord(): void
    {
        $adminOnly = [
            LoggedKind::User, LoggedKind::FieldDefinition, LoggedKind::OptionList,
            LoggedKind::OptionItem, LoggedKind::ClassificationName, LoggedKind::Backup, LoggedKind::Setting,
        ];
        $expected = [];
        foreach (LoggedKind::cases() as $kind) {
            $expected[$kind->slug()] = in_array($kind, $adminOnly, true) ? [self::ADMIN] : self::MODERATORS;
        }
        $this->assertAnswers($expected, ['/history/%s/1']);
    }

    /** A clone or receipt of someone else's copy is not reached through the address of one's own copy. */
    public function testSomeoneElsesCloneOrReceiptIsNotReachedThroughOnesOwnCopy(): void
    {
        $own = $this->app()->growerCopyService()->add($this->otherGrower, 6)->path();
        $forms = [
            "$own/clones/1/edit"      => ['label' => 'mine now'],
            "$own/clones/1/end"       => ['ended_date' => self::YEAR],
            "$own/clones/2/reopen"    => [],
            "$own/receipts/1/edit"    => ['received_date' => self::YEAR, 'from_name' => 'A friend'],
            "$own/receipts/1/remove"  => [],
        ];
        foreach ($forms as $path => $post) {
            $this->sendAndUndo(self::OTHER, 'POST', $path, $post, [], [], function (Response $response, bool $changed) use ($path): void {
                $this->assertSame(404, $response->status(), $path);
                $this->assertFalse($changed, "$path changed something.");
            });
        }
        $this->assertSame(404, $this->send('GET', "$own/receipts/1/edit", $this->otherGrower)->status());
    }

    // ---- The table ------------------------------------------------------

    /**
     * Who may use each route: 'METHOD pattern' => [who, values for the
     * pattern's placeholders, the form's values, the values after "?", files].
     *
     * @return array<string, array{0: list<string>, 1?: array<string, string>, 2?: array<string, mixed>, 3?: array<string, string>, 4?: array<string, mixed>}>
     */
    private function permissions(): array
    {
        $reason = ['reason' => 'It says so on the label.'];
        $cross = ['{code}' => 'DC-000001'];
        $lone = ['{code}' => 'DC-000003'];
        $seedCross = ['{code}' => 'SC-000001'];
        $growout = ['{code}' => 'GO-000001'];
        $plant = ['{code}' => 'SARR-000001'];
        $select = ['{code}' => 'SARR-000003'];
        $direct = ['{code}' => 'SARR-000006'];
        $cultivar = ['{code}' => 'CV-000002'];
        $first = ['{id}' => '1'];
        $endedCopy = ['{id}' => '3'];
        $clone = ['{id}' => '1', '{clone_id}' => '1'];
        $receipt = ['{id}' => '1', '{receipt_id}' => '1'];
        $photo = $this->uploadedPhoto();
        $member = self::SIGNED_IN;

        return [
            // Public pages: everyone (D24, D85, D90, D149).
            'GET /'               => [self::EVERYONE],
            'GET /about'          => [self::EVERYONE],
            'GET /privacy'        => [self::EVERYONE],
            'GET /growers'        => [self::EVERYONE],
            'GET /growers/{number}' => [self::EVERYONE, ['{number}' => (string) $this->otherGrower->id]],
            'GET /search/suggest' => [self::EVERYONE, [], [], ['q' => 'Big']],
            'GET /crosses'        => [self::EVERYONE],
            'GET /crosses/{code}' => [self::EVERYONE, $cross],
            'GET /seed-crosses/{code}' => [self::EVERYONE, $seedCross],
            'GET /growouts/{code}' => [self::EVERYONE, $growout],
            'GET /plants'         => [self::EVERYONE],
            'GET /classification' => [self::EVERYONE],
            'GET /plants/{code}'  => [self::EVERYONE, $plant],
            'GET /plants/{code}/pedigree' => [self::EVERYONE, $plant],
            'GET /cultivars'        => [self::EVERYONE],
            'GET /cultivars/{code}' => [self::EVERYONE, $cultivar],
            'GET /requests/{id}'  => [self::EVERYONE, $first],
            'GET /copies/{id}'    => [self::EVERYONE, $first],
            'GET /photos/{id}'       => [self::EVERYONE, $first],
            'GET /photos/{id}/thumb' => [self::EVERYONE, $first],
            'GET /photos/{id}/view'  => [self::EVERYONE, $first],

            // Signing in, out and registering: everyone.
            'GET /sign-in'   => [self::EVERYONE],
            'POST /sign-in'  => [self::EVERYONE, [], ['email' => 'olive@example.org', 'password' => 'x']],
            'POST /sign-out' => [self::EVERYONE],
            'GET /register'  => [self::EVERYONE],
            'POST /register' => [self::EVERYONE, [], [
                'display_name' => 'New Member', 'email' => 'new@example.org',
                'password' => 'a long password', 'password_confirm' => 'a long password',
            ]],
            'GET /register/received' => [self::EVERYONE],

            // A member's own account and lists.
            'GET /account'           => [$member],
            'POST /account/profile'  => [$member, [], ['display_name' => 'A New Name', 'email' => 'moved@example.org', 'current_password' => 'x']],
            'POST /account/time-zone' => [$member, [], ['time_zone' => 'Europe/London']],
            'POST /account/password' => [$member, [], ['current_password' => 'x', 'new_password' => 'a long password', 'new_password_confirm' => 'a long password']],
            'POST /account/photos'   => [$member, [], ['watermark_photos' => '1']],
            'POST /account/growers-listing' => [$member],
            'GET /account/new-password'  => [$member],
            'POST /account/new-password' => [$member],
            'GET /my/collection'     => [$member],

            // Importing a spreadsheet: Moderators and Admins (D235).
            'GET /my/collection/import'          => [self::MODERATORS],
            'POST /my/collection/import'         => [self::MODERATORS, [], [], [], $this->uploadedSheet()],
            'POST /my/collection/import/cancel'  => [self::MODERATORS],
            'POST /my/collection/import/sheet'   => [self::MODERATORS, [], ['sheet_name' => 'CSV']],
            'GET /my/collection/import/columns'  => [self::MODERATORS],
            'POST /my/collection/import/columns' => [self::MODERATORS, [], ['match' => ['A' => 'name', 'B' => 'from_name'], 'notes' => 'private']],
            'GET /my/collection/import/check'    => [self::MODERATORS],
            'POST /my/collection/import/check'   => [self::MODERATORS, [], ['choice' => ['2' => 'skip']]],
            'GET /my/collection/import/confirm'  => [self::MODERATORS],
            'POST /my/collection/import/confirm' => [self::MODERATORS, [], ['mark' => $this->importMark()]],

            'GET /my/requests'       => [$member],
            'GET /my/suggestions'    => [$member],

            // Adding records: any member (D10, D18, D36).
            'GET /crosses/new'  => [$member],
            'POST /crosses/new' => [$member, [], ['pod_parent' => 'S. alata', 'pollen_parent' => 'S. rubra']],
            'GET /crosses/{code}/seed-crosses/new'  => [$member, $cross],
            'POST /crosses/{code}/seed-crosses/new' => [$member, $cross, ['made_by' => 'member', 'cross_date' => self::YEAR]],
            'GET /seed-crosses/{code}/growouts/new'  => [$member, $seedCross],
            'POST /seed-crosses/{code}/growouts/new' => [$member, $seedCross, ['grower' => 'member', 'sown_date' => self::YEAR]],
            'GET /plants/new'   => [$member],
            'POST /plants/new'  => [$member, [], ['name' => 'Seventh', 'no_cross' => '1']],
            'POST /plants/{code}/copies/new' => [$member, $direct],

            // Editing crosses and Growouts: who added it, Moderators, Admins (D12, D28, D42).
            'GET /crosses/{code}/edit'  => [self::EDITORS, $lone],
            'POST /crosses/{code}/edit' => [self::EDITORS, $lone, ['pod_parent' => 'S. alata', 'pollen_parent' => 'S. rubra'] + $reason],
            'POST /crosses/{code}/parents' => [self::EDITORS, $lone, ['side' => 'pod', 'plant_code' => 'SARR-000006'] + $reason],
            'GET /seed-crosses/{code}/edit'  => [self::EDITORS, $seedCross],
            'POST /seed-crosses/{code}/edit' => [self::EDITORS, $seedCross, ['made_by' => 'member', 'cross_date' => ['year' => '2024']] + $reason],
            'GET /growouts/{code}/edit'  => [self::EDITORS, $growout],
            'POST /growouts/{code}/edit' => [self::EDITORS, $growout, ['grower' => 'member', 'sown_date' => self::YEAR, 'seeds_sown' => '30', 'germinated' => '10'] + $reason],
            'POST /growouts/{code}/losses' => [self::EDITORS, $growout, ['loss_date' => self::YEAR, 'lost' => '1'] + $reason],
            'GET /growouts/{code}/reports/new'  => [self::EDITORS, $growout],
            'POST /growouts/{code}/reports/new' => [self::EDITORS, $growout, ['kind' => 'note', 'report_date' => self::YEAR, 'body' => 'All up.', 'visibility' => 'public']],
            'GET /growouts/{code}/photos/new'   => [self::EDITORS, $growout],
            'POST /growouts/{code}/photos/new'  => [self::EDITORS, $growout, [], [], $photo],

            // Reciprocal links and struck-out losses: Moderators and Admins (D16, D63).
            'POST /crosses/{code}/reciprocal'        => [self::MODERATORS, $lone, ['reciprocal_code' => 'DC-000004'] + $reason],
            'POST /crosses/{code}/reciprocal/remove' => [self::MODERATORS, $cross, $reason],
            'POST /growouts/{code}/losses/{loss_id}/strike' => [self::MODERATORS, $growout + ['{loss_id}' => '1'], $reason],

            // Picking plants out: only who added the Growout, no Moderator (D53).
            'GET /growouts/{code}/plants/new'  => [[self::OWNER], $growout],
            'POST /growouts/{code}/plants/new' => [[self::OWNER], $growout, ['name' => 'Seventh']],

            // Changing a plant: who added it, Moderators, Admins (D19, D26, D28, D48).
            'GET /plants/{code}/edit'     => [self::EDITORS, $plant],
            'POST /plants/{code}/edit'    => [self::EDITORS, $plant, ['name' => 'Bigger Red'] + $reason],
            'POST /plants/{code}/stage'   => [self::EDITORS, $plant, ['stage' => 'candidate', 'note' => 'Good colour.']],
            'POST /plants/{code}/parents' => [self::EDITORS, $direct, ['side' => 'pod', 'plant_code' => 'SARR-000001'] + $reason],
            'POST /photos/{id}/main'      => [self::EDITORS, $first, ['pin' => '1'] + $reason],

            // Removing, restoring and merging: Moderators and Admins (D27, D29).
            'POST /plants/{code}/remove'  => [self::MODERATORS, $plant, $reason],
            'POST /plants/{code}/restore' => [self::MODERATORS, ['{code}' => 'SARR-000005']],
            'POST /plants/{code}/merge'   => [self::MODERATORS, $plant, ['into_code' => 'SARR-000003'] + $reason],

            // The ICPS designation: an Admin sets it, a Moderator suggests (D100).
            'GET /plants/{code}/icps'  => [self::MODERATORS, $select],
            'POST /plants/{code}/icps' => [[self::ADMIN], $select, ['action' => 'set', 'icps_name' => 'Third']],
            'POST /plants/{code}/icps/suggest' => [[self::MODERATOR], $select, ['action' => 'set', 'icps_name' => 'Third'] + $reason],

            // Cultivar records (D249): an Admin adds one, Moderators keep its details and confirm its plant.
            'GET /cultivars/new'  => [[self::ADMIN]],
            'POST /cultivars/new' => [[self::ADMIN], [], ['name' => 'Adrian Slack']],
            'GET /cultivars/{code}/edit'     => [self::MODERATORS, $cultivar],
            'POST /cultivars/{code}/edit'    => [self::MODERATORS, $cultivar, ['name' => 'Third', 'icps_registered' => '1', 'icps_name' => 'Third', 'originator' => 'A. Grower']],
            'POST /cultivars/{code}/confirm' => [self::MODERATORS, $cultivar, ['plant_code' => 'SARR-000003'] + $reason],

            // Votes: any member, but not for their own (D49, D88).
            'POST /plants/{code}/vote' => [self::NOT_THE_OWNER, $plant, ['vote' => '1']],
            'POST /photos/{id}/vote'   => [self::NOT_THE_OWNER, $first, ['vote' => '1']],

            // Requests for a stage: any member asks (D82); only the asker withdraws (D92); a Moderator
            // or Admin who neither asked nor added the plant decides (D83); a first approval is
            // taken back by whoever gave it (D110).
            'GET /plants/{code}/requests/new'  => [$member, $select],
            'POST /plants/{code}/requests/new' => [$member, $select, ['reason' => 'Grown widely.']],
            'POST /requests/{id}/withdraw'  => [[self::ASKER], $first],
            'POST /requests/{id}/decide'    => [self::MODERATORS, $first, ['decision' => 'approve', 'note' => 'Agreed.']],
            'POST /requests/{id}/take-back' => [[self::MODERATOR], ['{id}' => '2']],
            'GET /reviews' => [self::MODERATORS],

            // Suggested corrections (D162): made by a member who cannot edit the record; seen by who
            // made it, who added the record, Moderators and Admins; "close" is a Moderator's.
            'GET /corrections/new'  => [[self::OTHER, self::ASKER], [], [], ['kind' => 'plant', 'id' => '3']],
            'POST /corrections/new' => [[self::OTHER, self::ASKER], [], [
                'kind' => 'plant', 'id' => '3', 'field_key' => 'name', 'suggested_value' => 'Thirds', 'reason' => 'The label on the pot says so.',
            ]],
            'GET /corrections/{id}' => [[self::ASKER, ...self::EDITORS], $first],
            'POST /corrections/{id}/withdraw' => [[self::ASKER], $first],
            'POST /corrections/{id}/accept'   => [self::EDITORS, $first],
            'POST /corrections/{id}/decline'  => [self::EDITORS, $first, ['note' => 'It is right as it is.']],
            'POST /corrections/{id}/close'    => [self::MODERATORS, $first, ['note' => 'Not a correction.']],

            // Changing a grower copy: its holder, Moderators, Admins (D36, D61).
            'GET /copies/{id}/edit'    => [self::EDITORS, $first],
            'POST /copies/{id}/edit'   => [self::EDITORS, $first, ['from_name' => 'A friend', 'show_holder' => '1'] + $reason],
            'POST /copies/{id}/end'    => [self::EDITORS, $first, ['ended_date' => self::YEAR] + $reason],
            'POST /copies/{id}/reopen' => [self::EDITORS, $endedCopy, $reason],
            'POST /copies/{id}/clones' => [self::EDITORS, $first, ['label' => 'greenhouse'] + $reason],
            'POST /copies/{id}/clones/{clone_id}/edit'   => [self::EDITORS, $clone, ['label' => 'greenhouse'] + $reason],
            'POST /copies/{id}/clones/{clone_id}/end'    => [self::EDITORS, $clone, ['ended_date' => self::YEAR] + $reason],
            'POST /copies/{id}/clones/{clone_id}/reopen' => [self::EDITORS, ['{id}' => '1', '{clone_id}' => '2'], $reason],
            'GET /copies/{id}/receipts/new'  => [self::EDITORS, $first],
            'POST /copies/{id}/receipts/new' => [self::EDITORS, $first, ['received_date' => self::YEAR, 'from_name' => 'A friend'] + $reason],
            'GET /copies/{id}/receipts/{receipt_id}/edit'  => [self::EDITORS, $receipt],
            'POST /copies/{id}/receipts/{receipt_id}/edit' => [self::EDITORS, $receipt, ['received_date' => self::YEAR, 'from_name' => 'A friend'] + $reason],
            'POST /copies/{id}/receipts/{receipt_id}/remove' => [self::EDITORS, $receipt, $reason],

            // Writing on a copy and adding photos to it or to a report: its holder or author alone (D42, D47).
            'GET /copies/{id}/reports/new'  => [[self::OWNER], $first],
            'POST /copies/{id}/reports/new' => [[self::OWNER], $first, ['kind' => 'note', 'report_date' => self::YEAR, 'body' => 'Fine.', 'visibility' => 'public']],
            'GET /copies/{id}/photos/new'   => [[self::OWNER], $first],
            'POST /copies/{id}/photos/new'  => [[self::OWNER], $first, [], [], $photo],
            'GET /reports/{id}/photos/new'  => [[self::OWNER], $first],
            'POST /reports/{id}/photos/new' => [[self::OWNER], $first, [], [], $photo],

            // Changing a report or photo: its author or uploader, Moderators, Admins; striking out: Moderators and Admins (D42, D50, D56).
            'GET /reports/{id}/edit'    => [self::EDITORS, $first],
            'POST /reports/{id}/edit'   => [self::EDITORS, $first, ['report_date' => self::YEAR, 'body' => 'Grew very well.', 'visibility' => 'public'] + $reason],
            'POST /reports/{id}/kind'   => [self::EDITORS, $first, ['to' => 'grow_report', 'note' => 'It covers the year.']],
            'POST /reports/{id}/strike' => [self::MODERATORS, $first, $reason],
            'GET /photos/{id}/edit'     => [self::EDITORS, $first],
            'POST /photos/{id}/edit'    => [self::EDITORS, $first, ['caption' => 'In June'] + $reason],
            'POST /photos/{id}/frame'   => [self::EDITORS, $first, ['frame_x' => '0.5', 'frame_y' => '0.5', 'frame_zoom' => '1.5'] + $reason],
            'POST /photos/{id}/remove'  => [self::EDITORS, $first, $reason],

            // The history of a record: Moderators and Admins (D141, D142).
            'GET /history/{kind}/{id}'  => [self::MODERATORS, ['{kind}' => 'plant', '{id}' => '1']],
        ];
    }

    /** Forms that everyone may send but that need not change anything: the state of being signed in is not in the database. */
    private const CHANGES_NOTHING = ['/sign-in', '/sign-out', '/register', '/account/new-password'];

    // ---- Helpers --------------------------------------------------------

    /** @return list<array{method: string, pattern: string}> every route of the site */
    private function routes(): array
    {
        $router = new Router();
        (require dirname(__DIR__, 2) . '/config/routes.php')($router);

        return $router->routes();
    }

    /**
     * One route's line of the table, with its address filled in.
     *
     * @param array{method: string, pattern: string} $route
     * @return array{0: list<string>, 1: string, 2: array<string, mixed>, 3: array<string, string>, 4: array<string, mixed>}
     */
    private function permissionFor(array $route): array
    {
        $name = $route['method'] . ' ' . $route['pattern'];
        $isAdminPage = $route['pattern'] === '/admin' || str_starts_with($route['pattern'], '/admin/');
        $line = $isAdminPage
            ? [[self::ADMIN], ['{id}' => '1', '{type}' => 'plant']]
            : $this->permissions()[$name] ?? $this->fail("Say in permissions() who may use $name, and give its line a value for each placeholder.");
        [$allowed, $values, $post, $query, $files] = $line + [[], [], [], [], []];

        $path = strtr($route['pattern'], $values);
        $this->assertFalse(str_contains($path, '{'), "Fill in the placeholder in $name.");

        return [$allowed, $path, $post, $query, $files];
    }

    /**
     * What is wrong with the answer to someone who may use the route, or null.
     *
     * @param array{method: string, pattern: string} $route
     */
    private static function problemWhenAllowed(array $route, Response $response, bool $changed): ?string
    {
        if ($route['method'] === 'POST' && str_starts_with($route['pattern'], '/admin/')) {
            // Sent empty, so the page may say what is missing: that is an answer to someone let in.
            return $response->status() === 403 || self::goesToSignIn($response) ? 'refused, but may use it.' : null;
        }
        if (!in_array($response->status(), [200, 303], true) || self::goesToSignIn($response)) {
            return "refused with {$response->status()}, but may use it.";
        }
        $mustChange = $route['method'] === 'POST' && !in_array($route['pattern'], self::CHANGES_NOTHING, true);

        return $mustChange && !$changed ? 'may send this form, but nothing was changed.' : null;
    }

    /** What is wrong with the answer to someone who may not use the route, or null. */
    private static function problemWhenRefused(string $person, Response $response, bool $changed): ?string
    {
        $isRefused = in_array($person, self::SIGNED_OUT, true)
            ? self::goesToSignIn($response)
            : in_array($response->status(), [403, 404], true);

        return match (true) {
            !$isRefused => "answered with {$response->status()}, but may not use it.",
            $changed    => 'refused, but something was changed.',
            default     => null,
        };
    }

    private static function goesToSignIn(Response $response): bool
    {
        return $response->status() === 303 && str_starts_with((string) $response->header('Location'), '/sign-in');
    }

    /**
     * Open each address as everyone: 200 for those listed, refused for the rest.
     *
     * @param array<int|string, list<string>> $expected who may open it, by what goes in the address
     * @param list<string>                    $addresses with %s for that
     */
    private function assertAnswers(array $expected, array $addresses): void
    {
        foreach ($expected as $value => $allowed) {
            foreach ($addresses as $address) {
                $path = sprintf($address, $value);
                foreach (self::EVERYONE as $person) {
                    $this->sendAndUndo($person, 'GET', $path, [], [], [], function (Response $response) use ($path, $person, $allowed): void {
                        $this->assertSame(
                            in_array($person, $allowed, true),
                            $response->status() === 200,
                            "$path as $person answered {$response->status()}; may open it"
                        );
                    });
                }
            }
        }
    }
}
