<?php

declare(strict_types=1);

namespace SarrSelectReg\Backups;

use SarrSelectReg\Core\Controller;
use SarrSelectReg\Core\Request;
use SarrSelectReg\Core\Response;

/**
 * Admin > Backups: the backups of the database and the photos.
 *
 *   /admin/backups          the list (Admins only)
 *   /admin/backups          POST: make a backup now
 *   /admin/backups/verify   POST: verify the backup named in the form
 *
 * There is no address that downloads, deletes or restores a backup. The
 * rules live in BackupService and BackupAdminService.
 */
final class BackupAdminController extends Controller
{
    /**
     * How long "Back up now" may run. Copying and checking many photos can
     * take minutes, and PHP's usual limit for a page is 30 seconds. A host
     * can still cut a long request short with a limit of its own; the page
     * says to use tools/backup.php there.
     */
    public const MAKE_SECONDS = 600;

    /** @param array<string, string> $params */
    public function index(Request $request, array $params): Response
    {
        $admin = $this->requireAdmin($request);
        $backups = $this->app->backupService();

        return $this->render('admin/backups', [
            'backups'     => $this->app->backupAdminService()->all($admin),
            'unfinished'  => $backups->unfinished(),
            'folder'      => $backups->folder(),
            'keep'        => $backups->keep(),
            'onTestCopy'  => !$backups->backsUpRealData(),
            'makeMinutes' => intdiv(self::MAKE_SECONDS, 60),
        ], 'Backups');
    }

    /** @param array<string, string> $params */
    public function make(Request $request, array $params): Response
    {
        $admin = $this->requireAdmin($request);

        try {
            $run = self::withTimeLimit(
                self::MAKE_SECONDS,
                fn (): BackupRun => $this->app->backupAdminService()->make($admin)
            );
            $name = $run->backup->name;
            if ($run->backup->isVerified()) {
                $this->flash()->success("Backup $name was made and verified. " . BackupAdminService::describe($run));
            } else {
                $this->flash()->error(
                    "Backup $name was made but did NOT verify, so do not rely on it. What was found is listed with it below. "
                    . 'No older backup was removed.'
                );
            }
        } catch (BackupException $refusal) {
            $this->flash()->error($refusal->getMessage());
        }

        return $this->redirect('/admin/backups');
    }

    /** @param array<string, string> $params */
    public function verify(Request $request, array $params): Response
    {
        $admin = $this->requireAdmin($request);

        try {
            $backup = self::withTimeLimit(
                self::MAKE_SECONDS,
                fn (): Backup => $this->app->backupAdminService()->verify($admin, $request->post('name'))
            );
            if ($backup->isVerified()) {
                $this->flash()->success(
                    "Backup {$backup->name} verified: every file matches its list and the database copy is sound."
                );
            } else {
                $this->flash()->error(
                    "Backup {$backup->name} did NOT verify, so do not rely on it. What was found is listed with it below."
                );
            }
        } catch (BackupException $refusal) {
            $this->flash()->error($refusal->getMessage());
        }

        return $this->redirect('/admin/backups');
    }

    /**
     * Run $work with PHP's time limit for this request set to $seconds, and
     * let it finish even if the browser is closed meanwhile, so a backup is
     * not left half made. Both are put back afterwards.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    private static function withTimeLimit(int $seconds, callable $work): mixed
    {
        // A host may have switched set_time_limit() off; its own limit then stands.
        $canSet = function_exists('set_time_limit');
        $limitBefore = (int) ini_get('max_execution_time');
        $abortBefore = ignore_user_abort(true);
        if ($canSet) {
            set_time_limit($seconds);
        }

        try {
            return $work();
        } finally {
            if ($canSet) {
                set_time_limit($limitBefore);
            }
            ignore_user_abort((bool) $abortBefore);
        }
    }
}
