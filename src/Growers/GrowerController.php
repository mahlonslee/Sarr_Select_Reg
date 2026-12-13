<?php

declare(strict_types=1);

namespace SarrSelectReg\Growers;

use SarrSelectReg\Core\Controller;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\PageMeta;
use SarrSelectReg\Core\Pagination;
use SarrSelectReg\Core\Request;
use SarrSelectReg\Core\Response;
use SarrSelectReg\Core\ShowMore;

/**
 * The Growers pages, open to everyone (DECISIONS D149 choice 7).
 *
 *   /growers            the list of members with something public under their
 *                       name, a page at a time, with a search by name, sorted
 *                       by clicking its column headings (D178)
 *   /growers/<number>   one listed member's own page: what they show of
 *                       themselves, and the public things under their name
 *
 * Who is listed and what the pages show is decided in GrowerReader.
 */
final class GrowerController extends Controller
{
    /** @param array<string, string> $params */
    public function index(Request $request, array $params): Response
    {
        $search = trim($request->query('q'));
        // The order chosen by clicking the column headings (D178); by name without one.
        $sort = GrowerListOrder::from($request->query('sort'));
        $found = $this->app->growerReader()->listed($search, Pagination::pageFrom($request->query('page')), $sort);

        return $this->render('growers/index', [
            'growers'    => $found['rows'],
            'pagination' => $found['pagination'],
            'query'      => $search,
            'sort'       => $sort,
        ], 'Growers', 200, PageMeta::open(
            'The growers who share crosses, plants, grow reports and photos of Sarracenia on the registry.'
        ));
    }

    /**
     * A grower's own page. "Not found" for anyone who is not on the Growers
     * list, with the same words whatever the reason, so the page never says
     * whether an account exists, is blocked or has left the list.
     *
     * @param array<string, string> $params
     */
    public function show(Request $request, array $params): Response
    {
        $number = $params['number'] ?? '';
        // Plain digits only, so one member has one address ("/growers/007" is not a second one).
        $grower = preg_match('/\A[1-9][0-9]{0,8}\z/', $number) === 1
            ? $this->app->growerReader()->find((int) $number)
            : null;
        if ($grower === null) {
            throw HttpException::notFound('There is no grower page at this address.');
        }

        $user = $this->currentUser();
        $reader = $this->app->growerReader();
        $photoReader = $this->app->photoReader();

        // The long sections show their first rows, and more when asked in the address (?photos=2).
        $batches = static fn (string $section): int => ShowMore::batchesFrom($request->query($section));
        $records = $reader->recordsAdded($grower, $batches('records'));
        $plants = $reader->plantsHeld($grower, $batches('plants'));
        // Each section's total was counted once when the member was found: a second count of a
        // member's photos costs as much as listing them (speed check of 2026-12-08). The reports
        // and photos totals include those about ended holdings, which are listed but not counted
        // in the member's numbers (D161 point 8).
        $reports = $this->app->reportReader()->latestUnderNameOf($user, $grower->id, $grower->reportsListed, $batches('reports'));
        $photos = $this->app->photoSectionReader()->topUnderNameOf($user, $grower->id, $grower->photosListed, $batches('photos'));

        return $this->render('growers/show', [
            'grower'      => $grower,
            'records'     => $records['items'],
            'moreRecords' => $records['more'],
            'plants'      => $plants['items'],
            'morePlants'  => $plants['more'],
            'reports'     => $photoReader->withReportPhotos($user, $reports['items']),
            'moreReports' => $reports['more'],
            'photos'      => $photos['items'],
            'morePhotos'  => $photos['more'],
            // Inside the reports, the grower, Moderators and Admins also see private photos and details,
            // marked "private" (P9 review, finding 1, kept by the owner); the page's line says so to them.
            'isOwnPage'   => $user !== null && $user->id === $grower->id,
            'seesPrivate' => $user !== null && ($user->id === $grower->id || $user->canModerate()),
            // What every "Show more" link on the page starts from: its address, with the other sections as they are.
            'moreLink'    => [
                'path'  => $grower->path(),
                'query' => ShowMore::query($records['more'], $plants['more'], $reports['more'], $photos['more']),
            ],
            // A listed grower's name is public (GrowerReader::find() gives nobody else), so it may be in a preview.
        ], $grower->displayName, 200, PageMeta::open(
            "The crosses, plants, grow reports and photos of Sarracenia that {$grower->displayName} shares on the registry."
        ));
    }
}
