<?php

declare(strict_types=1);

namespace SarrSelectReg\Core;

use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Users\User;

/**
 * Base class for every controller.
 *
 * A controller method receives the Request and the URL parameters, asks a
 * service for whatever it needs, and returns a Response. It contains no SQL
 * and no HTML; those live in repositories and templates.
 *
 * Every controller method has this shape:
 *   public function show(Request $request, array $params): Response
 */
abstract class Controller
{
    public function __construct(protected readonly App $app)
    {
    }

    /**
     * Render a page template inside the site layout.
     *
     * A page everyone may read gives $meta, PageMeta::open(...), with one
     * sentence about itself for search engines and link previews. Without it
     * the page asks not to be indexed, which is right for every page that
     * needs a sign-in, every form and every refusal.
     *
     * @param array<string, mixed> $data
     */
    protected function render(
        string $template,
        array $data,
        string $title,
        int $status = 200,
        ?PageMeta $meta = null
    ): Response {
        return Response::html($this->app->view()->page($template, $data, $title, $meta), $status);
    }

    /** Redirect to an address inside the site, e.g. redirect('/growouts/GO-000004'). */
    protected function redirect(string $path): Response
    {
        return Response::redirect($this->app->view()->url($path));
    }

    protected function flash(): Flash
    {
        return $this->app->flash();
    }

    /** The signed-in user, or null. */
    protected function currentUser(): ?User
    {
        return $this->app->auth()->user();
    }

    /**
     * The signed-in user. A visitor who is not signed in is sent to the
     * sign-in page, and comes back to this page afterwards, with everything
     * its address says after the "?".
     */
    protected function requireUser(Request $request): User
    {
        $user = $this->currentUser();
        if ($user === null) {
            $this->flash()->warning('Please sign in first.');
            $back = $request->isPost() ? '/' : $request->address();
            throw new RedirectException('/sign-in?' . http_build_query(['next' => $back]));
        }

        return $user;
    }

    /**
     * The signed-in user, who must be an Admin.
     *
     * Every admin page starts here, so this is also where the admin menu
     * (partials/admin-nav) is given the number of new accounts that wait for
     * an Admin's decision, to show beside "Users" (D148).
     */
    protected function requireAdmin(Request $request): User
    {
        $user = $this->requireUser($request);
        if (!$user->isAdmin()) {
            throw HttpException::forbidden('Only Admins can open this page.');
        }
        $this->app->view()->share('waitingAccounts', $this->app->users()->countWaiting());

        return $user;
    }

    /**
     * The plant an address names, as in /plants/{code}. A code that is not a
     * plant ID, or that no plant has, is "not found". Every controller with
     * {code} in its routes uses this, so they all answer the same way.
     *
     * @param array<string, string> $params
     */
    protected function plantFrom(array $params): Plant
    {
        $id = RecordCode::parse(Plant::CODE_PREFIX, $params['code'] ?? '');

        return ($id === null ? null : $this->app->plantRepository()->find($id))
            ?? throw HttpException::notFound('There is no plant with that ID.');
    }
}
