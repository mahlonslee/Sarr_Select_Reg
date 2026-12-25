<?php

declare(strict_types=1);

namespace SarrSelectReg\Users;

use SarrSelectReg\Core\Controller;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\Pagination;
use SarrSelectReg\Core\Request;
use SarrSelectReg\Core\Response;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\GrowerSheets\SheetDraftRepository;
use SarrSelectReg\Settings\Setting;

/**
 * Admin > Users: the list of accounts, with role changes, blocking and
 * temporary passwords; above it, the new accounts that wait for approval.
 *
 *   /admin/users                           list of accounts (Admins only), 50 a page (?page=2),
 *                                          with a search by name or email (?q=...) (D161 point 6)
 *   /admin/users/{id}/role                 POST: change a role
 *   /admin/users/{id}/block                POST: block an account
 *   /admin/users/{id}/unblock              POST: unblock it
 *   /admin/users/{id}/approve              POST: let in a waiting (or declined) account
 *   /admin/users/{id}/decline              POST: decline a waiting account
 *   /admin/users/{id}/temporary-password   POST: issue a temporary password; the answer shows it once
 *   /admin/users/{id}/close                POST: close an account at its member's request (D186)
 *
 * Opening the list first clears the declined and waiting accounts whose time
 * is up (AccountRetention, D186), so the lists never show one.
 *
 * The actions go back to the list as the Admin was reading it: the forms keep
 * the search and page in their address, and the redirect carries them on.
 *
 * The rules themselves live in UserAdminService.
 */
final class UserAdminController extends Controller
{
    /** Accounts on one page of the list (D158 point 3: the list had 306 on one page). */
    public const PER_PAGE = 50;

    /** @param array<string, string> $params */
    public function index(Request $request, array $params): Response
    {
        $admin = $this->requireAdmin($request);
        $this->app->accountRetention()->clearExpired();
        // Unfinished imports past their time go too, also when no member opens the import page.
        new SheetDraftRepository($this->app->db())->deleteExpired();
        $users = $this->app->users();
        $search = self::searchFrom($request);
        $pagination = new Pagination(Pagination::pageFrom($request->query('page')), self::PER_PAGE, $users->countApproved($search));

        return $this->render('admin/users', [
            // The main table holds the accounts that have been let in; the others have lists of their own.
            'users'      => $users->approved($search, $pagination->perPage, $pagination->offset()),
            'pagination' => $pagination,
            'query'      => $search,
            'listQuery'  => self::listQuery($search, $pagination->page),
            'waiting'  => $users->withApproval(Approval::Waiting),
            'declined' => $users->withApproval(Approval::Declined),
            'newAccountsWait' => $this->app->settings()->bool(Setting::ApproveNewAccounts),
            'me'       => $admin,
            'roles'    => Role::cases(),
        ], 'Users');
    }

    /** @param array<string, string> $params */
    public function changeRole(Request $request, array $params): Response
    {
        $admin = $this->requireAdmin($request);
        $role = Role::tryFrom($request->post('role'));
        if ($role === null) {
            throw HttpException::badRequest('Choose a valid role.');
        }

        return $this->runAction($request, function () use ($admin, $params, $role): string {
            $user = $this->app->userAdminService()->changeRole($admin, self::userId($params), $role);

            return $user->displayName . ' is now ' . ($user->isAdmin() ? 'an ' : 'a ') . $user->role->label() . '.';
        });
    }

    /** @param array<string, string> $params */
    public function block(Request $request, array $params): Response
    {
        $admin = $this->requireAdmin($request);

        return $this->runAction($request, function () use ($admin, $params, $request): string {
            $user = $this->app->userAdminService()->block($admin, self::userId($params), $request->post('reason'));

            return $user->displayName . ' is blocked and can no longer sign in.';
        });
    }

    /** @param array<string, string> $params */
    public function unblock(Request $request, array $params): Response
    {
        $admin = $this->requireAdmin($request);

        return $this->runAction($request, function () use ($admin, $params): string {
            $user = $this->app->userAdminService()->unblock($admin, self::userId($params));

            return $user->displayName . ' is unblocked.';
        });
    }

    /** @param array<string, string> $params */
    public function approve(Request $request, array $params): Response
    {
        $admin = $this->requireAdmin($request);

        return $this->runAction($request, function () use ($admin, $params): string {
            $user = $this->app->userAdminService()->approve($admin, self::userId($params));

            return $user->displayName . ' is approved and can sign in now. Nothing is emailed to them.';
        });
    }

    /** @param array<string, string> $params */
    public function decline(Request $request, array $params): Response
    {
        $admin = $this->requireAdmin($request);

        return $this->runAction($request, function () use ($admin, $params): string {
            $user = $this->app->userAdminService()->decline($admin, self::userId($params));

            return $user->displayName . "'s account is declined and cannot sign in.";
        });
    }

    /** @param array<string, string> $params */
    public function close(Request $request, array $params): Response
    {
        $admin = $this->requireAdmin($request);

        return $this->runAction($request, function () use ($admin, $params, $request): string {
            if ($request->post('confirm') !== '1') {
                throw new ValidationException(['confirm' => 'Tick the box to confirm that the member asked for their account to be closed.']);
            }
            $this->app->userAdminService()->close($admin, self::userId($params));

            return 'The account is closed: its name, email address and password are deleted, and it can no longer sign in.';
        });
    }

    /**
     * Issue a temporary password and show it, once. The page is the answer
     * to the POST itself (no redirect), so the password is never put in the
     * session or in an address, and the browser is told not to keep the page.
     *
     * @param array<string, string> $params
     */
    public function temporaryPassword(Request $request, array $params): Response
    {
        $admin = $this->requireAdmin($request);
        $id = self::userId($params);

        try {
            $password = $this->app->userAdminService()->issueTemporaryPassword($admin, $id);
        } catch (ValidationException $error) {
            $this->flash()->error(implode(' ', $error->errors()));

            return $this->redirect(self::listPath($request));
        }

        return $this->render('admin/temporary-password', [
            'member'   => $this->app->users()->findById($id),
            'password' => $password,
        ], 'Temporary password')->withHeaders(['Cache-Control' => 'no-store']);
    }

    /**
     * Run one admin action, show its success message (or its problems) and
     * go back to the users list.
     *
     * @param callable(): string $action returns the success message
     */
    private function runAction(Request $request, callable $action): Response
    {
        try {
            $this->flash()->success($action());
        } catch (ValidationException $error) {
            $this->flash()->error(implode(' ', $error->errors()));
        }

        return $this->redirect(self::listPath($request));
    }

    /** The search typed above the list, up to 60 characters ('' when not searching). */
    private static function searchFrom(Request $request): string
    {
        return mb_substr(trim($request->query('q')), 0, 60);
    }

    /**
     * What to keep in an address to come back to this view of the list:
     * the search and the page, each only when it is not the default.
     *
     * @return array<string, string|int>
     */
    private static function listQuery(string $search, int $page): array
    {
        return ($search === '' ? [] : ['q' => $search]) + ($page > 1 ? ['page' => $page] : []);
    }

    /** The list's address, with the search and page an action's form was sent from. */
    private static function listPath(Request $request): string
    {
        $query = self::listQuery(self::searchFrom($request), Pagination::pageFrom($request->query('page')));

        return '/admin/users' . ($query === [] ? '' : '?' . http_build_query($query));
    }

    /** @param array<string, string> $params */
    private static function userId(array $params): int
    {
        $id = $params['id'] ?? '';
        if (!ctype_digit($id)) {
            throw HttpException::notFound('That user does not exist.');
        }

        return (int) $id;
    }
}
