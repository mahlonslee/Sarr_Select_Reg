<?php

declare(strict_types=1);

namespace SarrSelectReg\Settings;

use SarrSelectReg\Audit\ChangeLog;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Users\User;

/**
 * What an Admin does on Admin > Settings: save new values, and put one
 * setting back to its default.
 *
 * Rules:
 * - Only Admins may use these actions.
 * - Every value is checked by its Setting. If one is refused nothing is
 *   saved, and each refused value has its message.
 * - A guideline for a Registered Cultivar is never below the same one for a
 *   Cultivar (Setting::notBelow()), whichever of the two is changed.
 * - Only a value that differs from the one in force is saved, and each is
 *   written to the change log with the old and the new value, under the
 *   setting's number (Setting::number()).
 * - A value saved here stays in force, whatever the config files say, until
 *   "Back to the default" removes it; that is logged too.
 * - A change takes effect at the next thing the site does. It does not go
 *   back over what was already done: a request for Registered Cultivar that
 *   has its first approval keeps it and stays open when the approval rule
 *   changes, and the rule in force when the next approval is given decides
 *   whether that approval settles it.
 */
final class SettingsAdminService
{
    /** The kind of record a setting is in the change log (Audit\LoggedKind::Setting). */
    public const ENTITY = 'setting';

    public function __construct(
        private readonly Database $db,
        private readonly Settings $settings,
        private readonly SettingsRepository $rows,
        private readonly ChangeLog $changeLog
    ) {
    }

    /**
     * Save the values typed into the form.
     *
     * @param array<string, mixed> $typed the typed text by setting key; a setting that was not sent is left as it is
     * @return list<Setting> the settings whose value changed
     * @throws ValidationException with a message for each refused value, by setting key; nothing is saved
     */
    public function save(User $actor, array $typed): array
    {
        self::guardAdmin($actor);

        $values = [];
        $errors = [];
        foreach (Setting::cases() as $setting) {
            if (!array_key_exists($setting->value, $typed)) {
                continue;
            }
            try {
                $text = $typed[$setting->value];
                $values[$setting->value] = $setting->read(is_string($text) ? $text : '');
            } catch (InvalidSetting $refusal) {
                $errors[$setting->value] = $refusal->getMessage();
            }
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $changed = $this->db->transaction(function () use ($actor, $values): array {
            // Read inside the transaction, so two Admins saving at once are logged in the order they were saved.
            $this->settings->forget();
            $this->guardGuidelines($values);
            $changed = [];
            foreach ($values as $key => $new) {
                $setting = Setting::from($key);
                $old = $this->settings->get($setting);
                if ($new === $old) {
                    continue;
                }
                $this->rows->save($key, $setting->toText($new));
                $this->log($actor, 'edit', $setting, $old, $new);
                $changed[] = $setting;
            }

            return $changed;
        });
        $this->settings->forget();

        return $changed;
    }

    /**
     * Put one setting back to its default: the value in the config files.
     *
     * @return Setting|null the setting, or null when it was at its default already and nothing changed
     * @throws HttpException       when the key is not a setting of the page
     * @throws ValidationException when the default would break the rule between two guidelines; nothing is changed
     */
    public function backToDefault(User $actor, string $key): ?Setting
    {
        self::guardAdmin($actor);
        $setting = Setting::tryFrom($key) ?? throw HttpException::notFound('There is no such setting.');

        $wasChanged = $this->db->transaction(function () use ($actor, $setting): bool {
            $this->settings->forget();
            if (!$this->settings->isChanged($setting)) {
                return false;
            }
            $this->guardGuidelines([$setting->value => $this->settings->default($setting)]);
            $old = $this->settings->get($setting);
            $this->rows->delete($setting->value);
            $this->log($actor, 'reset', $setting, $old, $this->settings->default($setting), 'Back to the default.');

            return true;
        });
        $this->settings->forget();

        return $wasChanged ? $setting : null;
    }

    /**
     * Refuse values that would leave a Registered Cultivar needing less than
     * a Cultivar. A pair neither of whose values changes is let through: the
     * config files may hold such a pair, and it must not stop an Admin from
     * saving another setting.
     *
     * @param array<string, int|bool|string> $new the values about to be saved, by setting key
     * @throws ValidationException with the message at the guideline being changed
     */
    private function guardGuidelines(array $new): void
    {
        $errors = [];
        foreach (Setting::cases() as $registered) {
            $cultivar = $registered->notBelow();
            if ($cultivar === null) {
                continue;
            }
            $before = [$this->settings->int($registered), $this->settings->int($cultivar)];
            $after = [(int) ($new[$registered->value] ?? $before[0]), (int) ($new[$cultivar->value] ?? $before[1])];
            if ($after === $before || $after[0] >= $after[1]) {
                continue;
            }
            if (isset($new[$registered->value])) {
                $errors[$registered->value] = "This cannot be lower than the same guideline for a Cultivar, which is {$after[1]}.";
            } else {
                $errors[$cultivar->value] = "This cannot be higher than the same guideline for a Registered Cultivar, which is {$after[0]}.";
            }
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
    }

    private function log(User $actor, string $action, Setting $setting, int|bool|string $old, int|bool|string $new, ?string $note = null): void
    {
        $this->changeLog->record(
            $actor->id,
            $action,
            self::ENTITY,
            $setting->number(),
            $setting->value,
            $setting->inWords($old),
            $setting->inWords($new),
            $note
        );
    }

    private static function guardAdmin(User $actor): void
    {
        if (!$actor->isAdmin()) {
            throw HttpException::forbidden('Only Admins can change the settings.');
        }
    }
}
