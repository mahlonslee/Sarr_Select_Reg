<?php

declare(strict_types=1);

namespace SarrSelectReg\Core;

use SarrSelectReg\Audit\ChangeLog;
use SarrSelectReg\Core\Wiring\AccountWiring;
use SarrSelectReg\Core\Wiring\CollectionWiring;
use SarrSelectReg\Core\Wiring\CorrectionWiring;
use SarrSelectReg\Core\Wiring\CrossWiring;
use SarrSelectReg\Core\Wiring\CultivarWiring;
use SarrSelectReg\Core\Wiring\FieldWiring;
use SarrSelectReg\Core\Wiring\GrowerSheetWiring;
use SarrSelectReg\Core\Wiring\PhotoReportWiring;
use SarrSelectReg\Core\Wiring\PlantWiring;
use SarrSelectReg\Core\Wiring\StageWiring;
use SarrSelectReg\Growers\GrowerLinks;
use SarrSelectReg\Growers\GrowerRepository;
use SarrSelectReg\Pages\Navigation;
use SarrSelectReg\Settings\Setting;
use SarrSelectReg\Settings\Settings;
use SarrSelectReg\Settings\SettingsRepository;
use SarrSelectReg\Users\AccountController;
use SarrSelectReg\Users\Auth;
use SarrSelectReg\Users\UserRepository;

/**
 * The application: holds the shared services (config, database, session,
 * view) and turns each web request into a response.
 *
 * Services are created only when first needed, so a page that never touches
 * the database never opens it.
 *
 * This class holds the plumbing every page needs (database, session, sign-in,
 * settings, change log, the view). How each feature area's repositories and
 * services are made is in the traits of Core\Wiring, one per area, which
 * this class uses; a controller still asks the App for them
 * (`$this->app->plantService()`), whichever trait the method sits in.
 *
 * Request flow (see docs/ARCHITECTURE.md):
 *   public/index.php -> App::run() -> Router -> Controller -> Response
 */
final class App
{
    use AccountWiring;
    use CollectionWiring;
    use CorrectionWiring;
    use CrossWiring;
    use CultivarWiring;
    use FieldWiring;
    use GrowerSheetWiring;
    use PhotoReportWiring;
    use PlantWiring;
    use StageWiring;

    private ?Database $database = null;
    private ?Session $session = null;
    private ?ClientConnection $connection = null;
    private ?View $view = null;
    private ?Flash $flash = null;
    private ?Csrf $csrf = null;
    private ?Auth $auth = null;
    private ?Settings $settings = null;

    /**
     * The site passes only the config. Tests and tools may also hand in a
     * database (for example an in-memory one already migrated) and a session
     * (Session::inMemory()); anything not given is made from the config when
     * first needed.
     */
    public function __construct(
        private readonly Config $config,
        ?Database $database = null,
        ?Session $session = null
    ) {
        date_default_timezone_set((string) $config->get('app.timezone', 'UTC'));
        $this->database = $database;
        $this->session = $session;
    }

    /**
     * Handle the current web request and send the result to the browser.
     *
     * The request settings are checked first, and a visitor on plain http is
     * sent on to https when that is switched on, before anything else is done.
     */
    public function run(): void
    {
        $this->assertRequestSettingsAreUsable();

        $connection = $this->connection();
        $response = HttpsRedirect::fromConfig($this->config)
            ->responseFor($connection->isSecure(), (string) ($_SERVER['REQUEST_URI'] ?? '/'))
            ?? $this->handle(Request::fromGlobals($this->baseUrl(), $connection->address()));

        $response->send($connection->isSecure());
    }

    /**
     * Everything wrong with the settings that decide how a web request is
     * read: the trusted proxies and the redirect to https (D179). An empty
     * list when the site may serve pages.
     *
     * These are checked here, at the start of each web request, and not with
     * the safety checks in bootstrap.php (Core\Environment), because only web
     * requests use them; the command-line tools are not stopped by them.
     *
     * @return list<string>
     */
    public function requestSettingProblems(): array
    {
        return array_merge(
            ClientConnection::settingProblems($this->config),
            HttpsRedirect::settingProblems($this->config)
        );
    }

    /**
     * Refuse to serve any page while requestSettingProblems() finds anything.
     * Like Environment::assertSafeToStart(), the message is logged and the
     * visitor sees the plain error page.
     *
     * @throws \RuntimeException listing every problem
     */
    private function assertRequestSettingsAreUsable(): void
    {
        $problems = $this->requestSettingProblems();
        if ($problems !== []) {
            throw new \RuntimeException(
                'The site will not start with these settings (config/config.local.php): ' . implode(' ', $problems)
            );
        }
    }

    /**
     * Turn one request into a response. Errors meant for the visitor
     * (404, 403, ...) become friendly error pages, and RedirectException
     * becomes a redirect; anything else is a bug and goes to ErrorHandler.
     */
    public function handle(Request $request): Response
    {
        $this->view()->share('currentPath', $request->path());

        try {
            $route = $this->router()->match($request->method(), $request->path());

            if ($request->wasTooLarge()) {
                throw new HttpException(413, 'That was too much to send at once. Please go back and send fewer or smaller photos.');
            }

            if ($request->isPost() && !$this->csrf()->isValid($request->post(Csrf::FIELD_NAME))) {
                throw HttpException::badRequest(
                    'This form has expired. Please go back, reload the page and try again.'
                );
            }

            // A member who signed in with a temporary password an Admin issued
            // chooses their own before doing anything else (D146). Only that
            // page and signing out are open to them.
            if (
                $this->auth()->user()?->mustChangePassword === true
                && !in_array($request->path(), [AccountController::NEW_PASSWORD_PATH, AccountController::SIGN_OUT_PATH], true)
            ) {
                throw new RedirectException(AccountController::NEW_PASSWORD_PATH);
            }

            // When a signed-in member was last here: a photo added since their
            // previous visit is marked "new" for them (D182).
            $member = $this->auth()->user();
            if ($member !== null) {
                $this->memberVisits()->record($member->id, Clock::now());
            }

            [$controllerClass, $method] = $route['handler'];
            $controller = new $controllerClass($this);

            return $controller->$method($request, $route['params']);
        } catch (RedirectException $redirect) {
            return Response::redirect($this->view()->url($redirect->path()));
        } catch (HttpException $error) {
            return $this->errorResponse($error);
        }
    }

    public function config(): Config
    {
        return $this->config;
    }

    public function baseUrl(): string
    {
        return rtrim((string) $this->config->get('app.base_url', ''), '/');
    }

    public function db(): Database
    {
        return $this->database ??= new Database((string) $this->config->require('database.path'));
    }

    /**
     * The visitor's address and whether the visitor uses HTTPS, for the
     * current web request. The one place to ask either (it knows about
     * trusted proxies); do not read $_SERVER for them.
     */
    public function connection(): ClientConnection
    {
        return $this->connection ??= ClientConnection::fromServer($this->config, $_SERVER);
    }

    public function session(): Session
    {
        if ($this->session === null) {
            // The idle time is at least 5 minutes, so a typing mistake in the
            // config cannot sign every member out between two pages (D202).
            $idleMinutes = max(5, (int) $this->config->get('session.idle_minutes', 480));
            $this->session = new Session(
                (string) $this->config->get('session.cookie_name', 'sarrreg_session'),
                $this->baseUrl(),
                $this->connection()->isSecure(),
                $idleMinutes * 60,
                (string) $this->config->get('session.save_path', '')
            );
        }

        return $this->session;
    }

    public function csrf(): Csrf
    {
        return $this->csrf ??= new Csrf($this->session());
    }

    public function flash(): Flash
    {
        return $this->flash ??= new Flash($this->session());
    }

    /** Who is signed in for this request. */
    public function auth(): Auth
    {
        return $this->auth ??= new Auth($this->session(), $this->users());
    }

    public function users(): UserRepository
    {
        return new UserRepository($this->db());
    }

    public function changeLog(): ChangeLog
    {
        return new ChangeLog($this->db());
    }

    /**
     * The settings an Admin can change on Admin > Settings (Settings\Setting
     * lists them): each one's value from the config files, or what an Admin
     * saved on the page. The one place to ask for any of them. Kept for the
     * whole request, so the table is read once.
     */
    public function settings(): Settings
    {
        return $this->settings ??= new Settings($this->config, new SettingsRepository($this->db()));
    }

    /**
     * The template renderer, with the values every page needs already shared:
     * site name, signed-in user, menu, one-time messages (Flash) and the form
     * security token.
     */
    public function view(): View
    {
        if ($this->view === null) {
            $currentUser = $this->auth()->user();
            $this->view = new View(
                (string) $this->config->require('paths.templates'),
                (string) $this->config->require('paths.public'),
                $this->baseUrl(),
                $this->localTime(),
                (string) $this->config->get('app.public_url', '')
            );
            $this->view->share('siteName', $this->settings()->string(Setting::SiteName));
            // Set only while tools/test-env.php has the site on the test copy of the database.
            $this->view->share('testCopyInUse', (bool) $this->config->get('app.test_copy', false));
            $this->view->share('currentUser', $currentUser);
            $this->view->share('navigation', Navigation::visibleItems(
                require dirname(__DIR__, 2) . '/config/navigation.php',
                $currentUser,
                // Counted only for a visitor who sees the item that shows it.
                [
                    // The review queue: open stage requests and open suggested corrections (D162 (6a)).
                    'waiting_reviews' => fn (): int => $this->stageRequestReader()->openCount() + $this->correctionReader()->openCount(),
                    // "Suggestions": the open ones about records the member added, and the member's own
                    // decided since they last looked (D162 (7a)), shown apart (D190).
                    'suggestions_to_decide' => fn (): int => $currentUser === null ? 0
                        : $this->correctionReader()->openForMyRecords($currentUser),
                    'suggestions_decided'   => fn (): int => $currentUser === null ? 0
                        : $this->correctionReader()->decidedSinceSeen($currentUser),
                ]
            ));
            $this->view->share('csrfToken', $this->csrf()->token());
            // Which members' names may link to their own page (partials/grower-name);
            // it reads the database only for the members whose names a page draws.
            $this->view->share('growerLinks', new GrowerLinks(new GrowerRepository($this->db())));
            // The Flash object itself, not its messages: the layout takes them
            // only when a page is actually shown, so a redirect never loses them.
            $this->view->share('flash', $this->flash());
        }

        return $this->view;
    }

    /**
     * The time zone the signed-in person sees times in (D13): their own
     * choice, else the site default. A stored zone PHP no longer knows falls
     * back to the default. Templates show times through the View; a controller
     * asks here when it has to read a date the person typed.
     */
    public function localTime(): LocalTime
    {
        $siteDefault = (string) $this->config->get('app.display_timezone', 'UTC');
        $zone = $this->auth()->user()?->timeZone;

        return new LocalTime($zone !== null && LocalTime::isKnownZone($zone) ? $zone : $siteDefault);
    }

    private function router(): Router
    {
        $router = new Router();
        $defineRoutes = require dirname(__DIR__, 2) . '/config/routes.php';
        $defineRoutes($router);

        return $router;
    }

    private function errorResponse(HttpException $error): Response
    {
        $html = $this->view()->page(
            'errors/error',
            ['status' => $error->status(), 'message' => $error->getMessage(), 'back' => $error->backLink()],
            match ($error->status()) {
                403     => 'Not allowed',
                404     => 'Page not found',
                default => 'Problem',
            }
        );

        return Response::html($html, $error->status())->withHeaders($error->headers());
    }
}
