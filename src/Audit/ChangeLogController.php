<?php

declare(strict_types=1);

namespace SarrSelectReg\Audit;

use SarrSelectReg\Core\Controller;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\Pagination;
use SarrSelectReg\Core\Request;
use SarrSelectReg\Core\Response;

/**
 * The change-log pages: the whole log (/admin/change-log, Admins) and the
 * history of one record (/history/{kind}/{id}, Moderators and Admins).
 */
final class ChangeLogController extends Controller
{
    /** @param array<string, string> $params */
    public function index(Request $request, array $params): Response
    {
        $viewer = $this->requireAdmin($request);

        $filter = ChangeLogFilter::fromQuery([
            'member' => $request->query('member'),
            'kind'   => $request->query('kind'),
            'action' => $request->query('action'),
            'from'   => $request->query('from'),
            'to'     => $request->query('to'),
        ], $this->app->localTime());
        $reader = $this->app->changeLogReader();
        $found = $reader->page($filter, Pagination::pageFrom($request->query('page')), $viewer);

        return $this->render('audit/change-log', [
            'entries'    => $found['entries'],
            'pagination' => $found['pagination'],
            'filter'     => $filter,
            'members'    => $this->app->users()->all(),
            'kinds'      => LoggedKind::cases(),
            'actions'    => $reader->actions(),
        ], 'Change log');
    }

    /** @param array<string, string> $params */
    public function history(Request $request, array $params): Response
    {
        $viewer = $this->requireUser($request);
        $reader = $this->app->changeLogReader();

        $kind = LoggedKind::fromSlug($params['kind'])
            ?? throw HttpException::notFound('There is no history page for that kind of record.');
        if (!$reader->canSeeHistory($viewer, $kind)) {
            throw HttpException::forbidden(
                $kind->isAdminOnly()
                    ? 'Only Admins can read the history of this kind of record.'
                    : 'Only Moderators and Admins can read the history of a record.'
            );
        }
        // Up to ten digits: a backup's number is the time in its name, in seconds.
        if (preg_match('/\A[1-9]\d{0,9}\z/', $params['id']) !== 1) {
            throw HttpException::notFound('There is no record with that number.');
        }
        $entityId = (int) $params['id'];

        $found = $reader->historyOf($kind, $entityId, Pagination::pageFrom($request->query('page')), $viewer);
        // The name comes with the entries; a record nothing was ever logged
        // about is named by its kind and number.
        $name = $found['entries'][0]->recordName ?? $kind->nameOf($entityId);

        return $this->render('audit/history', [
            'entries'     => $found['entries'],
            'pagination'  => $found['pagination'],
            'kindLabel'   => $kind->label(),
            'recordName'  => $name,
            'recordPath'  => $found['entries'] === [] ? null : $found['entries'][0]->recordPath,
            'historyPath' => $kind->historyPathOf($entityId),
            'canBrowse'   => $reader->canBrowse($viewer),
        ], 'History of ' . $name);
    }
}
