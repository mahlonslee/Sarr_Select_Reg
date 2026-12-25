<?php

declare(strict_types=1);

namespace SarrSelectReg\Pages;

use SarrSelectReg\Core\Controller;
use SarrSelectReg\Core\PageMeta;
use SarrSelectReg\Core\Request;
use SarrSelectReg\Core\Response;
use SarrSelectReg\Core\ShowMore;
use SarrSelectReg\Crosses\Growout;
use SarrSelectReg\GrowerSheets\SheetDraftRepository;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Settings\Setting;
use SarrSelectReg\Stages\ApprovalRule;
use SarrSelectReg\Users\AccountRetention;
use SarrSelectReg\Users\UserAdminService;

/**
 * Public information pages (Home, About, Privacy).
 *
 *   /         Home: search, the newest and featured plants, the newest Growouts, totals
 *   /about    About
 *   /privacy  Privacy: what the site keeps, who sees it, how long (D186)
 *
 * What the Home page shows is decided in HomeReader (DECISIONS D149, D172).
 */
final class PageController extends Controller
{
    /** @param array<string, string> $params */
    public function home(Request $request, array $params): Response
    {
        $reader = $this->app->homeReader();
        $user = $this->currentUser();

        $plants = $reader->newestAndFeatured();

        // The main photo of every plant the page shows, fetched in one go.
        $thumbs = $this->app->photoReader()->mainOfPlants(
            array_map(static fn (array $entry): int => $entry['plant']->id, $plants)
        );
        $previewPlant = self::previewPlant($plants);
        // A phone shows the first rows and a "Show more" link (?newest=2); a wider screen shows them all (D180).
        $newestMore = new ShowMore(
            'newest',
            HomeReader::SHOWN_ON_A_PHONE,
            ShowMore::batchesFrom($request->query('newest')),
            count($plants)
        );
        $newestGrowouts = $reader->newestGrowouts();

        return $this->render('pages/home', [
            'totals'         => $reader->totals(),
            'plants'         => $plants,
            'newestMore'     => $newestMore,
            'newestGrowouts' => $newestGrowouts,
            'thumbs'         => $thumbs,
            // The most voted photo everyone may see of each Growout and its plants (D176).
            'growoutThumbs'  => $this->app->photoReader()->topOfGrowouts(
                array_map(static fn (Growout $growout): int => $growout->id, $newestGrowouts)
            ),
            // A signed-in member's own numbers ("Your registry"); null for a visitor.
            'member'         => $user === null ? null : $reader->memberSummary($user),
            // Requests and suggested corrections waiting for a decision (as the menu's
            // "Reviews" count), for those who decide them; null for everyone else.
            'reviewsWaiting' => $user !== null && $user->canModerate()
                ? $this->app->stageRequestReader()->openCount() + $this->app->correctionReader()->openCount()
                : null,
        ], 'Home', 200, PageMeta::open(
            'A community record of Sarracenia in cultivation: crosses, Growouts and individual plants,'
            . ' followed from seed to Registered Cultivar with grow reports and photos.',
            // Every plant listed has a main photo everyone may see (HomeReader), so it may be the preview.
            $previewPlant === null ? null : ($thumbs[$previewPlant->id] ?? null)?->path()
        ));
    }

    /** @param array<string, string> $params */
    public function about(Request $request, array $params): Response
    {
        $settings = $this->app->settings();

        return $this->render('pages/about', [
            // The numbers the page quotes are settings an Admin can change, so they are read, not typed in.
            // The guidelines for a Cultivar (D84):
            'guidelines'     => [
                'collections'   => $settings->int(Setting::EvidenceCollections),
                'reportGrowers' => $settings->int(Setting::EvidenceReportGrowers),
                'photos'        => $settings->int(Setting::EvidencePhotos),
            ],
            // Who approves a Registered Cultivar (D86).
            'approval'       => ApprovalRule::fromSettings([
                'moderator_approvals' => $settings->int(Setting::ModeratorApprovals),
                'admin_alone'         => $settings->bool(Setting::AdminAlone),
            ]),
            // Whether a new account waits for an Admin (D147); "How to join" says which.
            'accountsWait'   => $settings->bool(Setting::ApproveNewAccounts),
            // The species, their varieties and their traits, read from the lists an Admin keeps (D196).
            'classification' => $this->app->classificationGuide(),
            // What others call them, and who says so (D228).
            'otherNames'     => $this->app->classificationNameService()->all(),
        ], 'About', 200, PageMeta::open(
            'What the registry is for, how its records fit together, how a plant moves up through the stages,'
            . ' how plants are classified, how to join, and what is public and what stays private.'
        ));
    }

    /** @param array<string, string> $params */
    public function privacy(Request $request, array $params): Response
    {
        return $this->render('pages/privacy', [
            // The periods the page quotes are the code's own, so the page cannot drift from them.
            'declinedKept' => AccountRetention::DECLINED_KEPT,
            'waitingKept'  => AccountRetention::WAITING_KEPT,
            'sheetKept'    => SheetDraftRepository::KEPT_DAYS,
            'backupsKept'  => $this->app->backupService()->keep(),
            'closedName'   => UserAdminService::CLOSED_NAME,
            'adminContact' => $this->app->settings()->string(Setting::AdminContact),
        ], 'Privacy', 200, PageMeta::open(
            'What the registry keeps about visitors and members, who can see it, and how long it is kept.'
        ));
    }

    /**
     * The plant whose photo stands for the Home page in a link preview: the
     * first featured plant, or the newest plant when none is featured.
     *
     * @param list<array{plant: Plant, featured: bool}> $plants as HomeReader::newestAndFeatured() gives them
     */
    private static function previewPlant(array $plants): ?Plant
    {
        foreach ($plants as $entry) {
            if ($entry['featured']) {
                return $entry['plant'];
            }
        }

        return $plants[0]['plant'] ?? null;
    }
}
