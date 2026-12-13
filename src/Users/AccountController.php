<?php

declare(strict_types=1);

namespace SarrSelectReg\Users;

use SarrSelectReg\Core\Controller;
use SarrSelectReg\Core\LocalTime;
use SarrSelectReg\Core\Request;
use SarrSelectReg\Core\Response;
use SarrSelectReg\Core\ValidationException;

/**
 * Pages for a person's own account: sign in, sign out, register, and the
 * "My account" page (profile, time zone and password).
 *
 *   /sign-in            sign-in form; POST signs in
 *   /sign-out           POST only
 *   /register           registration form; POST creates the account
 *   /register/received  what a new member sees when the account must wait for an Admin's approval
 *   /account            My account (signed-in people)
 *   /account/profile    POST: save name and growing details
 *   /account/time-zone  POST: choose the time zone times are shown in
 *   /account/password   POST: change the password
 *   /account/photos     POST: whether the watermark box starts ticked
 *   /account/growers-listing  POST: "List me on the Growers page"
 *   /account/new-password  choose a new password after signing in with a
 *                          temporary one an Admin issued; POST saves it
 *
 * When a form has problems it is shown again (status 422) with the typed
 * values and a message next to each field. When it succeeds the browser is
 * redirected, so reloading never submits it twice.
 */
final class AccountController extends Controller
{
    /** Name of a hidden field real people leave empty; spam robots fill it in. */
    private const HONEYPOT_FIELD = 'website';

    /** The page for choosing a new password after signing in with a temporary one. */
    public const NEW_PASSWORD_PATH = '/account/new-password';

    /** Signing out stays possible while a new password is still to be chosen. */
    public const SIGN_OUT_PATH = '/sign-out';

    /** Where a new member is sent when the account must wait for an Admin's approval. */
    public const REGISTRATION_RECEIVED_PATH = '/register/received';

    /** @param array<string, string> $params */
    public function signInForm(Request $request, array $params): Response
    {
        if ($this->currentUser() !== null) {
            return $this->redirect('/account');
        }

        return $this->showSignIn($request, [], '');
    }

    /** @param array<string, string> $params */
    public function signIn(Request $request, array $params): Response
    {
        try {
            $user = $this->app->accountService()->signIn(
                $request->post('email'),
                $request->post('password'),
                $request->clientIp()
            );
        } catch (ValidationException $error) {
            return $this->showSignIn($request, $error->errors(), $request->post('email'));
        }

        $this->app->auth()->signIn($user);

        // A temporary password only opens the page for choosing a new one (D146).
        if ($user->mustChangePassword) {
            return $this->redirect(self::NEW_PASSWORD_PATH);
        }

        $this->flash()->success('Welcome back, ' . $user->displayName . '.');

        return $this->redirect($request->safeNextPath('/'));
    }

    /** @param array<string, string> $params */
    public function signOut(Request $request, array $params): Response
    {
        $this->app->auth()->signOut();
        $this->flash()->success('You are signed out.');

        return $this->redirect('/');
    }

    /** @param array<string, string> $params */
    public function registerForm(Request $request, array $params): Response
    {
        if ($this->currentUser() !== null) {
            return $this->redirect('/account');
        }

        return $this->showRegister([], ['display_name' => '', 'email' => '']);
    }

    /** @param array<string, string> $params */
    public function register(Request $request, array $params): Response
    {
        $old = ['display_name' => $request->post('display_name'), 'email' => $request->post('email')];

        if ($request->post(self::HONEYPOT_FIELD) !== '') {
            return $this->showRegister(['form' => 'The account could not be created. Please try again.'], $old);
        }

        try {
            $user = $this->app->accountService()->register(
                $old['display_name'],
                $old['email'],
                $request->post('password'),
                $request->post('password_confirm'),
                $request->clientIp()
            );
        } catch (ValidationException $error) {
            return $this->showRegister($error->errors(), $old);
        }

        // The account waits for an Admin's approval (D148): it is not signed in.
        if (!$user->isApproved()) {
            return $this->redirect(self::REGISTRATION_RECEIVED_PATH);
        }

        $this->app->auth()->signIn($user);
        $this->flash()->success('Welcome, ' . $user->displayName . '. Your account is ready.');

        return $this->redirect('/account');
    }

    /**
     * "Thank you, an Admin will look at your request": shown after registering
     * while new accounts wait for approval. It names nobody, so it is safe at
     * a plain address that anyone can open or reload.
     *
     * @param array<string, string> $params
     */
    public function registrationReceived(Request $request, array $params): Response
    {
        if ($this->currentUser() !== null) {
            return $this->redirect('/account');
        }

        return $this->render('users/registration-received', [], 'Your account is waiting for approval');
    }

    /** @param array<string, string> $params */
    public function account(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);

        return $this->showAccount($user, [], self::profileValues($user));
    }

    /** @param array<string, string> $params */
    public function updateProfile(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $values = [
            'display_name'  => $request->post('display_name'),
            'email'         => $request->post('email'),
            'location'      => $request->post('location'),
            'show_location' => $request->checked('show_location'),
            'growing_zone'  => $request->post('growing_zone'),
        ];

        try {
            $this->app->accountService()->updateProfile(
                $user,
                $values['display_name'],
                $values['email'],
                $values['location'],
                $values['show_location'],
                $values['growing_zone'],
                $request->post('current_password')
            );
        } catch (ValidationException $error) {
            return $this->showAccount($user, $error->errors(), $values);
        }

        $this->flash()->success('Your profile is saved.');

        return $this->redirect('/account');
    }

    /** @param array<string, string> $params */
    public function updateTimeZone(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);

        try {
            $changed = $this->app->accountPreferenceService()->setTimeZone($user, $request->post('time_zone'));
        } catch (ValidationException $error) {
            return $this->showAccount($user, $error->errors(), self::profileValues($user));
        }

        $this->flash()->success($changed ? 'Your time zone is saved.' : 'No changes to save.');

        return $this->redirect('/account');
    }

    /** @param array<string, string> $params */
    public function updatePhotoDefaults(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $changed = $this->app->accountPreferenceService()->setWatermarkDefault($user, $request->checked('watermark_photos'));

        $this->flash()->success($changed ? 'Your photo setting is saved.' : 'No changes to save.');

        return $this->redirect('/account');
    }

    /** @param array<string, string> $params */
    public function updateGrowersListing(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $changed = $this->app->accountPreferenceService()->setGrowersListing($user, $request->checked('list_on_growers'));

        $this->flash()->success($changed ? 'Your Growers page setting is saved.' : 'No changes to save.');

        return $this->redirect('/account');
    }

    /** @param array<string, string> $params */
    public function changePassword(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);

        try {
            $saved = $this->app->accountService()->changePassword(
                $user,
                $request->post('current_password'),
                $request->post('new_password'),
                $request->post('new_password_confirm')
            );
        } catch (ValidationException $error) {
            // Prefix the keys so these messages appear on the password form, not the profile form.
            $errors = [];
            foreach ($error->errors() as $field => $message) {
                $errors['password_form_' . $field] = $message;
            }

            return $this->showAccount($user, $errors, self::profileValues($user));
        }

        // Other browsers are signed out by the change; this one stays signed in.
        $this->app->auth()->signIn($saved);
        $this->flash()->success('Your password is changed. Any other browser signed in to your account is now signed out.');

        return $this->redirect('/account');
    }

    /**
     * "Choose a new password": the only page a member holding a temporary
     * password can use (App::handle() sends every other request here).
     *
     * @param array<string, string> $params
     */
    public function newPasswordForm(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        if (!$user->mustChangePassword) {
            return $this->redirect('/account');
        }

        return $this->showNewPassword([]);
    }

    /** @param array<string, string> $params */
    public function chooseNewPassword(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        if (!$user->mustChangePassword) {
            return $this->redirect('/account');
        }

        try {
            $saved = $this->app->accountService()->chooseNewPassword(
                $user,
                $request->post('new_password'),
                $request->post('new_password_confirm')
            );
        } catch (ValidationException $error) {
            return $this->showNewPassword($error->errors());
        }

        // Other browsers are signed out by the change; this one stays signed in.
        $this->app->auth()->signIn($saved);
        $this->flash()->success('Your new password is saved. Use it the next time you sign in.');

        return $this->redirect('/');
    }

    /** @param array<string, string> $errors */
    private function showNewPassword(array $errors): Response
    {
        return $this->render('users/new-password', [
            'errors'            => $errors,
            'minPasswordLength' => AccountService::MIN_PASSWORD_LENGTH,
        ], 'Choose a new password', $errors === [] ? 200 : 422);
    }

    /** @param array<string, string> $errors */
    private function showSignIn(Request $request, array $errors, string $email): Response
    {
        return $this->render('users/sign-in', [
            'errors' => $errors,
            'email'  => $email,
            'next'   => $request->safeNextPath('/'),
        ], 'Sign in', $errors === [] ? 200 : 422);
    }

    /**
     * @param array<string, string> $errors
     * @param array<string, string> $old
     */
    private function showRegister(array $errors, array $old): Response
    {
        return $this->render('users/register', [
            'errors'            => $errors,
            'old'               => $old,
            'honeypotField'     => self::HONEYPOT_FIELD,
            'needsApproval'     => $this->app->accountService()->newAccountsWait(),
            'minPasswordLength' => AccountService::MIN_PASSWORD_LENGTH,
        ], 'Create an account', $errors === [] ? 200 : 422);
    }

    /**
     * @param array<string, string> $errors
     * @param array<string, mixed>  $values profile values to show in the form
     */
    private function showAccount(User $user, array $errors, array $values): Response
    {
        return $this->render('users/account', [
            'user'              => $user,
            'errors'            => $errors,
            'values'            => $values,
            'minPasswordLength' => AccountService::MIN_PASSWORD_LENGTH,
            'zonesByRegion'     => LocalTime::zonesByRegion(),
            'siteTimeZone'      => (string) $this->app->config()->get('app.display_timezone', 'UTC'),
            // D161 point 3: a link to their own Growers page, when they are on the list.
            'onGrowersList'     => $this->app->growerReader()->isListed($user->id),
        ], 'My account', $errors === [] ? 200 : 422);
    }

    /** @return array<string, mixed> */
    private static function profileValues(User $user): array
    {
        return [
            'display_name'  => $user->displayName,
            'email'         => $user->email,
            'location'      => (string) $user->location,
            'show_location' => $user->showLocation,
            'growing_zone'  => (string) $user->growingZone,
        ];
    }
}
