<?php

declare(strict_types=1);

namespace SarrSelectReg\Core\Wiring;

use SarrSelectReg\Audit\ChangeLogReader;
use SarrSelectReg\Audit\ChangeLogRepository;
use SarrSelectReg\Backups\BackupAdminService;
use SarrSelectReg\Backups\BackupService;
use SarrSelectReg\Core\RateLimiter;
use SarrSelectReg\Settings\Setting;
use SarrSelectReg\Settings\SettingsAdminService;
use SarrSelectReg\Settings\SettingsRepository;
use SarrSelectReg\Users\AccountPreferenceService;
use SarrSelectReg\Users\AccountRetention;
use SarrSelectReg\Users\AccountService;
use SarrSelectReg\Users\MemberVisitRepository;
use SarrSelectReg\Users\MemberVisits;
use SarrSelectReg\Users\UserAdminService;

/**
 * The wiring of accounts and site administration: members' accounts and
 * the Admin's work on them, the change-log pages, backups, and the settings
 * page.
 *
 * Part of Core\App, which uses this trait; it is not used anywhere else.
 * `$this` is always the App, so these methods call its other factories
 * (db(), config(), users(), settings(), changeLog(), and those of the other
 * traits in this folder).
 */
trait AccountWiring
{
    /** The lists the change-log pages show, and who may see them; reads only. */
    public function changeLogReader(): ChangeLogReader
    {
        return new ChangeLogReader(new ChangeLogRepository($this->db()));
    }

    /**
     * Makes, lists and verifies backups of the database and the photos, for
     * tools/backup.php and any page that offers backups. It reads the
     * database file named in the settings, not the connection this App holds,
     * and refuses to make a backup while the site is on the test copy.
     */
    public function backupService(): BackupService
    {
        return new BackupService(
            (string) $this->config()->require('database.path'),
            (string) $this->config()->require('paths.photos'),
            (string) $this->config()->require('paths.backups'),
            (int) $this->config()->get('backups.keep', 14),
            (bool) $this->config()->get('app.test_copy', false)
        );
    }

    /** What an Admin does with backups from the site: who may, and the change-log entry. */
    public function backupAdminService(): BackupAdminService
    {
        return new BackupAdminService($this->backupService(), $this->changeLog());
    }

    /** What an Admin does on the settings page: who may, the checks and the change-log entries. */
    public function settingsAdminService(): SettingsAdminService
    {
        return new SettingsAdminService($this->db(), $this->settings(), new SettingsRepository($this->db()), $this->changeLog());
    }

    public function rateLimiter(): RateLimiter
    {
        return new RateLimiter($this->db(), (string) $this->config()->get('security.secret', ''));
    }

    public function accountService(): AccountService
    {
        return new AccountService(
            $this->db(),
            $this->users(),
            $this->changeLog(),
            $this->rateLimiter(),
            $this->settings()->bool(Setting::ApproveNewAccounts)
        );
    }

    /** The settings a member chooses on the My account page. */
    public function accountPreferenceService(): AccountPreferenceService
    {
        return new AccountPreferenceService($this->users(), $this->changeLog());
    }

    public function userAdminService(): UserAdminService
    {
        return new UserAdminService($this->db(), $this->users(), $this->requestCloser(), $this->changeLog());
    }

    /** How long accounts never let in are kept, and their clearing (D186). */
    public function accountRetention(): AccountRetention
    {
        return new AccountRetention($this->db(), $this->users(), $this->changeLog());
    }

    /** When each member was last on the site, for the "new" tag on photos (D182). */
    public function memberVisits(): MemberVisits
    {
        return new MemberVisits(new MemberVisitRepository($this->db()));
    }
}
