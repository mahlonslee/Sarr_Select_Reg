<?php

declare(strict_types=1);

namespace SarrSelectReg\Audit;

use SarrSelectReg\Core\Pagination;
use SarrSelectReg\Users\User;

/**
 * What the change-log pages show, and who may see them. Reads only;
 * Audit\ChangeLog is the writer.
 *
 * The whole log is for Admins. The history of one record is for Moderators
 * and Admins, except the kinds LoggedKind::isAdminOnly() names (D141); that
 * rule is LoggedKind::historyIsOpenTo(), which the "History" link asks too.
 *
 * A draft is read by its author only (D58), here as well: an entry about one
 * is listed, but its old and new values are left out for any other viewer.
 */
final class ChangeLogReader
{
    /** Entries on one page of either list. */
    public const PER_PAGE = 50;

    public function __construct(private readonly ChangeLogRepository $entries)
    {
    }

    /** May this person open the whole change log? */
    public function canBrowse(?User $viewer): bool
    {
        return $viewer !== null && $viewer->isAdmin();
    }

    /** May this person read the history of a record of this kind? */
    public function canSeeHistory(?User $viewer, LoggedKind $kind): bool
    {
        return $kind->historyIsOpenTo($viewer);
    }

    /**
     * One page of the entries that match, newest first.
     *
     * @param User|null $viewer who reads them; without one, no draft's values are shown
     * @return array{entries: list<ChangeLogEntry>, pagination: Pagination}
     */
    public function page(ChangeLogFilter $filter, int $requestedPage, ?User $viewer = null): array
    {
        $pagination = new Pagination($requestedPage, self::PER_PAGE, $this->entries->count($filter));

        return [
            'entries'    => array_map(
                static fn (array $row): ChangeLogEntry => ChangeLogEntry::fromRow($row, $viewer?->id),
                $this->entries->find($filter, $pagination->perPage, $pagination->offset())
            ),
            'pagination' => $pagination,
        ];
    }

    /**
     * One page of the changes to one record, newest first.
     *
     * @param User|null $viewer as for page()
     * @return array{entries: list<ChangeLogEntry>, pagination: Pagination}
     */
    public function historyOf(LoggedKind $kind, int $entityId, int $requestedPage, ?User $viewer = null): array
    {
        return $this->page(ChangeLogFilter::ofRecord($kind, $entityId), $requestedPage, $viewer);
    }

    /** How many entries the log holds. */
    public function total(): int
    {
        return $this->entries->count(ChangeLogFilter::none());
    }

    /**
     * The actions to offer in the filter: every one logged so far.
     *
     * @return list<string>
     */
    public function actions(): array
    {
        return $this->entries->actions();
    }
}
