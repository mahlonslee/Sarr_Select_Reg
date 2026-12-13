<?php

declare(strict_types=1);

namespace SarrSelectReg\Growers;

use SarrSelectReg\Collections\GrowerCopy;
use SarrSelectReg\Collections\GrowerCopyRepository;
use SarrSelectReg\Core\Pagination;
use SarrSelectReg\Core\ShowMore;
use SarrSelectReg\Core\SortOrder;

/**
 * What the Growers list and a grower's own page show (DECISIONS D149 choices
 * 4 to 7, D151, D153).
 *
 * Which records, reports and photos are listed is the same for every visitor,
 * signed in or not: only what the records' own pages already show to everyone.
 * One difference (P9 review, finding 1; the owner kept it on 2026-12-10): inside
 * a public report on a grower's page, the grower, Moderators and Admins also see
 * its private photos and private details, marked "private", as on the record's
 * own page; the page says so to them (GrowerController::show()). Who is listed and
 * what is counted is decided in GrowerRepository; what of a member's profile
 * is shown, in GrowerListing.
 *
 * A grower's page has four sections, each listing what one of the member's
 * numbers counts: the records they added and the plants they hold (here),
 * their reports (ReportReader::latestUnderNameOf()) and their photos
 * (PhotoSectionReader::topUnderNameOf()). Each shows its first rows and a "Show
 * more" (D128).
 */
final class GrowerReader
{
    /** How many members one page of the list holds. */
    public const PER_PAGE = 50;

    /** How many records "Records added" shows at first, and adds with each "Show more". */
    public const RECORDS_SHOWN = 10;

    /** The same for "Plants held". */
    public const HOLDINGS_SHOWN = 20;

    public function __construct(
        private readonly GrowerRepository $growers,
        private readonly GrowerCopyRepository $copies
    ) {
    }

    /**
     * One listed member, for their own page; null for anyone who is not on
     * the Growers list, whatever the reason. The page answers "not found" for
     * all of those alike, so it never says whether an account exists.
     */
    public function find(int $id): ?GrowerListing
    {
        $row = $this->growers->find($id);

        return $row === null ? null : GrowerListing::fromRow($row);
    }

    /**
     * The newest records the member added. The section's total is the
     * member's own "records" number, which is counted from the same SQL.
     *
     * @param int $batches how many batches to show (ShowMore::batchesFrom())
     * @return array{items: list<AddedRecord>, more: ShowMore}
     */
    public function recordsAdded(GrowerListing $grower, int $batches = 1): array
    {
        $more = new ShowMore('records', self::RECORDS_SHOWN, $batches, $grower->records);

        return [
            'items' => array_map([AddedRecord::class, 'fromRow'], $this->growers->addedBy($grower->id, $more->limit())),
            'more'  => $more,
        ];
    }

    /**
     * The plants the member holds now with their name shown (D40), by plant
     * ID. A holding that hides its name is not among them, nor counted.
     *
     * @return array{items: list<GrowerCopy>, more: ShowMore}
     */
    public function plantsHeld(GrowerListing $grower, int $batches = 1): array
    {
        $more = new ShowMore('plants', self::HOLDINGS_SHOWN, $batches, $grower->holdings);

        return [
            'items' => $this->copies->heldUnderNameOf($grower->id, $more->limit()),
            'more'  => $more,
        ];
    }

    /** Is this member on the Growers list, so that they have a page? (My account's link, D161 point 3) */
    public function isListed(int $id): bool
    {
        return $this->growers->isListed($id);
    }

    /**
     * One page of the listed members, by name unless another order is given.
     *
     * @param string         $search        part of a display name; '' lists everyone
     * @param int            $requestedPage a page past the end gives the last page
     * @param SortOrder|null $sort          the order (GrowerListOrder::from(), D178); null for by name
     * @return array{rows: list<GrowerListing>, pagination: Pagination}
     */
    public function listed(string $search, int $requestedPage, ?SortOrder $sort = null): array
    {
        $search = trim($search);
        $pagination = new Pagination($requestedPage, self::PER_PAGE, $this->growers->countListed($search));

        return [
            'rows'       => array_map(
                [GrowerListing::class, 'fromRow'],
                $this->growers->listed($search, $pagination->perPage, $pagination->offset(), $sort ?? GrowerListOrder::from(''))
            ),
            'pagination' => $pagination,
        ];
    }
}
