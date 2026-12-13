<?php

declare(strict_types=1);

namespace SarrSelectReg\Admin;

use SarrSelectReg\Core\Controller;
use SarrSelectReg\Core\Request;
use SarrSelectReg\Core\Response;
use SarrSelectReg\Settings\Setting;

/**
 * Admin home (/admin): links to every admin page.
 * The pages themselves live with their own part of the site
 * (Users\UserAdminController, Fields\FieldAdminController,
 * Audit\ChangeLogController, Backups\BackupAdminController,
 * Settings\SettingsAdminController, ...).
 */
final class AdminController extends Controller
{
    /** @param array<string, string> $params */
    public function index(Request $request, array $params): Response
    {
        $admin = $this->requireAdmin($request);

        $backups = $this->app->backupAdminService()->all($admin);
        $settings = $this->app->settings();

        return $this->render('admin/index', [
            'userCount'  => count($this->app->users()->all()),
            'waitingCount' => $this->app->users()->countWaiting(),
            'fieldCount' => array_sum($this->app->fieldRepository()->activeCountsByRecordType()),
            'listCount'  => count($this->app->optionListRepository()->allLists()),
            'logCount'   => $this->app->changeLogReader()->total(),
            'backupCount'        => count($backups),
            'lastBackup'         => $backups === [] ? null : $backups[0]->madeAt(),
            'lastBackupVerified' => $backups !== [] && $backups[0]->isVerified(),
            'settingsChanged'    => count(array_filter(Setting::cases(), $settings->isChanged(...))),
            // The Privacy page still has the placeholder words for reaching an Admin (R3-6).
            'adminContactUnset'  => !$settings->isChanged(Setting::AdminContact),
        ], 'Admin');
    }
}
