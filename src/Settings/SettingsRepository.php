<?php

declare(strict_types=1);

namespace SarrSelectReg\Settings;

use SarrSelectReg\Core\Clock;
use SarrSelectReg\Core\Database;

/**
 * SQL for the table `settings`: one row for each setting an Admin has
 * changed on the settings page, by its key. A setting left at its default
 * has no row.
 *
 * Only Settings (reading) and SettingsAdminService (writing) use this class;
 * nothing else touches the table.
 */
final class SettingsRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /**
     * Every stored value, by setting key.
     *
     * @return array<string, string>
     */
    public function all(): array
    {
        $values = [];
        foreach ($this->db->fetchAll('SELECT setting_key, value FROM settings WHERE value IS NOT NULL') as $row) {
            $values[(string) $row['setting_key']] = (string) $row['value'];
        }

        return $values;
    }

    /** Store a value, replacing the one already there. */
    public function save(string $key, string $value): void
    {
        $this->db->run(
            'INSERT INTO settings (setting_key, value, updated_at) VALUES (?, ?, ?)
             ON CONFLICT (setting_key) DO UPDATE SET value = excluded.value, updated_at = excluded.updated_at',
            [$key, $value, Clock::now()]
        );
    }

    /** Remove a stored value, so the setting is read from the config files again. */
    public function delete(string $key): void
    {
        $this->db->run('DELETE FROM settings WHERE setting_key = ?', [$key]);
    }
}
