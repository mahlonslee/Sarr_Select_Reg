<?php

declare(strict_types=1);

namespace SarrSelectReg\Settings;

use SarrSelectReg\Core\Config;

/**
 * The value of each setting an Admin can change on Admin > Settings
 * (the list is the enum Setting). Reached as App::settings().
 *
 * A value comes from three places, the later winning:
 *   1. config/config.php
 *   2. config/config.local.php (and the test copy's file while it is in use)
 *   3. the table `settings`, which holds what an Admin saved on the page
 *
 * The first two together are the setting's default: what "Back to the
 * default" returns to. Code that needs one of these settings asks here and
 * never reads the config for it, or a change made on the page would not
 * reach it (tests/Settings/SettingsTest.php checks src/ and templates/).
 *
 * The table is read once, the first time a value is asked for. A stored
 * value the setting would not accept (a row changed by hand) is ignored and
 * the default is used.
 */
final class Settings
{
    /** @var array<string, string>|null what the table holds, by key; null until first asked */
    private ?array $stored = null;

    public function __construct(
        private readonly Config $config,
        private readonly SettingsRepository $rows
    ) {
    }

    /** The value in force: what an Admin saved on the page, else the default. */
    public function get(Setting $setting): int|bool|string
    {
        return $this->saved($setting) ?? $this->default($setting);
    }

    /** The value of a whole-number setting. */
    public function int(Setting $setting): int
    {
        return (int) $this->get($setting);
    }

    /** The value of a yes-or-no setting. */
    public function bool(Setting $setting): bool
    {
        return (bool) $this->get($setting);
    }

    /** The value of a text setting. */
    public function string(Setting $setting): string
    {
        return (string) $this->get($setting);
    }

    /** The value the config files give: what the setting has when no Admin has changed it. */
    public function default(Setting $setting): int|bool|string
    {
        return $setting->fromConfig($this->config->get($setting->value));
    }

    /** Has an Admin saved a value for it on the page? Then "Back to the default" has something to undo. */
    public function isChanged(Setting $setting): bool
    {
        return $this->saved($setting) !== null;
    }

    /** Read the table again at the next question. Called after a value is saved or removed. */
    public function forget(): void
    {
        $this->stored = null;
    }

    /** The value saved on the page, or null when there is none or it is not one the setting allows. */
    private function saved(Setting $setting): int|bool|string|null
    {
        $this->stored ??= $this->rows->all();
        if (!isset($this->stored[$setting->value])) {
            return null;
        }

        try {
            return $setting->read($this->stored[$setting->value]);
        } catch (InvalidSetting) {
            return null;
        }
    }
}
