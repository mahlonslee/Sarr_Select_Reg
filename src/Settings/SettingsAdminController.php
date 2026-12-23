<?php

declare(strict_types=1);

namespace SarrSelectReg\Settings;

use SarrSelectReg\Core\Controller;
use SarrSelectReg\Core\Request;
use SarrSelectReg\Core\Response;
use SarrSelectReg\Core\ValidationException;

/**
 * Admin > Settings: the few settings an Admin can change without touching a
 * file (the list is the enum Setting).
 *
 *   /admin/settings         the form (Admins only)
 *   /admin/settings         POST: save the values typed
 *   /admin/settings/reset   POST: put the setting named in the form back to its default
 *
 * The rules live in Setting and SettingsAdminService.
 */
final class SettingsAdminController extends Controller
{
    /** @param array<string, string> $params */
    public function index(Request $request, array $params): Response
    {
        $this->requireAdmin($request);

        return $this->form([], []);
    }

    /** @param array<string, string> $params */
    public function save(Request $request, array $params): Response
    {
        $admin = $this->requireAdmin($request);
        $typed = $request->postValue('settings');
        $typed = is_array($typed) ? $typed : [];

        try {
            $changed = $this->app->settingsAdminService()->save($admin, $typed);
        } catch (ValidationException $invalid) {
            return $this->form($typed, $invalid->errors(), 422);
        }

        if ($changed === []) {
            $this->flash()->info('Nothing was changed: every value is the one already in force.');
        } else {
            $names = array_map(static fn (Setting $setting): string => $setting->label(), $changed);
            $this->flash()->success('Saved: ' . implode(', ', $names) . '. The change is in force now.');
        }

        return $this->redirect('/admin/settings');
    }

    /** @param array<string, string> $params */
    public function reset(Request $request, array $params): Response
    {
        $admin = $this->requireAdmin($request);

        try {
            $setting = $this->app->settingsAdminService()->backToDefault($admin, $request->post('setting'));
        } catch (ValidationException $refused) {
            return $this->form([], $refused->errors(), 422);
        }
        if ($setting === null) {
            $this->flash()->info('That setting was at its default already.');
        } else {
            $default = $setting->inWords($this->app->settings()->get($setting));
            $this->flash()->success("{$setting->label()} is back to its default: $default.");
        }

        return $this->redirect('/admin/settings');
    }

    /**
     * The page, with the values in force or, after a refused save, what was typed.
     *
     * @param array<string, mixed>  $typed  the typed text by setting key
     * @param array<string, string> $errors the message for each refused value, by setting key
     */
    private function form(array $typed, array $errors, int $status = 200): Response
    {
        $settings = $this->app->settings();

        $rows = [];
        foreach (Setting::cases() as $setting) {
            $text = $typed[$setting->value] ?? null;
            $rows[$setting->value] = [
                'setting'   => $setting,
                'value'     => is_string($text) ? $text : $setting->toText($settings->get($setting)),
                'default'   => $setting->inWords($settings->default($setting)),
                'isChanged' => $settings->isChanged($setting),
                'error'     => $errors[$setting->value] ?? null,
            ];
        }

        return $this->render('admin/settings', ['rows' => $rows, 'hasErrors' => $errors !== []], 'Settings', $status);
    }
}
